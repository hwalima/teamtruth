<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Purchase\Models\PurchaseVendor;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'LST', 'name' => 'Sample Lists Ltd', 'default_currency' => 'USD']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->acme = Customer::create(['code' => 'C-1', 'name' => 'Acme Mining', 'currency_code' => 'USD', 'credit_limit' => 100, 'is_active' => true, 'created_by' => $this->user->id]);
    $this->beta = Customer::create(['code' => 'C-2', 'name' => 'Beta Traders', 'currency_code' => 'USD', 'credit_limit' => 0, 'is_active' => true, 'created_by' => $this->user->id]);
    Customer::create(['code' => 'C-3', 'name' => 'Closed Account', 'currency_code' => 'USD', 'is_active' => false, 'created_by' => $this->user->id]);

    $invoice = fn ($number, $customer, $status, $total, $balance) => Invoice::create([
        'document_number' => $number, 'customer_id' => $customer->id, 'status' => $status, 'type' => 'invoice',
        'invoice_date' => '2026-11-02', 'due_date' => '2026-12-02', 'currency_code' => 'USD', 'exchange_rate' => 1,
        'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total,
        'paid_amount' => $total - $balance, 'balance_due' => $balance, 'created_by' => $this->user->id,
    ]);
    $invoice('INV-0001', $this->acme, 'sent', 150, 150);
    $invoice('INV-0002', $this->acme, 'paid', 80, 0);
    $invoice('INV-0003', $this->beta, 'draft', 40, 40);
    PurchaseVendor::create(['code' => 'V-1', 'name' => 'Sample Drilling', 'payment_terms_days' => 30, 'currency_code' => 'USD', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany(null);

    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
});

function assertSpreadsheet($response): void
{
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml');
    expect($response->streamedContent())->toStartWith('PK');
}

test('the customer list has status tabs, what each owes and the credit limit check', function () {
    $this->get(route('erp.invoicing.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Invoicing/Customers/Index')
            ->where('counts', ['active' => 2, 'inactive' => 1])
            ->where('filters.status', 'active')
            ->has('customers.data', 2)
            ->where('customers.data.0.name', 'Acme Mining')
            // Draft invoices do not count; the sent one does and is over the 100 limit.
            ->where('customers.data.0.outstanding', '150.00')
            ->where('customers.data.0.over_limit', true)
            ->where('customers.data.1.outstanding', '0.00')
            ->where('customers.data.1.over_limit', false)
            ->where('canManage', true));

    $this->get(route('erp.invoicing.customers.index', ['status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.name', 'Closed Account'));
    $this->get(route('erp.invoicing.customers.index', ['status' => 'all', 'search' => 'beta']))
        ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('counts', ['active' => 1, 'inactive' => 0]));
});

test('customers can be deactivated and exported', function () {
    $this->post(route('erp.invoicing.customers.toggle', $this->beta))->assertRedirect();
    expect($this->beta->fresh()->is_active)->toBeFalse();
    $this->post(route('erp.invoicing.customers.toggle', $this->beta))->assertRedirect();
    expect($this->beta->fresh()->is_active)->toBeTrue();

    $this->get(route('erp.invoicing.customers.export', ['format' => 'pdf', 'status' => 'all']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    assertSpreadsheet($this->get(route('erp.invoicing.customers.export', ['format' => 'xlsx'])));
    $this->get('/erp/invoicing/customers/export/csv')->assertNotFound();
});

test('new invoice from the customer list opens with that customer chosen', function () {
    $this->get(route('erp.invoicing.create', ['customer_id' => $this->acme->id]))
        ->assertInertia(fn (Assert $page) => $page->where('customerId', $this->acme->id));
    // An unknown customer is ignored rather than trusted.
    $this->get(route('erp.invoicing.create', ['customer_id' => 999999]))
        ->assertInertia(fn (Assert $page) => $page->where('customerId', null));
});

test('the invoice list counts each status and exports what is filtered', function () {
    $this->get(route('erp.invoicing.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('statusCounts.sent', 1)
            ->where('statusCounts.paid', 1)
            ->where('statusCounts.draft', 1)
            ->has('invoices.data', 3));

    // Counts follow the other filters, the list follows the tab too.
    $this->get(route('erp.invoicing.index', ['status' => 'paid', 'customer_id' => $this->acme->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('statusCounts', ['paid' => 1, 'sent' => 1])
            ->has('invoices.data', 1)
            ->where('invoices.data.0.document_number', 'INV-0002'));

    $this->get(route('erp.invoicing.export', ['format' => 'pdf', 'status' => 'sent']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    assertSpreadsheet($this->get(route('erp.invoicing.export', ['format' => 'xlsx'])));
});

test('the vendor list exports to Excel as well as PDF', function () {
    assertSpreadsheet($this->get(route('erp.purchase.vendors.excel', ['status' => 'all'])));
    $this->get(route('erp.purchase.vendors.pdf'))->assertOk();
});
