<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Sales\Models\Quotation;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'CUR', 'name' => 'Sample Currency Co', 'default_currency' => 'ZWG']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    Currency::firstOrCreate(['code' => 'ZWG'], ['name' => 'Zimbabwe Gold', 'symbol' => 'ZiG']);
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
    app(CompanyContext::class)->setActiveCompany($this->company);
});

test('invoices, quotations and customers use the company currency whatever the form sends', function () {
    $this->post(route('erp.invoicing.store'), [
        'customer_name' => 'Kappa Stores',
        'type' => 'invoice',
        'invoice_date' => '2026-12-02',
        'currency_code' => 'USD',
        'lines' => [['name' => 'Cement', 'quantity' => '2', 'unit_price' => '10', 'sort_order' => 1]],
    ])->assertSessionHasNoErrors();

    $this->post(route('erp.sales.quotations.store'), [
        'customer_name' => 'Kappa Stores',
        'valid_until' => '2026-12-31',
        'lines' => [['description' => 'Cement', 'quantity' => '2', 'unit_price' => '10', 'discount' => '0', 'tax_rate' => '0', 'sort_order' => 1]],
    ])->assertSessionHasNoErrors();

    expect(Invoice::query()->sole()->currency_code)->toBe('ZWG')
        ->and(Quotation::query()->sole()->currency_code)->toBe('ZWG')
        ->and(Customer::query()->sole()->currency_code)->toBe('ZWG');
});

test('reading pages is not affected', function () {
    $this->get(route('erp.invoicing.create', ['currency_code' => 'USD']))->assertOk();
});
