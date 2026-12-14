<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpHomeService;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Services\LowStockService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'LOW', 'name' => 'Sample Stores', 'default_currency' => 'USD']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($this->company);

    $c = $this->company->id;
    $at = ['created_at' => now(), 'updated_at' => now()];
    $unit = DB::table('inventory_units')->insertGetId(['company_id' => $c, 'name' => 'Each', 'abbreviation' => 'ea', 'category' => 'quantity', 'factor_to_base' => 1, 'is_base' => true, 'is_active' => true, ...$at]);
    $warehouse = DB::table('inventory_warehouses')->insertGetId(['company_id' => $c, 'code' => 'MAIN', 'name' => 'Main store', 'is_active' => true, ...$at]);
    $location = fn (string $code, string $usage) => DB::table('stock_locations')->insertGetId(['company_id' => $c, 'warehouse_id' => $warehouse, 'code' => $code, 'name' => $code, 'usage' => $usage, 'is_active' => true, ...$at]);
    $supplier = $location('SUP', 'supplier');
    $store = $location('STORE', 'internal');
    $site = $location('SITE', 'department');
    $move = DB::table('stock_moves')->insertGetId(['company_id' => $c, 'document_number' => 'MV-1', 'operation' => 'receipt', 'status' => 'posted', 'moved_at' => now(), 'created_by' => $this->user->id, ...$at]);

    $this->product = function (string $sku, ?string $reorder, float $in, float $out = 0, string $type = 'storable', bool $active = true) use ($c, $unit, $at, $move, $supplier, $store, $site): int {
        $id = DB::table('inventory_products')->insertGetId(['company_id' => $c, 'unit_id' => $unit, 'sku' => $sku, 'name' => "Sample {$sku}", 'type' => $type,
            'costing_method' => 'average', 'tracking' => 'none', 'is_active' => $active, 'reorder_level' => $reorder, ...$at]);
        if ($in > 0) {
            DB::table('stock_move_lines')->insert(['company_id' => $c, 'stock_move_id' => $move, 'product_id' => $id, 'from_location_id' => $supplier, 'to_location_id' => $store, 'quantity' => $in, ...$at]);
        }
        if ($out > 0) {
            DB::table('stock_move_lines')->insert(['company_id' => $c, 'stock_move_id' => $move, 'product_id' => $id, 'from_location_id' => $store, 'to_location_id' => $site, 'quantity' => $out, ...$at]);
        }

        return $id;
    };
});

test('a product at or below its reorder level is low stock; others are not', function () {
    ($this->product)('LOW-1', '10', 20, 12);   // 8 left, reorder at 10: low
    ($this->product)('LOW-2', '5', 5);          // exactly at the level: low
    ($this->product)('LOW-3', '2', 0);          // none at all: low
    ($this->product)('OK-1', '10', 50, 5);      // 45 left: fine
    ($this->product)('OK-2', null, 0);          // no reorder level: not watched
    ($this->product)('OK-3', '10', 0, 0, 'service');
    ($this->product)('OK-4', '10', 0, 0, 'storable', false);

    expect(app(LowStockService::class)->query($this->company)->orderBy('sku')->pluck('sku')->all())->toBe(['LOW-1', 'LOW-2', 'LOW-3']);

    $tile = collect(app(ErpHomeService::class)->tiles($this->company, fn () => true, $this->user))->firstWhere('key', 'low-stock');
    expect($tile['value'])->toBe('3')
        ->and($tile['attention'])->toBeTrue()
        ->and($tile['hint'])->toContain('Out of 4 products')
        ->and($tile['href'])->toContain('stock=low');

    $this->actingAs($this->user)->get(route('erp.inventory.products.index', ['stock' => 'low']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('counts.low', 3)->has('products.data', 3)->where('filters.stock', 'low')
            ->where('products.data.0.reorder_level', fn ($level) => (float) $level === 10.0));
});

test('the reorder level is saved from the product form', function () {
    $id = ($this->product)('SET-1', null, 0);
    $product = InventoryProduct::find($id);

    $this->actingAs($this->user)->put(route('erp.inventory.products.update', $id), [
        ...$product->only(['sku', 'name', 'unit_id', 'type', 'costing_method', 'tracking']),
        'reorder_level' => '15',
    ])->assertSessionHasNoErrors();
    expect((float) $product->fresh()->reorder_level)->toBe(15.0);

    $this->actingAs($this->user)->put(route('erp.inventory.products.update', $id), [
        ...$product->only(['sku', 'name', 'unit_id', 'type', 'costing_method', 'tracking']),
        'reorder_level' => '-1',
    ])->assertSessionHasErrors('reorder_level');
});
