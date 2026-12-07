<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Http\Controllers\IclockController;
use App\Modules\Hrm\Models\AttendanceDevice;
use App\Modules\Hrm\Models\AttendanceDeviceCommand;
use App\Modules\Hrm\Models\AttendancePunch;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\PublicHoliday;
use App\Modules\Hrm\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);

    $this->owner = atMember($this->company, 'owner', 'Olivia Owner');
    $this->moUser = atMember($this->company, 'member', 'Mo Manager');
    $this->samUser = atMember($this->company, 'member', 'Sam Staff');
    $this->mo = atEmployee('E1', 'Mo', $this->moUser->id, null, '101');
    $this->sam = atEmployee('E2', 'Sam', $this->samUser->id, $this->mo->id, '102');
    $this->pat = atEmployee('E3', 'Pat', null, null, '103');

    $this->shift = WorkSchedule::create(['name' => 'Office', 'start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60,
        'grace_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5], 'is_default' => true]);
    $this->device = AttendanceDevice::create(['name' => 'Main gate', 'serial_number' => 'SAMPLE0001', 'is_active' => true]);

    // Wednesday 2 December 2026, 15:00 in Harare.
    $this->travelTo(Carbon::parse('2026-12-02 13:00:00', 'UTC'));
});

function atMember(Company $company, string $slug, string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

function atEmployee(string $number, string $first, ?int $userId, ?int $managerId, ?string $clockId): Employee
{
    return Employee::create([
        'employee_number' => $number, 'clock_id' => $clockId, 'first_name' => $first, 'last_name' => 'Sample',
        'status' => 'active', 'hire_date' => '2025-01-06', 'user_id' => $userId, 'line_manager_id' => $managerId,
    ]);
}

function atActing($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

function atPush($test, string $serial, string $body)
{
    return $test->call('POST', "/iclock/cdata?SN={$serial}&table=ATTLOG&Stamp=1", [], [], [], ['CONTENT_TYPE' => 'text/plain'], $body);
}

test('a registered terminal gets its settings and its punches are filed once', function () {
    $this->get('/iclock/cdata?SN=SAMPLE0001&options=all')
        ->assertOk()
        ->assertSee('GET OPTION FROM: SAMPLE0001', false)
        ->assertSee('Realtime=1', false);

    $body = "102\t2026-12-02 07:58:10\t0\t15\t0\t0\n102\t2026-12-02 12:01:00\t1\t15\t0\t0\n999\t2026-12-02 08:05:00\t0\t1\n";
    atPush($this, 'SAMPLE0001', $body)->assertOk()->assertSee('OK: 3', false);
    atPush($this, 'SAMPLE0001', $body)->assertOk();

    expect(AttendancePunch::query()->count())->toBe(3)
        ->and(AttendancePunch::query()->where('employee_id', $this->sam->id)->count())->toBe(2)
        ->and(AttendancePunch::query()->whereNull('employee_id')->value('clock_id'))->toBe('999')
        ->and(AttendancePunch::query()->first()->company_id)->toBe($this->company->id)
        ->and($this->device->fresh()->last_seen_at)->not->toBeNull();

    $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertOk()->assertSee('OK', false);
});

test('an unknown terminal is noted but nothing it sends is kept', function () {
    atPush($this, 'STRANGER9', "102\t2026-12-02 07:58:10\t0\t15\n")->assertOk();

    expect(AttendancePunch::query()->count())->toBe(0)
        ->and(Cache::get(IclockController::UNKNOWN_CACHE_KEY))->toHaveKey('STRANGER9');

    atActing($this, $this->owner)->get(route('erp.hrm.attendance.setup'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Attendance/Setup')
            ->where('unknownDevices.0.serial_number', 'STRANGER9'));
});

test('clock ids cannot be changed once given; HR only sets the shift', function () {
    atActing($this, $this->owner)->put(route('erp.hrm.attendance.staff.update', $this->pat), ['clock_id' => '555', 'work_schedule_id' => $this->shift->id])
        ->assertSessionHasNoErrors();

    expect($this->pat->fresh()->clock_id)->toBe('103')
        ->and($this->pat->fresh()->work_schedule_id)->toBe($this->shift->id);

    $this->pat->fresh()->forceFill(['clock_id' => '999'])->save();
    expect($this->pat->fresh()->clock_id)->toBe('103');
});

test('the day board works out late, absent, at work and on leave', function () {
    $type = LeaveType::create(['name' => 'Annual', 'code' => 'AL', 'accrual_type' => 'yearly', 'accrual_rate' => 22]);
    LeaveRequest::create(['employee_id' => $this->mo->id, 'leave_type_id' => $type->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-03', 'total_days' => 3, 'reason' => 'Rest', 'status' => 'approved']);
    atPush($this, 'SAMPLE0001', "102\t2026-12-02 08:25:00\t0\t15\n")->assertOk();

    atActing($this, $this->owner)->get(route('erp.hrm.attendance.board'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Attendance/Board')
            ->where('date', '2026-12-02')
            ->where('counts.leave', 1)
            ->where('counts.at_work', 1)
            ->where('counts.absent', 1)
            ->where('rows', fn ($rows) => collect($rows)->firstWhere('employee.first_name', 'Sam')['day']['late_minutes'] === 25));
});

test('a full day counts hours after the break, overtime, early leaving and holidays', function () {
    PublicHoliday::create(['name' => 'Sample Day', 'date' => '2026-11-27', 'is_recurring' => false]);
    atPush($this, 'SAMPLE0001', implode("\n", [
        "102\t2026-11-30 07:55:00\t0\t15",   // Monday: on time, stays late
        "102\t2026-11-30 12:30:00\t2\t15",
        "102\t2026-11-30 18:00:00\t1\t15",
        "102\t2026-12-01 08:00:00\t0\t15",   // Tuesday: leaves early
        "102\t2026-12-01 15:00:00\t1\t15",
        "102\t2026-11-27 09:00:00\t0\t15",   // holiday: all time is overtime
        "102\t2026-11-27 11:00:00\t1\t15",
    ]))->assertOk();

    atActing($this, $this->samUser)->get(route('erp.hrm.attendance.mine', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Attendance/Person')
            ->where('own', true)
            ->where('days', fn ($days) => ($mon = collect($days)->firstWhere('date', '2026-11-30'))
                && $mon['status'] === 'present' && $mon['in'] === '07:55' && $mon['out'] === '18:00'
                && $mon['worked_minutes'] === 545 && $mon['overtime_minutes'] === 65 && $mon['late_minutes'] === 0
                && ($hol = collect($days)->firstWhere('date', '2026-11-27'))
                && $hol['note'] === 'Sample Day' && $hol['overtime_minutes'] === 120 && $hol['scheduled'] === false));

    atActing($this, $this->samUser)->get(route('erp.hrm.attendance.mine'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('days', fn ($days) => ($tue = collect($days)->firstWhere('date', '2026-12-01'))
                && $tue['early_minutes'] === 120 && $tue['worked_minutes'] === 360)
            ->where('canFix', false));
});

test('only a manager or HR may add or void a punch, never on their own record', function () {
    $punch = ['date' => '2026-12-01', 'time' => '17:05', 'reason' => 'Terminal was offline'];

    atActing($this, $this->samUser)->post(route('erp.hrm.attendance.punches.store', $this->sam), $punch)->assertForbidden();
    atActing($this, $this->samUser)->get(route('erp.hrm.attendance.board'))->assertForbidden();
    atActing($this, $this->moUser)->get(route('erp.hrm.attendance.show', $this->pat))->assertForbidden();

    atActing($this, $this->moUser)->post(route('erp.hrm.attendance.punches.store', $this->sam), $punch)->assertSessionHasNoErrors();
    $added = AttendancePunch::query()->where('employee_id', $this->sam->id)->firstOrFail();
    expect($added->source)->toBe('manual')->and($added->note)->toBe('Terminal was offline')->and($added->created_by)->toBe($this->moUser->id);

    atActing($this, $this->moUser)->post(route('erp.hrm.attendance.punches.store', $this->sam), [...$punch, 'date' => '2026-12-03'])
        ->assertSessionHasErrors('date');
    atActing($this, $this->moUser)->post(route('erp.hrm.attendance.punches.store', $this->sam), [...$punch, 'reason' => ''])
        ->assertSessionHasErrors('reason');

    atActing($this, $this->samUser)->post(route('erp.hrm.attendance.punches.void', $added), ['reason' => 'Not me'])->assertForbidden();
    atActing($this, $this->owner)->post(route('erp.hrm.attendance.punches.void', $added), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();
    expect($added->fresh()->voided_by)->toBe($this->owner->id)
        ->and(AttendancePunch::query()->counted()->count())->toBe(0);
});

test('HR sets up shifts and terminals; staff cannot', function () {
    atActing($this, $this->samUser)->get(route('erp.hrm.attendance.setup'))->assertForbidden();

    atActing($this, $this->owner)->post(route('erp.hrm.attendance.shifts.store'), [
        'name' => 'Plant', 'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30, 'grace_minutes' => 5,
        'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
    ])->assertSessionHasNoErrors();
    expect(WorkSchedule::query()->where('is_default', true)->value('name'))->toBe('Plant');

    $this->post(route('erp.hrm.attendance.shifts.store'), ['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00',
        'break_minutes' => 30, 'grace_minutes' => 5, 'work_days' => [1]])->assertSessionHasErrors('end_time');

    $this->post(route('erp.hrm.attendance.devices.store'), ['name' => 'Workshop', 'serial_number' => 'SAMPLE0002', 'is_active' => true])
        ->assertSessionHasNoErrors();
    $this->post(route('erp.hrm.attendance.devices.store'), ['name' => 'Copy', 'serial_number' => 'SAMPLE0001'])
        ->assertSessionHasErrors('serial_number');

    $this->get(route('erp.hrm.attendance.report', ['from' => '2026-11-01', 'to' => '2026-11-30', 'export' => 'csv']))
        ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

test('new staff get the next free clock id, skipping numbers already seen on a terminal', function () {
    atPush($this, 'SAMPLE0001', "104\t2026-12-02 08:00:00\t0\t15\n")->assertOk();

    $new = atEmployee('E4', 'Ana', null, null, null);
    $kept = atEmployee('E5', 'Ben', null, null, '777');

    expect($new->clock_id)->toBe('105')
        ->and($kept->clock_id)->toBe('777')
        ->and(Employee::nextClockId($this->company->id))->toBe('778');
});

test('HR can give everyone without a clock id the next free numbers; leavers are skipped', function () {
    $a = atEmployee('E6', 'Cy', null, null, '120');
    $b = atEmployee('E7', 'Di', null, null, '121');
    $gone = atEmployee('E8', 'Ed', null, null, '122');
    Employee::query()->whereKey([$a->id, $b->id, $gone->id])->update(['clock_id' => null]);
    $gone->forceFill(['status' => 'terminated'])->saveQuietly();

    atActing($this, $this->moUser)->post(route('erp.hrm.attendance.staff.clock-ids'))->assertForbidden();
    atActing($this, $this->owner)->post(route('erp.hrm.attendance.staff.clock-ids'))->assertSessionHas('success');

    expect($a->fresh()->clock_id)->toBe('104')
        ->and($b->fresh()->clock_id)->toBe('105')
        ->and($gone->fresh()->clock_id)->toBeNull();
});

test('the deploy step fills in missing clock ids in staff-number order', function () {
    atPush($this, 'SAMPLE0001', "105\t2026-12-02 08:00:00\t0\t15\n")->assertOk();
    $a = atEmployee('E9', 'Fi', null, null, '130');
    $b = atEmployee('E10', 'Gus', null, null, '131');
    Employee::query()->whereKey([$a->id, $b->id, $this->pat->id])->update(['clock_id' => null]);

    (require base_path('app/Modules/Hrm/Database/Migrations/2026_12_03_000002_assign_hrm_clock_ids.php'))->up();

    // Highest kept is 102; 105 has punches, so: E10 → 103, E3 → 104, E9 → 106.
    expect($b->fresh()->clock_id)->toBe('103')
        ->and($this->pat->fresh()->clock_id)->toBe('104')
        ->and($a->fresh()->clock_id)->toBe('106');
});

test('HR sends staff names and clock ids to a terminal; it fetches them once and reports back', function () {
    $this->pat->forceFill(['status' => 'terminated'])->saveQuietly();

    atActing($this, $this->samUser)->post(route('erp.hrm.attendance.devices.push-staff', $this->device))->assertForbidden();
    atActing($this, $this->owner)->post(route('erp.hrm.attendance.devices.push-staff', $this->device))->assertSessionHas('success');
    atActing($this, $this->owner)->post(route('erp.hrm.attendance.devices.push-staff', $this->device));

    $commands = AttendanceDeviceCommand::query()->orderBy('id')->get();
    expect($commands)->toHaveCount(2)
        ->and($commands->pluck('status')->unique()->all())->toBe(['pending']);

    $first = $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertOk()->getContent();
    expect($first)->toContain("C:{$commands[0]->id}:DATA UPDATE USERINFO PIN=101\tName=Mo Sample")
        ->and($first)->toContain("PIN=102\tName=Sam Sample")
        ->and($first)->not->toContain('PIN=103');
    $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertOk()->assertSee('OK', false);

    $this->call('POST', '/iclock/devicecmd?SN=SAMPLE0001', [], [], [], ['CONTENT_TYPE' => 'text/plain'],
        "ID={$commands[0]->id}&Return=0&CMD=DATA\nID={$commands[1]->id}&Return=-1&CMD=DATA\n")->assertOk();

    expect($commands[0]->fresh()->status)->toBe('done')
        ->and($commands[1]->fresh()->status)->toBe('failed')
        ->and($commands[1]->fresh()->return_code)->toBe(-1);

    atActing($this, $this->owner)->get(route('erp.hrm.attendance.setup'))
        ->assertInertia(fn (Assert $page) => $page->where('devices.0.commands_done', 1)->where('devices.0.commands_failed', 1));
});

test('new starters and name changes go to the terminals by themselves; unanswered commands are retried, then given up', function () {
    $off = AttendanceDevice::create(['name' => 'Old gate', 'serial_number' => 'SAMPLE0009', 'is_active' => false]);
    $ana = atEmployee('E4', 'Ana', null, null, null);

    $waiting = AttendanceDeviceCommand::query()->where('employee_id', $ana->id)->get();
    expect($waiting)->toHaveCount(1)
        ->and($waiting[0]->device_id)->toBe($this->device->id)
        ->and($waiting[0]->command)->toBe("DATA UPDATE USERINFO PIN=104\tName=Ana Sample");

    $ana->update(['last_name' => 'Zoë-Marié Sample-Longsurname']);
    $waiting = AttendanceDeviceCommand::query()->where('employee_id', $ana->id)->get();
    expect($waiting)->toHaveCount(1)
        ->and($waiting[0]->command)->toBe("DATA UPDATE USERINFO PIN=104\tName=Ana Zoe-Marie Sample-Lon");

    $ana->update(['personal_phone' => '+263000000000']);
    expect(AttendanceDeviceCommand::query()->count())->toBe(1)
        ->and(AttendanceDeviceCommand::query()->where('device_id', $off->id)->exists())->toBeFalse();

    $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertSee('PIN=104', false);
    $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertSee('OK', false);
    foreach ([2, 3] as $attempt) {
        $this->travel(11)->minutes();
        $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertSee('PIN=104', false);
        expect(AttendanceDeviceCommand::withoutGlobalScopes()->find($waiting[0]->id)->attempts)->toBe($attempt);
    }
    $this->travel(11)->minutes();
    $this->get('/iclock/getrequest?SN=SAMPLE0001')->assertSee('OK', false);
    expect(AttendanceDeviceCommand::withoutGlobalScopes()->find($waiting[0]->id)->status)->toBe('failed');
});
