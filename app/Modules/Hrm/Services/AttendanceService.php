<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Models\AttendanceDevice;
use App\Modules\Hrm\Models\AttendanceDeviceCommand;
use App\Modules\Hrm\Models\AttendancePunch;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\PublicHoliday;
use App\Modules\Hrm\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clock-in / clock-out attendance.
 *
 * Terminals push punches (see IclockController); each day of each person is
 * then read from their punches: the first punch is the clock-in and the last
 * the clock-out, whatever key was pressed on the terminal, because people
 * often press the wrong one. Lateness, early departure and overtime are
 * measured against the person's shift (or the company's default shift).
 *
 * All times are local wall-clock time in Africa/Harare, as the terminal
 * records them.
 */
class AttendanceService
{
    public const TIMEZONE = 'Africa/Harare';

    /** A break is only taken off a day of at least this many minutes. */
    public const BREAK_AFTER_MINUTES = 300;

    public const STATUSES = [
        'present' => 'Present',
        'late' => 'Late',
        'at_work' => 'At work',
        'missing_out' => 'No clock-out',
        'absent' => 'Absent',
        'not_yet' => 'Not in yet',
        'leave' => 'On leave',
        'holiday' => 'Public holiday',
        'off' => 'Day off',
        'upcoming' => 'Upcoming',
    ];

    /** Local time now, as a plain wall-clock value comparable with punched_at. */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(self::TIMEZONE)->format('Y-m-d H:i:s'));
    }

    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    public function defaultSchedule(): ?WorkSchedule
    {
        return WorkSchedule::query()->where('is_default', true)->first()
            ?? WorkSchedule::query()->orderBy('id')->first();
    }

    /**
     * Files the ATTLOG lines a terminal pushed. Each line is
     * "clock id <TAB> Y-m-d H:i:s <TAB> state <TAB> verify mode ...".
     * Lines already received are ignored, so a terminal may resend safely.
     *
     * @return int the number of lines read (the terminal expects this back)
     */
    public function ingest(AttendanceDevice $device, string $body): int
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($body)) ?: [];
        $rows = [];
        $read = 0;
        $stamp = now();

        foreach ($lines as $line) {
            $fields = explode("\t", trim($line));
            if (count($fields) < 2) {
                continue;
            }
            $read++;
            $clockId = trim($fields[0]);
            $time = trim($fields[1]);
            if ($clockId === '' || strlen($clockId) > 20 || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $time)) {
                continue;
            }
            try {
                $at = CarbonImmutable::parse($time);
            } catch (\Throwable) {
                continue;
            }
            $rows[] = [
                'company_id' => $device->company_id,
                'device_id' => $device->id,
                'clock_id' => $clockId,
                'punched_at' => $at->format('Y-m-d H:i:s'),
                'work_date' => $at->toDateString(),
                'state' => isset($fields[2]) && is_numeric($fields[2]) ? (int) $fields[2] : null,
                'verify_mode' => isset($fields[3]) && is_numeric($fields[3]) ? (int) $fields[3] : null,
                'source' => AttendancePunch::SOURCE_DEVICE,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ];
        }

        if ($rows !== []) {
            $employees = $this->employeesByClockId($device->company_id, array_unique(array_column($rows, 'clock_id')));
            foreach ($rows as &$row) {
                $row['employee_id'] = $employees[$row['clock_id']] ?? null;
            }
            unset($row);
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('hrm_attendance_punches')->insertOrIgnore($chunk);
            }
            $device->forceFill(['last_punch_at' => $stamp])->saveQuietly();
        }

        return $read;
    }

    /**
     * Employee ids for the given clock ids in one company. A person matches on
     * their clock ID, or on their staff number when they have no clock ID.
     *
     * @param  list<string>  $clockIds
     * @return array<string, int>
     */
    public function employeesByClockId(int $companyId, array $clockIds): array
    {
        $found = [];
        Employee::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('clock_id', $clockIds)
                ->orWhere(fn ($q) => $q->whereNull('clock_id')->whereIn('employee_number', $clockIds)))
            ->get(['id', 'clock_id', 'employee_number'])
            ->each(function (Employee $employee) use (&$found) {
                $found[$employee->clock_id ?? $employee->employee_number] = $employee->id;
            });

        return $found;
    }

    /**
     * Give everyone in the active company who has no clock ID the next free
     * one, in staff-number order. Leavers are skipped.
     */
    public function assignMissingClockIds(): int
    {
        $count = 0;
        Employee::query()
            ->whereNull('clock_id')
            ->where('status', '!=', EmployeeStatus::Terminated->value)
            ->orderBy('employee_number')->orderBy('id')
            ->get()
            ->each(function (Employee $employee) use (&$count) {
                $employee->forceFill(['clock_id' => Employee::nextClockId((int) $employee->company_id)])->saveQuietly();
                $this->queueStaff([$employee]);
                $count++;
            });

        return $count;
    }

    /** Commands handed to a terminal per request. */
    public const COMMAND_BATCH = 20;

    /** A handed-over command with no answer is offered again after this many minutes, up to three times. */
    public const COMMAND_RETRY_MINUTES = 10;

    /**
     * Queue each person's name and clock ID for their company's terminals
     * (or one terminal). Leavers and people without a clock ID are skipped;
     * an older waiting command for the same person is replaced.
     *
     * @param  iterable<Employee>  $employees
     */
    public function queueStaff(iterable $employees, ?AttendanceDevice $device = null): int
    {
        $count = 0;
        $devicesByCompany = [];
        foreach ($employees as $employee) {
            if (blank($employee->clock_id) || $employee->status === EmployeeStatus::Terminated) {
                continue;
            }
            $companyId = (int) $employee->company_id;
            $devices = $device
                ? ((int) $device->company_id === $companyId && $device->is_active ? [$device] : [])
                : ($devicesByCompany[$companyId] ??= AttendanceDevice::withoutGlobalScopes()
                    ->where('company_id', $companyId)->where('is_active', true)->get()->all());

            foreach ($devices as $terminal) {
                AttendanceDeviceCommand::withoutGlobalScopes()
                    ->where('device_id', $terminal->id)
                    ->where('employee_id', $employee->id)
                    ->where('status', AttendanceDeviceCommand::PENDING)
                    ->delete();
                AttendanceDeviceCommand::withoutGlobalScopes()->create([
                    'company_id' => $companyId,
                    'device_id' => $terminal->id,
                    'employee_id' => $employee->id,
                    'command' => self::userInfoCommand($employee),
                    'status' => AttendanceDeviceCommand::PENDING,
                ]);
                $count++;
            }
        }

        return $count;
    }

    /** Every current member of staff with a clock ID, for one terminal. */
    public function queueAllStaff(AttendanceDevice $device): int
    {
        $employees = Employee::withoutGlobalScopes()
            ->where('company_id', $device->company_id)
            ->whereNull('deleted_at')
            ->whereNotNull('clock_id')
            ->where('status', '!=', EmployeeStatus::Terminated->value)
            ->orderBy('id')
            ->get();

        return $this->queueStaff($employees, $device);
    }

    /**
     * The ADMS line that adds a person to the terminal, or renames them, under
     * their clock ID. Only the number and name are sent, so a fingerprint,
     * face, card or admin rights already on the terminal are left alone.
     */
    public static function userInfoCommand(Employee $employee): string
    {
        $name = trim(implode(' ', array_filter([$employee->first_name, $employee->last_name])));
        $name = preg_replace('/[^\x20-\x7E]/', '', Str::ascii($name)) ?? '';
        $name = trim(substr(preg_replace('/\s+/', ' ', $name) ?? '', 0, 24));

        return "DATA UPDATE USERINFO PIN={$employee->clock_id}\tName={$name}";
    }

    /** The waiting commands for a terminal that asks for work, as ADMS lines ("OK" when there are none). */
    public function nextCommands(AttendanceDevice $device): string
    {
        $commands = AttendanceDeviceCommand::withoutGlobalScopes()
            ->where('device_id', $device->id)
            ->where(fn ($q) => $q->where('status', AttendanceDeviceCommand::PENDING)
                ->orWhere(fn ($q) => $q->where('status', AttendanceDeviceCommand::SENT)
                    ->where('sent_at', '<', now()->subMinutes(self::COMMAND_RETRY_MINUTES))))
            ->orderBy('id')
            ->limit(self::COMMAND_BATCH)
            ->get();

        $lines = [];
        foreach ($commands as $command) {
            if ($command->attempts >= 3) {
                $command->forceFill(['status' => AttendanceDeviceCommand::FAILED, 'completed_at' => now()])->saveQuietly();

                continue;
            }
            $command->forceFill([
                'status' => AttendanceDeviceCommand::SENT,
                'sent_at' => now(),
                'attempts' => $command->attempts + 1,
            ])->saveQuietly();
            $lines[] = "C:{$command->id}:{$command->command}";
        }

        return $lines === [] ? 'OK' : implode("\n", $lines);
    }

    /** Files the terminal's answers ("ID=12&Return=0&CMD=DATA", one per line). Returns how many were matched. */
    public function commandResults(AttendanceDevice $device, string $body): int
    {
        $matched = 0;
        foreach (preg_split('/\r\n|\n|\r/', trim($body)) ?: [] as $line) {
            parse_str(trim($line), $reply);
            $id = (int) ($reply['ID'] ?? 0);
            if ($id <= 0 || ! isset($reply['Return'])) {
                continue;
            }
            $command = AttendanceDeviceCommand::withoutGlobalScopes()->where('device_id', $device->id)->find($id);
            if (! $command) {
                continue;
            }
            $code = (int) $reply['Return'];
            $command->forceFill([
                'status' => $code >= 0 ? AttendanceDeviceCommand::DONE : AttendanceDeviceCommand::FAILED,
                'return_code' => $code,
                'completed_at' => now(),
            ])->saveQuietly();
            $matched++;
        }

        return $matched;
    }

    public function addPunch(User $actor, Employee $employee, CarbonImmutable $at, string $reason): AttendancePunch
    {
        return AttendancePunch::create([
            'employee_id' => $employee->id,
            'clock_id' => $employee->clock_id ?? $employee->employee_number,
            'punched_at' => $at->format('Y-m-d H:i:s'),
            'work_date' => $at->toDateString(),
            'source' => AttendancePunch::SOURCE_MANUAL,
            'note' => $reason,
            'created_by' => $actor->id,
        ]);
    }

    public function voidPunch(User $actor, AttendancePunch $punch, string $reason): void
    {
        $punch->forceFill(['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => $reason])->save();
    }

    /**
     * Every day in the range for each employee.
     *
     * @param  Collection<int, Employee>  $employees  (workSchedule loaded)
     * @return array<int, array<string, array<string, mixed>>> employee id => date => day
     */
    public function days(Collection $employees, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = $employees->pluck('id')->all();
        if ($ids === []) {
            return [];
        }
        $default = $this->defaultSchedule();
        $punches = AttendancePunch::query()->counted()
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('punched_at')
            ->get(['employee_id', 'work_date', 'punched_at'])
            ->groupBy(fn (AttendancePunch $p) => $p->employee_id.'|'.$p->work_date->toDateString());
        $holidays = $this->holidays($from, $to);
        $leave = $this->leave($ids, $from, $to);
        $now = $this->now();

        $out = [];
        foreach ($employees as $employee) {
            $schedule = $employee->workSchedule ?? $default;
            for ($day = $from; $day <= $to; $day = $day->addDay()) {
                $date = $day->toDateString();
                $times = ($punches->get($employee->id.'|'.$date) ?? collect())
                    ->map(fn (AttendancePunch $p) => CarbonImmutable::parse($p->punched_at))->values();
                $out[$employee->id][$date] = $this->day($day, $times, $schedule, $holidays[$date] ?? null, $leave[$employee->id][$date] ?? null, $now);
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, CarbonImmutable>  $times  the day's punches, oldest first
     * @return array<string, mixed>
     */
    public function day(CarbonImmutable $day, Collection $times, ?WorkSchedule $schedule, ?string $holiday, ?string $leave, CarbonImmutable $now): array
    {
        $isToday = $day->isSameDay($now);
        $workday = $schedule !== null && $schedule->worksOn($day->isoWeekday()) && $holiday === null && $leave === null;
        $in = $times->first();
        $out = $times->count() > 1 ? $times->last() : null;
        $minuteOf = fn (CarbonImmutable $t) => $t->hour * 60 + $t->minute;

        $worked = 0;
        if ($in && $out) {
            $span = (int) floor($in->diffInMinutes($out, true));
            $break = $schedule && $span >= self::BREAK_AFTER_MINUTES ? $schedule->break_minutes : 0;
            $worked = max(0, $span - $break);
        }
        $late = $workday && $in && $minuteOf($in) > $schedule->startMinutes() + $schedule->grace_minutes
            ? $minuteOf($in) - $schedule->startMinutes() : 0;
        $early = $workday && $out && $minuteOf($out) < $schedule->endMinutes() - $schedule->grace_minutes
            ? $schedule->endMinutes() - $minuteOf($out) : 0;
        $overtime = 0;
        if ($out && $schedule) {
            $overtime = $workday ? max(0, $worked - $schedule->scheduledMinutes()) : $worked;
        }

        if ($in === null) {
            $status = match (true) {
                $leave !== null => 'leave',
                $holiday !== null => 'holiday',
                ! $workday => 'off',
                $day->greaterThan($now) => 'upcoming',
                $isToday && $minuteOf($now) <= $schedule->startMinutes() + $schedule->grace_minutes => 'not_yet',
                default => 'absent',
            };
        } elseif ($out === null) {
            $status = $isToday ? 'at_work' : 'missing_out';
        } else {
            $status = $late > 0 ? 'late' : 'present';
        }

        return [
            'date' => $day->toDateString(),
            'weekday' => $day->format('D'),
            'status' => $status,
            'in' => $in?->format('H:i'),
            'out' => $out?->format('H:i'),
            'punches' => $times->count(),
            'worked_minutes' => $worked,
            'late_minutes' => $late,
            'early_minutes' => $early,
            'overtime_minutes' => $overtime,
            'scheduled' => $workday,
            'note' => $leave ?? $holiday,
        ];
    }

    /**
     * Totals over a range of days from days().
     *
     * @param  array<string, array<string, mixed>>  $days
     * @return array<string, int>
     */
    public function summarize(array $days): array
    {
        $sum = ['scheduled_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'late_days' => 0, 'late_minutes' => 0,
            'early_minutes' => 0, 'missing_out_days' => 0, 'leave_days' => 0, 'worked_minutes' => 0, 'overtime_minutes' => 0];
        foreach ($days as $day) {
            $sum['scheduled_days'] += $day['scheduled'] ? 1 : 0;
            $sum['present_days'] += $day['punches'] > 0 ? 1 : 0;
            $sum['absent_days'] += $day['status'] === 'absent' ? 1 : 0;
            $sum['late_days'] += $day['late_minutes'] > 0 ? 1 : 0;
            $sum['late_minutes'] += $day['late_minutes'];
            $sum['early_minutes'] += $day['early_minutes'];
            $sum['missing_out_days'] += $day['status'] === 'missing_out' ? 1 : 0;
            $sum['leave_days'] += $day['status'] === 'leave' ? 1 : 0;
            $sum['worked_minutes'] += $day['worked_minutes'];
            $sum['overtime_minutes'] += $day['overtime_minutes'];
        }

        return $sum;
    }

    /** @return array<string, string> date => holiday name */
    private function holidays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $found = [];
        PublicHoliday::query()
            ->where(fn ($q) => $q->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orWhere('is_recurring', true))
            ->get(['name', 'date', 'is_recurring'])
            ->each(function (PublicHoliday $holiday) use ($from, $to, &$found) {
                $date = CarbonImmutable::parse($holiday->date);
                foreach ($holiday->is_recurring ? range($from->year, $to->year) : [$date->year] as $year) {
                    $day = $date->setYear($year);
                    if ($day->betweenIncluded($from, $to)) {
                        $found[$day->toDateString()] = $holiday->name;
                    }
                }
            });

        return $found;
    }

    /**
     * @param  list<int>  $employeeIds
     * @return array<int, array<string, string>> employee id => date => leave type
     */
    private function leave(array $employeeIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $found = [];
        LeaveRequest::query()
            ->with('leaveType:id,name')
            ->whereIn('employee_id', $employeeIds)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->get()
            ->each(function (LeaveRequest $request) use ($from, $to, &$found) {
                $start = CarbonImmutable::parse($request->start_date)->max($from);
                $end = CarbonImmutable::parse($request->end_date)->min($to);
                for ($day = $start; $day <= $end; $day = $day->addDay()) {
                    $found[$request->employee_id][$day->toDateString()] = $request->leaveType?->name ?? 'Leave';
                }
            });

        return $found;
    }
}
