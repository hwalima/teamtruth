<?php

namespace App\Models;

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
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'reminded_at' => 'datetime',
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

    public function displayColour(): string
    {
        return $this->color ?: ($this->isPayment() ? '#f59e0b' : '#8b5cf6');
    }
}
