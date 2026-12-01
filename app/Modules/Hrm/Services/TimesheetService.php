<?php

namespace App\Modules\Hrm\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\PublicHoliday;
use App\Modules\Hrm\Models\Timesheet;
use App\Modules\Hrm\Models\TimesheetRow;
use App\Modules\Hrm\Notifications\TimesheetNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Weekly timesheets: filling in, submitting, and approval by the employee's
 * line manager or anyone allowed to approve timesheets.
 */
class TimesheetService
{
    public function __construct(private ErpRoleService $roles) {}

    /** The Monday of the week holding $date (today when empty or invalid). */
    public function weekStart(?string $date): CarbonImmutable
    {
        try {
            $day = $date ? CarbonImmutable::parse($date) : CarbonImmutable::today();
        } catch (\Throwable) {
            $day = CarbonImmutable::today();
        }

        return $day->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
    }

    public function forWeek(Employee $employee, CarbonImmutable $weekStart): ?Timesheet
    {
        return Timesheet::query()
            ->where('employee_id', $employee->id)
            ->whereDate('week_start', $weekStart->toDateString())
            ->first();
    }

    /** Projects in the company's linked project workspace. */
    public function projects(Company $company): Collection
    {
        if (! $company->workspace_id) {
            return collect();
        }

        return Project::query()
            ->where('workspace_id', $company->workspace_id)
            ->orderBy('title')
            ->get(['id', 'title', 'status']);
    }

    /**
     * Save the rows of an employee's week, creating the timesheet if needed.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function save(User $actor, Employee $employee, CarbonImmutable $weekStart, array $rows, ?string $notes): Timesheet
    {
        $company = $employee->company;
        $timesheet = $this->forWeek($employee, $weekStart);
        if ($timesheet && ! $timesheet->isEditable()) {
            throw ValidationException::withMessages(['rows' => 'This timesheet has been submitted and can no longer be changed.']);
        }

        $clean = $this->cleanRows($company, $rows);

        return DB::transaction(function () use ($actor, $employee, $weekStart, $timesheet, $clean, $notes) {
            $timesheet ??= Timesheet::create([
                'employee_id' => $employee->id,
                'week_start' => $weekStart->toDateString(),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);

            $timesheet->rows()->delete();
            foreach ($clean as $index => $row) {
                $timesheet->rows()->create([...$row, 'sort_order' => $index]);
            }

            $timesheet->fill([
                'notes' => $notes,
                'total_hours' => round(array_sum(array_column($clean, 'total_hours')), 2),
                'billable_hours' => round(array_sum(array_map(fn ($r) => $r['is_billable'] ? $r['total_hours'] : 0, $clean)), 2),
                'updated_by' => $actor->id,
            ])->save();

            return $timesheet->fresh('rows');
        });
    }

    public function submit(User $actor, Timesheet $timesheet): void
    {
        if (! $timesheet->isEditable()) {
            throw ValidationException::withMessages(['timesheet' => 'This timesheet has already been submitted.']);
        }
        if ((float) $timesheet->total_hours <= 0) {
            throw ValidationException::withMessages(['rows' => 'Add some hours before submitting the timesheet.']);
        }

        $timesheet->update([
            'status' => 'submitted',
            'submitted_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
            'updated_by' => $actor->id,
        ]);

        $approvers = $this->approversFor($timesheet)->reject(fn (User $u) => $u->id === $actor->id);
        Notification::send($approvers, new TimesheetNotification($timesheet->loadMissing('employee'), 'submitted', $actor->name));
    }

    public function approve(User $actor, Timesheet $timesheet): void
    {
        $this->assertReviewable($actor, $timesheet);
        $timesheet->update(['status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => null, 'updated_by' => $actor->id]);
        $this->tellEmployee($timesheet, 'approved', $actor);
    }

    public function reject(User $actor, Timesheet $timesheet, string $reason): void
    {
        $this->assertReviewable($actor, $timesheet);
        $timesheet->update(['status' => 'rejected', 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => $reason, 'updated_by' => $actor->id]);
        $this->tellEmployee($timesheet, 'rejected', $actor);
    }

    /** Puts an approved or submitted timesheet back to draft so it can be corrected. */
    public function reopen(User $actor, Timesheet $timesheet): void
    {
        if ($timesheet->isEditable()) {
            throw ValidationException::withMessages(['timesheet' => 'This timesheet is already open for changes.']);
        }
        $timesheet->update(['status' => 'draft', 'submitted_at' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'updated_by' => $actor->id]);
    }

    /** Line manager of the employee, or anyone allowed to approve, but never the employee. */
    public function canReview(Company $company, User $user, Timesheet $timesheet): bool
    {
        $employee = $timesheet->employee;
        if (! $employee || $employee->user_id === $user->id) {
            return false;
        }

        return $this->isLineManager($user, $employee)
            || $this->roles->allows($company, $user, 'erp.hrm.timesheet.approve')
            || $this->roles->allows($company, $user, 'erp.hrm.timesheet.manage');
    }

    public function isLineManager(User $user, Employee $employee): bool
    {
        return $employee->line_manager_id !== null
            && Employee::query()->whereKey($employee->line_manager_id)->where('user_id', $user->id)->exists();
    }

    /** Employee ids whose line manager is this user. */
    public function directReportIds(User $user): Collection
    {
        $managerIds = Employee::query()->where('user_id', $user->id)->pluck('id');

        return $managerIds->isEmpty()
            ? collect()
            : Employee::query()->whereIn('line_manager_id', $managerIds)->pluck('id');
    }

    /**
     * Approved leave and public holidays in the week, keyed by day (mon..sun).
     *
     * @return array<string, list<string>>
     */
    public function weekNotes(Employee $employee, CarbonImmutable $weekStart): array
    {
        $end = $weekStart->addDays(6);
        $notes = array_fill_keys(Timesheet::DAYS, []);
        $dayKey = fn (CarbonInterface $date) => Timesheet::DAYS[(int) round($weekStart->diffInDays($date->copy()->startOfDay()))] ?? null;

        LeaveRequest::query()
            ->with('leaveType:id,name')
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $weekStart->toDateString())
            ->get()
            ->each(function (LeaveRequest $leave) use ($weekStart, $end, $dayKey, &$notes) {
                $from = CarbonImmutable::parse($leave->start_date)->max($weekStart);
                $to = CarbonImmutable::parse($leave->end_date)->min($end);
                for ($day = $from; $day <= $to; $day = $day->addDay()) {
                    if ($key = $dayKey($day)) {
                        $notes[$key][] = ($leave->leaveType?->name ?? 'Leave').' (approved)';
                    }
                }
            });

        PublicHoliday::query()
            ->where(fn ($q) => $q->whereDate('date', '>=', $weekStart->toDateString())->whereDate('date', '<=', $end->toDateString())->orWhere('is_recurring', true))
            ->get(['name', 'date', 'is_recurring'])
            ->each(function (PublicHoliday $holiday) use ($weekStart, $end, $dayKey, &$notes) {
                $date = CarbonImmutable::parse($holiday->date);
                foreach ($holiday->is_recurring ? array_unique([$weekStart->year, $end->year]) : [$date->year] as $year) {
                    $day = $date->setYear($year);
                    if ($day->betweenIncluded($weekStart, $end) && ($key = $dayKey($day))) {
                        $notes[$key][] = $holiday->name.' (public holiday)';
                    }
                }
            });

        return array_map(fn ($list) => array_values(array_unique($list)), $notes);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function cleanRows(Company $company, array $rows): array
    {
        $projectIds = $this->projects($company)->pluck('id')->all();
        $clean = [];
        $dayTotals = array_fill_keys(Timesheet::DAYS, 0.0);

        foreach (array_values($rows) as $i => $row) {
            $activity = array_key_exists($row['activity'] ?? '', TimesheetRow::ACTIVITIES) ? $row['activity'] : 'other';
            $hours = [];
            foreach (Timesheet::DAYS as $day) {
                $value = round((float) ($row[$day] ?? 0), 2);
                if ($value < 0 || $value > 24) {
                    throw ValidationException::withMessages(["rows.{$i}.{$day}" => 'Hours for a day must be between 0 and 24.']);
                }
                $hours[$day] = $value;
                $dayTotals[$day] += $value;
            }
            $total = round(array_sum($hours), 2);
            $projectId = $activity === 'project' ? ($row['project_id'] ?? null) : null;
            $taskId = $projectId ? ($row['task_id'] ?? null) : null;

            if ($total <= 0 && ! $projectId && blank($row['description'] ?? null)) {
                continue; // An empty line.
            }
            if ($activity === 'project') {
                if (! $projectId) {
                    throw ValidationException::withMessages(["rows.{$i}.project_id" => 'Choose the project for this line.']);
                }
                if (! in_array((int) $projectId, $projectIds, true)) {
                    throw ValidationException::withMessages(["rows.{$i}.project_id" => 'This project is not in the company\'s project workspace.']);
                }
                if ($taskId && ! Task::query()->whereKey($taskId)->where('project_id', $projectId)->exists()) {
                    throw ValidationException::withMessages(["rows.{$i}.task_id" => 'This task is not part of the chosen project.']);
                }
            }

            $clean[] = [
                'activity' => $activity,
                'project_id' => $projectId ? (int) $projectId : null,
                'task_id' => $taskId ? (int) $taskId : null,
                'description' => filled($row['description'] ?? null) ? mb_substr(trim((string) $row['description']), 0, 500) : null,
                'is_billable' => $activity === 'project' && filter_var($row['is_billable'] ?? false, FILTER_VALIDATE_BOOL),
                ...$hours,
                'total_hours' => $total,
            ];
        }

        foreach ($dayTotals as $day => $total) {
            if ($total > 24) {
                throw ValidationException::withMessages(['rows' => 'More than 24 hours are entered on '.ucfirst($day).'.']);
            }
        }

        return $clean;
    }

    private function assertReviewable(User $actor, Timesheet $timesheet): void
    {
        if ($timesheet->status !== 'submitted') {
            throw ValidationException::withMessages(['timesheet' => 'Only submitted timesheets can be approved or sent back.']);
        }
        if (! $this->canReview($timesheet->company, $actor, $timesheet)) {
            abort(403, 'You cannot review this timesheet.');
        }
    }

    /** The line manager when they have a user account, otherwise everyone allowed to approve. */
    private function approversFor(Timesheet $timesheet): Collection
    {
        $employee = $timesheet->employee;
        $company = $timesheet->company;
        $managerUser = $employee?->line_manager_id
            ? Employee::query()->whereKey($employee->line_manager_id)->first()?->user
            : null;
        if ($managerUser && $company->activeUsers()->whereKey($managerUser->id)->exists()) {
            return collect([$managerUser]);
        }

        return $company->activeUsers()->get()
            ->filter(fn (User $u) => $this->roles->allows($company, $u, 'erp.hrm.timesheet.approve'))
            ->values();
    }

    private function tellEmployee(Timesheet $timesheet, string $event, User $actor): void
    {
        $user = $timesheet->employee?->user;
        if ($user && $user->id !== $actor->id) {
            $user->notify(new TimesheetNotification($timesheet->loadMissing('employee'), $event, $actor->name));
        }
    }
}
