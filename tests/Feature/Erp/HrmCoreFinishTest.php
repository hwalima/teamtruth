<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeeDocument;
use App\Modules\Hrm\Models\JobDescription;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\Position;
use App\Modules\Hrm\Models\PublicHoliday;
use App\Modules\Hrm\Notifications\HrExpiryAlertNotification;
use App\Modules\Hrm\Services\ExpiryAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);
});

function hrMember(Company $company, string $slug, string $name = 'Alex Sample'): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

function hrEmployee(string $number, string $first, ?int $departmentId = null, ?int $userId = null): Employee
{
    return Employee::create([
        'employee_number' => $number, 'first_name' => $first, 'last_name' => 'Sample',
        'status' => 'active', 'hire_date' => '2025-01-06', 'department_id' => $departmentId, 'user_id' => $userId,
    ]);
}

function hrActing($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

test('job descriptions move from draft to published, and a new version archives the old one', function () {
    $hr = hrMember($this->company, 'hr-manager');
    $position = Position::create(['name' => 'Site Engineer', 'code' => 'ENG', 'is_active' => true, 'department_id' => Department::create(['name' => 'Plant', 'code' => 'PLT'])->id]);

    hrActing($this, $hr)->get(route('erp.hrm.organization.job-descriptions.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Organization/JobDescriptions/Index')->where('canManage', true));

    $this->post(route('erp.hrm.organization.job-descriptions.store'), [
        'position_id' => $position->id, 'purpose' => 'Keep the plant running', 'key_duties' => "- Inspect the plant\n- Write reports\n",
    ])->assertSessionHasNoErrors();
    $first = JobDescription::query()->firstOrFail();
    expect($first->status)->toBe('draft')->and($first->version)->toBe(1)->and($first->key_duties)->toBe(['Inspect the plant', 'Write reports']);

    // Only one draft per position at a time.
    $this->post(route('erp.hrm.organization.job-descriptions.store'), ['position_id' => $position->id, 'purpose' => 'Again'])->assertSessionHasErrors('record');

    $this->put(route('erp.hrm.organization.job-descriptions.update', $first), ['purpose' => 'Keep the plant safe and running'])->assertSessionHasNoErrors();
    $this->post(route('erp.hrm.organization.job-descriptions.publish', $first))->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('published');

    // Published versions are locked.
    $this->put(route('erp.hrm.organization.job-descriptions.update', $first), ['purpose' => 'Changed'])->assertSessionHasErrors('record');
    $this->delete(route('erp.hrm.organization.job-descriptions.destroy', $first))->assertSessionHasErrors('record');

    $this->post(route('erp.hrm.organization.job-descriptions.revise', $first))->assertSessionHasNoErrors();
    $second = JobDescription::query()->where('version', 2)->firstOrFail();
    expect($second->status)->toBe('draft')->and($second->purpose)->toBe('Keep the plant safe and running');

    $this->post(route('erp.hrm.organization.job-descriptions.publish', $second))->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('archived')->and($second->fresh()->status)->toBe('published');

    $this->get(route('erp.hrm.organization.job-descriptions.pdf', $second))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('staff without the position permission cannot change job descriptions', function () {
    $member = hrMember($this->company, 'member');
    $position = Position::create(['name' => 'Clerk', 'code' => 'CLK', 'is_active' => true, 'department_id' => Department::create(['name' => 'Office', 'code' => 'OFF'])->id]);

    hrActing($this, $member)->post(route('erp.hrm.organization.job-descriptions.store'), ['position_id' => $position->id, 'purpose' => 'x'])->assertForbidden();
    expect(JobDescription::query()->count())->toBe(0);
});

test('the leave calendar shows HR everyone and staff only their own department', function () {
    $this->travelTo(CarbonImmutable::parse('2026-03-10 09:00'));
    $mine = Department::create(['name' => 'Plant', 'code' => 'PLT', 'is_active' => true]);
    $other = Department::create(['name' => 'Finance', 'code' => 'FIN', 'is_active' => true]);
    $hr = hrMember($this->company, 'hr-manager', 'Hana HR');
    $staff = hrMember($this->company, 'member', 'Sam Staff');
    $sam = hrEmployee('E1', 'Sam', $mine->id, $staff->id);
    $pat = hrEmployee('E2', 'Pat', $mine->id);
    $fin = hrEmployee('E3', 'Fin', $other->id);
    $type = LeaveType::create(['name' => 'Annual', 'code' => 'AL', 'accrual_type' => 'yearly', 'accrual_rate' => 22, 'color' => '#22c55e']);
    foreach ([[$sam, 'approved'], [$pat, 'submitted'], [$fin, 'approved']] as [$employee, $status]) {
        LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2026-03-09', 'end_date' => '2026-03-11', 'total_days' => 3, 'reason' => 'Rest', 'status' => $status]);
    }
    LeaveRequest::create(['employee_id' => $fin->id, 'leave_type_id' => $type->id, 'start_date' => '2026-03-16', 'end_date' => '2026-03-16', 'total_days' => 1, 'reason' => 'Rest', 'status' => 'rejected']);
    PublicHoliday::create(['name' => 'Sample Day', 'date' => '2026-03-12', 'is_recurring' => false]);

    hrActing($this, $hr)->get(route('erp.hrm.leave.calendar', ['date' => '2026-03']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Leave/Calendar')
        ->where('scope', 'all')->has('entries', 3)->has('holidays', 1)->has('awayToday', 2)
        ->where('range.start', '2026-02-23')->where('range.end', '2026-04-05'));

    hrActing($this, $hr)->get(route('erp.hrm.leave.calendar', ['date' => '2026-03', 'department_id' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1));

    $pdf = hrActing($this, $hr)->get(route('erp.hrm.leave.calendar.pdf', ['date' => '2026-03']));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->headers->get('Content-Disposition'))->toContain('leave-calendar-2026-03.pdf')
        ->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

    $this->flushSession();
    hrActing($this, $staff)->get(route('erp.hrm.leave.calendar.pdf', ['view' => 'week', 'date' => '2026-03-11']))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    hrActing($this, $staff)->get(route('erp.hrm.leave.calendar', ['view' => 'week', 'date' => '2026-03-11']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('scope', 'department')->has('entries', 2)
        ->where('range.start', '2026-03-09')->where('range.end', '2026-03-15'));
});

test('expiring documents and ending contracts are reported once to the people who handle them', function () {
    Notification::fake();
    $hr = hrMember($this->company, 'hr-manager', 'Hana HR');
    $staff = hrMember($this->company, 'member', 'Sam Staff');
    $today = CarbonImmutable::parse('2026-12-01');
    $employee = hrEmployee('E1', 'Rudo');

    $soon = EmployeeDocument::create(['employee_id' => $employee->id, 'document_type' => 'id_copy', 'file_path' => 'hrm/documents/sample.pdf', 'title' => 'Passport', 'expiry_date' => '2026-12-20', 'alert_before_days' => 30]);
    EmployeeDocument::create(['employee_id' => $employee->id, 'document_type' => 'id_copy', 'file_path' => 'hrm/documents/sample.pdf', 'title' => 'Work permit', 'expiry_date' => '2027-06-01', 'alert_before_days' => 30]);
    $ending = Contract::create(['employee_id' => $employee->id, 'contract_type' => 'fixed_term', 'start_date' => '2026-01-01', 'end_date' => '2026-12-15', 'basic_salary' => 1000, 'currency_code' => 'USD', 'pay_frequency' => 'monthly', 'status' => 'active']);
    Contract::create(['employee_id' => $employee->id, 'contract_type' => 'fixed_term', 'start_date' => '2026-01-01', 'end_date' => '2027-12-31', 'basic_salary' => 1000, 'currency_code' => 'USD', 'pay_frequency' => 'monthly', 'status' => 'active']);

    $result = app(ExpiryAlertService::class)->run($this->company, $today);
    expect($result)->toBe(['documents' => 1, 'contracts' => 1, 'recipients' => 1]);

    Notification::assertSentTo($hr, HrExpiryAlertNotification::class, fn ($n) => count($n->documents) === 1 && count($n->contracts) === 1
        && str_contains($n->documents[0]['text'], 'Passport expires on 20 Dec 2026 (in 19 days)'));
    Notification::assertNotSentTo($staff, HrExpiryAlertNotification::class);
    expect($soon->fresh()->is_expired_alert_sent)->toBeTrue()->and($ending->fresh()->end_alert_sent_at)->not->toBeNull();

    // Nothing is sent twice.
    expect(app(ExpiryAlertService::class)->run($this->company, $today))->toBe(['documents' => 0, 'contracts' => 0, 'recipients' => 0]);

    // A renewed document or contract that still falls inside the window is reported again.
    $soon->update(['expiry_date' => '2026-12-28']);
    $ending->update(['end_date' => '2026-12-31']);
    expect($soon->fresh()->is_expired_alert_sent)->toBeFalse()->and($ending->fresh()->end_alert_sent_at)->toBeNull();
    expect(app(ExpiryAlertService::class)->run($this->company, $today)['documents'])->toBe(1);
});

test('the daily command runs the alerts for every active company and is scheduled', function () {
    Notification::fake();
    hrMember($this->company, 'hr-manager');
    $employee = hrEmployee('E1', 'Rudo');
    EmployeeDocument::create(['employee_id' => $employee->id, 'document_type' => 'id_copy', 'file_path' => 'hrm/documents/sample.pdf', 'title' => 'Passport', 'expiry_date' => now()->addDays(5)->toDateString(), 'alert_before_days' => 30]);

    $this->artisan('hrm:expiry-alerts')->expectsOutputToContain('Sample Mining: 1 document(s), 0 contract(s), 1 person(s) told')->assertSuccessful();

    $events = collect(app(Schedule::class)->events());
    expect($events->contains(fn ($e) => str_contains($e->command, 'hrm:expiry-alerts') && $e->expression === '0 7 * * *' && $e->timezone === 'Africa/Harare'))->toBeTrue();
});
