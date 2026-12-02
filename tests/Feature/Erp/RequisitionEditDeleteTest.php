<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowStep;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\Requisition;
use Illuminate\Support\Facades\DB;

/**
 * A company with a requester (owner), an approver in the chain (finance) and a
 * member outside the chain, and one submitted requisition waiting for finance.
 *
 * @return array{company: Company, requester: User, approver: User, outsider: User, requisition: Requisition}
 */
function submittedRequisitionSetup(): array
{
    $requester = User::factory()->create();
    $approver = User::factory()->create();
    $outsider = User::factory()->create();
    $company = Company::create(['code' => 'RED-A', 'name' => 'RED-A Holdings', 'default_currency' => 'USD']);
    $company->users()->attach($requester->id, ['role' => 'owner', 'is_active' => true]);
    $company->users()->attach($approver->id, ['role' => 'finance', 'is_active' => true]);
    $company->users()->attach($outsider->id, ['role' => 'staff', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($company);
    Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);
    app(ErpRoleService::class)->createDefaultRoles($company);
    $financeRole = CompanyErpRole::where('company_id', $company->id)->where('slug', 'finance')->firstOrFail();
    DB::table('company_user')->where('company_id', $company->id)->whereIn('user_id', [$approver->id, $outsider->id])
        ->update(['erp_role_id' => $financeRole->id]);

    $workflow = ApprovalWorkflow::create(['name' => 'Requisitions', 'approvable_type' => Requisition::class, 'is_active' => true]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 1, 'name' => 'Finance', 'approver_type' => 'role', 'approver_id' => 'finance', 'require_all' => false]);

    $requisition = Requisition::create([
        'document_number' => 'RED-A/REQ/2026/00001',
        'requisition_type' => 'purchase',
        'status' => RequisitionStatus::Draft,
        'requested_by' => $requester->id,
        'justification' => 'Office supplies.',
        'currency_code' => 'USD',
        'estimated_total' => '10.0000',
    ]);
    $requisition->lines()->create(['item' => 'Paper', 'quantity' => '1.0000', 'unit' => 'box', 'estimated_unit_price' => '10.0000', 'estimated_total' => '10.0000', 'sort_order' => 1]);

    test()->actingAs($requester)->withSession(['active_erp_company_id' => $company->id])
        ->post(route('erp.requisitions.submit', $requisition))->assertRedirect();

    return compact('company', 'requester', 'approver', 'outsider', 'requisition');
}

function editPayload(): array
{
    return [
        'requisition_type' => 'purchase',
        'priority' => 'high',
        'justification' => 'Office supplies, corrected by finance.',
        'lines' => [['item' => 'Paper', 'quantity' => '3', 'unit' => 'box', 'estimated_unit_price' => '12.50']],
    ];
}

test('someone in the approval chain can edit a requisition waiting for approval', function () {
    ['company' => $company, 'approver' => $approver, 'requisition' => $requisition] = submittedRequisitionSetup();
    expect($requisition->fresh()->status)->toBe(RequisitionStatus::InApproval);

    $this->actingAs($approver)->withSession(['active_erp_company_id' => $company->id]);
    $this->get(route('erp.requisitions.edit', $requisition))->assertOk();
    $this->put(route('erp.requisitions.update', $requisition), editPayload())->assertRedirect(route('erp.requisitions.show', $requisition));

    $requisition->refresh();
    $approval = $requisition->approvalRequests()->firstOrFail();
    expect((string) $requisition->estimated_total)->toBe('37.5000')
        ->and($requisition->priority)->toBe('high')
        ->and($requisition->status)->toBe(RequisitionStatus::InApproval)
        ->and((string) $approval->amount)->toContain('37.5')
        ->and($approval->status)->toBe(ApprovalStatus::Pending)
        ->and($approval->actions()->where('action', ApprovalActionType::Comment->value)->value('comment'))
        ->toContain('Edited the requisition');

    // The approval page offers the edit link to the approver.
    $this->get(route('erp.approvals.show', $approval))
        ->assertInertia(fn ($page) => $page->where('approval.document.details.edit_url', route('erp.requisitions.edit', $requisition)));
});

test('people outside the approval chain cannot edit a requisition waiting for approval', function () {
    ['company' => $company, 'outsider' => $outsider, 'requisition' => $requisition] = submittedRequisitionSetup();
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $outsider->id)->update(['role' => 'staff']);

    $this->actingAs($outsider)->withSession(['active_erp_company_id' => $company->id])
        ->put(route('erp.requisitions.update', $requisition), editPayload())
        ->assertSessionHasErrors('requisition');

    expect((string) $requisition->fresh()->estimated_total)->toBe('10.0000');
});

test('the requester can edit and delete a requisition waiting for approval', function () {
    ['company' => $company, 'requester' => $requester, 'requisition' => $requisition] = submittedRequisitionSetup();

    $this->actingAs($requester)->withSession(['active_erp_company_id' => $company->id]);
    $this->get(route('erp.requisitions.show', $requisition))
        ->assertInertia(fn ($page) => $page->where('canEdit', true)->where('canDelete', true));
    $this->get(route('erp.requisitions.edit', $requisition))->assertOk();
    $this->put(route('erp.requisitions.update', $requisition), editPayload())->assertRedirect(route('erp.requisitions.show', $requisition));

    $requisition->refresh();
    expect((string) $requisition->estimated_total)->toBe('37.5000')
        ->and($requisition->status)->toBe(RequisitionStatus::InApproval)
        ->and($requisition->approvalRequests()->firstOrFail()->status)->toBe(ApprovalStatus::Pending);
});

test('only the requester can delete a requisition, which cancels its pending approval', function () {
    ['company' => $company, 'requester' => $requester, 'approver' => $approver, 'requisition' => $requisition] = submittedRequisitionSetup();
    $approval = $requisition->approvalRequests()->firstOrFail();

    $this->actingAs($approver)->withSession(['active_erp_company_id' => $company->id])
        ->delete(route('erp.requisitions.destroy', $requisition))
        ->assertForbidden();
    expect(Requisition::query()->whereKey($requisition->id)->exists())->toBeTrue();

    $this->actingAs($requester)->withSession(['active_erp_company_id' => $company->id])
        ->delete(route('erp.requisitions.destroy', $requisition))
        ->assertRedirect(route('erp.requisitions.index'));

    expect(Requisition::query()->whereKey($requisition->id)->exists())->toBeFalse()
        ->and($approval->fresh()->status)->toBe(ApprovalStatus::Cancelled);
});

test('an approved requisition cannot be deleted', function () {
    ['company' => $company, 'requester' => $requester, 'approver' => $approver, 'requisition' => $requisition] = submittedRequisitionSetup();
    $approval = $requisition->approvalRequests()->firstOrFail();
    $this->actingAs($approver)->withSession(['active_erp_company_id' => $company->id])
        ->post(route('erp.approvals.act', $approval), ['action' => ApprovalActionType::Approve->value])
        ->assertRedirect();
    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Approved);

    $this->actingAs($requester)->withSession(['active_erp_company_id' => $company->id]);
    $this->get(route('erp.requisitions.show', $requisition))->assertInertia(fn ($page) => $page->where('canDelete', false)->where('canEdit', false));
    $this->delete(route('erp.requisitions.destroy', $requisition))->assertForbidden();
    expect(Requisition::query()->whereKey($requisition->id)->exists())->toBeTrue();
});
