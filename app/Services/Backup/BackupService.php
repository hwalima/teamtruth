<?php

namespace App\Services\Backup;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

/**
 * Makes a backup zip (database.sql, manifest.json and the uploaded files),
 * sends it to the backup disk, prunes old ones, and checks a backup can be
 * restored.
 */
class BackupService
{
    private const PATTERN = '/backup-(\d{4}-\d{2}-\d{2}-\d{6})\.zip$/';

    public function __construct(private readonly DatabaseDumper $dumper) {}

    public function disk(): Filesystem
    {
        $name = (string) config('backup.disk');
        $settings = (array) config("filesystems.disks.{$name}");
        if (($settings['driver'] ?? null) === 's3') {
            $missing = array_keys(array_filter([
                'BACKUP_S3_BUCKET' => blank($settings['bucket'] ?? null),
                'BACKUP_S3_KEY' => blank($settings['key'] ?? null),
                'BACKUP_S3_SECRET' => blank($settings['secret'] ?? null),
                'BACKUP_S3_ENDPOINT' => blank($settings['endpoint'] ?? null),
            ]));
            if ($missing !== []) {
                throw new RuntimeException('The backup bucket is not set up: add '.implode(', ', $missing).' to .env, then run `php artisan config:cache`.');
            }
        }

        return Storage::disk($name);
    }

    /**
     * @return array{path: string, size: int, tables: int, files: int, method: string}
     */
    public function run(): array
    {
        $disk = $this->disk(); // fail early, before dumping, if the bucket is not set up
        $now = Carbon::now('UTC');
        $name = 'backup-'.$now->format('Y-m-d-His').'.zip';
        $temp = (string) config('backup.temp');
        File::ensureDirectoryExists($temp);

        $sql = $temp.'/database-'.$now->format('YmdHis').'.sql';
        $zipPath = $temp.'/'.$name;

        try {
            $dump = $this->dumper->dump($sql);

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Cannot create {$zipPath}.");
            }
            $zip->addFile($sql, 'database.sql');

            $files = 0;
            foreach ((array) config('backup.include') as $folder => $source) {
                foreach ($this->filesIn((string) $source, [$temp]) as $file) {
                    $zip->addFile($file->getPathname(), $folder.'/'.$this->relative((string) $source, $file->getPathname()));
                    $files++;
                }
            }

            $zip->addFromString('manifest.json', (string) json_encode([
                'app' => config('app.name'),
                'url' => config('app.url'),
                'taken_at' => $now->toIso8601String(),
                'database' => ['method' => $dump['method'], 'tables' => $dump['tables']],
                'files' => $files,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            if (! $zip->close()) {
                throw new RuntimeException('The backup zip could not be written.');
            }

            $remote = trim((string) config('backup.folder'), '/').'/'.$name;
            $stream = fopen($zipPath, 'r');
            try {
                $disk->writeStream($remote, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $size = (int) filesize($zipPath);
            $this->keepLocalCopy($zipPath, $name);

            return ['path' => $remote, 'size' => $size, 'tables' => count($dump['tables']), 'files' => $files, 'method' => $dump['method']];
        } finally {
            @unlink($sql);
            @unlink($zipPath);
        }
    }

    /**
     * Backups on the backup disk, newest first.
     *
     * @return array<string, CarbonInterface> path => when it was taken
     */
    public function list(): array
    {
        $backups = [];
        foreach ($this->disk()->files(trim((string) config('backup.folder'), '/')) as $path) {
            if (preg_match(self::PATTERN, $path, $match)) {
                $backups[$path] = Carbon::createFromFormat('Y-m-d-His', $match[1], 'UTC');
            }
        }
        arsort($backups);

        return $backups;
    }

    /** @return array<int, string> the backups deleted */
    public function prune(?CarbonInterface $now = null): array
    {
        $delete = RetentionPolicy::fromConfig()->toDelete($this->list(), $now ?? Carbon::now('UTC'));
        foreach ($delete as $path) {
            $this->disk()->delete($path);
        }

        return $delete;
    }

    /**
     * Downloads a backup (the newest by default) and checks it would restore:
     * the zip opens, the dump is complete and creates every table, and the
     * number of files matches the manifest.
     *
     * @return array{path: string, size: int, tables: int, files: int, taken_at: string}
     */
    public function verify(?string $path = null): array
    {
        $path ??= array_key_first($this->list()) ?? throw new RuntimeException('There are no backups yet.');
        $temp = (string) config('backup.temp');
        File::ensureDirectoryExists($temp);
        $local = $temp.'/verify-'.basename($path);

        $in = $this->disk()->readStream($path) ?? throw new RuntimeException("Cannot read {$path}.");
        $out = fopen($local, 'w');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        try {
            $zip = new ZipArchive;
            if ($zip->open($local) !== true) {
                throw new RuntimeException("{$path} is not a readable zip.");
            }

            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            if (! is_array($manifest)) {
                throw new RuntimeException("{$path} has no manifest.");
            }

            $stream = $zip->getStream('database.sql') ?: throw new RuntimeException("{$path} has no database.sql.");
            $created = [];
            $completed = false;
            while (($line = fgets($stream)) !== false) {
                if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?[`"]?([^`"\s(]+)[`"]?/', $line, $match)) {
                    $created[$match[1]] = true;
                }
                if (str_contains($line, 'Dump completed')) {
                    $completed = true;
                }
            }
            fclose($stream);

            if (! $completed) {
                throw new RuntimeException("The database dump in {$path} is cut short.");
            }
            $missing = array_diff((array) ($manifest['database']['tables'] ?? []), array_keys($created));
            if ($missing !== []) {
                throw new RuntimeException("The database dump in {$path} does not create: ".implode(', ', array_slice($missing, 0, 10)));
            }

            $files = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with((string) $zip->getNameIndex($i), 'files/')) {
                    $files++;
                }
            }
            if ($files !== (int) ($manifest['files'] ?? -1)) {
                throw new RuntimeException("{$path} holds {$files} files but its manifest lists ".($manifest['files'] ?? 'none').'.');
            }
            $zip->close();

            return [
                'path' => $path,
                'size' => (int) filesize($local),
                'tables' => count($created),
                'files' => $files,
                'taken_at' => (string) ($manifest['taken_at'] ?? ''),
            ];
        } finally {
            @unlink($local);
        }
    }

    /** @return iterable<SplFileInfo> */
    private function filesIn(string $source, array $skip): iterable
    {
        if (! is_dir($source)) {
            return [];
        }
        $skip = array_filter(array_map('realpath', $skip));
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS));

        $files = [];
        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if (! $file->isFile() || $file->isLink()) {
                continue;
            }
            $real = (string) $file->getRealPath();
            foreach ($skip as $folder) {
                if (str_starts_with($real, $folder.DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }
            $files[] = $file;
        }

        return $files;
    }

    private function relative(string $source, string $path): string
    {
        return str_replace('\\', '/', ltrim(substr($path, strlen(rtrim($source, '/\\'))), '/\\'));
    }

    private function keepLocalCopy(string $zipPath, string $name): void
    {
        $keep = (int) config('backup.keep_local');
        $folder = storage_path('app/backups');
        if ($keep <= 0) {
            return;
        }
        File::ensureDirectoryExists($folder);
        copy($zipPath, $folder.'/'.$name);

        $local = collect(File::files($folder))
            ->filter(fn (SplFileInfo $file): bool => (bool) preg_match(self::PATTERN, $file->getFilename()))
            ->sortByDesc(fn (SplFileInfo $file): string => $file->getFilename())
            ->values();
        $local->slice($keep)->each(fn (SplFileInfo $file) => @unlink($file->getPathname()));
    }
}
