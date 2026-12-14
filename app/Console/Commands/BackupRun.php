<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Number;
use Throwable;

class BackupRun extends Command
{
    protected $signature = 'backup:run {--no-prune : Keep every older backup this time}';

    protected $description = 'Back up the database and uploaded files to the off-server backup bucket, then prune old backups';

    public function handle(BackupService $backups): int
    {
        @set_time_limit(0);

        try {
            $result = $backups->run();
            $this->info("Backed up {$result['tables']} tables ({$result['method']}) and {$result['files']} files: {$result['path']} (".Number::fileSize($result['size'], 1).')');
            Log::info('Backup written', $result);

            if (! $this->option('no-prune')) {
                $deleted = $backups->prune();
                $this->line(count($deleted).' older backup(s) removed by the keep rules.');
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());
            self::notifyFailure('The nightly backup failed', 'The backup of '.config('app.url').' failed at '.now()->toDateTimeString().":\n\n".$e->getMessage()."\n\nRun `php artisan backup:run` on the server to see the error, then fix it today: until a backup runs, nothing new is safe off the server.");

            return self::FAILURE;
        }
    }

    /** Emails the people in BACKUP_NOTIFY; a failed email never hides the original failure. */
    public static function notifyFailure(string $subject, string $body): void
    {
        $to = (array) config('backup.notify');
        if ($to === []) {
            return;
        }
        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject($subject.' · '.config('app.name')));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
