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

test('weekly timesheets can no longer be saved; attendance replaces them', function () {
    tsActing($this, $this->samUser)->put(route('erp.hrm.timesheets.save'), tsWeek($this, ['submit' => true]))
        ->assertRedirect(route('erp.hrm.attendance.mine'))
        ->assertSessionHas('error');

    expect(Timesheet::query()->count())->toBe(0);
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
