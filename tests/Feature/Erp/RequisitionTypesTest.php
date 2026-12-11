<?php

use App\Models\User;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Requisitions\Models\RequisitionType;
use App\Modules\Requisitions\Services\RequisitionTypeService;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining']);
    $this->owner = User::factory()->create();
    $this->company->users()->attach($this->owner->id, ['role' => 'owner', 'is_active' => true]);
    $this->buyer = User::factory()->create();
    $this->company->users()->attach($this->buyer->id, ['role' => 'member', 'is_active' => true]);
    $this->traveller = User::factory()->create();
    $this->company->users()->attach($this->traveller->id, ['role' => 'member', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->as = fn () => $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id]);
});

function oneOfficeMap(string $name, ?string $type, int $approverId): array
{
    return [
        'name' => $name,
        'approvable_type' => Requisition::class,
        'applies_to' => $type,
        'currency_code' => null,
        'is_active' => true,
        'nodes' => [['key' => 'a', 'name' => 'Approver', 'approver_type' => 'users', 'approver_ids' => [$approverId], 'x' => 0, 'y' => 0]],
        'links' => [['from' => 'start', 'to' => 'a', 'kind' => 'approve'], ['from' => 'a', 'to' => 'done', 'kind' => 'approve']],
    ];
}

test('each company starts with the standard requisition types and can add, rename and hide them', function () {
    ($this->as)()->get(route('erp.settings.requisition-types.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Erp/Settings/RequisitionTypes')->has('types', count(Requisition::TYPES)));

    ($this->as)()->post(route('erp.settings.requisition-types.store'), ['name' => 'Fuel & Lubricants'])->assertSessionHasNoErrors();
    $fuel = RequisitionType::query()->where('name', 'Fuel & Lubricants')->firstOrFail();
    expect($fuel->key)->toBe('fuel_lubricants');
    ($this->as)()->post(route('erp.settings.requisition-types.store'), ['name' => 'fuel & lubricants'])->assertSessionHasErrors('name');

    $travel = RequisitionType::query()->where('key', 'travel')->firstOrFail();
    ($this->as)()->put(route('erp.settings.requisition-types.update', $travel), ['name' => 'Business travel', 'is_active' => false])
        ->assertSessionHasNoErrors();

    $service = new RequisitionTypeService;
    expect($service->options($this->company))->toHaveKey('fuel_lubricants')->not->toHaveKey('travel')
        ->and($service->options($this->company, 'travel'))->toHaveKey('travel')
        ->and($service->label($this->company, 'travel'))->toBe('Business travel');

    // A hidden type can no longer be chosen on a new requisition.
    ($this->as)()->post(route('erp.requisitions.store'), ['requisition_type' => 'travel'])->assertSessionHasErrors('requisition_type');
    ($this->as)()->post(route('erp.requisitions.store'), ['requisition_type' => 'fuel_lubricants'])->assertSessionDoesntHaveErrors('requisition_type');
});

test('a type in use cannot be removed, an unused one can, and another company never sees them', function () {
    $types = new RequisitionTypeService;
    $types->all($this->company);
    ($this->as)()->post(route('erp.approvals.maps.store'), oneOfficeMap('Petty cash approvals', 'petty_cash', $this->buyer->id))
        ->assertSessionHasNoErrors();

    $pettyCash = RequisitionType::query()->where('key', 'petty_cash')->firstOrFail();
    ($this->as)()->delete(route('erp.settings.requisition-types.destroy', $pettyCash))->assertSessionHasErrors('type');
    $leave = RequisitionType::query()->where('key', 'leave')->firstOrFail();
    ($this->as)()->delete(route('erp.settings.requisition-types.destroy', $leave))->assertSessionHasNoErrors();
    expect(RequisitionType::query()->where('key', 'leave')->exists())->toBeFalse();

    $other = Company::create(['code' => 'OTH', 'name' => 'Other Co']);
    app(CompanyContext::class)->setActiveCompany($other);
    $otherType = RequisitionType::query()->create(['key' => 'x', 'name' => 'X', 'is_active' => true, 'sort' => 0]);
    app(CompanyContext::class)->setActiveCompany($this->company);
    ($this->as)()->put(route('erp.settings.requisition-types.update', $otherType->id), ['name' => 'Y', 'is_active' => true])->assertNotFound();
});

test('a requisition uses the workflow made for its type, and every other type uses the all-types workflow', function () {
    ($this->as)()->post(route('erp.approvals.maps.store'), oneOfficeMap('All requisitions', null, $this->buyer->id))->assertSessionHasNoErrors();
    ($this->as)()->post(route('erp.approvals.maps.store'), oneOfficeMap('Travel', 'travel', $this->traveller->id))->assertSessionHasNoErrors();
    ($this->as)()->post(route('erp.approvals.maps.store'), oneOfficeMap('Bad', 'no_such_type', $this->buyer->id))->assertSessionHasErrors('applies_to');

    // Saving the travel workflow left the all-types one in use.
    expect(ApprovalWorkflow::query()->where('is_active', true)->pluck('name')->sort()->values()->all())->toBe(['All requisitions', 'Travel']);

    $service = app(ApprovalWorkflowService::class);
    $make = fn (string $type) => Requisition::query()->create([
        'document_number' => 'REQ-'.$type,
        'requisition_type' => $type,
        'status' => 'draft',
        'requested_by' => $this->owner->id,
        'priority' => 'normal',
        'justification' => 'Test',
        'currency_code' => 'USD',
        'estimated_total' => '10',
    ]);

    $travel = $service->submit($make('travel'), $this->owner, '10', 'USD', ['requisition_type' => 'travel']);
    $purchase = $service->submit($make('purchase'), $this->owner, '10', 'USD', ['requisition_type' => 'purchase']);
    expect($travel->workflow->name)->toBe('Travel')
        ->and($service->canAct($travel, $this->traveller))->toBeTrue()
        ->and($service->canAct($travel, $this->buyer))->toBeFalse()
        ->and($purchase->workflow->name)->toBe('All requisitions')
        ->and($service->canAct($purchase, $this->buyer))->toBeTrue();

    // A newer travel workflow replaces the old one, never the all-types one.
    ($this->as)()->post(route('erp.approvals.maps.store'), oneOfficeMap('Travel v2', 'travel', $this->buyer->id))->assertSessionHasNoErrors();
    expect(ApprovalWorkflow::query()->where('is_active', true)->pluck('name')->sort()->values()->all())->toBe(['All requisitions', 'Travel v2']);
});

test('a requisition whose type no workflow covers stays a draft and says why', function () {
    ($this->as)()->post(route('erp.approvals.maps.store'), oneOfficeMap('Petty cash approvals', 'petty_cash', $this->buyer->id))->assertSessionHasNoErrors();
    $requisition = Requisition::query()->create([
        'document_number' => 'REQ-NOFLOW',
        'requisition_type' => 'purchase',
        'status' => 'draft',
        'requested_by' => $this->owner->id,
        'priority' => 'normal',
        'justification' => 'Test',
        'currency_code' => 'USD',
        'estimated_total' => '10',
    ]);
    $requisition->lines()->create(['item' => 'Sample item', 'description' => 'Sample item', 'quantity' => 1, 'unit' => 'each', 'estimated_unit_price' => 10, 'estimated_total' => 10]);

    ($this->as)()->post(route('erp.requisitions.submit', $requisition))
        ->assertSessionHasErrors(['approval' => 'No approval workflow covers Purchase requisitions at Sample Mining yet, so it cannot be submitted. Ask an administrator to add one under Approval workflows (or set an existing one to all types), or change the requisition type.']);
    expect($requisition->refresh()->status->value)->toBe('draft');
});
