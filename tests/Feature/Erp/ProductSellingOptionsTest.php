<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Inventory\Models\InventoryCategory;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\InventoryUnit;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'SRF', 'name' => 'Sample Roofing', 'email' => 'info@roofing.test']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
    app(CompanyContext::class)->setActiveCompany($this->company);
});

function roofingSpec(array $overrides = []): string
{
    return json_encode([
        'company' => 'Sample Roofing',
        'colours' => ['Slate', 'Sky Blue'],
        'products' => [
            ['sku' => 'SHEET-04', 'name' => 'Sample sheet 0.4mm', 'unit' => 'm', 'category' => 'Roofing', 'price' => 5.8, 'by_length' => true, 'colours' => true],
            ['sku' => 'RIDGE-24', 'name' => 'Sample ridge', 'unit' => 'each', 'category' => 'Roofing', 'price' => 9, 'colours' => true, 'description' => '2.4 m length'],
            ['sku' => 'NAILS', 'name' => 'Sample nails', 'unit' => 'pkt', 'category' => 'Fasteners', 'price' => 5],
        ],
        ...$overrides,
    ]);
}

test('the import command creates units, categories and products with selling options', function () {
    $this->artisan('erp:products-import', ['--spec' => roofingSpec()])->assertSuccessful();

    $sheet = InventoryProduct::query()->where('sku', 'SHEET-04')->firstOrFail();
    expect((float) $sheet->sale_price)->toBe(5.8)
        ->and($sheet->metadata['sold_by_length'])->toBeTrue()
        ->and($sheet->metadata['colours'])->toBe(['Slate', 'Sky Blue'])
        ->and($sheet->unit->abbreviation)->toBe('m')
        ->and($sheet->unit->category)->toBe('length')
        ->and($sheet->category->name)->toBe('Roofing');

    $nails = InventoryProduct::query()->where('sku', 'NAILS')->firstOrFail();
    expect($nails->metadata['sold_by_length'])->toBeFalse()
        ->and($nails->metadata['colours'])->toBe([])
        ->and($nails->unit->category)->toBe('quantity');

    expect(InventoryProduct::query()->count())->toBe(3)
        ->and(InventoryCategory::query()->count())->toBe(2)
        ->and(InventoryUnit::query()->whereIn('abbreviation', ['m', 'each', 'pkt'])->count())->toBe(3);
});

test('running the import again updates products instead of adding them', function () {
    $this->artisan('erp:products-import', ['--spec' => roofingSpec()])->assertSuccessful();
    $this->artisan('erp:products-import', ['--spec' => roofingSpec(['products' => [
        ['sku' => 'SHEET-04', 'name' => 'Sample sheet 0.4mm', 'unit' => 'm', 'category' => 'Roofing', 'price' => 6.1, 'by_length' => true, 'colours' => ['Slate']],
    ]])])->assertSuccessful();

    $sheet = InventoryProduct::query()->where('sku', 'SHEET-04')->firstOrFail();
    expect(InventoryProduct::query()->count())->toBe(3)
        ->and((float) $sheet->sale_price)->toBe(6.1)
        ->and($sheet->metadata['colours'])->toBe(['Slate']);
});

test('a dry run saves nothing and bad input is refused', function () {
    $this->artisan('erp:products-import', ['--spec' => roofingSpec(), '--dry-run' => true])->assertSuccessful();
    expect(InventoryProduct::query()->count())->toBe(0);

    $this->artisan('erp:products-import', ['--spec' => roofingSpec(['company' => 'No Such Company'])])->assertFailed();
    $this->artisan('erp:products-import', ['--spec' => roofingSpec(['colours' => []])])->assertFailed();
    $this->artisan('erp:products-import', ['--spec' => roofingSpec(['products' => [['sku' => 'BAD SKU', 'name' => 'x', 'unit' => 'm']]])])->assertFailed();
    expect(InventoryProduct::query()->count())->toBe(0);
});

test('the product form saves the selling options', function () {
    $unit = InventoryUnit::query()->create(['name' => 'Metre', 'abbreviation' => 'm', 'category' => 'length', 'factor_to_base' => 1, 'is_base' => true]);
    $data = [
        'sku' => 'SHEET-03', 'name' => 'Sample sheet 0.3mm', 'unit_id' => $unit->id, 'type' => 'storable',
        'costing_method' => 'average', 'tracking' => 'none', 'sale_price' => '4.20',
        'sold_by_length' => '1', 'colours' => 'Slate, Sky Blue,  ,Slate',
    ];

    $this->post(route('erp.inventory.products.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    $product = InventoryProduct::query()->where('sku', 'SHEET-03')->firstOrFail();
    expect($product->metadata['sold_by_length'])->toBeTrue()->and($product->metadata['colours'])->toBe(['Slate', 'Sky Blue']);

    $this->get(route('erp.inventory.products.edit', $product))->assertOk()
        ->assertInertia(fn ($page) => $page->where('product.sold_by_length', true)->where('product.colours', 'Slate, Sky Blue'));

    $this->put(route('erp.inventory.products.update', $product), [...$data, 'sold_by_length' => '0', 'colours' => ''])->assertSessionHasNoErrors();
    expect($product->refresh()->metadata['sold_by_length'])->toBeFalse()->and($product->metadata['colours'])->toBe([]);
});

test('the invoice and quotation forms get the selling options with each product', function () {
    $this->artisan('erp:products-import', ['--spec' => roofingSpec()])->assertSuccessful();

    $this->get(route('erp.invoicing.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('products', fn ($products) => collect($products)->firstWhere('sku', 'SHEET-04')['metadata']['sold_by_length'] === true));
    $this->get(route('erp.sales.quotations.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('products', fn ($products) => collect($products)->firstWhere('sku', 'SHEET-04')['metadata']['colours'] === ['Slate', 'Sky Blue']));
});

test('the sales line helper is in place', function () {
    $helper = file_get_contents(resource_path('js/components/erp/line-options.tsx'));
    expect($helper)->toContain('export function LineOptions')->toContain('lengthQuantity');

    foreach (['Erp/Invoicing/Create.tsx', 'Erp/Invoicing/Edit.tsx', 'Erp/Sales/Quotations/Create.tsx'] as $page) {
        expect(file_get_contents(resource_path("js/pages/{$page}")))->toContain('<LineOptions');
    }
});
