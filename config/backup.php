<?php

/*
|--------------------------------------------------------------------------
| Nightly backups
|--------------------------------------------------------------------------
|
| `php artisan backup:run` dumps the database, zips it with the uploaded
| files and sends the zip to the `backups` disk (a private S3-compatible
| bucket, e.g. Cloudflare R2 or Backblaze B2). Old backups are pruned with
| the keep rules below. `php artisan backup:verify` downloads a backup and
| checks it can be restored. See the blueprint, "Backups", for the restore.
|
*/

return [

    // The filesystem disk the backups go to (see config/filesystems.php).
    'disk' => env('BACKUP_DISK', 'backups'),

    // Folder inside the bucket, so one bucket can hold several apps.
    'folder' => env('BACKUP_FOLDER', 'erp'),

    // Folders zipped with the database (uploaded files and private documents).
    'include' => [
        'files/public' => storage_path('app/public'),
        'files/private' => storage_path('app/private'),
    ],

    // Where the zip is built before it is uploaded.
    'temp' => storage_path('app/backup-temp'),

    // How many of the newest backups to also keep on this server (0 = none).
    'keep_local' => (int) env('BACKUP_KEEP_LOCAL', 1),

    // Smart keep: every backup for `daily` days, then the newest of each week
    // for `weekly` weeks, then the newest of each month for `monthly` months.
    'keep' => [
        'daily' => (int) env('BACKUP_KEEP_DAILY', 14),
        'weekly' => (int) env('BACKUP_KEEP_WEEKLY', 8),
        'monthly' => (int) env('BACKUP_KEEP_MONTHLY', 12),
    ],

    // mysqldump is used when the host allows it; otherwise the database is
    // dumped table by table from PHP.
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

    // Who is emailed when a backup or a check fails (comma separated).
    'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_NOTIFY', ''))))),

];
