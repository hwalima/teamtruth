<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Models\Task;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Timesheet;
use App\Modules\Hrm\Models\TimesheetRow;
use App\Modules\Hrm\Services\TimesheetService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Weekly timesheets under People & HR: each employee fills in their own week,
 * their line manager (or anyone allowed to approve) approves it, and HR sees
 * the hours report.
 */
class TimesheetController extends HrmController
{
    public function __construct(private TimesheetService $timesheets) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['status', 'week', 'department_id', 'search']);
        $seesAll = $this->seesAll();
        $reportIds = $this->timesheets->directReportIds($request->user());
        $own = $this->ownEmployee($request);

        $rows = $this->visible($request)
            ->with(['employee:id,employee_number,first_name,middle_name,last_name,department_id', 'employee.department:id,name', 'reviewer:id,name'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['week'] ?? null, fn ($q, $week) => $q->whereDate('week_start', $this->timesheets->weekStart($week)->toDateString()))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $id)))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->whereHas('employee', fn ($e) => $e
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('employee_number', 'like', "%{$search}%")))
            ->orderByDesc('week_start')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Erp/Hrm/Timesheets/Index', [
            'company' => $this->company(),
            'timesheets' => $rows,
            'filters' => $filters,
            'statusOptions' => Timesheet::STATUSES,
            'departments' => $seesAll ? Department::query()->orderBy('name')->get(['id', 'name']) : [],
            'scope' => $seesAll ? 'all' : ($reportIds->isNotEmpty() ? 'team' : 'own'),
            'waitingCount' => $this->visible($request)->where('status', 'submitted')
                ->when($own, fn ($q) => $q->where('employee_id', '!=', $own->id))->count(),
            'canReport' => $seesAll,
        ]);
    }

    public function mine(Request $request): Response
    {
        $weekStart = $this->timesheets->weekStart($request->query('week'));
        $employee = $this->ownEmployee($request);
        $timesheet = $employee ? $this->timesheets->forWeek($employee, $weekStart) : null;

        return $this->renderWeek($request, $weekStart, $employee, $timesheet, 'own');
    }

    public function saveMine(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'week' => 'required|date',
            'notes' => 'nullable|string|max:2000',
            'submit' => 'boolean',
            'rows' => 'array|max:40',
            'rows.*.activity' => 'nullable|string|max:20',
            'rows.*.project_id' => 'nullable|integer',
            'rows.*.task_id' => 'nullable|integer',
            'rows.*.description' => 'nullable|string|max:500',
            'rows.*.is_billable' => 'boolean',
            ...collect(Timesheet::DAYS)->mapWithKeys(fn ($day) => ["rows.*.{$day}" => 'nullable|numeric|min:0|max:24'])->all(),
        ]);
        $employee = $this->ownEmployee($request) ?? abort(403, 'Your user account is not linked to an employee record.');
        $weekStart = $this->timesheets->weekStart($data['week']);

        $timesheet = $this->timesheets->save($request->user(), $employee, $weekStart, $data['rows'] ?? [], $data['notes'] ?? null);
        if ($data['submit'] ?? false) {
            $this->timesheets->submit($request->user(), $timesheet);

            return redirect()->route('erp.hrm.timesheets.mine', ['week' => $weekStart->toDateString()])
                ->with('success', 'Timesheet submitted for approval.');
        }

        return redirect()->route('erp.hrm.timesheets.mine', ['week' => $weekStart->toDateString()])
            ->with('success', 'Timesheet saved.');
    }

    public function show(Request $request, Timesheet $timesheet): Response|RedirectResponse
    {
        $timesheet->loadMissing('employee');
        if ($timesheet->employee?->user_id === $request->user()->id) {
            return redirect()->route('erp.hrm.timesheets.mine', ['week' => $timesheet->week_start->toDateString()]);
        }
        abort_unless($this->canSee($request, $timesheet), 403);

        return $this->renderWeek($request, $timesheet->week_start->toImmutable(), $timesheet->employee, $timesheet, 'review');
    }

    public function approve(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $this->timesheets->approve($request->user(), $timesheet);

        return back()->with('success', 'Timesheet approved.');
    }

    public function reject(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $this->timesheets->reject($request->user(), $timesheet, $data['reason']);

        return back()->with('success', 'Timesheet sent back to the employee.');
    }

    public function reopen(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $timesheet->loadMissing('employee');
        $ownSubmitted = $timesheet->employee?->user_id === $request->user()->id && $timesheet->status === 'submitted';
        abort_unless($ownSubmitted || $this->allowsErpPermission('erp.hrm.timesheet.manage'), 403);
        $this->timesheets->reopen($request->user(), $timesheet);

        return back()->with('success', $ownSubmitted ? 'Timesheet withdrawn. You can change it and submit again.' : 'Timesheet reopened for changes.');
    }

    /** Approved hours for a period, by person and by project. */
    public function report(Request $request): Response
    {
        abort_unless($this->seesAll(), 403);
        $from = $this->date($request->query('from')) ?? CarbonImmutable::today()->startOfMonth();
        $to = $this->date($request->query('to')) ?? CarbonImmutable::today()->endOfMonth()->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $includePending = $request->boolean('include_pending');
        $departmentId = $request->integer('department_id') ?: null;

        $timesheets = Timesheet::query()
            ->with(['employee:id,employee_number,first_name,middle_name,last_name,department_id', 'employee.department:id,name', 'rows.project:id,title'])
            ->whereIn('status', $includePending ? ['approved', 'submitted'] : ['approved'])
            ->whereDate('week_start', '>=', $from->subDays(6)->toDateString())
            ->whereDate('week_start', '<=', $to->toDateString())
            ->when($departmentId, fn ($q, $id) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $id)))
            ->get();

        $people = [];
        $projects = [];
        foreach ($timesheets as $timesheet) {
            $employee = $timesheet->employee;
            $key = $employee?->id ?? 0;
            $people[$key] ??= [
                'employee_id' => $employee?->id,
                'name' => $employee?->full_name ?? 'Unknown',
                'number' => $employee?->employee_number,
                'department' => $employee?->department?->name,
                'total' => 0.0, 'billable' => 0.0, 'project' => 0.0, 'other' => 0.0,
            ];
            foreach ($timesheet->rows as $row) {
                $hours = 0.0;
                foreach (Timesheet::DAYS as $i => $day) {
                    $date = $timesheet->week_start->toImmutable()->addDays($i);
                    if ($date->betweenIncluded($from, $to)) {
                        $hours += (float) $row->{$day};
                    }
                }
                if ($hours <= 0) {
                    continue;
                }
                $people[$key]['total'] += $hours;
                $people[$key][$row->project_id ? 'project' : 'other'] += $hours;
                if ($row->is_billable) {
                    $people[$key]['billable'] += $hours;
                }
                $projectKey = $row->project_id ? 'p'.$row->project_id : 'a'.$row->activity;
                $projects[$projectKey] ??= [
                    'key' => $projectKey,
                    'name' => $row->project_id ? ($row->project?->title ?? 'Deleted project') : (TimesheetRow::ACTIVITIES[$row->activity] ?? 'Other'),
                    'is_project' => (bool) $row->project_id,
                    'hours' => 0.0, 'billable' => 0.0, 'people' => [],
                ];
                $projects[$projectKey]['hours'] += $hours;
                $projects[$projectKey]['billable'] += $row->is_billable ? $hours : 0;
                $projects[$projectKey]['people'][$key] = true;
            }
        }

        $round = fn (array $item) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $item);
        $people = collect($people)->filter(fn ($p) => $p['total'] > 0)->map($round)->sortBy('name')->values();
        $projects = collect($projects)
            ->map(fn ($p) => $round([...$p, 'people' => count($p['people'])]))
            ->sortBy([['is_project', 'desc'], ['hours', 'desc']])
            ->values();

        return Inertia::render('Erp/Hrm/Timesheets/Report', [
            'company' => $this->company(),
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'include_pending' => $includePending,
                'department_id' => $departmentId,
            ],
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'people' => $people,
            'projects' => $projects,
            'totals' => [
                'hours' => round($people->sum('total'), 2),
                'billable' => round($people->sum('billable'), 2),
                'project' => round($people->sum('project'), 2),
                'people' => $people->count(),
            ],
        ]);
    }

    private function renderWeek(Request $request, CarbonImmutable $weekStart, ?Employee $employee, ?Timesheet $timesheet, string $mode): Response
    {
        $company = $this->company();
        $timesheet?->load(['rows', 'reviewer:id,name']);
        $projects = $this->timesheets->projects($company);
        $projectIds = $projects->pluck('id')->merge($timesheet?->rows->pluck('project_id')->filter() ?? [])->unique();
        $editable = $mode === 'own' && $employee !== null && ($timesheet === null || $timesheet->isEditable())
            && $this->allowsErpPermission('erp.hrm.timesheet.submit');
        $canReview = $mode === 'review' && $timesheet?->status === 'submitted'
            && $this->timesheets->canReview($company, $request->user(), $timesheet);

        return Inertia::render('Erp/Hrm/Timesheets/Week', [
            'company' => $company,
            'mode' => $mode,
            'employee' => $employee?->only(['id', 'employee_number', 'full_name']),
            'timesheet' => $timesheet ? [
                ...$timesheet->only(['id', 'status', 'total_hours', 'billable_hours', 'notes', 'rejection_reason']),
                'submitted_at' => $timesheet->submitted_at?->toIso8601String(),
                'reviewed_at' => $timesheet->reviewed_at?->toIso8601String(),
                'reviewer' => $timesheet->reviewer?->name,
                'rows' => $timesheet->rows->map(fn (TimesheetRow $row) => $row->only([
                    'id', 'activity', 'project_id', 'task_id', 'description', 'is_billable', ...Timesheet::DAYS, 'total_hours',
                ]))->values(),
            ] : null,
            'week' => [
                'start' => $weekStart->toDateString(),
                'previous' => $weekStart->subWeek()->toDateString(),
                'next' => $weekStart->addWeek()->toDateString(),
                'days' => collect(Timesheet::DAYS)->map(fn ($day, $i) => [
                    'key' => $day,
                    'date' => $weekStart->addDays($i)->toDateString(),
                    'label' => $weekStart->addDays($i)->format('D j M'),
                ])->values(),
                'notes' => $employee ? $this->timesheets->weekNotes($employee, $weekStart) : (object) [],
            ],
            'projects' => $projects->values(),
            'tasks' => $projectIds->isEmpty() ? [] : Task::query()->whereIn('project_id', $projectIds)->orderBy('title')->get(['id', 'title', 'project_id']),
            'activities' => TimesheetRow::ACTIVITIES,
            'statusOptions' => Timesheet::STATUSES,
            'workspaceLinked' => (bool) $company->workspace_id,
            'canEdit' => $editable,
            'canWithdraw' => $mode === 'own' && $timesheet?->status === 'submitted',
            'canReview' => $canReview,
            'canReopen' => $mode === 'review' && in_array($timesheet?->status, ['submitted', 'approved'], true)
                && $this->allowsErpPermission('erp.hrm.timesheet.manage'),
            'canSeeTeam' => $this->seesAll() || $this->timesheets->directReportIds($request->user())->isNotEmpty(),
        ]);
    }

    private function seesAll(): bool
    {
        return $this->allowsErpPermission('erp.hrm.timesheet.approve') || $this->allowsErpPermission('erp.hrm.timesheet.manage');
    }

    /** Everything for approvers and HR; otherwise the person's own and their direct reports'. */
    private function visible(Request $request): Builder
    {
        if ($this->seesAll()) {
            return Timesheet::query();
        }
        $ids = $this->timesheets->directReportIds($request->user());
        if ($own = $this->ownEmployee($request)) {
            $ids->push($own->id);
        }

        return Timesheet::query()->whereIn('employee_id', $ids->all() ?: [0]);
    }

    private function canSee(Request $request, Timesheet $timesheet): bool
    {
        return $this->visible($request)->whereKey($timesheet->id)->exists();
    }

    private function ownEmployee(Request $request): ?Employee
    {
        return Employee::query()->where('user_id', $request->user()->id)->first();
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
