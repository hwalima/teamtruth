<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowStep;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Requisitions\Services\RequisitionPrintService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);
    $this->company = Company::create(['code' => 'PRT', 'name' => 'Print Works']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    $this->member = function (string $role, string $name): User {
        $user = User::factory()->create(['name' => $name]);
        $roleId = $this->company->erpRoles()->where('slug', $role)->value('id');
        $this->company->users()->attach($user->id, ['role' => $role, 'erp_role_id' => $roleId, 'is_active' => true]);

        return $user;
    };
    $this->manager = ($this->member)('owner', 'Olive Owner');
    $this->alice = ($this->member)('member', 'Alice Asker');
    $this->bob = ($this->member)('member', 'Bob Buyer');
    $this->approver = ($this->member)('finance', 'Fay Finance');
    $this->second = ($this->member)('director', 'Dan Director');
    app(CompanyContext::class)->setActiveCompany($this->company);

    $this->requisition = function (User $by, string $number, string $item, string $total, string $date, RequisitionStatus $status = RequisitionStatus::Draft): Requisition {
        $r = Requisition::create([
            'document_number' => $number,
            'requisition_type' => 'purchase',
            'status' => $status,
            'requested_by' => $by->id,
            'department' => 'Operations',
            'justification' => 'Needed for work.',
            'currency_code' => 'USD',
            'estimated_total' => $total,
        ]);
        $r->forceFill(['created_at' => $date.' 10:00:00'])->save();
        $r->lines()->create(['item' => $item, 'quantity' => '1', 'unit' => 'each', 'estimated_unit_price' => $total, 'estimated_total' => $total, 'sort_order' => 1]);

        return $r;
    };
    $this->as = fn (User $user) => $this->actingAs($user)->withSession(['active_erp_company_id' => $this->company->id]);
});

test('the list filters by date, search and status, with totals for everything filtered', function () {
    ($this->requisition)($this->alice, 'PRT/REQ/1', 'Printer toner', '100.00', '2026-11-01');
    ($this->requisition)($this->alice, 'PRT/REQ/2', 'Desk chairs', '250.00', '2026-11-20');
    ($this->requisition)($this->bob, 'PRT/REQ/3', 'Safety boots', '80.00', '2026-11-21');
    ($this->requisition)($this->bob, 'PRT/REQ/4', 'Cancelled thing', '999.00', '2026-11-22', RequisitionStatus::Cancelled);

    ($this->as)($this->manager)->get(route('erp.requisitions.index', ['from' => '2026-11-15', 'to' => '2026-11-30']))
        ->assertInertia(fn ($page) => $page
            ->where('requisitions.data', fn ($rows) => collect($rows)->pluck('document_number')->sort()->values()->all() === ['PRT/REQ/2', 'PRT/REQ/3', 'PRT/REQ/4'])
            ->where('totals.0.total', '330.00')
            ->where('totals.0.count', 2)
            ->where('filters.from', '2026-11-15'));

    ($this->as)($this->manager)->get(route('erp.requisitions.index', ['q' => 'Bob']))
        ->assertInertia(fn ($page) => $page->where('requisitions.data', fn ($rows) => collect($rows)->pluck('document_number')->sort()->values()->all() === ['PRT/REQ/3', 'PRT/REQ/4']));

    ($this->as)($this->manager)->get(route('erp.requisitions.index', ['q' => 'chairs']))
        ->assertInertia(fn ($page) => $page->where('requisitions.data', fn ($rows) => collect($rows)->pluck('document_number')->all() === ['PRT/REQ/2']));

    ($this->as)($this->manager)->get(route('erp.requisitions.index', ['status' => 'cancelled']))
        ->assertInertia(fn ($page) => $page->where('requisitions.data', fn ($rows) => collect($rows)->pluck('document_number')->all() === ['PRT/REQ/4']));
});

test('people without requisition management see only their own requests, in the list and in exports', function () {
    ($this->requisition)($this->alice, 'PRT/REQ/1', 'Printer toner', '100.00', '2026-11-01');
    ($this->requisition)($this->bob, 'PRT/REQ/3', 'Safety boots', '80.00', '2026-11-21');

    ($this->as)($this->alice)->get(route('erp.requisitions.index'))
        ->assertInertia(fn ($page) => $page
            ->where('canViewAll', false)
            ->where('requisitions.data', fn ($rows) => collect($rows)->pluck('document_number')->all() === ['PRT/REQ/1']));

    $csv = ($this->as)($this->alice)->get(route('erp.requisitions.export', ['format' => 'csv']))->assertOk()->streamedContent();
    expect($csv)->toContain('PRT/REQ/1')->not->toContain('PRT/REQ/3')->toContain('Total (1 requests)');

    $all = ($this->as)($this->manager)->get(route('erp.requisitions.export', ['format' => 'csv', 'from' => '2026-11-01']))->streamedContent();
    expect($all)->toContain('PRT/REQ/1')->toContain('PRT/REQ/3')->toContain('180.00');

    ($this->as)($this->manager)->get(route('erp.requisitions.export', ['format' => 'pdf', 'q' => 'boots']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('people upload their own signature privately and it is printed when they approve', function () {
    // The profile pages sit behind the SaaS plan check; these test users have no workspace.
    config(['app.is_saas' => false]);
    ($this->as)($this->approver)->post(route('profile.signature.store'), [
        'signature' => UploadedFile::fake()->image('signature.png', 300, 100),
    ])->assertSessionHasNoErrors();
    $path = $this->approver->fresh()->signature_path;
    expect($path)->toStartWith('signatures/'.$this->approver->id.'/');
    Storage::disk('local')->assertExists($path);
    Storage::disk('public')->assertMissing($path);

    ($this->as)($this->approver)->get(route('profile.signature.show'))->assertOk();
    // Someone else's request for "the" signature only ever returns their own (none here).
    ($this->as)($this->alice)->get(route('profile.signature.show'))->assertNotFound();
    ($this->as)($this->alice)->post(route('profile.signature.store'), [
        'signature' => UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('signature');

    // A two-office map: Finance then Director.
    $workflow = ApprovalWorkflow::create(['name' => 'Requisitions', 'approvable_type' => Requisition::class, 'is_active' => true]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 1, 'name' => 'Finance', 'approver_type' => 'user', 'approver_id' => (string) $this->approver->id, 'require_all' => false]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 2, 'name' => 'Director', 'approver_type' => 'user', 'approver_id' => (string) $this->second->id, 'require_all' => false]);
    $requisition = ($this->requisition)($this->alice, 'PRT/REQ/9', 'Laptop', '900.00', now()->toDateString());

    // Printable before it is even submitted.
    ($this->as)($this->alice)->get(route('erp.requisitions.pdf', ['requisition' => $requisition->id, 'print' => 1]))
        ->assertOk()->assertHeader('Content-Disposition', 'inline; filename="prt-req-9.pdf"');

    ($this->as)($this->alice)->post(route('erp.requisitions.submit', $requisition))->assertRedirect();
    $approval = $requisition->approvalRequests()->firstOrFail();
    ($this->as)($this->approver)->post(route('erp.approvals.act', $approval), ['action' => 'approve'])->assertSessionHasNoErrors();

    $action = $approval->actions()->where('actor_id', $this->approver->id)->firstOrFail();
    expect($action->signature_snapshot)->toMatchArray(['signature_image_path' => $path, 'signature_disk' => 'local']);

    // Halfway through: the record shows Finance's signed approval and that it waits on the Director.
    $trail = app(RequisitionPrintService::class)->trail($requisition->fresh());
    expect($trail['raised']['name'])->toBe('Alice Asker')
        ->and($trail['decisions'])->toHaveCount(1)
        ->and($trail['decisions'][0])->toMatchArray(['office' => 'Finance', 'decision' => 'Approved', 'name' => 'Fay Finance'])
        ->and($trail['decisions'][0]['signature'])->toStartWith('data:image/png;base64,')
        ->and($trail['waiting'])->toBe('Director');

    ($this->as)($this->second)->get(route('erp.requisitions.pdf', $requisition))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Replacing the signature keeps the old file, so the signed copy still prints it.
    ($this->as)($this->approver)->post(route('profile.signature.store'), [
        'signature' => UploadedFile::fake()->image('new.png', 300, 100),
    ])->assertSessionHasNoErrors();
    Storage::disk('local')->assertExists($path);
    expect($this->approver->fresh()->signature_path)->not->toBe($path);
});
