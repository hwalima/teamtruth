<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Modules\Hrm\Models\AttendanceDevice;
use App\Modules\Hrm\Models\AttendanceDeviceCommand;
use App\Modules\Hrm\Models\AttendancePunch;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Timesheet;
use App\Modules\Hrm\Models\WorkSchedule;
use App\Modules\Hrm\Services\AttendanceService;
use App\Modules\Hrm\Services\TimesheetService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Clock-in / clock-out attendance under People & HR.
 *
 * Everyone with attendance access sees their own month. Line managers see
 * their direct reports, and anyone who may approve or manage attendance sees
 * the whole company. Missed punches are added, and wrong ones voided, by HR or
 * the person's manager, never by the person themselves, always with a reason.
 */
class AttendanceController extends HrmController
{
    public function __construct(private AttendanceService $attendance, private TimesheetService $team) {}

    /** Who was in on one day. */
    public function board(Request $request): Response
    {
        abort_unless($this->seesTeam($request), 403);
        $filters = $request->only(['date', 'department_id', 'status', 'search']);
        $day = $this->date($filters['date'] ?? null) ?? $this->attendance->today();

        $employees = $this->employees($request, $filters)->get();
        $days = $this->attendance->days($employees, $day, $day);
        $rows = $employees->map(fn (Employee $e) => [
            'employee' => $this->person($e),
            'day' => $days[$e->id][$day->toDateString()],
        ]);
        $counts = $rows->countBy(fn ($row) => $row['day']['status']);
        $lateCount = $rows->filter(fn ($row) => $row['day']['late_minutes'] > 0)->count();
        if ($filters['status'] ?? null) {
            $rows = $rows->filter(fn ($row) => $row['day']['status'] === $filters['status'] || ($filters['status'] === 'in' && $row['day']['punches'] > 0));
        }

        return Inertia::render('Erp/Hrm/Attendance/Board', [
            'company' => $this->company(),
            'date' => $day->toDateString(),
            'today' => $this->attendance->today()->toDateString(),
            'rows' => $rows->values(),
            'counts' => $counts,
            'total' => $employees->count(),
            'lateCount' => $lateCount,
            'filters' => $filters,
            'statusOptions' => AttendanceService::STATUSES,
            'departments' => $this->seesAll() ? Department::query()->orderBy('name')->get(['id', 'name']) : [],
            'canSetup' => $this->allowsErpPermission('erp.hrm.timesheet.manage'),
            'hasDevices' => AttendanceDevice::query()->exists(),
            'hasSchedule' => WorkSchedule::query()->exists(),
        ]);
    }

    /** Totals per person over a period, on screen or as a CSV file. */
    public function report(Request $request): Response|StreamedResponse
    {
        abort_unless($this->seesTeam($request), 403);
        $filters = $request->only(['from', 'to', 'department_id', 'search']);
        $today = $this->attendance->today();
        $from = $this->date($filters['from'] ?? null) ?? $today->startOfMonth();
        $to = $this->date($filters['to'] ?? null) ?? $today;
        if ($to->lessThan($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 92) {
            $to = $from->addDays(92);
        }

        $employees = $this->employees($request, $filters)->get();
        $days = $this->attendance->days($employees, $from, $to);
        $rows = $employees->map(fn (Employee $e) => [
            'employee' => $this->person($e),
            'totals' => $this->attendance->summarize($days[$e->id] ?? []),
        ])->values();

        if ($request->query('export') === 'csv') {
            return $this->csv($rows->all(), $from, $to);
        }

        return Inertia::render('Erp/Hrm/Attendance/Report', [
            'company' => $this->company(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'rows' => $rows,
            'filters' => $filters,
            'departments' => $this->seesAll() ? Department::query()->orderBy('name')->get(['id', 'name']) : [],
            'hasOldTimesheets' => Timesheet::query()->exists(),
        ]);
    }

    public function mine(Request $request): Response
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();

        return $this->month($request, $employee, true);
    }

    public function show(Request $request, Employee $employee): Response|RedirectResponse
    {
        if ($employee->user_id !== null && (int) $employee->user_id === (int) $request->user()->id) {
            return redirect()->route('erp.hrm.attendance.mine', $request->only('month'));
        }
        abort_unless($this->canSee($request, $employee), 403);

        return $this->month($request, $employee, false);
    }

    public function storePunch(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($this->canFix($request, $employee), 403);
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d|before_or_equal:'.$this->attendance->today()->toDateString(),
            'time' => 'required|date_format:H:i',
            'reason' => 'required|string|min:3|max:500',
        ]);
        $at = CarbonImmutable::parse($data['date'].' '.$data['time']);
        if ($at->greaterThan($this->attendance->now())) {
            return back()->withErrors(['time' => 'A punch cannot be in the future.']);
        }

        $this->attendance->addPunch($request->user(), $employee, $at, $data['reason']);

        return back()->with('success', 'Punch added.');
    }

    public function voidPunch(Request $request, AttendancePunch $punch): RedirectResponse
    {
        $punch->loadMissing('employee');
        abort_unless($punch->employee && $this->canFix($request, $punch->employee), 403);
        abort_if($punch->voided_at !== null, 422, 'This punch is already voided.');
        $data = $request->validate(['reason' => 'required|string|min:3|max:500']);

        $this->attendance->voidPunch($request->user(), $punch, $data['reason']);

        return back()->with('success', 'Punch voided.');
    }

    /** Terminals, shifts and staff clock IDs. */
    public function setup(Request $request): Response
    {
        $schedules = WorkSchedule::query()->withCount('employees')->orderByDesc('is_default')->orderBy('name')->get();
        $known = AttendanceDevice::withoutGlobalScopes()->pluck('serial_number')->all();
        $unknown = collect(Cache::get(IclockController::UNKNOWN_CACHE_KEY, []))
            ->filter(fn ($row) => ! in_array($row['serial_number'], $known, true) || $row['inactive'])
            ->values();

        $unmatched = AttendancePunch::query()->whereNull('employee_id')->counted()
            ->select('clock_id', DB::raw('count(*) as punches'), DB::raw('max(punched_at) as last_punch'))
            ->groupBy('clock_id')->orderByDesc('last_punch')->limit(50)->get();

        $staff = Employee::query()->active()
            ->with('department:id,name')
            ->when($request->query('search'), fn ($q, $s) => $this->search($q, $s))
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'employee_number', 'clock_id', 'first_name', 'middle_name', 'last_name', 'department_id', 'work_schedule_id']);

        return Inertia::render('Erp/Hrm/Attendance/Setup', [
            'company' => $this->company(),
            'devices' => AttendanceDevice::query()->withCount([
                'punches',
                'commands as commands_waiting' => fn ($q) => $q->whereIn('status', [AttendanceDeviceCommand::PENDING, AttendanceDeviceCommand::SENT]),
                'commands as commands_done' => fn ($q) => $q->where('status', AttendanceDeviceCommand::DONE),
                'commands as commands_failed' => fn ($q) => $q->where('status', AttendanceDeviceCommand::FAILED),
            ])->orderBy('name')->get(),
            'unknownDevices' => $unknown,
            'schedules' => $schedules->map(fn (WorkSchedule $s) => [
                ...$s->only(['id', 'name', 'break_minutes', 'grace_minutes', 'is_default', 'employees_count']),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'work_days' => array_map('intval', $s->work_days ?? []),
                'label' => $s->label(),
            ]),
            'staff' => $staff->map(fn (Employee $e) => [
                ...$this->person($e),
                'clock_id' => $e->clock_id,
                'work_schedule_id' => $e->work_schedule_id,
            ]),
            'unmatched' => $unmatched,
            'filters' => $request->only('search'),
            'endpoint' => url('/iclock/cdata'),
            'host' => $request->getHost(),
        ]);
    }

    public function storeDevice(Request $request): RedirectResponse
    {
        AttendanceDevice::create($this->validateDevice($request));

        return back()->with('success', 'Terminal registered. Its punches will appear here as it sends them.');
    }

    public function updateDevice(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $device->update($this->validateDevice($request, $device));

        return back()->with('success', 'Terminal updated.');
    }

    /** Put every current member of staff's name and clock ID on a terminal. */
    public function pushStaff(AttendanceDevice $device): RedirectResponse
    {
        if (! $device->is_active) {
            return back()->withErrors(['device' => 'Switch the terminal on here first.']);
        }
        $count = $this->attendance->queueAllStaff($device);

        return back()->with('success', $count > 0
            ? "{$count} ".($count === 1 ? 'person is' : 'people are')." queued for {$device->name}. They go across the next time it checks in (usually within a minute); then enrol each face or finger under their number."
            : 'Nobody has a clock ID yet, so there is nothing to send.');
    }

    public function destroyDevice(AttendanceDevice $device): RedirectResponse
    {
        $device->delete();

        return back()->with('success', 'Terminal removed. Punches it already sent are kept.');
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $data = $this->validateSchedule($request);
        $data['is_default'] = ($data['is_default'] ?? false) || ! WorkSchedule::query()->exists();
        DB::transaction(function () use ($data) {
            $schedule = WorkSchedule::create($data);
            $this->keepOneDefault($schedule);
        });

        return back()->with('success', 'Shift saved.');
    }

    public function updateSchedule(Request $request, WorkSchedule $schedule): RedirectResponse
    {
        $data = $this->validateSchedule($request);
        DB::transaction(function () use ($schedule, $data) {
            $schedule->update($data);
            $this->keepOneDefault($schedule);
        });

        return back()->with('success', 'Shift updated.');
    }

    public function destroySchedule(WorkSchedule $schedule): RedirectResponse
    {
        DB::transaction(function () use ($schedule) {
            $wasDefault = $schedule->is_default;
            $schedule->delete();
            if ($wasDefault) {
                WorkSchedule::query()->orderBy('id')->first()?->forceFill(['is_default' => true])->save();
            }
        });

        return back()->with('success', 'Shift removed. Staff on it now follow the default shift.');
    }

    /** Give everyone without a clock ID the next free number. */
    public function assignClockIds(): RedirectResponse
    {
        $count = $this->attendance->assignMissingClockIds();

        return back()->with('success', $count > 0
            ? "{$count} ".($count === 1 ? 'person was' : 'people were').' given a clock ID. Enrol each one on the terminal under that number.'
            : 'Everyone already has a clock ID.');
    }

    /** Set a person's shift. Clock IDs are handed out by the system and cannot be changed. */
    public function updateStaff(Request $request, Employee $employee): RedirectResponse
    {
        $companyId = $this->company()->id;
        $data = $request->validate([
            'work_schedule_id' => ['nullable', 'integer', Rule::exists('hrm_work_schedules', 'id')->where('company_id', $companyId)],
        ]);

        $employee->forceFill(['work_schedule_id' => $data['work_schedule_id'] ?? null])->save();

        return back()->with('success', 'Saved.');
    }

    private function month(Request $request, ?Employee $employee, bool $own): Response
    {
        $today = $this->attendance->today();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::parse($request->query('month').'-01') : $today->startOfMonth();
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->startOfDay();

        $days = [];
        $punches = collect();
        $schedule = null;
        if ($employee) {
            $employee->loadMissing('workSchedule', 'department:id,name');
            $days = $this->attendance->days(new Collection([$employee]), $from, $to)[$employee->id] ?? [];
            $punches = AttendancePunch::query()
                ->with(['device:id,name', 'creator:id,name', 'voider:id,name'])
                ->where('employee_id', $employee->id)
                ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('punched_at')
                ->get()
                ->map(fn (AttendancePunch $p) => [
                    'id' => $p->id,
                    'date' => $p->work_date->toDateString(),
                    'time' => $p->punched_at->format('H:i'),
                    'source' => $p->source,
                    'device' => $p->device?->name,
                    'note' => $p->note,
                    'created_by' => $p->creator?->name,
                    'voided' => $p->voided_at !== null,
                    'void_reason' => $p->void_reason,
                    'voided_by' => $p->voider?->name,
                ])
                ->groupBy('date');
            $schedule = $employee->workSchedule ?? $this->attendance->defaultSchedule();
        }

        return Inertia::render('Erp/Hrm/Attendance/Person', [
            'company' => $this->company(),
            'employee' => $employee ? [...$this->person($employee), 'clock_id' => $employee->clock_id] : null,
            'own' => $own,
            'month' => $from->format('Y-m'),
            'thisMonth' => $today->format('Y-m'),
            'days' => array_values(array_reverse($days)),
            'punches' => $punches,
            'totals' => $this->attendance->summarize($days),
            'schedule' => $schedule?->label(),
            'today' => $today->toDateString(),
            'canFix' => $employee !== null && $this->canFix($request, $employee),
            'canSeeTeam' => $this->seesTeam($request),
        ]);
    }

    /** @return Builder<Employee> */
    private function employees(Request $request, array $filters): Builder
    {
        $query = Employee::query()->active()
            ->with(['department:id,name', 'workSchedule'])
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $s) => $this->search($q, $s))
            ->orderBy('first_name')->orderBy('last_name');
        if (! $this->seesAll()) {
            $query->whereIn('id', $this->team->directReportIds($request->user()));
        }

        return $query;
    }

    private function search(Builder $query, string $search): Builder
    {
        return $query->where(fn ($q) => $q->where('first_name', 'like', "%{$search}%")
            ->orWhere('last_name', 'like', "%{$search}%")
            ->orWhere('employee_number', 'like', "%{$search}%")
            ->orWhere('clock_id', $search));
    }

    /** @return array<string, mixed> */
    private function person(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'first_name' => $employee->first_name,
            'middle_name' => $employee->middle_name,
            'last_name' => $employee->last_name,
            'department' => $employee->department?->name,
        ];
    }

    private function seesAll(): bool
    {
        return $this->allowsErpPermission('erp.hrm.timesheet.approve') || $this->allowsErpPermission('erp.hrm.timesheet.manage');
    }

    private function seesTeam(Request $request): bool
    {
        return $this->seesAll() || $this->team->directReportIds($request->user())->isNotEmpty();
    }

    private function canSee(Request $request, Employee $employee): bool
    {
        return $this->seesAll() || $this->team->isLineManager($request->user(), $employee);
    }

    private function canFix(Request $request, Employee $employee): bool
    {
        return ($employee->user_id === null || (int) $employee->user_id !== (int) $request->user()->id)
            && $this->canSee($request, $employee);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function validateDevice(Request $request, ?AttendanceDevice $device = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'serial_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('hrm_attendance_devices', 'serial_number')->ignore($device?->id)],
            'location' => 'nullable|string|max:150',
            'is_active' => 'boolean',
        ], ['serial_number.unique' => 'This terminal is already registered (perhaps under another company).']);
    }

    /** @return array<string, mixed> */
    private function validateSchedule(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'break_minutes' => 'required|integer|min:0|max:240',
            'grace_minutes' => 'required|integer|min:0|max:120',
            'work_days' => 'required|array|min:1',
            'work_days.*' => 'integer|between:1,7',
            'is_default' => 'boolean',
        ], ['end_time.after' => 'The shift must end after it starts (night shifts are not supported yet).']);
        $data['work_days'] = array_values(array_unique(array_map('intval', $data['work_days'])));
        sort($data['work_days']);

        return $data;
    }

    private function keepOneDefault(WorkSchedule $schedule): void
    {
        if ($schedule->is_default) {
            WorkSchedule::query()->whereKeyNot($schedule->id)->update(['is_default' => false]);
        } elseif (! WorkSchedule::query()->where('is_default', true)->exists()) {
            $schedule->forceFill(['is_default' => true])->save();
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function csv(array $rows, CarbonImmutable $from, CarbonImmutable $to): StreamedResponse
    {
        $hours = fn (int $minutes) => number_format($minutes / 60, 2, '.', '');

        return response()->streamDownload(function () use ($rows, $hours) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Staff no.', 'Name', 'Department', 'Work days', 'Days in', 'Absent', 'Late days', 'Late (min)', 'Left early (min)', 'No clock-out', 'Leave days', 'Hours worked', 'Overtime hours']);
            foreach ($rows as $row) {
                $e = $row['employee'];
                $t = $row['totals'];
                fputcsv($out, [$e['employee_number'], trim(implode(' ', array_filter([$e['first_name'], $e['middle_name'], $e['last_name']]))), $e['department'],
                    $t['scheduled_days'], $t['present_days'], $t['absent_days'], $t['late_days'], $t['late_minutes'], $t['early_minutes'],
                    $t['missing_out_days'], $t['leave_days'], $hours($t['worked_minutes']), $hours($t['overtime_minutes'])]);
            }
            fclose($out);
        }, "attendance-{$from->toDateString()}-to-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv']);
    }
}
