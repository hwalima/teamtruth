<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\InventoryUnit;
use App\Modules\Inventory\Models\InventoryWarehouse;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMove;
use App\Modules\Inventory\Services\InventoryStockService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Models\PurchaseOrderLine;
use App\Modules\Purchase\Models\PurchaseVendor;
use App\Modules\Purchase\Services\PurchaseService;
use Inertia\Testing\AssertableInertia as Assert;

function valuationFixture(string $code, bool $books = true): object
{
    $user = User::factory()->create();
    $company = Company::create(['code' => $code, 'name' => "{$code} Sample Mining", 'default_currency' => 'USD']);
    $company->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    app(CompanyContext::class)->setActiveCompany($company);

    $unit = InventoryUnit::create(['name' => 'Each', 'abbreviation' => 'ea', 'category' => 'quantity', 'factor_to_base' => '1', 'is_base' => true, 'is_active' => true]);
    $product = InventoryProduct::create([
        'unit_id' => $unit->id, 'sku' => "{$code}-BOLT", 'name' => 'Rock bolt', 'type' => 'storable',
        'costing_method' => 'average', 'tracking' => 'none', 'is_active' => true,
    ]);
    $warehouse = InventoryWarehouse::create(['code' => 'MAIN', 'name' => 'Main', 'is_active' => true]);
    $location = fn (string $code, string $usage) => StockLocation::create(['warehouse_id' => $warehouse->id, 'code' => $code, 'name' => $code, 'usage' => $usage, 'is_active' => true]);
    $vendor = PurchaseVendor::create(['code' => "{$code}-V", 'name' => 'Acme Supplies', 'payment_terms_days' => 30, 'currency_code' => 'USD', 'is_active' => true]);

    $fixture = (object) [
        'user' => $user, 'company' => $company, 'product' => $product, 'vendor' => $vendor,
        'supplier' => $location('SUP', 'supplier'), 'stock' => $location('STK', 'internal'),
        'customer' => $location('CUS', 'customer'), 'adjustment' => $location('ADJ', 'adjustment'),
    ];
    if ($books) {
        valuationBooks();
    }

    return $fixture;
}

function valuationBooks(): void
{
    foreach ([['1300', 'Inventory', 'asset'], ['2000', 'Accounts payable', 'liability'], ['2100', 'Goods received not invoiced', 'liability'], ['5000', 'Cost of goods sold', 'expense']] as [$code, $name, $type]) {
        AccountingAccount::create(['code' => $code, 'name' => $name, 'account_type' => $type]);
    }
    AccountingJournal::create(['code' => 'GEN', 'name' => 'General journal', 'journal_type' => 'general', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'All years', 'starts_on' => '2020-01-01', 'ends_on' => '2039-12-31', 'status' => 'open']);
    FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'All periods', 'starts_on' => '2020-01-01', 'ends_on' => '2039-12-31', 'status' => 'open']);
}

function accountBalance(string $code): string
{
    $id = AccountingAccount::query()->where('code', $code)->value('id');
    $debit = (string) JournalEntryLine::query()->where('account_id', $id)->sum('debit');
    $credit = (string) JournalEntryLine::query()->where('account_id', $id)->sum('credit');

    return bcsub($debit, $credit, 4);
}

function valuationOrder(object $f, string $price, string $quantity): array
{
    $order = PurchaseOrder::create([
        'document_number' => 'PO/'.uniqid(), 'vendor_id' => $f->vendor->id, 'status' => 'approved',
        'currency_code' => 'USD', 'total' => bcmul($price, $quantity, 4), 'created_by' => $f->user->id,
    ]);
    $line = PurchaseOrderLine::create([
        'purchase_order_id' => $order->id, 'product_id' => $f->product->id, 'quantity' => $quantity,
        'received_quantity' => '0', 'unit_price' => $price, 'line_total' => bcmul($price, $quantity, 4),
    ]);

    return [$order, $line];
}

test('receipts value stock at the order price and deliveries leave at the moving average', function () {
    $f = valuationFixture('SV1');
    [$order, $line] = valuationOrder($f, '10.0000', '2.0000');
    app(PurchaseService::class)->receiveOrderLine($order, $line, $f->user, '2.0000', $f->supplier->id, $f->stock->id);

    expect((string) $f->product->fresh()->cost_price)->toBe('10.0000')
        ->and(accountBalance('1300'))->toBe('20.0000')
        ->and(accountBalance('2100'))->toBe('-20.0000');

    // A second lot at 16 lifts the average to (2 x 10 + 1 x 16) / 3 = 12.
    $stock = app(InventoryStockService::class);
    $stock->postMovement($f->company, $f->user, [
        'operation' => 'receipt', 'product_id' => $f->product->id, 'from_location_id' => $f->supplier->id,
        'to_location_id' => $f->stock->id, 'quantity' => '1', 'unit_cost' => '16',
    ]);
    expect((string) $f->product->fresh()->cost_price)->toBe('12.0000');

    $delivery = $stock->postMovement($f->company, $f->user, [
        'operation' => 'issue', 'product_id' => $f->product->id, 'from_location_id' => $f->stock->id,
        'to_location_id' => $f->customer->id, 'quantity' => '1.5',
    ]);

    $line = $delivery->lines->first()->fresh();
    expect((string) $line->unit_cost)->toBe('12.0000')
        ->and((string) $line->value)->toBe('18.0000')
        ->and($delivery->fresh()->valuation_status)->toBe('posted')
        ->and(accountBalance('5000'))->toBe('18.0000')
        ->and(accountBalance('1300'))->toBe('18.0000')
        ->and((string) $f->product->fresh()->cost_price)->toBe('12.0000');

    // Transfers keep their value inside the company and post nothing.
    $other = StockLocation::create(['warehouse_id' => $f->stock->warehouse_id, 'code' => 'STK2', 'name' => 'Shelf 2', 'usage' => 'internal', 'is_active' => true]);
    $transfer = $stock->postMovement($f->company, $f->user, [
        'operation' => 'transfer', 'product_id' => $f->product->id, 'from_location_id' => $f->stock->id, 'to_location_id' => $other->id, 'quantity' => '1',
    ]);
    expect($transfer->fresh()->valuation_status)->toBe('none')->and(JournalEntry::query()->count())->toBe(3);
});

test('stock moves wait for the books and post later from the valuation page', function () {
    $f = valuationFixture('SV2', books: false);
    $stock = app(InventoryStockService::class);
    $stock->postMovement($f->company, $f->user, [
        'operation' => 'adjustment', 'product_id' => $f->product->id, 'from_location_id' => $f->adjustment->id,
        'to_location_id' => $f->stock->id, 'quantity' => '4', 'unit_cost' => '2.5',
    ]);
    $stock->postMovement($f->company, $f->user, [
        'operation' => 'scrap', 'product_id' => $f->product->id, 'from_location_id' => $f->stock->id,
        'to_location_id' => StockLocation::create(['warehouse_id' => $f->stock->warehouse_id, 'code' => 'SCR', 'name' => 'Scrap', 'usage' => 'scrap', 'is_active' => true])->id,
        'quantity' => '1',
    ]);

    expect(StockMove::query()->where('valuation_status', 'pending')->count())->toBe(2)
        ->and(JournalEntry::query()->count())->toBe(0)
        ->and((string) $f->product->fresh()->cost_price)->toBe('2.5000');

    $this->actingAs($f->user)->withSession(['active_erp_company_id' => $f->company->id])
        ->get(route('erp.inventory.valuation'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Inventory/Valuation')
            ->where('total', '7.5000')
            ->where('counts.pending', 2)
            ->where('ledger.balance', null));

    app(CompanyContext::class)->setActiveCompany($f->company);
    valuationBooks();
    $this->post(route('erp.inventory.valuation.post'))->assertSessionHas('success');

    expect(StockMove::query()->where('valuation_status', 'posted')->count())->toBe(2)
        ->and(accountBalance('1300'))->toBe('7.5000')
        // No stock adjustment account, so the count and the scrap fall back to cost of goods sold.
        ->and(accountBalance('5000'))->toBe('-7.5000');

    $this->get(route('erp.inventory.valuation'))
        ->assertInertia(fn (Assert $page) => $page->where('ledger.balance', '7.5000')->where('ledger.difference', '0.0000')->where('counts.pending', 0));
});

test('the cost of a product cannot be typed over while stock is on hand', function () {
    $f = valuationFixture('SV3');
    app(InventoryStockService::class)->postMovement($f->company, $f->user, [
        'operation' => 'adjustment', 'product_id' => $f->product->id, 'from_location_id' => $f->adjustment->id,
        'to_location_id' => $f->stock->id, 'quantity' => '2', 'unit_cost' => '5',
    ]);
    $payload = [
        'sku' => $f->product->sku, 'name' => 'Rock bolt', 'unit_id' => $f->product->unit_id, 'type' => 'storable',
        'costing_method' => 'average', 'tracking' => 'none', 'cost_price' => '9', 'is_active' => true,
    ];

    $this->actingAs($f->user)->withSession(['active_erp_company_id' => $f->company->id])
        ->put(route('erp.inventory.products.update', $f->product), $payload)
        ->assertSessionHasErrors('cost_price');
    expect((string) $f->product->fresh()->cost_price)->toBe('5.0000');

    $this->put(route('erp.inventory.products.update', $f->product), [...$payload, 'cost_price' => '5', 'name' => 'Rock bolt 2.4m'])
        ->assertSessionHasNoErrors();
    expect($f->product->fresh()->name)->toBe('Rock bolt 2.4m');
});

test('a supplier bill clears goods received and sends the price difference to cost of sales', function () {
    $f = valuationFixture('SV4');
    [$order, $line] = valuationOrder($f, '10.0000', '2.0000');
    app(PurchaseService::class)->receiveOrderLine($order, $line, $f->user, '2.0000', $f->supplier->id, $f->stock->id);

    $bill = PurchaseBill::create([
        'document_number' => 'SV4/BILL/1', 'vendor_id' => $f->vendor->id, 'purchase_order_id' => $order->id, 'status' => 'approved',
        'currency_code' => 'USD', 'untaxed_amount' => '22.0000', 'total_amount' => '22.0000', 'amount_residual' => '22.0000',
        'bill_date' => now()->toDateString(), 'created_by' => $f->user->id,
    ]);
    $bill->lines()->create([
        'purchase_order_line_id' => $line->id, 'product_id' => $f->product->id, 'name' => 'Rock bolt',
        'quantity' => '2.0000', 'unit_price' => '11.0000', 'line_total' => '22.0000',
    ]);

    app(PurchaseService::class)->postBill($bill, $f->user);

    expect($bill->fresh()->posted_at)->not->toBeNull()
        ->and(accountBalance('2100'))->toBe('0.0000')
        ->and(accountBalance('5000'))->toBe('2.0000')
        ->and(accountBalance('2000'))->toBe('-22.0000')
        ->and(accountBalance('1300'))->toBe('20.0000');
});
