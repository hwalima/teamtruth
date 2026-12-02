<?php

use App\Models\User;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Models\Requisition;
use Illuminate\Support\Collection;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->companies = collect(['North Works', 'South Works', 'East Works'])->map(function (string $name, int $i): Company {
        $company = Company::create(['code' => 'GM'.$i, 'name' => $name]);
        app(ErpRoleService::class)->createDefaultRoles($company);
        $company->users()->attach($this->owner->id, ['role' => 'owner', 'is_active' => true]);

        return $company;
    });
    [$this->north, $this->south, $this->east] = $this->companies->all();
    app(CompanyContext::class)->setActiveCompany($this->north);

    $this->as = fn (Company $company) => $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $company->id]);
    $this->groupPayload = fn (array $extra = []): array => [
        'name' => 'Group requisitions',
        'approvable_type' => Requisition::class,
        'currency_code' => null,
        'is_active' => true,
        'nodes' => [
            ['key' => 'buy', 'name' => 'Procurement', 'approver_type' => 'role', 'role' => 'procurement-officer', 'x' => 0, 'y' => 0],
            ['key' => 'fin', 'name' => 'Finance', 'approver_type' => 'role', 'role' => 'finance', 'x' => 200, 'y' => 0],
            ['key' => 'dir', 'name' => 'Director', 'approver_type' => 'role', 'role' => 'director', 'x' => 400, 'y' => 0],
            ...$extra,
        ],
        'links' => [
            ['from' => 'start', 'to' => 'buy', 'kind' => 'approve'],
            ['from' => 'buy', 'to' => 'fin', 'kind' => 'approve'],
            ['from' => 'fin', 'to' => 'dir', 'kind' => 'approve'],
            ['from' => 'dir', 'to' => 'done', 'kind' => 'approve'],
            ['from' => 'fin', 'to' => 'buy', 'kind' => 'send_back'],
        ],
    ];
});

function northMap(object $t): ApprovalWorkflow
{
    app(CompanyContext::class)->setActiveCompany($t->north);

    return ApprovalWorkflow::query()->where('company_id', $t->north->id)->where('is_active', true)->latest('id')->firstOrFail();
}

function copiesOf(ApprovalWorkflow $map): Collection
{
    return ApprovalWorkflow::query()->withoutGlobalScopes()->where('group_key', $map->group_key)->with(['steps' => fn ($q) => $q->withoutGlobalScopes()])->get();
}

test('a map drawn once is used in other companies as linked copies that replace their old map', function () {
    // South already has its own requisition map; it is switched off by the group map.
    app(CompanyContext::class)->setActiveCompany($this->south);
    ($this->as)($this->south)->post(route('erp.approvals.maps.store'), [...($this->groupPayload)(), 'name' => 'Old south map'])->assertSessionHasNoErrors();

    ($this->as)($this->north)->post(route('erp.approvals.maps.store'), ($this->groupPayload)())->assertSessionHasNoErrors();
    $map = northMap($this);

    ($this->as)($this->north)
        ->post(route('erp.approvals.maps.share', $map->id), ['company_ids' => [$this->south->id, $this->east->id]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'South Works (Switched off: Old south map)') && str_contains($m, 'East Works'));

    $map->refresh();
    expect($map->group_key)->not->toBeNull();
    $copies = copiesOf($map);
    expect($copies)->toHaveCount(3)
        ->and($copies->pluck('company_id')->sort()->values()->all())->toBe($this->companies->pluck('id')->sort()->values()->all())
        ->and($copies->every(fn ($w) => $w->is_active && $w->is_map && $w->steps->pluck('name')->all() === ['Procurement', 'Finance', 'Director']))->toBeTrue();
    expect(ApprovalWorkflow::query()->withoutGlobalScopes()->where('company_id', $this->south->id)->where('name', 'Old south map')->value('is_active'))->toBeFalse();

    // The screen shows the map as a group map and lists the other companies to copy to.
    ($this->as)($this->north)->get(route('erp.approvals.workflows.index'))
        ->assertInertia(fn ($page) => $page
            ->where('workflows.0.linked_company_ids', fn ($ids) => collect($ids)->sort()->values()->all() === [$this->south->id, $this->east->id])
            ->where('shareTargets', fn ($targets) => collect($targets)->pluck('name')->sort()->values()->all() === ['East Works', 'South Works']));
});

test('a change saved in one company is sent to the linked copies without making duplicates', function () {
    ($this->as)($this->north)->post(route('erp.approvals.maps.store'), ($this->groupPayload)())->assertSessionHasNoErrors();
    $map = northMap($this);
    ($this->as)($this->north)->post(route('erp.approvals.maps.share', $map->id), ['company_ids' => [$this->south->id]])->assertSessionHasNoErrors();

    $changed = ($this->groupPayload)();
    $changed['nodes'][2]['name'] = 'Group director';
    ($this->as)($this->north)->put(route('erp.approvals.maps.update', $map->id), $changed)->assertSessionHasNoErrors();
    ($this->as)($this->north)->post(route('erp.approvals.maps.share', $map->id), ['company_ids' => [$this->south->id]])
        ->assertSessionHas('success', fn (string $m) => str_contains($m, 'South Works'));

    $south = ApprovalWorkflow::query()->withoutGlobalScopes()->where('company_id', $this->south->id)->with(['steps' => fn ($q) => $q->withoutGlobalScopes()])->get();
    expect($south)->toHaveCount(1)
        ->and($south->first()->group_key)->toBe($map->fresh()->group_key)
        ->and($south->first()->steps->pluck('name')->all())->toContain('Group director');
});

test('a company that cannot take the map is skipped with the reason', function () {
    // An office naming a North-only person cannot work in South.
    $buyer = User::factory()->create();
    $this->north->users()->attach($buyer->id, ['role' => 'procurement-officer', 'is_active' => true]);
    $payload = ($this->groupPayload)();
    $payload['nodes'][0] = ['key' => 'buy', 'name' => 'Procurement', 'approver_type' => 'users', 'approver_ids' => [$buyer->id], 'x' => 0, 'y' => 0];
    ($this->as)($this->north)->post(route('erp.approvals.maps.store'), $payload)->assertSessionHasNoErrors();
    $map = northMap($this);

    // East exists, but the owner does not manage approvals there.
    $east = $this->east;
    $east->users()->updateExistingPivot($this->owner->id, ['role' => 'member']);

    ($this->as)($this->north)
        ->post(route('erp.approvals.maps.share', $map->id), ['company_ids' => [$this->south->id, $east->id]])
        ->assertSessionHas('error', fn (string $m) => str_contains($m, 'South Works – Choose people from this company for "Procurement"')
            && str_contains($m, 'East Works – You do not manage approvals there.'));

    expect(ApprovalWorkflow::query()->withoutGlobalScopes()->whereIn('company_id', [$this->south->id, $east->id])->count())->toBe(0);
    ($this->as)($this->north)->get(route('erp.approvals.workflows.index'))
        ->assertInertia(fn ($page) => $page->where('shareTargets', fn ($targets) => collect($targets)->pluck('name')->all() === ['South Works']));
});

test('only people who manage approvals can copy a map', function () {
    ($this->as)($this->north)->post(route('erp.approvals.maps.store'), ($this->groupPayload)())->assertSessionHasNoErrors();
    $map = northMap($this);
    $clerk = User::factory()->create();
    $this->north->users()->attach($clerk->id, ['role' => 'finance-clerk', 'is_active' => true]);
    $this->south->users()->attach($clerk->id, ['role' => 'finance-clerk', 'is_active' => true]);

    $this->actingAs($clerk)->withSession(['active_erp_company_id' => $this->north->id])
        ->post(route('erp.approvals.maps.share', $map->id), ['company_ids' => [$this->south->id]])
        ->assertForbidden();
    expect(ApprovalWorkflow::query()->withoutGlobalScopes()->where('company_id', $this->south->id)->count())->toBe(0);
});
