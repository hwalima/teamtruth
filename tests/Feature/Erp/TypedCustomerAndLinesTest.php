<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Sales\Models\Quotation;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'TCL', 'name' => 'Sample Trading', 'default_currency' => 'USD']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
    app(CompanyContext::class)->setActiveCompany($this->company);

    $unit = InventoryUnit::create(['name' => 'Each', 'abbreviation' => 'ea', 'category' => 'quantity', 'factor_to_base' => '1', 'is_base' => true, 'is_active' => true]);
    $this->product = InventoryProduct::create(['unit_id' => $unit->id, 'sku' => 'BLT-1', 'name' => 'Steel bolt', 'type' => 'storable', 'costing_method' => 'average', 'tracking' => 'none', 'sale_price' => '2.5000', 'is_active' => true]);
});

function typedInvoice(array $overrides = []): array
{
    return array_merge([
        'customer_name' => 'Acme Hardware',
        'customer_email' => 'orders@acme.example.test',
        'customer_phone' => '+000 0000 0000',
        'type' => 'invoice',
        'invoice_date' => '2026-12-02',
        'due_date' => '2026-12-31',
        'currency_code' => 'USD',
        'lines' => [
            ['product_id' => null, 'name' => 'Delivery to site', 'quantity' => '1', 'unit_price' => '40', 'discount_percent' => '0', 'tax_rate' => '0', 'sort_order' => 1],
        ],
    ], $overrides);
}

test('a customer typed on an invoice is saved with it and found next time', function () {
    $this->post(route('erp.invoicing.store'), typedInvoice())->assertSessionHasNoErrors();

    $customer = Customer::query()->sole();
    expect($customer->name)->toBe('Acme Hardware')
        ->and($customer->code)->toBe('CUS-0001')
        ->and($customer->email)->toBe('orders@acme.example.test')
        ->and($customer->currency_code)->toBe('USD')
        ->and(Invoice::query()->sole()->customer_id)->toBe($customer->id);

    // Typed again with different spacing and case: the same customer, no duplicate.
    $this->post(route('erp.invoicing.store'), typedInvoice(['customer_name' => '  acme   HARDWARE ', 'customer_email' => null]))
        ->assertSessionHasNoErrors();

    expect(Customer::query()->count())->toBe(1)
        ->and(Invoice::query()->pluck('customer_id')->unique()->all())->toBe([$customer->id]);

    // The new customer is offered on the next invoice.
    $this->get(route('erp.invoicing.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('customers.0.name', 'Acme Hardware'));
});

test('an invoice needs a customer, picked or typed', function () {
    $this->post(route('erp.invoicing.store'), typedInvoice(['customer_name' => '']))
        ->assertSessionHasErrors('customer_name');
    expect(Customer::query()->count())->toBe(0)->and(Invoice::query()->count())->toBe(0);
});

test('an invoice can mix product lines and lines typed by hand', function () {
    $existing = Customer::create(['code' => 'C-9', 'name' => 'Delta Builders', 'currency_code' => 'USD', 'is_active' => true]);

    $this->post(route('erp.invoicing.store'), typedInvoice([
        'customer_id' => $existing->id,
        'customer_name' => null,
        'lines' => [
            ['product_id' => $this->product->id, 'name' => 'Steel bolt', 'quantity' => '100', 'unit' => 'ea', 'unit_price' => '2.5', 'discount_percent' => '0', 'tax_rate' => '0', 'sort_order' => 1],
            ['product_id' => null, 'name' => 'Welding labour', 'quantity' => '3', 'unit' => 'hr', 'unit_price' => '20', 'discount_percent' => '0', 'tax_rate' => '0', 'sort_order' => 2],
        ],
    ]))->assertSessionHasNoErrors();

    $invoice = Invoice::query()->with('lines')->sole();
    expect($invoice->customer_id)->toBe($existing->id)
        ->and(Customer::query()->count())->toBe(1)
        ->and($invoice->lines->pluck('name')->all())->toBe(['Steel bolt', 'Welding labour'])
        ->and($invoice->lines->pluck('product_id')->all())->toBe([$this->product->id, null])
        ->and((float) $invoice->total_amount)->toBe(310.0);
});

test('a customer typed on a quotation is saved and reused', function () {
    $payload = [
        'customer_name' => 'Omega Farms',
        'currency_code' => 'USD',
        'valid_until' => '2026-12-31',
        'lines' => [
            ['product_id' => $this->product->id, 'description' => 'Steel bolt', 'quantity' => '10', 'unit_price' => '2.5', 'discount' => '0', 'tax_rate' => '0', 'sort_order' => 1],
            ['product_id' => null, 'description' => 'Fencing design', 'quantity' => '1', 'unit_price' => '75', 'discount' => '0', 'tax_rate' => '0', 'sort_order' => 2],
        ],
    ];

    $this->post(route('erp.sales.quotations.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('erp.sales.quotations.store'), [...$payload, 'customer_name' => 'omega farms'])->assertSessionHasNoErrors();

    $customer = Customer::query()->sole();
    expect($customer->name)->toBe('Omega Farms')
        ->and(Quotation::query()->pluck('customer_id')->unique()->all())->toBe([$customer->id]);
});
