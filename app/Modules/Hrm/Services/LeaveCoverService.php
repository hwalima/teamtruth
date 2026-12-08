<?php

namespace App\Modules\Hrm\Services;

use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Enums\LeaveRequestStatus;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\PublicHoliday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Whether a department still has enough people at work. On each working day
 * (weekends and public holidays are skipped) it looks at approved and pending
 * leave per department and warns when:
 *  - short: fewer people are left at work than the department's minimum staff;
 *  - clash: two or more people from the same department are away on the same day.
 * A short day is not also reported as a clash.
 */
class LeaveCoverService
{
    /** Leave that takes someone away, or will once it is approved. */
    public const COUNTED = [LeaveRequestStatus::Approved, LeaveRequestStatus::Submitted, LeaveRequestStatus::InApproval];

    /** Employees who count towards a department's staff. */
    public const STAFF = [EmployeeStatus::Active, EmployeeStatus::Probation, EmployeeStatus::OnLeave];

    /**
     * @param  array<int>|null  $departmentIds  only these departments (null: every department)
     * @return Collection<int, array{date: string, kind: string, department_id: int, department: string, away: list<array{employee_id: int, name: string, pending: bool}>, staff: int, left: int, minimum: int|null}>
     */
    public function warnings(CarbonImmutable $start, CarbonImmutable $end, ?array $departmentIds = null): Collection
    {
        $leave = LeaveRequest::query()
            ->with('employee:id,first_name,middle_name,last_name,department_id')
            ->whereIn('status', array_map(fn (LeaveRequestStatus $s) => $s->value, self::COUNTED))
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->whereHas('employee', fn ($q) => $q->whereNotNull('department_id')
                ->when($departmentIds !== null, fn ($e) => $e->whereIn('department_id', $departmentIds)))
            ->get(['id', 'employee_id', 'start_date', 'end_date', 'status']);

        if ($leave->isEmpty()) {
            return collect();
        }

        $departmentIdsInUse = $leave->pluck('employee.department_id')->unique()->values();
        $departments = Department::query()->whereIn('id', $departmentIdsInUse)->get(['id', 'name', 'min_staff'])->keyBy('id');
        $staff = Employee::query()
            ->whereIn('department_id', $departmentIdsInUse)
            ->whereIn('status', array_map(fn (EmployeeStatus $s) => $s->value, self::STAFF))
            ->selectRaw('department_id, count(*) as people')
            ->groupBy('department_id')
            ->pluck('people', 'department_id');
        $holidays = $this->holidayChecker();

        $warnings = collect();
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $date = $day->toDateString();
            if ($day->isWeekend() || $holidays($day)) {
                continue;
            }

            $awayByDepartment = $leave
                ->filter(fn (LeaveRequest $l) => $l->start_date->toDateString() <= $date && $l->end_date->toDateString() >= $date)
                ->groupBy(fn (LeaveRequest $l) => (int) $l->employee->department_id);

            foreach ($awayByDepartment as $departmentId => $requests) {
                $department = $departments->get($departmentId);
                if (! $department) {
                    continue;
                }
                $away = $requests->unique('employee_id')->map(fn (LeaveRequest $l) => [
                    'employee_id' => (int) $l->employee_id,
                    'name' => $l->employee->full_name,
                    'pending' => $l->status !== LeaveRequestStatus::Approved,
                ])->values()->all();
                $people = (int) ($staff[$departmentId] ?? 0);
                $left = max(0, $people - count($away));
                $minimum = $department->min_staff !== null ? (int) $department->min_staff : null;

                $kind = match (true) {
                    $minimum !== null && $left < $minimum => 'short',
                    count($away) >= 2 => 'clash',
                    default => null,
                };
                if ($kind === null) {
                    continue;
                }

                $warnings->push([
                    'date' => $date,
                    'kind' => $kind,
                    'department_id' => (int) $departmentId,
                    'department' => $department->name,
                    'away' => $away,
                    'staff' => $people,
                    'left' => $left,
                    'minimum' => $minimum,
                ]);
            }
        }

        return $warnings->values();
    }

    /**
     * The warnings a leave request runs into: the days it is part of a clash or
     * leaves its department short, for the approver to weigh up.
     *
     * @return array{short: list<array{date: string, left: int, minimum: int|null, staff: int}>, overlaps: list<array{name: string, pending: bool, days: int}>, department: string|null, minimum: int|null}
     */
    public function forRequest(LeaveRequest $request): array
    {
        $departmentId = Employee::query()->whereKey($request->employee_id)->value('department_id');
        $empty = ['short' => [], 'overlaps' => [], 'department' => null, 'minimum' => null];
        if (! $departmentId) {
            return $empty;
        }

        $mine = $this->warnings(
            CarbonImmutable::parse($request->start_date)->startOfDay(),
            CarbonImmutable::parse($request->end_date)->startOfDay(),
            [(int) $departmentId],
        )->filter(fn (array $w) => collect($w['away'])->contains('employee_id', (int) $request->employee_id));

        $overlaps = $mine->flatMap(fn (array $w) => collect($w['away'])->reject(fn ($a) => $a['employee_id'] === (int) $request->employee_id))
            ->groupBy('employee_id')
            ->map(fn (Collection $days) => ['name' => $days->first()['name'], 'pending' => (bool) $days->first()['pending'], 'days' => $days->count()])
            ->values()->all();
        $department = Department::query()->find($departmentId, ['id', 'name', 'min_staff']);

        return [
            'short' => $mine->where('kind', 'short')->map(fn (array $w) => ['date' => $w['date'], 'left' => $w['left'], 'minimum' => $w['minimum'], 'staff' => $w['staff']])->values()->all(),
            'overlaps' => $overlaps,
            'department' => $department?->name,
            'minimum' => $department?->min_staff !== null ? (int) $department->min_staff : null,
        ];
    }

    /** @return callable(CarbonImmutable|CarbonInterface): bool */
    private function holidayChecker(): callable
    {
        $holidays = PublicHoliday::query()->get(['date', 'is_recurring']);
        $fixed = $holidays->where('is_recurring', false)->map(fn ($h) => $h->date->toDateString())->flip()->all();
        $recurring = $holidays->where('is_recurring', true)->map(fn ($h) => $h->date->format('m-d'))->flip()->all();

        return fn ($day) => isset($fixed[$day->toDateString()]) || isset($recurring[$day->format('m-d')]);
    }
}
