<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An event on the shared projects calendar: a plain event, or a payment
 * reminder with an amount due. Anyone in the workspace can see them; only
 * the person who added one (or a super admin) can change or delete it.
 */
class CalendarEvent extends Model
{
    public const KIND_EVENT = 'event';

    public const KIND_PAYMENT = 'payment';

    /** Colours offered in the form; any other #rrggbb colour is also accepted. */
    public const COLOURS = ['#8b5cf6', '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#ec4899', '#14b8a6', '#64748b'];

    /**
     * Times are saved as people type them (local wall-clock time, no zone),
     * so "now" for reminders is the same wall clock in this zone.
     */
    public const TIMEZONE = 'Africa/Harare';

    /** Reminder choices, in minutes before the start. */
    public const REMINDERS = [0, 15, 60, 1440, 2880, 10080];

    /** How an event can repeat. */
    public const REPEATS = ['daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month', 'yearly' => 'Every year'];

    /** Never more repeats than this are listed for one event in one go. */
    public const MAX_OCCURRENCES = 1000;

    protected $fillable = [
        'workspace_id',
        'user_id',
        'kind',
        'title',
        'description',
        'start_at',
        'end_at',
        'amount',
        'currency',
        'is_paid',
        'color',
        'remind_minutes',
        'reminded_at',
        'repeat',
        'repeat_until',
        'paid_dates',
        'reminded_for',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'reminded_at' => 'datetime',
        'reminded_for' => 'datetime',
        'repeat_until' => 'date',
        'paid_dates' => 'array',
        'amount' => 'decimal:2',
        'is_paid' => 'boolean',
        'remind_minutes' => 'integer',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function wallClockNow(): Carbon
    {
        return Carbon::parse(now(self::TIMEZONE)->format('Y-m-d H:i:s'));
    }

    public function isPayment(): bool
    {
        return $this->kind === self::KIND_PAYMENT;
    }

    public function canBeChangedBy(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id || $user->isSuperAdmin();
    }

    public function repeats(): bool
    {
        return isset(self::REPEATS[$this->repeat ?? '']);
    }

    /** The start of the n-th repeat (0 = the first), always counted from the first so month ends never drift. */
    public function nthStart(int $n): Carbon
    {
        $start = $this->start_at->copy();

        return match ($this->repeat) {
            'daily' => $start->addDays($n),
            'weekly' => $start->addWeeks($n),
            'monthly' => $start->addMonthsNoOverflow($n),
            'yearly' => $start->addYearsNoOverflow($n),
            default => $start,
        };
    }

    /**
     * Starts of the repeats that overlap $from..$to (just the event itself when
     * it does not repeat), never past repeat_until.
     *
     * @return list<Carbon>
     */
    public function occurrenceStarts(CarbonInterface $from, CarbonInterface $to): array
    {
        $length = $this->start_at->diffInSeconds($this->end_at ?? $this->start_at, true);
        if (! $this->repeats()) {
            return $this->start_at->lte($to) && $this->start_at->copy()->addSeconds($length)->gte($from) ? [$this->start_at->copy()] : [];
        }

        $until = $this->repeat_until?->copy()->endOfDay();
        // Jump close to $from instead of walking every repeat since the first.
        $n = 0;
        if ($from->gt($this->start_at)) {
            $gap = $this->start_at->diffInDays($from, true);
            $n = max(0, (int) floor(match ($this->repeat) {
                'daily' => $gap,
                'weekly' => $gap / 7,
                'monthly' => $gap / 31,
                default => $gap / 366,
            }) - 1);
        }

        $starts = [];
        for ($i = 0; $i < self::MAX_OCCURRENCES * 2 && count($starts) < self::MAX_OCCURRENCES; $i++, $n++) {
            $start = $this->nthStart($n);
            if ($start->gt($to) || ($until && $start->gt($until))) {
                break;
            }
            if ($start->copy()->addSeconds($length)->gte($from)) {
                $starts[] = $start;
            }
        }

        return $starts;
    }

    /**
     * One copy of this event per repeat in $from..$to, each with its own dates
     * and paid state, ready to list or print. Copies are never saved.
     *
     * @return list<self>
     */
    public function occurrencesBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $this->repeats()) {
            return $this->occurrenceStarts($from, $to) ? [$this] : [];
        }

        $length = $this->start_at->diffInSeconds($this->end_at ?? $this->start_at, true);

        return array_map(function (Carbon $start) use ($length) {
            $copy = clone $this;
            $copy->setAttribute('start_at', $start);
            $copy->setAttribute('end_at', $start->copy()->addSeconds($length));
            $copy->setAttribute('is_paid', $this->isPaidOn($start));
            $copy->setRelation('series', $this);

            return $copy;
        }, $this->occurrenceStarts($from, $to));
    }

    public function isPaidOn(CarbonInterface $start): bool
    {
        return $this->repeats()
            ? in_array($start->toDateString(), $this->paid_dates ?? [], true)
            : (bool) $this->is_paid;
    }

    /** Marks one repeat of a payment paid or unpaid. */
    public function setPaidOn(string $date, bool $paid): void
    {
        $dates = collect($this->paid_dates ?? [])->reject(fn ($d) => $d === $date);
        if ($paid) {
            $dates->push($date);
        }
        $this->paid_dates = $dates->sort()->values()->all() ?: null;
    }

    public function repeatLabel(): ?string
    {
        if (! $this->repeats()) {
            return null;
        }

        return self::REPEATS[$this->repeat].($this->repeat_until ? ' until '.$this->repeat_until->format('j M Y') : '');
    }

    public function displayColour(): string
    {
        return $this->color ?: ($this->isPayment() ? '#f59e0b' : '#8b5cf6');
    }
}
