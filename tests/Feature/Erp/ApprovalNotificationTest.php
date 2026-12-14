<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Models\ApprovalDelegation;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowStep;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Modules\Core\Notifications\ApprovalDigestNotification;
use App\Modules\Core\Notifications\ApprovalNotification;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\Requisition;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * A requester, a finance officer (step 1) and a director (step 2), and a
 * draft requisition ready to submit.
 *
 * @return array{company: Company, requester: User, finance: User, director: User, requisition: Requisition}
 */
function notifySetup(?int $financeSlaHours = null): array
{
    $requester = User::factory()->create(['name' => 'Sample Requester']);
    $finance = User::factory()->create(['name' => 'Sample Finance']);
    $director = User::factory()->create(['name' => 'Sample Director']);
    $company = Company::create(['code' => 'NTF-A', 'name' => 'NTF-A Holdings', 'default_currency' => 'USD', 'status' => 'active']);
    $company->users()->attach($requester->id, ['role' => 'owner', 'is_active' => true]);
    $company->users()->attach($director->id, ['role' => 'owner', 'is_active' => true]);
    $company->users()->attach($finance->id, ['role' => 'finance', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($company);
    Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);
    app(ErpRoleService::class)->createDefaultRoles($company);
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $finance->id)
        ->update(['erp_role_id' => CompanyErpRole::where('company_id', $company->id)->where('slug', 'finance')->value('id')]);

    $workflow = ApprovalWorkflow::create(['name' => 'Requisitions', 'approvable_type' => Requisition::class, 'is_active' => true]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 1, 'name' => 'Finance', 'approver_type' => 'role', 'approver_id' => 'finance', 'require_all' => false, 'sla_hours' => $financeSlaHours]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 2, 'name' => 'Director', 'approver_type' => 'user', 'approver_id' => (string) $director->id, 'require_all' => false]);

    $requisition = Requisition::create([
        'document_number' => 'NTF-A/REQ/2026/00001',
        'requisition_type' => 'purchase',
        'status' => RequisitionStatus::Draft,
        'requested_by' => $requester->id,
        'justification' => 'Printer toner for the front office.',
        'currency_code' => 'USD',
        'estimated_total' => '120.0000',
    ]);
    $requisition->lines()->create(['item' => 'Toner', 'quantity' => '2.0000', 'unit' => 'each', 'estimated_unit_price' => '60.0000', 'estimated_total' => '120.0000', 'sort_order' => 1]);

    return compact('company', 'requester', 'finance', 'director', 'requisition');
}

function notifyAs(User $user, Company $company): void
{
    test()->actingAs($user)->withSession(['active_erp_company_id' => $company->id]);
}

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
});

test('each office is emailed when the document reaches it, and the requester when it is approved', function () {
    ['company' => $company, 'requester' => $requester, 'finance' => $finance, 'director' => $director, 'requisition' => $requisition] = notifySetup();

    notifyAs($requester, $company);
    $this->post(route('erp.requisitions.submit', $requisition))->assertRedirect();
    Notification::assertSentTo($finance, ApprovalNotification::class, fn (ApprovalNotification $n, array $channels) => $n->event === 'waiting' && in_array('mail', $channels, true));
    Notification::assertNotSentTo($director, ApprovalNotification::class);
    Notification::assertNotSentTo($requester, ApprovalNotification::class);

    $approval = $requisition->approvalRequests()->firstOrFail();
    $mail = (new ApprovalNotification($approval, 'waiting', 'Sample Requester'))->toMail($finance);
    expect($mail->subject)->toContain('Awaiting your approval')->toContain('NTF-A/REQ/2026/00001')->toContain('USD 120.00')
        ->and($mail->actionText)->toBe('Open and decide')
        ->and($mail->actionUrl)->toBe(route('erp.approvals.show', $approval))
        ->and(implode(' ', $mail->introLines))->toContain('Printer toner')->toContain('Sample Requester');

    // A comment moves nothing, so nobody is emailed again.
    notifyAs($finance, $company);
    $this->post(route('erp.approvals.act', $approval), ['action' => ApprovalActionType::Comment->value, 'comment' => 'Checking the quote.'])->assertRedirect();
    Notification::assertSentToTimes($finance, ApprovalNotification::class, 1);

    $this->post(route('erp.approvals.act', $approval), ['action' => ApprovalActionType::Approve->value])->assertRedirect();
    Notification::assertSentTo($director, ApprovalNotification::class, fn (ApprovalNotification $n) => $n->event === 'waiting');
    Notification::assertNotSentTo($requester, ApprovalNotification::class);

    notifyAs($director, $company);
    $this->post(route('erp.approvals.act', $approval), ['action' => ApprovalActionType::Approve->value])->assertRedirect();
    Notification::assertSentTo($requester, ApprovalNotification::class, fn (ApprovalNotification $n) => $n->event === 'approved' && $n->actorName === 'Sample Director');
    Notification::assertSentToTimes($director, ApprovalNotification::class, 1);
});

test('the requester is emailed with the comment when it is returned or rejected', function () {
    ['company' => $company, 'requester' => $requester, 'finance' => $finance, 'requisition' => $requisition] = notifySetup();
    notifyAs($requester, $company);
    $this->post(route('erp.requisitions.submit', $requisition))->assertRedirect();
    $approval = $requisition->approvalRequests()->firstOrFail();

    notifyAs($finance, $company);
    $this->post(route('erp.approvals.act', $approval), ['action' => ApprovalActionType::Return->value, 'comment' => 'Attach the supplier quote.'])->assertRedirect();

    Notification::assertSentTo($requester, ApprovalNotification::class, function (ApprovalNotification $n) use ($requester) {
        $mail = $n->toMail($requester);

        return $n->event === 'returned'
            && str_contains($mail->subject, 'Returned to you')
            && str_contains(implode(' ', $mail->introLines), 'Attach the supplier quote.');
    });

    // Submitted again, it reaches finance again; this time it is rejected.
    notifyAs($requester, $company);
    $this->post(route('erp.requisitions.submit', $requisition))->assertRedirect();
    Notification::assertSentToTimes($finance, ApprovalNotification::class, 2);
    notifyAs($finance, $company);
    $this->post(route('erp.approvals.act', $requisition->approvalRequests()->latest('id')->firstOrFail()), ['action' => ApprovalActionType::Reject->value, 'comment' => 'Not in this budget.'])->assertRedirect();
    Notification::assertSentTo($requester, ApprovalNotification::class, fn (ApprovalNotification $n) => $n->event === 'rejected' && $n->comment === 'Not in this budget.');
});

test('the morning summary lists what is still waiting, oldest first, with overdue items marked', function () {
    ['company' => $company, 'requester' => $requester, 'finance' => $finance, 'director' => $director, 'requisition' => $requisition] = notifySetup(financeSlaHours: 24);
    notifyAs($requester, $company);
    $this->post(route('erp.requisitions.submit', $requisition))->assertRedirect();

    $this->travel(2)->days();
    $this->artisan('erp:approval-digest')->expectsOutputToContain('Approval summaries sent: 1')->assertSuccessful();

    Notification::assertSentTo($finance, ApprovalDigestNotification::class, function (ApprovalDigestNotification $n) use ($finance) {
        $mail = $n->toMail($finance);

        return count($n->items) === 1
            && $n->items[0]['overdue'] === true
            && $n->items[0]['company'] === 'NTF-A Holdings'
            && str_contains($mail->subject, '1 item awaiting your approval (1 overdue)')
            && str_contains(implode(' ', $mail->introLines), 'OVERDUE')
            && $mail->actionUrl === route('erp.decisions.index');
    });
    Notification::assertNotSentTo($director, ApprovalDigestNotification::class);
    Notification::assertNotSentTo($requester, ApprovalDigestNotification::class);
});

test('an approval past its step target alerts the approvers and the owners once per step', function () {
    ['company' => $company, 'requester' => $requester, 'finance' => $finance, 'director' => $director, 'requisition' => $requisition] = notifySetup(financeSlaHours: 24);
    notifyAs($requester, $company);
    $this->post(route('erp.requisitions.submit', $requisition))->assertRedirect();

    // Inside the target: nothing happens.
    $this->travel(20)->hours();
    $this->artisan('erp:approval-escalate')->expectsOutputToContain('Overdue approvals escalated: 0')->assertSuccessful();
    Notification::assertNotSentTo($finance, ApprovalNotification::class, fn (ApprovalNotification $n) => $n->event === 'overdue');

    $this->travel(10)->hours();
    $this->artisan('erp:approval-escalate')->expectsOutputToContain('Overdue approvals escalated: 1')->assertSuccessful();
    Notification::assertSentTo($finance, ApprovalNotification::class, function (ApprovalNotification $n) use ($finance) {
        $mail = $n->toMail($finance);

        return $n->event === 'overdue'
            && str_contains($mail->subject, 'Overdue')
            && str_contains(implode(' ', $mail->introLines), 'longer than the target');
    });
    foreach ([$director, $requester] as $owner) {
        Notification::assertSentTo($owner, ApprovalNotification::class, function (ApprovalNotification $n) use ($owner) {
            return $n->event === 'escalated' && str_contains(implode(' ', $n->toMail($owner)->introLines), 'Sample Finance');
        });
    }

    // The next hourly run does not repeat it.
    $this->travel(1)->hours();
    $this->artisan('erp:approval-escalate')->expectsOutputToContain('Overdue approvals escalated: 0')->assertSuccessful();
    Notification::assertSentToTimes($finance, ApprovalNotification::class, 2);

    // The director's step has no target, so once finance approves nothing more is escalated.
    notifyAs($finance, $company);
    $this->post(route('erp.approvals.act', $requisition->approvalRequests()->firstOrFail()), ['action' => ApprovalActionType::Approve->value])->assertRedirect();
    $this->travel(5)->days();
    $this->artisan('erp:approval-escalate')->expectsOutputToContain('Overdue approvals escalated: 0')->assertSuccessful();
});

test('whoever prepared a document cannot decide on it, even when someone else submitted it', function () {
    ['company' => $company, 'requester' => $requester, 'finance' => $finance, 'director' => $director, 'requisition' => $requisition] = notifySetup();
    // Finance raised the requisition; the owner sent it into approval.
    $requisition->update(['requested_by' => $finance->id]);
    $approvals = app(ApprovalWorkflowService::class);
    $approval = $approvals->submit($requisition, $requester, '120.0000', 'USD');

    expect($approvals->canAct($approval, $finance))->toBeFalse()
        ->and($approvals->waitingOn($approval)->pluck('id')->all())->not->toContain($finance->id);
    expect(fn () => $approvals->act($approval, $finance, ApprovalActionType::Approve))
        ->toThrow(AuthorizationException::class, 'You prepared this document');

    // Finance can still hand the step to someone else, who then decides.
    ApprovalDelegation::create(['company_id' => $company->id, 'from_user_id' => $finance->id, 'to_user_id' => $director->id,
        'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'created_by' => $finance->id]);
    $approvals->act($approval, $director, ApprovalActionType::Approve);
    expect($approval->fresh()->current_step)->toBe(2);
});

test('the approval email waits for the background queue while the in-app notice shows at once', function () {
    Notification::swap(new ChannelManager(app()));
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    app('mail.manager')->forgetMailers();
    ['company' => $company, 'requester' => $requester, 'finance' => $finance, 'requisition' => $requisition] = notifySetup();

    notifyAs($requester, $company);
    $this->post(route('erp.requisitions.submit', $requisition))->assertRedirect();

    expect($finance->notifications()->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0);

    // The worker has no session: the job brings its company with it.
    app(CompanyContext::class)->setActiveCompany(null);
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--memory' => 4096])->assertSuccessful();

    $sent = app('mailer')->getSymfonyTransport()->messages();
    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($sent)->toHaveCount(1)
        ->and($sent[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe($finance->email)
        ->and($sent[0]->getOriginalMessage()->getSubject())->toContain('Awaiting your approval')->toContain('NTF-A/REQ/2026/00001')
        ->and($finance->notifications()->count())->toBe(1);
});
