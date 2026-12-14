<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\GoogleMeeting;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\ZoomMeeting;
use App\Services\Calendar\IncomeAllocator;
use App\Traits\HasPermissionChecks;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CalendarController extends Controller
{
    use HasPermissionChecks;

    // The calendar is open to everyone in the workspace; tasks and meetings still
    // follow their own visibility rules below.
    public function index(Request $request)
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;

        if (! $workspace) {
            abort(404, __('No workspace found. Please select a workspace.'));
        }

        $events = collect();
        $userWorkspaceRole = $workspace->getMemberRole($user);

        // Get tasks
        try {
            $tasksQuery = Task::with(['project', 'assignedTo', 'taskStage'])
                ->whereHas('project', function ($q) use ($workspace) {
                    $q->where('workspace_id', $workspace->id);
                })
                ->whereNotNull('end_date');

            // Access control based on workspace role
            if ($userWorkspaceRole !== 'owner') {
                $tasksQuery->whereHas('project', function ($projectQuery) use ($user) {
                    $projectQuery->where(function ($q) use ($user) {
                        $q->whereHas('members', function ($memberQuery) use ($user) {
                            $memberQuery->where('user_id', $user->id);
                        })
                            ->orWhereHas('clients', function ($clientQuery) use ($user) {
                                $clientQuery->where('user_id', $user->id);
                            })
                            ->orWhere('created_by', $user->id);
                    });
                });

                // Filter tasks by assignment for members only (not clients)
                if ($userWorkspaceRole === 'member') {
                    $tasksQuery->where(function ($taskQuery) use ($user) {
                        $taskQuery->where('assigned_to', $user->id)
                            ->orWhere('created_by', $user->id);
                    });
                }
            }

            $tasks = $tasksQuery->get()->map(function ($task) {
                return [
                    'id' => 'task-'.$task->id,
                    'title' => $task->title,
                    'start' => $task->start_date ?: $task->end_date,
                    'end' => $task->end_date,
                    'type' => 'task',
                    'backgroundColor' => '#f59e0b',
                    'borderColor' => '#d97706',
                    'task_id' => $task->id,
                    'description' => $task->description,
                    'stage' => $task->taskStage?->name ?? 'To Do',
                    'priority' => $task->priority,
                    'start_date' => $task->start_date,
                    'due_date' => $task->end_date,
                    'progress' => $task->progress ?? 0,
                    'parent_name' => $task->project?->title,
                    'project_name' => $task->project?->title,
                    'is_googlecalendar_sync' => $task->is_googlecalendar_sync ?? false,
                ];
            });
            $events = $events->merge($tasks);
        } catch (\Exception $e) {
            // Skip if Task model doesn't exist
        }

        // Get zoom meetings
        try {
            $meetingsQuery = ZoomMeeting::with(['project', 'user'])
                ->forWorkspace($workspace->id);

            // Access control based on workspace role
            if ($userWorkspaceRole !== 'owner') {
                $meetingsQuery->whereHas('members', function ($memberQuery) use ($user) {
                    $memberQuery->where('user_id', $user->id);
                });
            }

            $meetings = $meetingsQuery->get()->map(function ($meeting) {
                return [
                    'id' => 'meeting-'.$meeting->id,
                    'title' => $meeting->title,
                    'start' => $meeting->start_time,
                    'end' => $meeting->end_time,
                    'type' => 'meeting',
                    'backgroundColor' => '#3b82f6',
                    'borderColor' => '#2563eb',
                    'meeting_id' => $meeting->id,
                    'description' => $meeting->description,
                    'status' => $meeting->status,
                    'start_time' => $meeting->start_time,
                    'duration' => $meeting->duration,
                    'parent_name' => $meeting->project?->title,
                    'join_url' => $meeting->join_url,
                    'start_url' => $meeting->start_url,
                    'is_googlecalendar_sync' => $meeting->is_googlecalendar_sync ?? false,
                ];
            });
            $events = $events->merge($meetings);
        } catch (\Exception $e) {
            // Skip if ZoomMeeting model doesn't exist
        }

        // Get google meetings
        try {
            $googleMeetingsQuery = GoogleMeeting::with(['project', 'user'])
                ->forWorkspace($workspace->id);

            // Access control based on workspace role
            if ($userWorkspaceRole !== 'owner') {
                $googleMeetingsQuery->whereHas('members', function ($memberQuery) use ($user) {
                    $memberQuery->where('user_id', $user->id);
                });
            }

            $googleMeetings = $googleMeetingsQuery->get()->map(function ($meeting) {
                return [
                    'id' => 'google-meeting-'.$meeting->id,
                    'title' => $meeting->title,
                    'start' => $meeting->start_time,
                    'end' => $meeting->end_time,
                    'type' => 'google_meeting',
                    'backgroundColor' => '#10B77F',
                    'borderColor' => '#059652ff',
                    'meeting_id' => $meeting->id,
                    'description' => $meeting->description,
                    'status' => $meeting->status,
                    'start_time' => $meeting->start_time,
                    'duration' => $meeting->duration,
                    'parent_name' => $meeting->project?->title,
                    'is_googlecalendar_sync' => $meeting->is_googlecalendar_sync ?? false,
                ];
            });
            $events = $events->merge($googleMeetings);
        } catch (\Exception $e) {
            // Skip if GoogleMeeting model doesn't exist
        }

        // Repeating events are listed from a year back to two years ahead.
        $windowFrom = now()->subYear()->startOfMonth();
        $windowTo = now()->addYears(2)->endOfMonth();
        $calendarEvents = CalendarEvent::with('creator:id,name')
            ->where('workspace_id', $workspace->id)
            ->get()
            ->flatMap(fn (CalendarEvent $event) => $event->repeats() ? $event->occurrencesBetween($windowFrom, $windowTo) : [$event])
            ->map(fn (CalendarEvent $event) => $this->eventPayload($event, $user));
        $events = $events->merge($calendarEvents);

        // Get Google Calendar sync settings from company owner
        $companyOwner = $workspace->owner; // Get the company owner
        $googleCalendarEnabled = getSetting('is_googlecalendar_sync', '0', $companyOwner->id, $workspace->id) === '1';

        $canCreateGoogleMeet = $userWorkspaceRole === 'member'
            || $this->checkPermission('google_meeting_create');

        return Inertia::render('calendar/index', [
            'events' => $events->values()->toArray(),
            'googleCalendarEnabled' => $googleCalendarEnabled,
            'canManageEvents' => true,
            'eventColours' => CalendarEvent::COLOURS,
            'defaultCurrency' => $this->defaultCurrency($workspace),
            'payPriorities' => CalendarEvent::PRIORITIES,
            'incomeBalances' => (new IncomeAllocator($workspace->id, $this->defaultCurrency($workspace)))->balances(),
            'canCreateGoogleMeet' => $canCreateGoogleMeet,
            'projects' => $canCreateGoogleMeet
                ? Project::forWorkspace($workspace->id)->get(['id', 'title'])
                : [],
            'members' => $canCreateGoogleMeet
                ? User::whereHas('workspaces', function ($query) use ($workspace) {
                    $query->where('workspace_id', $workspace->id)
                        ->where('status', 'active');
                })->get(['id', 'name', 'email'])
                : [],
        ]);
    }

    public function storeEvent(Request $request)
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;

        if (! $workspace) {
            abort(404, __('No workspace found. Please select a workspace.'));
        }

        CalendarEvent::create([
            ...$this->validatedEvent($request),
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
        ]);

        return redirect()->route('task-calendar.index')->with('success', __('Calendar event added.'));
    }

    public function updateEvent(Request $request, CalendarEvent $event)
    {
        $user = auth()->user();
        $this->authorizeOwnEvent($event, $user);

        $data = $this->validatedEvent($request);
        $payment = $data['kind'] === CalendarEvent::KIND_PAYMENT;
        if ($data['kind'] !== CalendarEvent::KIND_INCOME) {
            $event->received_amounts = null;
        }
        if ($data['repeat']) {
            // A repeating payment is marked paid one repeat at a time.
            $data['is_paid'] = false;
            $date = $request->validate(['occurrence_date' => ['nullable', 'date_format:Y-m-d']])['occurrence_date'] ?? null;
            if ($payment && $date && $event->repeat === $data['repeat']) {
                $event->setPaidOn($date, $request->boolean('is_paid'));
            }
            if (! $payment) {
                $event->paid_dates = null;
            }
        } else {
            $data['is_paid'] = $payment && $request->boolean('is_paid');
            $event->paid_dates = null;
        }
        // A new time, reminder or repeat setting means the reminders start again.
        if ($event->start_at?->ne($data['start_at']) || $event->remind_minutes !== $data['remind_minutes'] || $event->repeat !== $data['repeat'] || $event->interval() !== $data['repeat_interval']) {
            $data['reminded_at'] = null;
            $data['reminded_for'] = null;
        }
        $event->fill($data)->save();

        return redirect()->route('task-calendar.index')->with('success', __('Calendar event updated.'));
    }

    /** Records (or clears, with an empty amount) what came in on one date of an income entry. */
    public function recordReceived(Request $request, CalendarEvent $event)
    {
        $this->authorizeOwnEvent($event, auth()->user());
        abort_unless($event->isIncome(), 422, __('Only income entries take a received amount.'));

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ]);
        abort_unless($this->fallsOn($event, $data['date']), 422, __('This income is not expected on that date.'));

        $event->setReceivedOn($data['date'], isset($data['amount']) && $data['amount'] !== '' ? (float) $data['amount'] : null);
        $event->save();

        return back()->with('success', isset($data['amount']) ? __('Income recorded.') : __('Received amount cleared.'));
    }

    /** What to pay once the income on a date is in (see IncomeAllocator). */
    public function incomeSuggestions(Request $request, CalendarEvent $event)
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        if (! $workspace || (int) $event->workspace_id !== (int) $workspace->id) {
            abort(404);
        }
        abort_unless($event->isIncome(), 404);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        $result = (new IncomeAllocator($workspace->id, $this->defaultCurrency($workspace)))->suggest($event, $date);
        $owners = CalendarEvent::query()->whereIn('id', collect([...$result['suggested'], ...$result['waiting']])->pluck('event_id'))->get()->keyBy('id');
        $mark = fn (array $payment) => [
            ...collect($payment)->except('user_id')->all(),
            'can_mark' => (bool) $owners->get($payment['event_id'])?->canBeChangedBy($user),
        ];
        $result['suggested'] = array_map($mark, $result['suggested']);
        $result['waiting'] = array_map($mark, $result['waiting']);

        return response()->json($result);
    }

    /** Marks one payment (or one repeat of it) paid or unpaid. */
    public function markPaid(Request $request, CalendarEvent $event)
    {
        $this->authorizeOwnEvent($event, auth()->user());
        abort_unless($event->isPayment(), 422, __('Only payments can be marked paid.'));

        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'is_paid' => ['required', 'boolean']]);
        abort_unless($this->fallsOn($event, $data['date']), 422, __('This payment is not due on that date.'));

        if ($event->repeats()) {
            $event->setPaidOn($data['date'], (bool) $data['is_paid']);
        } else {
            $event->is_paid = (bool) $data['is_paid'];
        }
        $event->save();

        return back()->with('success', $data['is_paid'] ? __('Marked paid.') : __('Marked unpaid.'));
    }

    /** Whether the event (or one of its repeats) starts on this date. */
    private function fallsOn(CalendarEvent $event, string $date): bool
    {
        $day = Carbon::parse($date);

        return collect($event->occurrenceStarts($day->copy()->startOfDay(), $day->copy()->endOfDay()))
            ->contains(fn (Carbon $start) => $start->toDateString() === $date);
    }

    public function destroyEvent(CalendarEvent $event)
    {
        $user = auth()->user();
        $this->authorizeOwnEvent($event, $user);
        $event->delete();

        return redirect()->route('task-calendar.index')->with('success', __('Calendar event deleted.'));
    }

    /**
     * A printable list of the calendar for a period, with the payments due in
     * it and their totals per currency.
     */
    public function print(Request $request)
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;
        if (! $workspace) {
            abort(404, __('No workspace found. Please select a workspace.'));
        }

        $range = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($range['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($range['to'] ?? $from->copy()->endOfMonth())->endOfDay();
        if ($from->diffInDays($to) > 366) {
            $to = $from->copy()->addYear()->endOfDay();
        }

        $events = CalendarEvent::with('creator:id,name')
            ->where('workspace_id', $workspace->id)
            ->where('start_at', '<=', $to)
            ->where(fn ($q) => $q->where('end_at', '>=', $from)
                ->orWhere(fn ($r) => $r->whereNotNull('repeat')
                    ->where(fn ($u) => $u->whereNull('repeat_until')->orWhere('repeat_until', '>=', $from->toDateString()))))
            ->get()
            ->flatMap(fn (CalendarEvent $event) => $event->occurrencesBetween($from, $to))
            ->sortBy(fn (CalendarEvent $event) => $event->start_at->timestamp)
            ->values();

        $payments = $events->filter(fn (CalendarEvent $event) => $event->isPayment());
        $income = $events->filter(fn (CalendarEvent $event) => $event->isIncome())->values();
        $incomeTotals = $income->groupBy(fn (CalendarEvent $event) => $event->currency ?: '')
            ->map(fn ($group) => [
                'received' => $group->sum(fn (CalendarEvent $event) => (float) $event->receivedOn($event->start_at)),
                'expected' => $group->sum(fn (CalendarEvent $event) => (float) $event->amount),
                'recorded' => $group->filter(fn (CalendarEvent $event) => $event->receivedOn($event->start_at) !== null)->count(),
                'count' => $group->count(),
            ])
            ->sortKeys();
        $totals = $payments->groupBy(fn (CalendarEvent $event) => $event->currency ?: '')
            ->map(fn ($group) => [
                'due' => $group->where('is_paid', false)->sum(fn ($event) => (float) $event->amount),
                'paid' => $group->where('is_paid', true)->sum(fn ($event) => (float) $event->amount),
                'total' => $group->sum(fn ($event) => (float) $event->amount),
                'count' => $group->count(),
            ])
            ->sortKeys();

        // Per currency: what came in against what this period's payments add up to.
        $net = $totals->keys()->merge($incomeTotals->keys())->unique()->sort()
            ->mapWithKeys(fn ($currency) => [$currency => [
                'in' => $incomeTotals[$currency]['received'] ?? 0.0,
                'out' => $totals[$currency]['total'] ?? 0.0,
            ]]);

        return response()->view('calendar.print', [
            'workspace' => $workspace,
            'from' => $from,
            'to' => $to,
            'days' => $events->groupBy(fn (CalendarEvent $event) => $event->start_at->lt($from) ? $from->toDateString() : $event->start_at->toDateString()),
            'payments' => $payments,
            'totals' => $totals,
            'income' => $income,
            'incomeTotals' => $incomeTotals,
            'net' => $net,
            'printedBy' => $user->name,
        ]);
    }

    private function validatedEvent(Request $request): array
    {
        $validated = $request->validate([
            'kind' => ['nullable', 'in:event,payment,income'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'start_at' => ['required', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'amount' => ['nullable', 'required_if:kind,payment', 'numeric', 'min:0', 'max:9999999999999'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'remind_minutes' => ['nullable', 'integer', 'in:'.implode(',', CalendarEvent::REMINDERS)],
            'repeat' => ['nullable', 'in:none,'.implode(',', array_keys(CalendarEvent::REPEATS))],
            'repeat_interval' => ['nullable', 'integer', 'min:1', 'max:365'],
            'pay_priority' => ['nullable', 'integer', 'in:'.implode(',', array_keys(CalendarEvent::PRIORITIES))],
            'repeat_until' => ['nullable', 'date', 'after_or_equal:'.substr((string) $request->input('start_at'), 0, 10)],
        ]);
        $repeat = ($validated['repeat'] ?? 'none') === 'none' ? null : $validated['repeat'];

        $kind = $validated['kind'] ?? CalendarEvent::KIND_EVENT;
        $payment = $kind === CalendarEvent::KIND_PAYMENT;
        // Income carries an (optional) expected amount and a currency, like a payment.
        $money = $payment || $kind === CalendarEvent::KIND_INCOME;
        $start = Carbon::parse($validated['start_at']);

        return [
            'kind' => $kind,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'start_at' => $start,
            'end_at' => isset($validated['end_at']) && ! $money ? Carbon::parse($validated['end_at']) : $start,
            'amount' => $money && isset($validated['amount']) && $validated['amount'] !== '' ? $validated['amount'] : null,
            'currency' => $money ? strtoupper($validated['currency'] ?? '') ?: null : null,
            'pay_priority' => $payment ? (int) ($validated['pay_priority'] ?? CalendarEvent::DEFAULT_PRIORITY) : null,
            'color' => isset($validated['color']) ? strtolower($validated['color']) : null,
            'remind_minutes' => isset($validated['remind_minutes']) ? (int) $validated['remind_minutes'] : null,
            'repeat' => $repeat,
            'repeat_interval' => $repeat ? (int) ($validated['repeat_interval'] ?? 1) : 1,
            'repeat_until' => $repeat && ! empty($validated['repeat_until']) ? Carbon::parse($validated['repeat_until'])->toDateString() : null,
        ];
    }

    private function authorizeOwnEvent(CalendarEvent $event, User $user): void
    {
        $workspace = $user->currentWorkspace;
        if (! $user->isSuperAdmin() && (! $workspace || (int) $event->workspace_id !== (int) $workspace->id)) {
            abort(404);
        }
        if (! $event->canBeChangedBy($user)) {
            abort(403, __('Only the person who added this event can change or delete it.'));
        }
    }

    private function eventPayload(CalendarEvent $event, User $user): array
    {
        $colour = $event->displayColour();
        $series = $event->relationLoaded('series') ? $event->getRelation('series') : $event;

        return [
            'id' => 'calendar-event-'.$event->id.($event->repeats() ? '-'.$event->start_at->format('Ymd') : ''),
            'event_id' => $event->id,
            'title' => $event->title,
            // Wall-clock time as it was typed, read by the browser as local time.
            'start' => $event->start_at->format('Y-m-d\TH:i:s'),
            'end' => ($event->end_at ?? $event->start_at)->format('Y-m-d\TH:i:s'),
            'type' => 'calendar_event',
            'kind' => $event->kind ?: CalendarEvent::KIND_EVENT,
            'backgroundColor' => $colour,
            'borderColor' => $colour,
            'color' => $colour,
            'custom_color' => $event->color,
            'description' => $event->description,
            'amount' => $event->amount,
            'currency' => $event->currency,
            'is_paid' => (bool) $event->is_paid,
            'pay_priority' => $event->isPayment() ? $event->priority() : null,
            'received' => $event->isIncome() ? $event->receivedOn($event->start_at) : null,
            'remind_minutes' => $event->remind_minutes,
            'repeat' => $event->repeat,
            'repeat_interval' => $event->interval(),
            'repeat_until' => $event->repeat_until?->toDateString(),
            'repeat_label' => $event->repeatLabel(),
            'occurrence_date' => $event->start_at->toDateString(),
            // The first repeat's dates, which the edit form changes.
            'series_start' => $series->start_at->format('Y-m-d\TH:i:s'),
            'series_end' => ($series->end_at ?? $series->start_at)->format('Y-m-d\TH:i:s'),
            'owner_name' => $event->creator?->name,
            'can_edit' => $event->canBeChangedBy($user),
        ];
    }

    private function defaultCurrency($workspace): string
    {
        $currency = (string) getSetting('defaultCurrency', '', $workspace->owner_id, $workspace->id);

        return preg_match('/^[A-Za-z]{3}$/', $currency) ? strtoupper($currency) : 'USD';
    }

    public function getTask(Task $task)
    {
        $this->authorizePermission('task_view');

        $user = auth()->user();
        $workspace = $user->currentWorkspace;

        if (! $workspace || $task->project->workspace_id != $workspace->id) {
            abort(403, 'Task not found in current workspace.');
        }

        $task->load([
            'project',
            'taskStage',
            'assignedTo',
            'creator',
        ]);

        return response()->json([
            'task' => $task,
        ]);
    }
}
