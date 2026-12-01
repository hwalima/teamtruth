<?php

use App\Models\Currency;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStage;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\PublicHoliday;
use App\Modules\Hrm\Models\Timesheet;
use App\Modules\Hrm\Notifications\TimesheetNotification;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);

    $this->owner = tsMember($this->company, 'owner', 'Olivia Owner');
    $this->workspace = Workspace::create(['name' => 'Sample Projects', 'slug' => 'sample-projects', 'owner_id' => $this->owner->id]);
    $this->company->update(['workspace_id' => $this->workspace->id]);
    $stage = TaskStage::firstOrCreate(['workspace_id' => $this->workspace->id, 'name' => 'To Do'], ['color' => '#999999', 'order' => 1]);
    $this->project = Project::create(['workspace_id' => $this->workspace->id, 'title' => 'Plant upgrade', 'status' => 'active', 'priority' => 'medium', 'created_by' => $this->owner->id]);
    $this->task = Task::create(['project_id' => $this->project->id, 'task_stage_id' => $stage->id, 'title' => 'Survey', 'priority' => 'medium', 'created_by' => $this->owner->id]);

    // Sam reports to Mo; Pat works elsewhere.
    $this->moUser = tsMember($this->company, 'member', 'Mo Manager');
    $this->samUser = tsMember($this->company, 'member', 'Sam Staff');
    $this->patUser = tsMember($this->company, 'member', 'Pat Peer');
    $this->mo = tsEmployee('E1', 'Mo', $this->moUser->id);
    $this->sam = tsEmployee('E2', 'Sam', $this->samUser->id, $this->mo->id);
    $this->pat = tsEmployee('E3', 'Pat', $this->patUser->id);
});

function tsMember(Company $company, string $slug, string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

function tsEmployee(string $number, string $first, ?int $userId, ?int $managerId = null): Employee
{
    return Employee::create([
        'employee_number' => $number, 'first_name' => $first, 'last_name' => 'Sample',
        'status' => 'active', 'hire_date' => '2025-01-06', 'user_id' => $userId, 'line_manager_id' => $managerId,
    ]);
}

function tsActing($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

function tsWeek($test, array $extra = []): array
{
    return [
        'week' => '2026-11-25',
        'notes' => 'Site visit on Tuesday',
        'rows' => [
            ['activity' => 'project', 'project_id' => $test->project->id, 'task_id' => $test->task->id, 'is_billable' => true, 'mon' => 8, 'tue' => 6.5, 'wed' => 8],
            ['activity' => 'training', 'description' => 'Safety induction', 'tue' => 1.5],
            ['activity' => 'project', 'project_id' => '', 'description' => '', 'mon' => ''],
        ],
        ...$extra,
    ];
}

test('staff fill in their week, submit it, and their line manager is told', function () {
    Notification::fake();

    tsActing($this, $this->samUser)->get(route('erp.hrm.timesheets.mine', ['week' => '2026-11-25']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Timesheets/Week')
        ->where('week.start', '2026-11-23')->where('timesheet', null)->where('canEdit', true)->has('projects', 1)->has('tasks', 1));

    $this->put(route('erp.hrm.timesheets.save'), tsWeek($this))->assertSessionHasNoErrors()
        ->assertRedirect(route('erp.hrm.timesheets.mine', ['week' => '2026-11-23']));
    $sheet = Timesheet::query()->with('rows')->sole();
    expect($sheet->week_start->toDateString())->toBe('2026-11-23')
        ->and($sheet->status)->toBe('draft')
        ->and($sheet->total_hours)->toBe(24.0)
        ->and($sheet->billable_hours)->toBe(22.5)
        ->and($sheet->rows)->toHaveCount(2) // the empty line is dropped
        ->and($sheet->rows[1]->project_id)->toBeNull();

    // Project hours must be on a project in the company's workspace, and no day over 24 hours.
    $otherProject = Project::create(['workspace_id' => Workspace::create(['name' => 'Elsewhere', 'slug' => 'elsewhere', 'owner_id' => $this->owner->id])->id, 'title' => 'Not ours', 'status' => 'active', 'priority' => 'medium', 'created_by' => $this->owner->id]);
    $this->put(route('erp.hrm.timesheets.save'), [...tsWeek($this), 'rows' => [['activity' => 'project', 'project_id' => $otherProject->id, 'mon' => 2]]])
        ->assertSessionHasErrors('rows.0.project_id');
    $this->put(route('erp.hrm.timesheets.save'), [...tsWeek($this), 'rows' => [['activity' => 'admin', 'mon' => 20], ['activity' => 'travel', 'mon' => 5]]])
        ->assertSessionHasErrors('rows');

    $this->put(route('erp.hrm.timesheets.save'), tsWeek($this, ['submit' => true]))->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('submitted');
    Notification::assertSentTo($this->moUser, TimesheetNotification::class, fn ($n) => $n->event === 'submitted');
    Notification::assertNotSentTo($this->patUser, TimesheetNotification::class);

    // Submitted weeks are locked until withdrawn.
    $this->put(route('erp.hrm.timesheets.save'), tsWeek($this))->assertSessionHasErrors('rows');
    $this->post(route('erp.hrm.timesheets.reopen', $sheet))->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('draft');
});

test('the line manager approves or sends back; peers and the employee cannot', function () {
    Notification::fake();
    tsActing($this, $this->samUser)->put(route('erp.hrm.timesheets.save'), tsWeek($this, ['submit' => true]))->assertSessionHasNoErrors();
    $sheet = Timesheet::query()->sole();

    $this->post(route('erp.hrm.timesheets.approve', $sheet))->assertForbidden();
    $this->flushSession();
    tsActing($this, $this->patUser)->get(route('erp.hrm.timesheets.show', $sheet))->assertForbidden();
    tsActing($this, $this->patUser)->post(route('erp.hrm.timesheets.approve', $sheet))->assertForbidden();

    tsActing($this, $this->moUser)->get(route('erp.hrm.timesheets.show', $sheet))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('mode', 'review')->where('canReview', true)->has('timesheet.rows', 2));
    $this->post(route('erp.hrm.timesheets.reject', $sheet), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('erp.hrm.timesheets.reject', $sheet), ['reason' => 'Split the survey hours by day'])->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('rejected');
    Notification::assertSentTo($this->samUser, TimesheetNotification::class, fn ($n) => $n->event === 'rejected');

    tsActing($this, $this->samUser)->put(route('erp.hrm.timesheets.save'), tsWeek($this, ['submit' => true]))->assertSessionHasNoErrors();
    tsActing($this, $this->moUser)->post(route('erp.hrm.timesheets.approve', $sheet))->assertSessionHasNoErrors();
    expect($sheet->fresh())->status->toBe('approved')->reviewed_by->toBe($this->moUser->id);

    // Approved weeks stay locked; only HR (timesheet.manage) can reopen them.
    tsActing($this, $this->samUser)->post(route('erp.hrm.timesheets.reopen', $sheet))->assertForbidden();
    tsActing($this, $this->owner)->post(route('erp.hrm.timesheets.reopen', $sheet))->assertSessionHasNoErrors();
    expect($sheet->fresh()->status)->toBe('draft');
});

test('the list shows staff their own, managers their team and approvers everyone', function () {
    foreach ([$this->sam, $this->pat, $this->mo] as $employee) {
        Timesheet::create(['employee_id' => $employee->id, 'week_start' => '2026-11-23', 'status' => 'submitted', 'total_hours' => 8]);
    }

    tsActing($this, $this->patUser)->get(route('erp.hrm.timesheets.index'))
        ->assertInertia(fn (Assert $page) => $page->where('scope', 'own')->has('timesheets.data', 1)->where('canReport', false));
    tsActing($this, $this->patUser)->get(route('erp.hrm.timesheets.report'))->assertForbidden();

    tsActing($this, $this->moUser)->get(route('erp.hrm.timesheets.index'))
        ->assertInertia(fn (Assert $page) => $page->where('scope', 'team')->has('timesheets.data', 2)->where('waitingCount', 1));

    $approver = tsMember($this->company, 'manager', 'Ann Approver');
    tsActing($this, $approver)->get(route('erp.hrm.timesheets.index', ['status' => 'submitted']))
        ->assertInertia(fn (Assert $page) => $page->where('scope', 'all')->has('timesheets.data', 3)->where('waitingCount', 3));
});

test('the hours report adds approved hours by person and by project for the period', function () {
    tsActing($this, $this->samUser)->put(route('erp.hrm.timesheets.save'), tsWeek($this, ['submit' => true]));
    tsActing($this, $this->moUser)->post(route('erp.hrm.timesheets.approve', Timesheet::query()->sole()));
    // Pat's week is still waiting, so it only counts when pending hours are included.
    $this->flushSession();
    tsActing($this, $this->patUser)->put(route('erp.hrm.timesheets.save'), ['week' => '2026-11-23', 'rows' => [['activity' => 'admin', 'mon' => 4]], 'submit' => true]);

    tsActing($this, $this->owner)->get(route('erp.hrm.timesheets.report', ['from' => '2026-11-24', 'to' => '2026-11-30']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Timesheets/Report')
        ->where('totals.hours', 16) // Tuesday and Wednesday only: 6.5 + 1.5 + 8
        ->where('totals.billable', 14.5)
        ->has('people', 1)
        ->where('projects.0.name', 'Plant upgrade')->where('projects.0.hours', 14.5)
        ->where('projects.1.name', 'Training')->where('projects.1.hours', 1.5));

    tsActing($this, $this->owner)->get(route('erp.hrm.timesheets.report', ['from' => '2026-11-01', 'to' => '2026-11-30', 'include_pending' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.hours', 28)->has('people', 2));
});

test('the week shows approved leave and public holidays', function () {
    $type = LeaveType::create(['name' => 'Annual', 'code' => 'AL', 'accrual_type' => 'yearly', 'accrual_rate' => 22]);
    LeaveRequest::create(['employee_id' => $this->sam->id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-20', 'end_date' => '2026-12-22', 'total_days' => 2, 'reason' => 'Rest', 'status' => 'approved']);
    PublicHoliday::create(['name' => 'Sample Day', 'date' => '2026-12-25', 'is_recurring' => false]);

    tsActing($this, $this->samUser)->get(route('erp.hrm.timesheets.mine', ['week' => '2026-12-23']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('week.notes.mon', ['Annual (approved)'])
            ->where('week.notes.tue', ['Annual (approved)'])
            ->where('week.notes.wed', [])
            ->where('week.notes.fri', ['Sample Day (public holiday)']));
});

test('a company is linked only to a project workspace the person belongs to', function () {
    Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);
    $this->company->update(['workspace_id' => null]);
    $foreign = Workspace::create(['name' => 'Someone else', 'slug' => 'someone-else', 'owner_id' => User::factory()->create()->id]);

    tsActing($this, $this->owner)->get(route('erp.settings.branding.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('workspaces', fn ($list) => collect($list)->pluck('name')->contains('Sample Projects')
            && ! collect($list)->pluck('name')->contains('Someone else')));

    $this->patch(route('erp.settings.branding.update'), ['name' => 'Sample Mining', 'default_currency' => 'USD', 'workspace_id' => $foreign->id])
        ->assertSessionHasErrors('workspace_id');
    $this->patch(route('erp.settings.branding.update'), ['name' => 'Sample Mining', 'default_currency' => 'USD', 'workspace_id' => $this->workspace->id])
        ->assertSessionHasNoErrors();
    expect($this->company->fresh()->workspace_id)->toBe($this->workspace->id);
});
