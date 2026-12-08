<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\JobDescription;
use App\Modules\Hrm\Models\JobDescriptionAcknowledgement;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\Position;
use App\Modules\Hrm\Models\PublicHoliday;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->company = Company::create(['code' => 'LCV', 'name' => 'Sample Mining', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);
});

function coverMember(Company $company, string $slug, string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

function coverEmployee(string $number, string $first, ?int $departmentId, array $extra = []): Employee
{
    return Employee::create([
        'employee_number' => $number, 'first_name' => $first, 'last_name' => 'Sample',
        'status' => 'active', 'hire_date' => '2025-01-06', 'department_id' => $departmentId, ...$extra,
    ]);
}

test('the leave calendar warns about clashes and short staffing on working days', function () {
    $hr = coverMember($this->company, 'hr-manager', 'Hana HR');
    $plant = Department::create(['name' => 'Plant', 'code' => 'PLT', 'min_staff' => 3]);
    $office = Department::create(['name' => 'Office', 'code' => 'OFF']);
    $p = collect(['Ann', 'Ben', 'Cal', 'Dee'])->map(fn ($n, $i) => coverEmployee("P{$i}", $n, $plant->id));
    $o = collect(['Eve', 'Fay', 'Gus'])->map(fn ($n, $i) => coverEmployee("O{$i}", $n, $office->id));
    coverEmployee('P9', 'Gone', $plant->id, ['status' => 'terminated']); // not counted as staff
    $type = LeaveType::create(['name' => 'Annual', 'code' => 'AL', 'accrual_type' => 'yearly', 'accrual_rate' => 22]);
    $leave = fn (Employee $e, string $from, string $to, string $status = 'approved') => LeaveRequest::create([
        'employee_id' => $e->id, 'leave_type_id' => $type->id, 'start_date' => $from, 'end_date' => $to, 'total_days' => 1, 'reason' => 'Rest', 'status' => $status,
    ]);
    PublicHoliday::create(['name' => 'Sample Day', 'date' => '2026-03-11', 'is_recurring' => false]);

    // Plant has 4 staff and needs 3: two away on Tue 10 Mar leaves 2 (short).
    $leave($p[0], '2026-03-09', '2026-03-13');
    $leave($p[1], '2026-03-10', '2026-03-10', 'submitted');
    // Office has no minimum: two away on Mon 9 Mar is a clash.
    $leave($o[0], '2026-03-09', '2026-03-09');
    $leave($o[1], '2026-03-09', '2026-03-09');
    // Weekend and public holiday overlaps are ignored; rejected leave does not count.
    $leave($o[0], '2026-03-14', '2026-03-15');
    $leave($o[1], '2026-03-14', '2026-03-15');
    $leave($p[2], '2026-03-11', '2026-03-11');
    $leave($p[3], '2026-03-12', '2026-03-12', 'rejected');

    $this->actingAs($hr)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.hrm.leave.calendar', ['date' => '2026-03-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Leave/Calendar')
            ->has('warnings', 2)
            ->where('warnings.0.date', '2026-03-09')->where('warnings.0.kind', 'clash')->where('warnings.0.department', 'Office')
            ->where('warnings.1.date', '2026-03-10')->where('warnings.1.kind', 'short')->where('warnings.1.left', 2)
            ->where('warnings.1.staff', 4)->where('warnings.1.minimum', 3)
            ->where('warnings.1.away.1.pending', true));

    // Filtered to Office, only its clash shows.
    $this->get(route('erp.hrm.leave.calendar', ['date' => '2026-03-01', 'department_id' => $office->id]))
        ->assertInertia(fn (Assert $page) => $page->has('warnings', 1)->where('warnings.0.department', 'Office'));

    // The approver sees the cover problem on the pending request.
    $pending = LeaveRequest::query()->where('status', 'submitted')->firstOrFail();
    $director = coverMember($this->company, 'director', 'Dana Director');
    $this->actingAs($director)->get(route('erp.hrm.leave.requests.show', $pending))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canApprove', true)->where('cover.department', 'Plant')->where('cover.minimum', 3)
            ->has('cover.short', 1)->where('cover.short.0.date', '2026-03-10')
            ->has('cover.overlaps', 1)->where('cover.overlaps.0.name', 'Ann Sample'));

    // The minimum is set on the department form.
    $this->actingAs($hr)->put(route('erp.hrm.organization.departments.update', $office), ['code' => 'OFF', 'name' => 'Office', 'min_staff' => 2, 'is_active' => true])
        ->assertSessionHasNoErrors();
    expect($office->fresh()->min_staff)->toBe(2);
});

test('staff read and confirm their current job description, and HR sees who has', function () {
    $hr = coverMember($this->company, 'hr-manager', 'Hana HR');
    $staff = coverMember($this->company, 'member', 'Sam Staff');
    $plant = Department::create(['name' => 'Plant', 'code' => 'PLT']);
    $position = Position::create(['name' => 'Site Engineer', 'code' => 'ENG', 'is_active' => true, 'department_id' => $plant->id]);
    $other = Position::create(['name' => 'Clerk', 'code' => 'CLK', 'is_active' => true, 'department_id' => $plant->id]);
    $sam = coverEmployee('E1', 'Sam', null, ['position_id' => $position->id, 'user_id' => $staff->id]);
    coverEmployee('E2', 'Tia', null, ['position_id' => $position->id]);
    $jd = JobDescription::create(['position_id' => $position->id, 'version' => 1, 'purpose' => 'Keep the plant running', 'key_duties' => ['Inspect'], 'status' => 'published', 'published_at' => now()->subDay()]);
    $clerk = JobDescription::create(['position_id' => $other->id, 'version' => 1, 'purpose' => 'File things', 'status' => 'published', 'published_at' => now()->subDay()]);

    $this->actingAs($staff)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.hrm.self-service.index'))
        ->assertInertia(fn (Assert $page) => $page->where('myRecords.jobDescription.id', $jd->id)->where('myRecords.jobDescription.acknowledged_at', null));
    $this->get(route('erp.hrm.self-service.job-description'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/SelfService/JobDescription')->where('jobDescription.id', $jd->id));

    $this->get(route('erp.hrm.self-service.job-description.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Someone else's job description cannot be confirmed.
    $this->post(route('erp.hrm.self-service.job-description.acknowledge', $clerk))->assertSessionHasErrors('record');

    $this->post(route('erp.hrm.self-service.job-description.acknowledge', $jd))->assertSessionHasNoErrors();
    $this->post(route('erp.hrm.self-service.job-description.acknowledge', $jd))->assertSessionHasNoErrors(); // twice is harmless
    expect(JobDescriptionAcknowledgement::query()->where('employee_id', $sam->id)->count())->toBe(1);
    $this->get(route('erp.hrm.self-service.job-description'))
        ->assertInertia(fn (Assert $page) => $page->whereNot('acknowledgedAt', null));

    $this->actingAs($hr)->get(route('erp.hrm.organization.job-descriptions.index'))
        ->assertInertia(fn (Assert $page) => $page->where('descriptions.data', fn ($rows) => collect($rows)->firstWhere('id', $jd->id)['acknowledgement'] === [
            'staff' => 2, 'confirmed' => 1, 'waiting' => ['Tia Sample'],
        ]));
});
