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

// Off-server backups (config/backup.php), once the backup bucket is set in .env:
// database and uploaded files every night, and a weekly check that the newest one restores.
$backupsReady = fn (): bool => config('backup.disk') !== 'backups' || filled(config('filesystems.disks.backups.bucket'));
Schedule::command('backup:run')->timezone('Africa/Harare')->dailyAt('01:30')->when($backupsReady)->withoutOverlapping(720)->onOneServer();
Schedule::command('backup:verify')->timezone('Africa/Harare')->sundays()->at('04:00')->when($backupsReady)->withoutOverlapping(720)->onOneServer();

// Errors: a morning email of the last day's errors (none sent if there were none), and old ones cleared.
Schedule::command('errors:digest')->timezone('Africa/Harare')->dailyAt('07:30')->withoutOverlapping()->onOneServer();

// Background jobs (emails, invoice PDFs): shared hosting has no always-on worker, so the
// every-minute scheduler starts one that works through the queue and stops when it is empty.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3 --backoff=60 --timeout=50')
    ->everyMinute()->withoutOverlapping(5)->runInBackground()->onOneServer()
    ->when(fn (): bool => config('queue.default') !== 'sync');
// Failed jobs older than a month are cleared.
Schedule::command('queue:prune-failed --hours=720')->timezone('Africa/Harare')->dailyAt('03:15');
