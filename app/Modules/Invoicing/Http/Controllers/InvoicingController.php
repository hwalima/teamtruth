<?php

namespace App\Modules\Invoicing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\SendInvoiceEmail;
use App\Models\Currency;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Services\ProjectFinanceService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\DocumentRenderer;
use App\Modules\Core\Services\ListExporter;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Invoicing\Events\InvoiceCancelled;
use App\Modules\Invoicing\Http\Requests\StoreInvoiceRequest;
use App\Modules\Invoicing\Http\Requests\UpdateInvoiceRequest;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoiceLine;
use App\Modules\Invoicing\Models\PaymentTerm;
use App\Modules\Invoicing\Services\CustomerResolver;
use App\Modules\Invoicing\Services\InvoicingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class InvoicingController extends Controller
{
    public function __construct(
        private InvoicingService $invoicingService,
    ) {}

    public function index(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();

        $query = $this->invoiceQuery($request, $company->id)
            ->with(['customer', 'lines'])
            ->withSum('payments as paid_amount_sum', 'base_amount');

        // Tab counts follow every filter except the status itself.
        $statusCounts = $this->invoiceQuery($request, $company->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'invoice_date');
        $sortOrder = $request->get('sort_order') === 'asc' ? 'asc' : 'desc';
        $allowedSorts = ['document_number', 'invoice_date', 'due_date', 'total_amount', 'status', 'created_at'];
        if (! in_array($sortBy, $allowedSorts)) {
            $sortBy = 'invoice_date';
        }
        $query->orderBy($sortBy, $sortOrder);

        $invoices = $query->with('journalEntry:id,source_type,source_id,status')->paginate(20)->withQueryString()
            ->through(function (Invoice $invoice) {
                $posted = $invoice->journalEntry?->status === 'posted';

                return $invoice->setAttribute('can_edit', $invoice->canBeEdited())
                    ->setAttribute('can_cancel', in_array($invoice->status, ['draft', 'sent'], true) && ! $posted)
                    ->setAttribute('is_posted', $posted)
                    ->unsetRelation('journalEntry');
            });

        // Get customers for filter dropdown
        $customers = Customer::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return Inertia::render('Erp/Invoicing/Index', [
            'company' => $company,
            'invoices' => $invoices,
            'customers' => $customers,
            'filters' => $request->only(['search', 'status', 'customer_id', 'date_from', 'date_to', 'type', 'sort_by', 'sort_order']),
            'statusOptions' => [
                'draft' => 'Draft',
                'sent' => 'Sent',
                'paid' => 'Paid',
                'overdue' => 'Overdue',
                'cancelled' => 'Cancelled',
                'proforma' => 'Proforma',
                'partial_paid' => 'Partially Paid',
            ],
            'typeOptions' => [
                'invoice' => 'Invoice',
                'proforma' => 'Proforma',
            ],
            'statusCounts' => $statusCounts,
        ]);
    }

    public function export(Request $request, string $format, ListExporter $exporter)
    {
        $this->authorizeErpPermission('erp.invoicing.view');
        $company = app(CompanyContext::class)->requireActiveCompany();

        $invoices = $this->invoiceQuery($request, $company->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->with('customer:id,code,name')
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->limit(5000)->get();

        $totals = $invoices->whereNotIn('status', ['cancelled'])->groupBy('currency_code')
            ->map(fn ($group, $currency) => $currency.' '.number_format((float) $group->sum('balance_due'), 2));

        return $exporter->download(
            $company,
            $format,
            'Invoices',
            ['Number', 'Type', 'Customer', 'Date', 'Due', 'Status', 'Currency', 'Total', 'Paid', 'Balance'],
            $invoices->map(fn (Invoice $invoice) => [
                $invoice->document_number,
                $invoice->type === 'proforma' ? 'Proforma' : 'Invoice',
                $invoice->customer?->name,
                ListExporter::date($invoice->invoice_date),
                ListExporter::date($invoice->due_date),
                Str::headline($invoice->status),
                $invoice->currency_code,
                number_format((float) $invoice->total_amount, 2, '.', ''),
                number_format((float) $invoice->paid_amount, 2, '.', ''),
                number_format((float) $invoice->balance_due, 2, '.', ''),
            ])->all(),
            subtitle: implode(' · ', array_filter([
                $request->filled('status') ? Str::headline($request->status).' invoices' : 'All invoices',
                $request->filled('search') ? 'Matching "'.$request->search.'"' : null,
                $request->filled('date_from') ? 'From '.ListExporter::date($request->date_from) : null,
                $request->filled('date_to') ? 'To '.ListExporter::date($request->date_to) : null,
            ])),
            numericColumns: [7, 8, 9],
            stats: ['Invoices' => number_format($invoices->count()), 'Still owed' => $totals->implode(' · ') ?: '0.00'],
            landscape: true,
            emptyMessage: 'No invoices match these filters.',
        );
    }

    /** Invoices narrowed by every list filter except status. */
    private function invoiceQuery(Request $request, int $companyId)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:30'],
            'customer_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'type' => ['nullable', 'in:invoice,proforma'],
        ]);

        return Invoice::query()
            ->where('company_id', $companyId)
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $request->search).'%';
                $query->where(fn ($q) => $q->where('document_number', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)));
            })
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('invoice_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('invoice_date', '<=', $request->date_to))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type));
    }

    public function create(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();

        $customers = Customer::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'currency_code', 'payment_term_id']);

        $paymentTerms = PaymentTerm::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'net_days', 'discount_days', 'discount_percent']);

        $products = InventoryProduct::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->with('unit')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit_id', 'type', 'sale_price', 'metadata']);

        $accounts = AccountingAccount::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->where('is_group', false)
            ->whereIn('account_type', ['revenue', 'asset'])
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $journals = AccountingJournal::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->where('journal_type', 'sales')
            ->get(['id', 'code', 'name']);

        $currencies = Currency::query()->orderBy('code')->get(['code', 'name']);

        return Inertia::render('Erp/Invoicing/Create', [
            'company' => $company,
            'customers' => $customers,
            'paymentTerms' => $paymentTerms,
            'projects' => app(ProjectFinanceService::class)->options($company),
            'products' => $products,
            'accounts' => $accounts,
            'journals' => $journals,
            'currencies' => $currencies,
            // "New invoice" from the customer list opens with that customer chosen.
            'customerId' => $customers->firstWhere('id', (int) $request->query('customer_id'))?->id,
        ]);
    }

    public function store(StoreInvoiceRequest $request)
    {
        $user = $request->user();

        $data = $request->only([
            'customer_id', 'type', 'invoice_date', 'due_date',
            'currency_code', 'journal_id', 'notes', 'terms', 'footer_notes',
        ]);

        $lines = $request->input('lines', []);
        $company = app(CompanyContext::class)->requireActiveCompany();
        $data['project_id'] = $this->checkedProject($company, $request);

        // A typed-in customer is saved with the invoice, so next time they are in the list.
        $invoice = DB::transaction(function () use ($company, $request, $user, $data, $lines) {
            $data['customer_id'] = app(CustomerResolver::class)->resolve($company, $request->only(['customer_id', 'customer_name', 'customer_email', 'customer_phone', 'currency_code']))->id;

            return $this->invoicingService->createInvoice($user, $data, $lines);
        });

        return redirect()->route('erp.invoicing.show', $invoice)
            ->with('success', 'Invoice created successfully.');
    }

    public function show(Invoice $invoice): Response
    {
        $this->authorizeErpPermission('erp.invoicing.view');

        $invoice->load([
            'customer',
            'lines.product.unit',
            'lines.account',
            'payments',
            'creditNotes',
            'fiscalDocuments',
            'journalEntry.lines.account',
        ]);

        $payments = $invoice->payments()
            ->with('journalEntry')
            ->orderBy('payment_date', 'desc')
            ->get();

        $company = app(CompanyContext::class)->requireActiveCompany();

        return Inertia::render('Erp/Invoicing/Show', [
            'company' => $company,
            'invoice' => $invoice,
            'payments' => $payments,
            'canSend' => $this->allowsErpPermission('erp.invoicing.manage'),
            'canPost' => $this->allowsErpPermission('erp.invoicing.manage'),
            'canCancel' => $this->allowsErpPermission('erp.invoicing.manage'),
            'canRecordPayment' => $this->allowsErpPermission('erp.invoicing.manage'),
        ]);
    }

    public function edit(Invoice $invoice): Response
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        $company = app(CompanyContext::class)->requireActiveCompany();

        $customers = Customer::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'currency_code', 'payment_term_id']);

        $products = InventoryProduct::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->with('unit')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit_id', 'type', 'sale_price', 'metadata']);

        $accounts = AccountingAccount::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->where('is_group', false)
            ->whereIn('account_type', ['revenue', 'asset'])
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $journals = AccountingJournal::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->where('journal_type', 'sales')
            ->get(['id', 'code', 'name']);

        $currencies = Currency::query()->orderBy('code')->get(['code', 'name']);

        $invoice->load(['lines.product', 'lines.account']);

        return Inertia::render('Erp/Invoicing/Edit', [
            'company' => $company,
            'invoice' => $invoice,
            'customers' => $customers,
            'projects' => app(ProjectFinanceService::class)->options($company),
            'products' => $products,
            'accounts' => $accounts,
            'journals' => $journals,
            'currencies' => $currencies,
        ]);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        $data = $request->only([
            'customer_id', 'type', 'invoice_date', 'due_date',
            'currency_code', 'journal_id', 'notes', 'terms', 'footer_notes',
        ]);

        $lines = $request->input('lines', []);
        $data['project_id'] = $this->checkedProject(app(CompanyContext::class)->requireActiveCompany(), $request);

        // Delete existing lines and create new ones
        $invoice->lines()->delete();

        foreach ($lines as $index => $line) {
            InvoiceLine::query()->create([
                'company_id' => $invoice->company_id,
                'invoice_id' => $invoice->id,
                'product_id' => $line['product_id'] ?? null,
                'account_id' => $line['account_id'] ?? null,
                'name' => $line['name'],
                'description' => $line['description'] ?? null,
                'quantity' => $line['quantity'] ?? 1,
                'unit' => $line['unit'] ?? null,
                'unit_price' => $line['unit_price'] ?? 0,
                'discount_percent' => $line['discount_percent'] ?? 0,
                'tax_rate' => $line['tax_rate'] ?? 0,
                'sort_order' => $index + 1,
                'metadata' => $line['metadata'] ?? null,
            ])->recalculate()->save();
        }

        $invoice->update($data);
        $invoice->load('lines')->recalculateTotals()->save();

        return redirect()->route('erp.invoicing.show', $invoice)
            ->with('success', 'Invoice updated successfully.');
    }

    /**
     * The optional project the invoice earns revenue for, refused if it is not one of the company's projects.
     */
    private function checkedProject($company, Request $request): ?int
    {
        $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        app(ProjectFinanceService::class)->assertProjects($company, [$projectId], 'project_id');

        return $projectId;
    }

    public function send(Request $request, Invoice $invoice)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        // Mark it sent first, so an invoice that cannot be sent never emails the customer.
        $this->invoicingService->sendInvoice($request->user(), $invoice);

        $invoice->loadMissing('customer');
        if (! $invoice->customer?->email) {
            return back()->with('success', 'Invoice marked as sent. The customer has no email address, so nothing was emailed.');
        }

        // The PDF is built and emailed in the background, so this page does not wait for the mail server.
        SendInvoiceEmail::dispatch($invoice->id, $request->input('message'))->afterCommit();

        return back()->with('success', 'Invoice sent. The email with the PDF goes to '.$invoice->customer->email.' within a minute or two.');
    }

    public function post(Request $request, Invoice $invoice)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        $this->invoicingService->postInvoice($request->user(), $invoice);

        return back()->with('success', 'Invoice posted to accounting successfully.');
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        if (! $invoice->canBeCancelled()) {
            return back()->with('error', 'Only draft or unposted invoices can be cancelled. Raise a credit note against a posted invoice instead.');
        }

        $invoice->update([
            'status' => 'cancelled',
            'updated_by' => $request->user()->id,
        ]);
        InvoiceCancelled::dispatch($invoice, $request->user());

        return back()->with('success', 'Invoice cancelled successfully.');
    }

    public function recordPayment(Request $request, Invoice $invoice)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.0001',
            'payment_date' => 'required|date',
            'currency_code' => 'required|string|size:3|exists:currencies,code',
            'payment_method' => 'nullable|string|max:50',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $payment = $this->invoicingService->recordPayment($request->user(), $invoice, $validated);

        return back()->with('success', 'Payment recorded successfully.');
    }

    public function downloadPdf(Invoice $invoice)
    {
        $this->authorizeErpPermission('erp.invoicing.view');

        $renderer = app(DocumentRenderer::class);
        $pdf = $renderer->render($invoice, 'pdf.documents.invoice', [
            'company' => $invoice->company->load('branding', 'signatories'),
        ]);

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="invoice-'.$invoice->document_number.'.pdf"');
    }
}
