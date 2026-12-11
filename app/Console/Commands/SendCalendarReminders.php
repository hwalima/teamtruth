<?php

namespace App\Console\Commands;

use App\Models\CalendarEvent;
use App\Notifications\CalendarEventReminderNotification;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs every five minutes from the scheduler: emails each calendar event's
 * owner once its reminder time has come (e.g. a day before a payment is due).
 * Paid payment reminders and events more than a day past are skipped.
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

        CalendarEvent::query()
            ->with('creator')
            ->whereNotNull('remind_minutes')
            ->whereNull('reminded_at')
            ->where('is_paid', false)
            ->where('start_at', '>=', $now->copy()->subDay())
            // Nothing is reminded more than the longest choice (a week) ahead.
            ->where('start_at', '<=', $now->copy()->addMinutes(max(CalendarEvent::REMINDERS)))
            ->orderBy('start_at')
            ->get()
            ->filter(fn (CalendarEvent $event) => $event->start_at->copy()->subMinutes($event->remind_minutes)->lte($now))
            ->each(function (CalendarEvent $event) use (&$sent, &$failed) {
                // Marked first, so a mail failure never sends the same reminder every five minutes.
                $event->forceFill(['reminded_at' => now()])->save();
                if (! $event->creator) {
                    return;
                }
                try {
                    $event->creator->notify(new CalendarEventReminderNotification($event));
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
