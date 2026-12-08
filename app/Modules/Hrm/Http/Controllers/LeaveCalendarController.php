<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Modules\Core\Services\DocumentRenderer;
use App\Modules\Hrm\Enums\LeaveRequestStatus;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\PublicHoliday;
use App\Modules\Hrm\Services\LeaveCoverService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who is away when: approved and pending leave on a month or week grid,
 * with public holidays. HR, leave managers and approvers see everyone;
 * other staff see the people in their own department, without reasons.
 */
class LeaveCalendarController extends HrmController
{
    private const SHOWN = [LeaveRequestStatus::Approved, LeaveRequestStatus::Submitted, LeaveRequestStatus::InApproval];

    public function index(Request $request): Response
    {
        return Inertia::render('Erp/Hrm/Leave/Calendar', $this->calendar($request));
    }

    /** The same period and people as the screen, as a printable landscape PDF. */
    public function pdf(Request $request, DocumentRenderer $renderer): HttpResponse
    {
        $data = $this->calendar($request);
        $start = CarbonImmutable::parse($data['range']['start']);
        $end = CarbonImmutable::parse($data['range']['end']);
        $anchor = CarbonImmutable::parse($data['anchor']);
        $title = $data['view'] === 'week'
            ? 'Leave calendar · '.$start->format('j M').' – '.$end->format('j M Y')
            : 'Leave calendar · '.$anchor->format('F Y');
        $who = match ($data['scope']) {
            'all' => $data['departmentId']
                ? (collect($data['departments'])->firstWhere('value', $data['departmentId'])['label'] ?? 'One department')
                : 'Everyone',
            'department' => $data['scopeLabel'] ?? 'My department',
            default => 'My leave',
        };

        $weeks = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $weeks[intdiv((int) $start->diffInDays($day), 7)][] = $day;
        }

        $pdf = $renderer->renderForCompany($data['company'], 'pdf.documents.leave-calendar', [
            'documentTitle' => $title,
            'title' => $title,
            'who' => $who,
            'view' => $data['view'],
            'month' => $anchor->month,
            'weeks' => $weeks,
            'entries' => $data['entries'],
            'holidays' => $data['holidays']->keyBy('date'),
        ]);
        $filename = Str::slug('leave calendar '.($data['view'] === 'week' ? $start->toDateString() : $anchor->format('Y m'))).'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /** What the calendar shows for this request: the period, the leave in it and who may see it. */
    private function calendar(Request $request): array
    {
        $view = $request->input('view') === 'week' ? 'week' : 'month';
        $anchor = $this->anchor((string) $request->input('date', ''));
        [$start, $end] = $view === 'week'
            ? [$anchor->startOfWeek(CarbonInterface::MONDAY), $anchor->endOfWeek(CarbonInterface::SUNDAY)]
            : [$anchor->startOfMonth()->startOfWeek(CarbonInterface::MONDAY), $anchor->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY)];

        $seesAll = $this->allowsErpPermission('erp.hrm.leave.approve')
            || $this->allowsErpPermission('erp.hrm.leave.manage')
            || $this->allowsErpPermission('erp.hrm.employee.view');
        $own = Employee::query()->where('user_id', $request->user()->id)->first();
        $departmentId = $seesAll ? ($request->integer('department_id') ?: null) : $own?->department_id;

        $entries = LeaveRequest::query()
            ->with(['employee:id,employee_number,first_name,middle_name,last_name,department_id,user_id', 'employee.department:id,name', 'leaveType:id,name,color'])
            ->whereIn('status', array_map(fn (LeaveRequestStatus $s) => $s->value, self::SHOWN))
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->when(! $seesAll, fn ($q) => $own === null
                ? $q->whereRaw('1 = 0')
                : $q->whereHas('employee', fn ($e) => $own->department_id
                    ? $e->where('department_id', $own->department_id)
                    : $e->whereKey($own->id)))
            ->when($seesAll && $departmentId, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $departmentId)))
            ->orderBy('start_date')
            ->get()
            ->map(fn (LeaveRequest $leave) => [
                'id' => $leave->id,
                'employee' => $leave->employee?->full_name ?? 'Unknown',
                'department' => $leave->employee?->department?->name,
                'type' => $leave->leaveType?->name ?? 'Leave',
                'color' => $this->color($leave->leaveType?->color),
                'start' => $leave->start_date->toDateString(),
                'end' => $leave->end_date->toDateString(),
                'days' => (float) $leave->total_days,
                'status' => $leave->status instanceof LeaveRequestStatus ? $leave->status->value : (string) $leave->status,
                'mine' => $own !== null && (int) $leave->employee_id === (int) $own->id,
                'href' => $seesAll || ($own !== null && (int) $leave->employee_id === (int) $own->id)
                    ? route('erp.hrm.leave.requests.show', $leave->id) : null,
            ])
            ->values();

        $today = CarbonImmutable::today()->toDateString();

        return [
            'company' => $this->company(),
            'view' => $view,
            'anchor' => $anchor->toDateString(),
            'range' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'entries' => $entries,
            'holidays' => $this->holidays($start, $end),
            'departments' => $seesAll ? Department::query()->orderBy('name')->get(['id', 'name'])->map(fn ($d) => ['value' => $d->id, 'label' => $d->name]) : [],
            'departmentId' => $departmentId,
            'scope' => $seesAll ? 'all' : ($own === null ? 'none' : ($own->department_id ? 'department' : 'self')),
            'scopeLabel' => ! $seesAll && $own?->department_id ? Department::query()->whereKey($own->department_id)->value('name') : null,
            'awayToday' => $entries->filter(fn ($e) => $e['status'] === 'approved' && $e['start'] <= $today && $e['end'] >= $today)->pluck('employee')->unique()->values(),
            'canRequest' => $this->allowsErpPermission('erp.hrm.leave.request') && $own !== null,
            // Clashes and short staffing, for the departments this person can see.
            'warnings' => match (true) {
                $seesAll => app(LeaveCoverService::class)->warnings($start, $end, $departmentId ? [$departmentId] : null),
                $own?->department_id !== null => app(LeaveCoverService::class)->warnings($start, $end, [(int) $own->department_id]),
                default => collect(),
            },
        ];
    }

    private function anchor(string $date): CarbonImmutable
    {
        try {
            return preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $date)
                ? CarbonImmutable::parse(strlen($date) === 7 ? "{$date}-01" : $date)->startOfDay()
                : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }

    /** @return Collection<int, array{date: string, name: string}> */
    private function holidays(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $years = range($start->year, $end->year);

        return PublicHoliday::query()
            ->where(fn ($q) => $q->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->orWhere('is_recurring', true))
            ->get(['name', 'date', 'is_recurring'])
            ->flatMap(fn (PublicHoliday $holiday) => $holiday->is_recurring
                ? array_map(fn (int $year) => ['date' => sprintf('%04d-%s', $year, $holiday->date->format('m-d')), 'name' => $holiday->name], $years)
                : [['date' => $holiday->date->toDateString(), 'name' => $holiday->name]])
            ->filter(fn (array $h) => $h['date'] >= $start->toDateString() && $h['date'] <= $end->toDateString())
            ->unique('date')
            ->sortBy('date')
            ->values();
    }

    private function color(?string $value): string
    {
        return $value && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : '#3b82f6';
    }
}
