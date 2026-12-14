<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

class BackupList extends Command
{
    protected $signature = 'backup:list {--download= : Copy this backup to storage/app/backups on the server}';

    protected $description = 'List the backups in the backup bucket, or download one to the server';

    public function handle(BackupService $backups): int
    {
        $disk = $backups->disk();

        if ($path = $this->option('download')) {
            if (! $disk->exists($path)) {
                $this->error("No backup called {$path}.");

                return self::FAILURE;
            }
            $folder = storage_path('app/backups');
            if (! is_dir($folder)) {
                mkdir($folder, 0755, true);
            }
            $in = $disk->readStream($path);
            $out = fopen($folder.'/'.basename($path), 'w');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
            $this->info('Saved to '.$folder.'/'.basename($path));

            return self::SUCCESS;
        }

        $list = $backups->list();
        if ($list === []) {
            $this->warn('There are no backups yet.');

            return self::SUCCESS;
        }

        $this->table(['Backup', 'Taken (Harare)', 'Size'], collect($list)->map(fn ($takenAt, $path) => [
            $path,
            $takenAt->copy()->setTimezone('Africa/Harare')->format('D j M Y H:i'),
            Number::fileSize($disk->size($path), 1),
        ])->values()->all());

        return self::SUCCESS;
    }
}
