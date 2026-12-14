<?php

namespace App\Modules\Invoicing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ListExporter;
use App\Modules\Invoicing\Http\Requests\StoreCustomerRequest;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\PaymentTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeErpPermission('erp.invoicing.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        [$search, $status] = $this->filters($request);

        $customers = $this->filtered($search, $status)
            ->with('paymentTerm:id,name,net_days')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();
        $owed = $this->outstanding($customers->getCollection()->modelKeys());
        $customers->through(fn (Customer $customer) => [
            ...$customer->only(['id', 'code', 'name', 'email', 'phone', 'tax_no', 'currency_code', 'is_active', 'credit_limit', 'created_at']),
            'payment_term' => $customer->paymentTerm,
            'outstanding' => $owed[$customer->id] ?? '0.00',
            'over_limit' => (float) $customer->credit_limit > 0 && (float) ($owed[$customer->id] ?? 0) > (float) $customer->credit_limit,
        ]);

        return Inertia::render('Erp/Invoicing/Customers/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'customers' => $customers,
            'filters' => ['search' => $search, 'status' => $status],
            'counts' => [
                'active' => $this->filtered($search, 'active')->count(),
                'inactive' => $this->filtered($search, 'inactive')->count(),
            ],
            'canManage' => $this->allowsErpPermission('erp.invoicing.manage'),
        ]);
    }

    public function export(Request $request, string $format, ListExporter $exporter)
    {
        $this->authorizeErpPermission('erp.invoicing.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        [$search, $status] = $this->filters($request);

        $customers = $this->filtered($search, $status)->with('paymentTerm:id,name')->orderBy('name')->limit(5000)->get();
        $owed = $this->outstanding($customers->modelKeys());

        return $exporter->download(
            $company,
            $format,
            'Customers',
            ['Code', 'Customer', 'Tax number', 'Email', 'Phone', 'Terms', 'Currency', 'Credit limit', 'Outstanding', 'Status'],
            $customers->map(fn (Customer $customer) => [
                $customer->code,
                $customer->name,
                $customer->tax_no,
                $customer->email,
                $customer->phone,
                $customer->paymentTerm?->name,
                $customer->currency_code,
                number_format((float) $customer->credit_limit, 2, '.', ''),
                $owed[$customer->id] ?? '0.00',
                $customer->is_active ? 'Active' : 'Inactive',
            ])->all(),
            subtitle: implode(' · ', array_filter([
                ['active' => 'Active customers', 'inactive' => 'Inactive customers', 'all' => 'All customers'][$status],
                $search !== '' ? 'Matching "'.$search.'"' : null,
            ])),
            numericColumns: [7, 8],
            stats: [
                'Customers' => number_format($customers->count()),
                'Active' => number_format($customers->where('is_active', true)->count()),
                'Owing' => number_format(collect($owed)->filter(fn ($amount) => (float) $amount > 0)->count()),
            ],
            landscape: true,
            emptyMessage: 'No customers match these filters.',
        );
    }

    public function toggle(Customer $customer)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');
        $customer->update(['is_active' => ! $customer->is_active, 'updated_by' => auth()->id()]);

        return back()->with('success', $customer->is_active
            ? 'Customer reactivated.'
            : 'Customer deactivated. Their invoices stay; they are no longer offered on new ones.');
    }

    /** @return array{0: string, 1: string} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);

        return [trim((string) ($validated['search'] ?? '')), $validated['status'] ?? 'active'];
    }

    private function filtered(string $search, string $status): Builder
    {
        return Customer::query()
            ->when($status !== 'all', fn (Builder $q) => $q->where('is_active', $status === 'active'))
            ->when($search !== '', function (Builder $q) use ($search) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $q->where(fn (Builder $w) => $w
                    ->where('code', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('tax_no', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            });
    }

    /**
     * What each customer owes: open invoices less unused credit notes, in two queries.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function outstanding(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $invoiced = DB::table('inv_invoices')
            ->whereIn('customer_id', $ids)
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereNull('deleted_at')
            ->groupBy('customer_id')
            ->pluck(DB::raw('SUM(balance_due)'), 'customer_id');
        $credited = DB::table('inv_credit_notes')
            ->whereIn('customer_id', $ids)
            ->where('status', 'issued')
            ->whereNull('deleted_at')
            ->groupBy('customer_id')
            ->pluck(DB::raw('SUM(balance_due)'), 'customer_id');

        $owed = [];
        foreach ($ids as $id) {
            $owed[$id] = number_format((float) ($invoiced[$id] ?? 0) - (float) ($credited[$id] ?? 0), 2, '.', '');
        }

        return $owed;
    }

    public function create(): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();

        $paymentTerms = PaymentTerm::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'net_days', 'discount_days', 'discount_percent']);

        $currencies = Currency::query()->orderBy('code')->get(['code', 'name']);

        return Inertia::render('Erp/Invoicing/Customers/Create', [
            'company' => $company,
            'paymentTerms' => $paymentTerms,
            'currencies' => $currencies,
        ]);
    }

    public function store(StoreCustomerRequest $request)
    {
        $user = $request->user();
        $company = app(CompanyContext::class)->requireActiveCompany();

        $data = $request->validated();
        $data['company_id'] = $company->id;
        $data['created_by'] = $user->id;

        Customer::query()->create($data);

        return redirect()->route('erp.invoicing.customers.index')
            ->with('success', 'Customer created successfully.');
    }

    public function show(Customer $customer): Response
    {
        $this->authorizeErpPermission('erp.invoicing.view');

        $customer->load(['paymentTerm', 'invoices' => function ($q) {
            $q->orderBy('invoice_date', 'desc')->limit(10);
        }, 'creditNotes' => function ($q) {
            $q->orderBy('credit_note_date', 'desc')->limit(10);
        }]);

        $company = app(CompanyContext::class)->requireActiveCompany();

        return Inertia::render('Erp/Invoicing/Customers/Show', [
            'company' => $company,
            'customer' => $customer,
            'outstandingBalance' => $customer->getOutstandingBalance(),
            'isOverCreditLimit' => $customer->isOverCreditLimit(),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        $company = app(CompanyContext::class)->requireActiveCompany();

        $paymentTerms = PaymentTerm::query()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'net_days', 'discount_days', 'discount_percent']);

        $currencies = Currency::query()->orderBy('code')->get(['code', 'name']);

        return Inertia::render('Erp/Invoicing/Customers/Edit', [
            'customer' => $customer,
            'paymentTerms' => $paymentTerms,
            'currencies' => $currencies,
        ]);
    }

    public function update(StoreCustomerRequest $request, Customer $customer)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        $data = $request->validated();
        $data['updated_by'] = $request->user()->id;

        $customer->update($data);

        return redirect()->route('erp.invoicing.customers.show', $customer)
            ->with('success', 'Customer updated successfully.');
    }

    public function destroy(Customer $customer)
    {
        $this->authorizeErpPermission('erp.invoicing.manage');

        // Check if customer has invoices or credit notes
        if ($customer->invoices()->exists() || $customer->creditNotes()->exists()) {
            return back()->with('error', 'Cannot delete customer with associated invoices or credit notes.');
        }

        $customer->delete();

        return redirect()->route('erp.invoicing.customers.index')
            ->with('success', 'Customer deleted successfully.');
    }
}
