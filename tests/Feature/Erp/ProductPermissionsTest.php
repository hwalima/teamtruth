<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Inventory\Models\InventoryProduct;
use App\Modules\Inventory\Models\InventoryUnit;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining', 'default_currency' => 'USD']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->unit = InventoryUnit::query()->create(['name' => 'Each', 'abbreviation' => 'ea', 'category' => 'quantity', 'factor_to_base' => 1, 'is_base' => true]);
});

function productMember(Company $company, CompanyErpRole $role): User
{
    $user = User::factory()->create();
    $company->users()->attach($user->id, ['role' => $role->slug, 'erp_role_id' => $role->id, 'is_active' => true]);
    test()->actingAs($user)->withSession(['active_erp_company_id' => $company->id]);

    return $user;
}

function productPayload(array $overrides = []): array
{
    return [
        'sku' => 'HEL-01', 'name' => 'Safety helmet', 'unit_id' => test()->unit->id, 'type' => 'storable',
        'costing_method' => 'average', 'tracking' => 'none', 'sale_price' => '25', 'cost_price' => '12', ...$overrides,
    ];
}

function assertFullProductCrud(): void
{
    test()->get(route('erp.inventory.products.index'))->assertOk()->assertInertia(fn ($page) => $page->where('canManage', true));
    test()->get(route('erp.inventory.products.create'))->assertOk();
    test()->post(route('erp.inventory.products.store'), productPayload())->assertSessionHasNoErrors()->assertRedirect();

    $product = InventoryProduct::query()->where('sku', 'HEL-01')->firstOrFail();
    test()->get(route('erp.inventory.products.show', $product))->assertOk()->assertInertia(fn ($page) => $page->where('canManage', true));
    test()->get(route('erp.inventory.products.edit', $product))->assertOk();
    test()->put(route('erp.inventory.products.update', $product), productPayload(['name' => 'Safety helmet (white)']))->assertSessionHasNoErrors();
    expect($product->refresh()->name)->toBe('Safety helmet (white)');

    test()->delete(route('erp.inventory.products.destroy', $product))->assertRedirect(route('erp.inventory.products.index'));
    expect(InventoryProduct::query()->count())->toBe(0);
}

test('the procurement officer role can create, edit and delete products', function () {
    productMember($this->company, $this->company->erpRoles()->where('slug', 'procurement-officer')->firstOrFail());

    assertFullProductCrud();
});

test('an existing custom role with purchase rights can manage products', function () {
    // Roles saved before the products permission existed only list purchase rights.
    $role = CompanyErpRole::create(['company_id' => $this->company->id, 'name' => 'Procurement Manager', 'slug' => 'procurement-manager', 'permissions' => ['erp.purchase.view', 'erp.purchase.manage']]);
    productMember($this->company, $role);

    assertFullProductCrud();
});

test('a view-only inventory role cannot change products', function () {
    $role = CompanyErpRole::create(['company_id' => $this->company->id, 'name' => 'Viewer', 'slug' => 'viewer', 'permissions' => ['erp.inventory.view']]);
    productMember($this->company, $role);
    $product = InventoryProduct::query()->create(productPayload());

    $this->get(route('erp.inventory.products.index'))->assertOk()->assertInertia(fn ($page) => $page->where('canManage', false));
    $this->get(route('erp.inventory.products.create'))->assertForbidden();
    $this->post(route('erp.inventory.products.store'), productPayload(['sku' => 'HEL-02']))->assertForbidden();
    $this->put(route('erp.inventory.products.update', $product), productPayload(['name' => 'Changed']))->assertForbidden();
    $this->delete(route('erp.inventory.products.destroy', $product))->assertForbidden();
    expect($product->refresh()->name)->toBe('Safety helmet');
});
