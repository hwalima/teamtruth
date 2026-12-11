<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled work. The server runs `php artisan schedule:run` every minute from
| cron; each job below decides when it is actually due.
*/
Schedule::command('hrm:expiry-alerts')->timezone('Africa/Harare')->dailyAt('07:00')->withoutOverlapping()->onOneServer();
Schedule::command('erp:approval-digest')->timezone('Africa/Harare')->weekdays()->dailyAt('07:00')->withoutOverlapping()->onOneServer();

// Recurring invoices are created as drafts only; someone still reviews and sends them.
Schedule::command('invoicing:generate-recurring')->timezone('Africa/Harare')->dailyAt('06:00')->withoutOverlapping()->onOneServer();
// Overdue reminders go only when an invoice crosses 7, 14 or 30 days overdue.
Schedule::command('invoicing:send-payment-reminders')->timezone('Africa/Harare')->weekdays()->dailyAt('08:00')->withoutOverlapping()->onOneServer();
// Approvals past their step's target time: alert the approvers once, and the owner.
Schedule::command('erp:approval-escalate')->hourly()->withoutOverlapping()->onOneServer();
// Shared calendar: email each event's owner when the reminder they chose comes due.
Schedule::command('calendar:send-reminders')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
