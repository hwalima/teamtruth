<?php

use App\Models\User;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowLink;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use App\Modules\Core\Models\Concerns\HasApprovals;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('erp_map_test_documents', function (Blueprint $table) {
        $table->id();
        $table->foreignId('company_id')->constrained();
        $table->string('title');
        $table->timestamps();
    });
    $this->documentClass = get_class(new class extends Model
    {
        use BelongsToCompany;
        use HasApprovals;

        protected $table = 'erp_map_test_documents';

        protected $fillable = ['company_id', 'title'];
    });

    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining']);
    $this->member = function (string $role): User {
        $user = User::factory()->create();
        $this->company->users()->attach($user->id, ['role' => $role, 'is_active' => true]);

        return $user;
    };
    $this->owner = ($this->member)('owner');
    $this->requester = ($this->member)('member');
    $this->buyer = ($this->member)('procurement-officer');
    $this->finance = ($this->member)('finance');
    $this->ceo = ($this->member)('director');
    $this->director = ($this->member)('director');
    app(CompanyContext::class)->setActiveCompany($this->company);
});

/** Give every member the ERP role matching their membership role, as the members page does. */
function linkErpRoles(Company $company): void
{
    app(ErpRoleService::class)->createDefaultRoles($company);
    foreach ($company->users as $user) {
        $roleId = $company->erpRoles()->where('slug', $user->pivot->role)->value('id');
        $company->users()->updateExistingPivot($user->id, ['erp_role_id' => $roleId]);
    }
}

function mapPayload(object $t): array
{
    return [
        'name' => 'Requisition approvals',
        'approvable_type' => $t->documentClass,
        'currency_code' => null,
        'is_active' => true,
        'nodes' => [
            ['key' => 'hod', 'name' => 'Head of department', 'approver_type' => 'department_head', 'condition' => ['requisition_type' => 'store_issue'], 'x' => 0, 'y' => 0],
            ['key' => 'buy', 'name' => 'Procurement', 'approver_type' => 'users', 'approver_ids' => [$t->buyer->id], 'x' => 200, 'y' => 0],
            ['key' => 'fin', 'name' => 'Finance', 'approver_type' => 'role', 'role' => 'finance', 'x' => 400, 'y' => 0],
            ['key' => 'ceo', 'name' => 'CEO or Director', 'approver_type' => 'users', 'approver_ids' => [$t->ceo->id, $t->director->id], 'x' => 600, 'y' => 0],
        ],
        'links' => [
            ['from' => 'start', 'to' => 'hod', 'kind' => 'approve', 'condition' => ['requisition_type' => 'store_issue']],
            ['from' => 'start', 'to' => 'buy', 'kind' => 'approve'],
            ['from' => 'hod', 'to' => 'done', 'kind' => 'approve'],
            ['from' => 'buy', 'to' => 'fin', 'kind' => 'approve'],
            ['from' => 'fin', 'to' => 'ceo', 'kind' => 'approve'],
            ['from' => 'ceo', 'to' => 'done', 'kind' => 'approve'],
            ['from' => 'fin', 'to' => 'buy', 'kind' => 'send_back'],
            ['from' => 'fin', 'to' => 'requester', 'kind' => 'send_back'],
            ['from' => 'ceo', 'to' => 'fin', 'kind' => 'send_back'],
        ],
    ];
}

test('a map drawn on the builder routes a document office to office, with send back and either director', function () {
    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.approvals.maps.store'), mapPayload($this))
        ->assertSessionHasNoErrors()->assertRedirect();

    $workflow = ApprovalWorkflow::query()->firstOrFail();
    expect($workflow->is_map)->toBeTrue()->and($workflow->steps)->toHaveCount(4)->and($workflow->links)->toHaveCount(9);
    expect($workflow->steps->firstWhere('name', 'CEO or Director')->approver_id)->toBe(",{$this->ceo->id},{$this->director->id},");

    $service = app(ApprovalWorkflowService::class);
    $document = $this->documentClass::create(['title' => 'Drill bits']);
    $approval = $service->submit($document, $this->requester, '500', null, ['requisition_type' => 'purchase']);

    // Purchase requisitions skip the head of department and start at procurement.
    expect($service->canAct($approval, $this->buyer))->toBeTrue()
        ->and($service->canAct($approval, $this->finance))->toBeFalse()
        ->and($service->pendingFor($this->company, $this->buyer)->pluck('id')->all())->toBe([$approval->id]);

    $approval = $service->act($approval, $this->buyer, ApprovalActionType::Approve);
    expect($service->canAct($approval, $this->finance))->toBeTrue();

    // Finance sends it back to procurement, which approves it again in a new round.
    $routes = $service->routesFor($approval, $this->finance);
    expect($routes)->toHaveCount(2);
    $back = $routes->firstWhere('target', 'step');
    $approval = $service->route($approval, $this->finance, $back, 'Get a second quote');
    expect($service->canAct($approval, $this->buyer))->toBeTrue();
    $approval = $service->act($approval, $this->buyer, ApprovalActionType::Approve, 'Second quote attached');
    $approval = $service->act($approval, $this->finance, ApprovalActionType::Approve);

    // Either director can give the final approval.
    expect($service->canAct($approval, $this->ceo))->toBeTrue()
        ->and($service->canAct($approval, $this->director))->toBeTrue()
        ->and($service->pendingFor($this->company, $this->director)->pluck('id')->all())->toBe([$approval->id]);
    $approval = $service->act($approval, $this->director, ApprovalActionType::Approve);

    expect($approval->status)->toBe(ApprovalStatus::Approved)
        ->and($approval->actions()->where('action', ApprovalActionType::Return->value)->first()->comment)->toBe('Get a second quote');
});

test('store requisitions go to the head of the requester department and a send back can return it to the requester', function () {
    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.approvals.maps.store'), mapPayload($this))->assertSessionHasNoErrors();
    $head = ($this->member)('manager');
    $plant = Department::create(['name' => 'Plant', 'code' => 'PLT', 'is_active' => true]);
    $headEmployee = Employee::create(['employee_number' => 'E1', 'first_name' => 'Head', 'last_name' => 'Sample', 'status' => 'active', 'hire_date' => '2025-01-06', 'department_id' => $plant->id, 'user_id' => $head->id]);
    $plant->update(['head_id' => $headEmployee->id]);
    Employee::create(['employee_number' => 'E2', 'first_name' => 'Raiser', 'last_name' => 'Sample', 'status' => 'active', 'hire_date' => '2025-01-06', 'department_id' => $plant->id, 'user_id' => $this->requester->id]);

    $service = app(ApprovalWorkflowService::class);
    $approval = $service->submit($this->documentClass::create(['title' => 'Gloves']), $this->requester, '0', null, ['requisition_type' => 'store_issue']);
    expect($service->canAct($approval, $head))->toBeTrue()
        ->and($service->canAct($approval, $this->buyer))->toBeFalse()
        ->and($service->pendingFor($this->company, $head))->toHaveCount(1);
    expect($service->act($approval, $head, ApprovalActionType::Approve)->status)->toBe(ApprovalStatus::Approved);

    $second = $service->submit($this->documentClass::create(['title' => 'Cement']), $this->requester, '0', null, ['requisition_type' => 'purchase']);
    $second = $service->act($second, $this->buyer, ApprovalActionType::Approve);
    $toRequester = $service->routesFor($second, $this->finance)->firstWhere('target', 'requester');
    expect($service->route($second, $this->finance, $toRequester, 'Wrong cost centre')->status)->toBe(ApprovalStatus::Returned);
});

test('saving a map that documents already use makes a new version and keeps the old one for them', function () {
    $acting = $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id]);
    $acting->post(route('erp.approvals.maps.store'), mapPayload($this))->assertSessionHasNoErrors();
    $first = ApprovalWorkflow::query()->firstOrFail();
    app(ApprovalWorkflowService::class)->submit($this->documentClass::create(['title' => 'Fuel']), $this->requester, '0', null, ['requisition_type' => 'purchase']);

    $acting->put(route('erp.approvals.maps.update', $first), [...mapPayload($this), 'name' => 'Requisition approvals v2'])
        ->assertSessionHasNoErrors();

    $latest = ApprovalWorkflow::query()->latest('id')->firstOrFail();
    expect($latest->id)->not->toBe($first->id)
        ->and($latest->version)->toBe(2)
        ->and($latest->is_active)->toBeTrue()
        ->and($first->fresh()->is_active)->toBeFalse()
        ->and($first->links()->count())->toBe(9);
});

test('the builder refuses lines that go nowhere and offices without people', function () {
    $payload = mapPayload($this);
    $payload['links'][] = ['from' => 'fin', 'to' => 'nowhere', 'kind' => 'approve'];
    $payload['nodes'][1]['approver_ids'] = [];

    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.approvals.maps.store'), $payload)
        ->assertSessionHasErrors(['nodes.1', 'links.9']);
    expect(ApprovalWorkflow::query()->count())->toBe(0)->and(ApprovalWorkflowLink::query()->count())->toBe(0);
});

test('every company gets the CEO / Director role', function () {
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    $role = $this->company->erpRoles()->where('slug', 'director')->firstOrFail();
    expect($role->name)->toBe('CEO / Director')
        ->and($role->permissions)->toContain('erp.banking.approve', 'erp.approvals.act', 'erp.accounting.view');
});

test('the decision desk lists what waits for a director in every company and approves in one tap', function () {
    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.approvals.maps.store'), mapPayload($this))->assertSessionHasNoErrors();
    linkErpRoles($this->company);
    $service = app(ApprovalWorkflowService::class);
    $approval = $service->submit($this->documentClass::create(['title' => 'Conveyor belt']), $this->requester, '900', null, ['requisition_type' => 'purchase']);
    $approval = $service->act($approval, $this->buyer, ApprovalActionType::Approve);
    $approval = $service->act($approval, $this->finance, ApprovalActionType::Approve, 'Budget checked');

    // The director is working in another company; the desk still shows this one.
    $other = Company::create(['code' => 'OTH', 'name' => 'Other Sample Co']);
    $other->users()->attach($this->ceo->id, ['role' => 'director', 'is_active' => true]);
    linkErpRoles($other);

    $desk = $this->actingAs($this->ceo)->withSession(['active_erp_company_id' => $other->id]);
    $desk->get(route('erp.decisions.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Erp/Approvals/Desk')
        ->has('items', 1)
        ->where('items.0.company', 'Sample Mining')
        ->where('items.0.office', 'CEO or Director')
        ->where('items.0.history.1.comment', 'Budget checked'));

    $desk->post(route('erp.decisions.decide', $approval->id), ['action' => 'reject'])->assertSessionHasErrors('comment');
    $desk->post(route('erp.decisions.decide', $approval->id), ['action' => 'approve'])->assertSessionHasNoErrors();
    expect($approval->fresh()->status)->toBe(ApprovalStatus::Approved);

    // Someone outside the company can't decide it.
    $stranger = User::factory()->create();
    $this->actingAs($stranger)->post(route('erp.decisions.decide', $approval->id), ['action' => 'approve'])->assertForbidden();
});

test('the import command loads a company map from JSON and gives the named people their roles', function () {
    linkErpRoles($this->company);
    $buyer = User::factory()->create(['email' => 'buyer@example.test']);
    $chief = User::factory()->create(['email' => 'chief@example.test']);
    $spec = json_encode([
        'company' => 'Sample Mining',
        'document' => 'requisition',
        'name' => 'Mine requisitions',
        'roles' => ['buyer@example.test' => 'procurement-officer', 'chief@example.test' => 'director'],
        'offices' => [
            ['key' => 'hod', 'name' => 'Head of department', 'dept_head' => true, 'only' => 'store_issue'],
            ['key' => 'buy', 'name' => 'Procurement', 'people' => ['buyer@example.test']],
            ['key' => 'fin', 'name' => 'Finance', 'role' => 'finance'],
            ['key' => 'ceo', 'name' => 'CEO / Director', 'people' => ['chief@example.test', $this->director->email]],
        ],
        'lines' => [['start', 'hod', 'approve', 'store_issue'], ['start', 'buy'], ['hod', 'done'], ['buy', 'fin'], ['fin', 'ceo'], ['ceo', 'done'], ['fin', 'buy', 'send_back'], ['fin', 'requester', 'send_back']],
    ]);

    $this->artisan('erp:workflow-import', ['--spec' => $spec, '--dry-run' => true])->assertSuccessful();
    expect(ApprovalWorkflow::query()->count())->toBe(0);

    $this->artisan('erp:workflow-import', ['--spec' => $spec])->assertSuccessful();
    $workflow = ApprovalWorkflow::query()->where('name', 'Mine requisitions')->firstOrFail();
    expect($workflow->is_map)->toBeTrue()->and($workflow->links()->count())->toBe(8);
    expect($this->company->users()->whereKey($chief->id)->first()->pivot->role)->toBe('director')
        ->and(app(ErpRoleService::class)->allows($this->company, $chief, 'erp.banking.approve'))->toBeTrue();

    $this->artisan('erp:workflow-import', ['--spec' => str_replace('chief@example.test', 'nobody@example.test', $spec)])
        ->expectsOutputToContain('nobody@example.test')->assertFailed();
});

test('someone added to an office reaches documents already waiting there, which move to the new version', function () {
    $acting = $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id]);
    $acting->post(route('erp.approvals.maps.store'), mapPayload($this))->assertSessionHasNoErrors();
    $first = ApprovalWorkflow::query()->firstOrFail();
    $service = app(ApprovalWorkflowService::class);

    // One document is with the directors; the other is still with procurement.
    $atDirectors = $service->submit($this->documentClass::create(['title' => 'Generator']), $this->requester, '0', null, ['requisition_type' => 'purchase']);
    $atDirectors = $service->act($atDirectors, $this->buyer, ApprovalActionType::Approve);
    $atDirectors = $service->act($atDirectors, $this->finance, ApprovalActionType::Approve);
    $atBuyer = $service->submit($this->documentClass::create(['title' => 'Tyres']), $this->requester, '0', null, ['requisition_type' => 'purchase']);
    expect($service->pendingFor($this->company, $this->owner))->toHaveCount(0);

    // The owner joins the directors' office; procurement is renamed.
    $payload = mapPayload($this);
    $payload['nodes'][3]['approver_ids'][] = $this->owner->id;
    $payload['nodes'][1]['name'] = 'Buying';
    $acting->put(route('erp.approvals.maps.update', $first), $payload)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Saved as version 2. 1 document waiting for approval now follows it.');

    $latest = ApprovalWorkflow::query()->latest('id')->firstOrFail();
    expect($atDirectors->fresh()->workflow_id)->toBe($latest->id)
        ->and($atBuyer->fresh()->workflow_id)->toBe($first->id)
        ->and($service->pendingFor($this->company, $this->owner)->pluck('id')->all())->toBe([$atDirectors->id])
        ->and($service->canAct($atDirectors->fresh(), $this->director))->toBeTrue();

    $done = $service->act($atDirectors->fresh(), $this->owner, ApprovalActionType::Approve);
    expect($done->status)->toBe(ApprovalStatus::Approved)
        ->and($done->actions()->count())->toBe(3);
});

test('approvers at any office and approval admins can open a waiting document, others cannot', function () {
    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.approvals.maps.store'), mapPayload($this))->assertSessionHasNoErrors();
    $approval = app(ApprovalWorkflowService::class)->submit($this->documentClass::create(['title' => 'Pumps']), $this->requester, '0', null, ['requisition_type' => 'purchase']);
    linkErpRoles($this->company);
    $outsider = ($this->member)('staff');

    // Still with procurement: a director further along, and the owner who sets up approvals, can look.
    foreach ([$this->director, $this->owner] as $viewer) {
        $this->actingAs($viewer)->withSession(['active_erp_company_id' => $this->company->id])
            ->get(route('erp.approvals.show', $approval))->assertOk();
    }
    $this->actingAs($outsider)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.approvals.show', $approval))->assertForbidden();
});

test('a director who raised the document is told another director must approve it', function () {
    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.approvals.maps.store'), mapPayload($this))->assertSessionHasNoErrors();
    $service = app(ApprovalWorkflowService::class);
    linkErpRoles($this->company);
    $approval = $service->submit($this->documentClass::create(['title' => 'Laptop']), $this->director, '0', null, ['requisition_type' => 'purchase']);
    $approval = $service->act($approval, $this->buyer, ApprovalActionType::Approve);
    $approval = $service->act($approval, $this->finance, ApprovalActionType::Approve);

    $this->actingAs($this->director)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.approvals.show', $approval))->assertOk()
        ->assertInertia(fn ($page) => $page->where('canAct', false)->where('ownRequest', true));
    $this->actingAs($this->ceo)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.approvals.show', $approval))
        ->assertInertia(fn ($page) => $page->where('canAct', true)->where('ownRequest', false));
});
