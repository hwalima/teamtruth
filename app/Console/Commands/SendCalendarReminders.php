<?php

namespace App\Console\Commands;

use App\Models\CalendarEvent;
use App\Notifications\CalendarEventReminderNotification;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs every five minutes from the scheduler: emails each calendar event's
 * owner once its reminder time has come (e.g. a day before a payment is due).
 * Paid payment reminders and events more than a day past are skipped. A
 * repeating event is reminded once for every repeat.
 */
class SendCalendarReminders extends Command
{
    protected $signature = 'calendar:send-reminders';

    protected $description = 'Email event owners the reminders they asked for on the shared calendar';

    public function handle(): int
    {
        $now = CalendarEvent::wallClockNow();
        $sent = 0;
        $failed = false;

        // Nothing is reminded more than the longest choice (a week) ahead.
        $horizon = $now->copy()->addMinutes(max(CalendarEvent::REMINDERS));
        $from = $now->copy()->subDay();

        $single = CalendarEvent::query()
            ->with('creator')
            ->whereNull('repeat')
            ->whereNotNull('remind_minutes')
            ->whereNull('reminded_at')
            ->where('is_paid', false)
            ->where('start_at', '>=', $from)
            ->where('start_at', '<=', $horizon)
            ->get()
            ->map(fn (CalendarEvent $event) => [$event, $event, $event->start_at]);

        // For a repeating event: the next repeat not yet reminded, unless it is already paid.
        $repeating = CalendarEvent::query()
            ->with('creator')
            ->whereNotNull('repeat')
            ->whereNotNull('remind_minutes')
            ->where('start_at', '<=', $horizon)
            ->where(fn ($q) => $q->whereNull('repeat_until')->orWhere('repeat_until', '>=', $from->toDateString()))
            ->get()
            ->map(function (CalendarEvent $event) use ($from, $horizon) {
                $next = collect($event->occurrencesBetween($from, $horizon))
                    ->first(fn (CalendarEvent $copy) => ! $copy->is_paid && $copy->start_at->gte($from)
                        && (! $event->reminded_for || $copy->start_at->gt($event->reminded_for)));

                return $next ? [$event, $next, $next->start_at] : null;
            })
            ->filter();

        $single->concat($repeating)
            ->filter(fn (array $due) => $due[2]->copy()->subMinutes($due[0]->remind_minutes)->lte($now))
            ->sortBy(fn (array $due) => $due[2]->timestamp)
            ->each(function (array $due) use (&$sent, &$failed) {
                [$event, $occurrence, $start] = $due;
                // Marked first, so a mail failure never sends the same reminder every five minutes.
                $event->forceFill($event->repeats() ? ['reminded_for' => $start] : ['reminded_at' => now()])->save();
                if (! $event->creator) {
                    return;
                }
                try {
                    $event->creator->notify(new CalendarEventReminderNotification($occurrence));
                    $sent++;
                } catch (Throwable $exception) {
                    $failed = true;
                    report($exception);
                    $this->error("Event {$event->id}: {$exception->getMessage()}");
                }
            });

        $this->info("{$sent} reminder(s) sent.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
