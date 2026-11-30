<?php

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\LedgerAccountResolver;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMove;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Values stock at a moving average cost per product and company.
 *
 * The product's cost_price is the running average. Stock coming in from
 * outside (a receipt, a count, a customer return) is valued at its own cost
 * and folds into the average; stock going out leaves at the average, which
 * stays as it is. Transfers between the company's own locations keep value.
 *
 * Each move then posts its journal when the chart has the stock accounts
 * and the period is open. Otherwise it waits as "pending" and is posted
 * later from the Stock valuation page, so moving stock never fails because
 * the books are not set up yet.
 */
class StockValuationService
{
    public function __construct(private LedgerAccountResolver $resolver) {}

    /**
     * Work out the cost of a move before its line is written.
     *
     * @return array{unit_cost: string, value: string, average: string}
     */
    public function cost(Company $company, InventoryProduct $product, ?StockLocation $source, ?StockLocation $destination, string $quantity, ?string $unitCost): array
    {
        $average = self::round((string) ($product->cost_price ?? '0'));
        $incoming = $source?->usage !== 'internal' && $destination?->usage === 'internal';

        if (! $incoming) {
            return ['unit_cost' => $average, 'value' => self::round(bcmul($quantity, $average, 8)), 'average' => $average];
        }

        $cost = $unitCost !== null && $unitCost !== '' ? self::round($unitCost) : $average;
        $onHand = $this->onHand($company, $product->id);
        $newAverage = bccomp($onHand, '0', 4) <= 0
            ? $cost
            : self::round(bcdiv(bcadd(bcmul($onHand, $average, 8), bcmul($quantity, $cost, 8), 8), bcadd($onHand, $quantity, 8), 8));

        return ['unit_cost' => $cost, 'value' => self::round(bcmul($quantity, $cost, 8)), 'average' => $newAverage];
    }

    /** Quantity of a product across all the company's internal locations. */
    public function onHand(Company $company, int $productId): string
    {
        $in = DB::table('stock_move_lines as l')->join('stock_moves as m', 'm.id', '=', 'l.stock_move_id')
            ->join('stock_locations as s', 's.id', '=', 'l.to_location_id')
            ->where('l.company_id', $company->id)->where('m.status', 'posted')->where('s.usage', 'internal')
            ->where('l.product_id', $productId)->sum('l.quantity');
        $out = DB::table('stock_move_lines as l')->join('stock_moves as m', 'm.id', '=', 'l.stock_move_id')
            ->join('stock_locations as s', 's.id', '=', 'l.from_location_id')
            ->where('l.company_id', $company->id)->where('m.status', 'posted')->where('s.usage', 'internal')
            ->where('l.product_id', $productId)->sum('l.quantity');

        return self::round(bcsub(self::plain($in), self::plain($out), 8));
    }

    /** What all the company's stock on hand is worth at each product's average cost. */
    public function totalValue(Company $company): string
    {
        $delta = fn (string $column, string $sign) => DB::table('stock_move_lines as l')
            ->join('stock_moves as m', 'm.id', '=', 'l.stock_move_id')
            ->join('stock_locations as s', 's.id', '=', "l.{$column}")
            ->where('l.company_id', $company->id)->where('m.status', 'posted')->where('s.usage', 'internal')
            ->selectRaw("l.product_id, {$sign}l.quantity as qty");
        $value = DB::query()
            ->fromSub(DB::query()->fromSub($delta('to_location_id', '')->unionAll($delta('from_location_id', '-')), 'd')
                ->groupBy('d.product_id')->selectRaw('d.product_id, SUM(d.qty) as qty'), 'stock')
            ->join('inventory_products as p', 'p.id', '=', 'stock.product_id')
            ->where('p.company_id', $company->id)
            ->selectRaw('COALESCE(SUM(stock.qty * COALESCE(p.cost_price, 0)), 0) as value')
            ->value('value');

        return self::round((string) ($value ?? '0'));
    }

    /**
     * Post a move's journal if the books are ready; mark it pending if not.
     * Returns true when the move is in the books (or has nothing to post).
     */
    public function post(StockMove $move, User $actor): bool
    {
        $move->loadMissing(['lines.sourceLocation', 'lines.destinationLocation', 'lines.product']);
        $line = $move->lines->first();
        $company = Company::query()->find($move->company_id);
        if ($line === null || $company === null) {
            return false;
        }

        $value = self::round((string) ($line->value ?? '0'));
        $accounts = $this->accounts($company, $move->operation, $line->destinationLocation?->usage);
        if ($accounts === 'none' || bccomp($value, '0', 4) <= 0) {
            $move->forceFill(['valuation_status' => 'none'])->save();

            return true;
        }

        $journal = $this->resolver->stockJournal($company);
        $active = app(CompanyContext::class)->activeCompany();
        if ($accounts === null || $journal === null || (int) $active?->id !== (int) $company->id || ! $this->periodOpen($move)) {
            $move->forceFill(['valuation_status' => 'pending'])->save();

            return false;
        }

        [$debit, $credit] = $accounts;
        $what = trim(($line->product?->sku ? $line->product->sku.' ' : '').($line->product?->name ?? ''));
        $description = sprintf('%s %s %s', $this->label($move->operation), $line->quantity, $what);

        try {
            $entry = app(AccountingPostingService::class)->postSourceEntry($actor, $move, [
                'journal_id' => $journal->id,
                'entry_date' => $move->moved_at->toDateString(),
                'currency_code' => $company->default_currency,
                'description' => mb_substr($description.' ('.$move->document_number.')', 0, 500),
                'reference' => mb_substr($move->document_number, 0, 120),
            ], [
                ['account_id' => $debit->id, 'description' => mb_substr($description, 0, 255), 'debit' => $value, 'credit' => '0.0000'],
                ['account_id' => $credit->id, 'description' => mb_substr($description, 0, 255), 'debit' => '0.0000', 'credit' => $value],
            ]);
        } catch (ValidationException) {
            $move->forceFill(['valuation_status' => 'pending'])->save();

            return false;
        }

        $move->forceFill(['valuation_status' => 'posted', 'journal_entry_id' => $entry->id])->save();

        return true;
    }

    /** Post every move still waiting. Returns [posted, still waiting]. */
    public function postPending(Company $company, User $actor): array
    {
        $posted = 0;
        $waiting = 0;
        StockMove::query()->where('company_id', $company->id)->where('valuation_status', 'pending')
            ->orderBy('moved_at')->orderBy('id')
            ->each(function (StockMove $move) use ($actor, &$posted, &$waiting): void {
                DB::transaction(fn () => $this->post($move, $actor)) ? $posted++ : $waiting++;
            });

        return [$posted, $waiting];
    }

    /**
     * The debit and credit accounts for an operation: 'none' when the move
     * keeps value inside the company, null when the chart lacks an account.
     *
     * @return array{0: AccountingAccount, 1: AccountingAccount}|'none'|null
     */
    public function accounts(Company $company, string $operation, ?string $destinationUsage): array|string|null
    {
        if ($operation === 'transfer') {
            return 'none';
        }

        $stock = $this->resolver->inventoryAccount($company);
        $pair = match (true) {
            $operation === 'receipt' => [$stock, $this->resolver->goodsReceivedAccount($company)],
            $operation === 'return' => [$this->resolver->goodsReceivedAccount($company), $stock],
            $operation === 'issue' && $destinationUsage === 'department' => [$this->resolver->consumptionAccount($company), $stock],
            $operation === 'issue' => [$this->resolver->costOfSalesAccount($company), $stock],
            $operation === 'customer_return' => [$stock, $this->resolver->costOfSalesAccount($company)],
            $operation === 'adjustment' && $destinationUsage === 'internal' => [$stock, $this->resolver->stockAdjustmentAccount($company)],
            in_array($operation, ['adjustment', 'scrap'], true) => [$this->resolver->stockAdjustmentAccount($company), $stock],
            default => 'none',
        };

        if ($pair === 'none') {
            return 'none';
        }

        return $pair[0] !== null && $pair[1] !== null ? $pair : null;
    }

    private function periodOpen(StockMove $move): bool
    {
        $date = $move->moved_at->toDateString();

        return FiscalPeriod::query()->where('company_id', $move->company_id)
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
            ->where('status', 'open')->exists();
    }

    private function label(string $operation): string
    {
        return match ($operation) {
            'receipt' => 'Received',
            'return' => 'Returned to supplier',
            'issue' => 'Issued',
            'customer_return' => 'Returned by customer',
            'adjustment' => 'Stock count',
            'scrap' => 'Scrapped',
            default => ucfirst($operation),
        };
    }

    private static function plain(mixed $value): string
    {
        $value = (string) ($value ?? '0');

        return is_numeric($value) && ! preg_match('/e/i', $value) ? $value : sprintf('%.8F', (float) $value);
    }

    /** Round half up to 4 places. */
    public static function round(string $value): string
    {
        $value = self::plain($value);
        $offset = str_starts_with($value, '-') ? '-0.00005' : '0.00005';

        return bcadd(bcadd($value, $offset, 8), '0', 4);
    }
}
