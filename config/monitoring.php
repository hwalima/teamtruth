<?php

/*
|--------------------------------------------------------------------------
| Error monitoring
|--------------------------------------------------------------------------
|
| Every unexpected error (not 404s, validation or sign-in failures) is kept
| in the error_reports table, one row per error and place, with a count.
| A new error, or one marked fixed that comes back, is emailed at once
| (at most `max_alerts_per_hour`); `errors:digest` emails the last day's
| errors every morning. `php artisan errors:list` shows and resolves them.
|
*/

return [

    'enabled' => (bool) env('ERROR_MONITORING', true),

    // Who is emailed; falls back to the backup alert address.
    'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('ERROR_NOTIFY', env('BACKUP_NOTIFY', '')))))),

    // Immediate emails stop here each hour; the morning digest still lists everything.
    'max_alerts_per_hour' => (int) env('ERROR_MAX_ALERTS_PER_HOUR', 10),

    // Errors not seen for this many days are deleted.
    'keep_days' => (int) env('ERROR_KEEP_DAYS', 90),

];
