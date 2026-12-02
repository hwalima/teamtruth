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
