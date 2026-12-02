<?php

namespace App\Modules\Invoicing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\SignatureController;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\DocumentRenderer;
use App\Modules\Core\Services\SequenceService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoicePayment;
use App\Modules\Sales\Models\Quotation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The simple money-in view of a company: how much was quoted, invoiced and
 * received as receipts, plus the receipts themselves (one per cash payment
 * on an invoice) with a branded receipt PDF for each.
 */
class BillingController extends Controller
{
    public const PERIODS = ['month', 'last_month', 'year', 'all', 'custom'];

    public function overview(Request $request): Response
    {
        $this->authorizeErpPermission('erp.invoicing.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        [$period, $from, $to] = $this->period($request);
        $showQuotations = $this->allowsErpPermission('erp.sales.view');

        $between = fn (Builder $query, string $column) => $query
            ->when($from, fn ($q) => $q->whereDate($column, '>=', $from))
            ->when($to, fn ($q) => $q->whereDate($column, '<=', $to));

        $quotations = $showQuotations
            ? $between(Quotation::query()->where('company_id', $company->id)->where('status', '!=', 'cancelled'), 'created_at')
                ->selectRaw("currency_code, count(*) as count, sum(total) as total, sum(case when status = 'converted' then 1 else 0 end) as won_count, sum(case when status = 'converted' then total else 0 end) as won_total")
                ->groupBy('currency_code')->get()->keyBy('currency_code')
            : collect();

        $invoices = $between(Invoice::query()->where('company_id', $company->id)->where('type', 'invoice')->whereNotIn('status', ['draft', 'cancelled']), 'invoice_date')
            ->selectRaw('currency_code, count(*) as count, sum(total_amount) as total, sum(balance_due) as outstanding')
            ->groupBy('currency_code')->get()->keyBy('currency_code');

        $receipts = $between($this->receiptQuery($company), 'payment_date')
            ->selectRaw('currency_code, count(*) as count, sum(amount) as total')
            ->groupBy('currency_code')->get()->keyBy('currency_code');

        $codes = $quotations->keys()->merge($invoices->keys())->merge($receipts->keys())->unique()
            ->sortBy(fn ($code) => $code === $company->default_currency ? '' : $code)->values();
        $sum = fn (Collection $rows, string $code, string $field) => number_format((float) ($rows[$code]->{$field} ?? 0), 2, '.', '');

        return Inertia::render('Erp/Invoicing/Overview', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'filters' => ['period' => $period, 'from' => $from, 'to' => $to],
            'showQuotations' => $showQuotations,
            'currencies' => $codes->map(fn ($code) => [
                'code' => $code,
                'quotations' => ['count' => (int) ($quotations[$code]->count ?? 0), 'total' => $sum($quotations, $code, 'total'), 'won_count' => (int) ($quotations[$code]->won_count ?? 0), 'won_total' => $sum($quotations, $code, 'won_total')],
                'invoices' => ['count' => (int) ($invoices[$code]->count ?? 0), 'total' => $sum($invoices, $code, 'total'), 'outstanding' => $sum($invoices, $code, 'outstanding')],
                'receipts' => ['count' => (int) ($receipts[$code]->count ?? 0), 'total' => $sum($receipts, $code, 'total')],
            ])->all(),
            'recentInvoices' => Invoice::query()->where('company_id', $company->id)->with('customer:id,name')->latest('id')->limit(5)
                ->get(['id', 'customer_id', 'document_number', 'status', 'type', 'invoice_date', 'currency_code', 'total_amount', 'balance_due']),
            'recentReceipts' => $this->receiptQuery($company)->with('invoice:id,document_number,customer_id', 'invoice.customer:id,name')->latest('id')->limit(5)
                ->get(['id', 'invoice_id', 'receipt_number', 'payment_date', 'currency_code', 'amount', 'payment_method']),
            'canManageInvoices' => $this->allowsErpPermission('erp.invoicing.manage'),
            'canManageQuotations' => $this->allowsErpPermission('erp.sales.manage'),
        ]);
    }

    public function receipts(Request $request): Response
    {
        $this->authorizeErpPermission('erp.invoicing.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->numberReceipts($company);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'method' => ['nullable', 'string', 'max:50'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));

        $query = $this->receiptQuery($company)
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('receipt_number', 'like', "%{$q}%")
                ->orWhere('reference', 'like', "%{$q}%")
                ->orWhereHas('invoice', fn ($invoice) => $invoice->where('document_number', 'like', "%{$q}%")
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$q}%")))))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('payment_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('payment_date', '<=', $to))
            ->when($filters['method'] ?? null, fn ($query, $method) => $query->where('payment_method', $method));

        $totals = (clone $query)->selectRaw('currency_code, count(*) as count, sum(amount) as total')->groupBy('currency_code')->get()
            ->map(fn ($row) => ['currency_code' => $row->currency_code, 'count' => (int) $row->count, 'total' => number_format((float) $row->total, 2, '.', '')]);

        return Inertia::render('Erp/Invoicing/Receipts/Index', [
            'company' => $company->only(['id', 'code', 'name']),
            'receipts' => $query->with('invoice:id,document_number,customer_id', 'invoice.customer:id,name')
                ->orderByDesc('payment_date')->orderByDesc('id')
                ->paginate(25, ['id', 'invoice_id', 'receipt_number', 'payment_date', 'currency_code', 'amount', 'payment_method', 'reference'])
                ->withQueryString(),
            'totals' => $totals,
            'filters' => ['q' => $q, 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? '', 'method' => $filters['method'] ?? ''],
            'methods' => $this->receiptQuery($company)->whereNotNull('payment_method')->distinct()->orderBy('payment_method')->pluck('payment_method'),
        ]);
    }

    public function receiptPdf(Request $request, InvoicePayment $payment, DocumentRenderer $renderer)
    {
        $this->authorizeErpPermission('erp.invoicing.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        abort_unless((int) $payment->company_id === (int) $company->id && $payment->credit_note_id === null, 404);
        if (! $payment->receipt_number) {
            $this->numberReceipts($company);
            $payment->refresh();
        }

        $invoice = $payment->invoice()->with('customer')->firstOrFail();
        // What was still owed once this payment was in (only meaningful in the invoice's own currency).
        $paidSoFar = InvoicePayment::query()->where('invoice_id', $invoice->id)->where('id', '<=', $payment->id)
            ->where('currency_code', $invoice->currency_code)->sum('amount');
        $receiver = $payment->created_by ? User::query()->find($payment->created_by, ['id', 'name', 'signature_path']) : null;

        $pdf = $renderer->renderForCompany($company, 'pdf.documents.receipt', [
            'payment' => $payment,
            'invoice' => $invoice,
            'balanceAfter' => $payment->currency_code === $invoice->currency_code
                ? max(0, (float) $invoice->total_amount - (float) $paidSoFar)
                : null,
            'receivedBy' => $receiver ? [[
                'name' => $receiver->name,
                'title' => 'Received by',
                'signature_image_path' => $receiver->signature_path,
                'signature_disk' => SignatureController::DISK,
            ]] : [],
        ], $payment);

        $name = 'receipt-'.str_replace('/', '-', strtolower($payment->receipt_number)).'.pdf';

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"');
    }

    /** Cash payments only: a credit note set against an invoice is not money received. */
    private function receiptQuery(Company $company): Builder
    {
        return InvoicePayment::query()->where('company_id', $company->id)->whereNull('credit_note_id');
    }

    /** Payments recorded before receipts existed get their numbers, oldest first. */
    private function numberReceipts(Company $company): void
    {
        $missing = $this->receiptQuery($company)->whereNull('receipt_number')->orderBy('payment_date')->orderBy('id')->get(['id']);
        if ($missing->isEmpty()) {
            return;
        }
        $sequence = app(SequenceService::class);
        DB::transaction(fn () => $missing->each(fn (InvoicePayment $payment) => InvoicePayment::query()->whereKey($payment->id)
            ->update(['receipt_number' => $sequence->next($company, 'receipt')])));
    }

    /** @return array{0: string, 1: ?string, 2: ?string} */
    private function period(Request $request): array
    {
        $period = in_array($request->query('period'), self::PERIODS, true) ? $request->query('period') : 'month';
        $today = CarbonImmutable::today();
        $valid = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;

        return match ($period) {
            'month' => [$period, $today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()],
            'last_month' => [$period, $today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'year' => [$period, $today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()],
            'all' => [$period, null, null],
            'custom' => [$period, $valid($request->query('from')), $valid($request->query('to'))],
        };
    }
}
