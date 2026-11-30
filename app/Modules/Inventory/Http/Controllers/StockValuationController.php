<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\LedgerAccountResolver;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Inventory\Models\StockMove;
use App\Modules\Inventory\Services\StockValuationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the stock is worth: quantity on hand at average cost per product,
 * set against the balance of the Inventory account in the books.
 */
class StockValuationController extends Controller
{
    public function index(Request $request, LedgerAccountResolver $resolver): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $roles = app(ErpRoleService::class);
        $roles->authorize($company, $request->user(), $roles->allows($company, $request->user(), 'erp.accounting.view') ? 'erp.accounting.view' : 'erp.inventory.view');

        $delta = fn (string $column, string $sign) => DB::table('stock_move_lines as l')
            ->join('stock_moves as m', 'm.id', '=', 'l.stock_move_id')
            ->join('stock_locations as s', 's.id', '=', "l.{$column}")
            ->where('l.company_id', $company->id)->where('m.status', 'posted')->where('s.usage', 'internal')
            ->selectRaw("l.product_id, {$sign}l.quantity as qty");
        $onHand = DB::query()->fromSub($delta('to_location_id', '')->unionAll($delta('from_location_id', '-')), 'd')
            ->groupBy('d.product_id')->selectRaw('d.product_id, SUM(d.qty) as qty')->pluck('qty', 'product_id');

        $products = DB::table('inventory_products as p')
            ->leftJoin('inventory_units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('inventory_categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.company_id', $company->id)
            ->whereIn('p.id', $onHand->keys()->all() ?: [0])
            ->orderBy('p.name')
            ->get(['p.id', 'p.sku', 'p.name', 'p.cost_price', 'p.costing_method', 'u.abbreviation as unit', 'c.name as category'])
            ->map(function (object $product) use ($onHand): ?array {
                $quantity = StockValuationService::round((string) $onHand[$product->id]);
                if (bccomp($quantity, '0', 4) === 0) {
                    return null;
                }
                $cost = StockValuationService::round((string) ($product->cost_price ?? '0'));

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'category' => $product->category,
                    'unit' => $product->unit,
                    'costing_method' => $product->costing_method,
                    'quantity' => $quantity,
                    'average_cost' => $cost,
                    'value' => StockValuationService::round(bcmul($quantity, $cost, 8)),
                ];
            })
            ->filter()
            ->values();
        $total = $products->reduce(fn (string $sum, array $row) => bcadd($sum, $row['value'], 4), '0.0000');

        $inventory = $resolver->inventoryAccount($company);
        $ledgerBalance = null;
        if ($inventory !== null) {
            $sums = DB::table('accounting_journal_entry_lines as lines')
                ->join('accounting_journal_entries as entries', 'entries.id', '=', 'lines.journal_entry_id')
                ->where('lines.company_id', $company->id)->where('entries.status', 'posted')
                ->where('lines.account_id', $inventory->id)
                ->selectRaw('COALESCE(SUM(lines.debit), 0) as debit, COALESCE(SUM(lines.credit), 0) as credit')
                ->first();
            $ledgerBalance = StockValuationService::round(bcsub((string) $sums->debit, (string) $sums->credit, 8));
        }

        $statusCounts = StockMove::query()->selectRaw('valuation_status, COUNT(*) as moves')
            ->groupBy('valuation_status')->pluck('moves', 'valuation_status');
        $account = fn ($a) => $a ? ['code' => $a->code, 'name' => $a->name] : null;

        return Inertia::render('Erp/Inventory/Valuation', [
            'company' => [...$company->only(['id', 'code', 'name']), 'currency' => $company->default_currency],
            'products' => $products,
            'total' => $total,
            'ledger' => [
                'balance' => $ledgerBalance,
                'difference' => $ledgerBalance === null ? null : bcsub($total, $ledgerBalance, 4),
                'accounts' => [
                    'inventory' => $account($inventory),
                    'goods_received' => $account($resolver->goodsReceivedAccount($company)),
                    'cost_of_sales' => $account($resolver->costOfSalesAccount($company)),
                    'adjustment' => $account($resolver->stockAdjustmentAccount($company)),
                ],
                'journal' => $resolver->stockJournal($company)?->only(['code', 'name']),
            ],
            'counts' => [
                'posted' => (int) ($statusCounts['posted'] ?? 0),
                'pending' => (int) ($statusCounts['pending'] ?? 0),
                'none' => (int) ($statusCounts['none'] ?? 0),
                'before' => (int) ($statusCounts[''] ?? 0),
            ],
            'pending' => StockMove::query()->where('valuation_status', 'pending')
                ->with(['lines.product:id,sku,name'])
                ->latest('moved_at')->limit(20)->get()
                ->map(fn (StockMove $move) => [
                    'id' => $move->id,
                    'document_number' => $move->document_number,
                    'operation' => $move->operation,
                    'moved_at' => $move->moved_at?->toDateString(),
                    'product' => trim(($move->lines->first()?->product?->sku ?? '').' '.($move->lines->first()?->product?->name ?? '')),
                    'quantity' => $move->lines->first()?->quantity,
                    'value' => $move->lines->first()?->value,
                ]),
            'canPost' => app(ErpRoleService::class)->allows($company, $request->user(), 'erp.stock.manage'),
        ]);
    }

    public function postPending(Request $request, StockValuationService $valuation): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        app(ErpRoleService::class)->authorize($company, $request->user(), 'erp.stock.manage');

        [$posted, $waiting] = $valuation->postPending($company, $request->user());
        if ($posted > 0) {
            app(AuditLogService::class)->record($company, 'inventory.valuation.posted', $company,
                changes: ['after' => ['posted' => $posted, 'waiting' => $waiting]], actor: $request->user());
        }

        if ($waiting > 0) {
            return back()->with('error', trans_choice(
                ':posted posted. :waiting move still waits: check the stock accounts and that its period is open.|:posted posted. :waiting moves still wait: check the stock accounts and that their periods are open.',
                $waiting,
                ['posted' => $posted, 'waiting' => $waiting],
            ));
        }

        return back()->with('success', trans_choice('One stock move posted to the books.|:count stock moves posted to the books.', $posted, ['count' => $posted]));
    }
}
