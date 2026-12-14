<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use Throwable;

class BackupVerify extends Command
{
    protected $signature = 'backup:verify {path? : A backup from backup:list (the newest if left out)}';

    protected $description = 'Download a backup and check it would restore: the zip opens, the database dump is complete and creates every table, all files are there';

    public function handle(BackupService $backups): int
    {
        @set_time_limit(0);

        try {
            $result = $backups->verify($this->argument('path'));
            $this->info("{$result['path']} is good: taken {$result['taken_at']}, ".Number::fileSize($result['size'], 1).", {$result['tables']} tables, {$result['files']} files.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup check failed: '.$e->getMessage());
            BackupRun::notifyFailure('The weekly backup check failed', 'The backup check of '.config('app.url').' failed at '.now()->toDateTimeString().":\n\n".$e->getMessage()."\n\nRun `php artisan backup:verify` on the server to see the error.");

            return self::FAILURE;
        }
    }
}
