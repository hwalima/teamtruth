<?php

use App\Models\User;
use App\Services\Backup\BackupService;
use App\Services\Backup\DatabaseDumper;
use App\Services\Backup\RetentionPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->work = sys_get_temp_dir().'/backup-test-'.uniqid();
    File::ensureDirectoryExists($this->work.'/uploads/logos');
    file_put_contents($this->work.'/uploads/logos/sample-logo.txt', 'sample logo');
    file_put_contents($this->work.'/uploads/sample-note.txt', 'sample note');

    config([
        'backup.disk' => 'backups',
        'backup.folder' => 'erp',
        'backup.include' => ['files/public' => $this->work.'/uploads'],
        'backup.temp' => $this->work.'/temp',
        'backup.keep_local' => 0,
        'backup.notify' => [],
        'filesystems.disks.backups.bucket' => 'sample-bucket',
        'filesystems.disks.backups.key' => 'sample-key',
        'filesystems.disks.backups.secret' => 'sample-secret',
        'filesystems.disks.backups.endpoint' => 'https://storage.example.com',
    ]);
    Storage::fake('backups');
});

afterEach(fn () => File::deleteDirectory($this->work));

function openBackup(string $path): ZipArchive
{
    $local = test()->work.'/download.zip';
    file_put_contents($local, Storage::disk('backups')->get($path));
    $zip = new ZipArchive;
    expect($zip->open($local))->toBeTrue();

    return $zip;
}

test('a backup holds the database and the uploaded files, and the dump restores into an empty database', function () {
    User::factory()->create(['name' => 'Sample Backup Person', 'email' => 'sample.backup@example.com']);

    $this->artisan('backup:run')->assertSuccessful();

    $files = Storage::disk('backups')->files('erp');
    expect($files)->toHaveCount(1)->and($files[0])->toMatch('/^erp\/backup-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/');

    $zip = openBackup($files[0]);
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    expect($manifest['files'])->toBe(2)
        ->and($manifest['database']['method'])->toBe('php')
        ->and($manifest['database']['tables'])->toContain('users')
        ->and($zip->getFromName('files/public/logos/sample-logo.txt'))->toBe('sample logo')
        ->and($zip->getFromName('files/public/sample-note.txt'))->toBe('sample note');

    // Restore: load the dump into a brand-new database and read the data back.
    $sql = $zip->getFromName('database.sql');
    config(['database.connections.restore_check' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
    DB::connection('restore_check')->unprepared($sql);

    expect(DB::connection('restore_check')->table('users')->where('email', 'sample.backup@example.com')->value('name'))->toBe('Sample Backup Person')
        ->and(DB::connection('restore_check')->table('users')->count())->toBe(DB::table('users')->count())
        ->and(DB::connection('restore_check')->table('migrations')->count())->toBe(DB::table('migrations')->count());
});

test('the check passes on a good backup and fails on a broken or cut-short one', function () {
    $this->artisan('backup:run')->assertSuccessful();
    $good = Storage::disk('backups')->files('erp')[0];

    $this->artisan('backup:verify')->assertSuccessful()->expectsOutputToContain('is good');

    Storage::disk('backups')->put('erp/backup-2099-01-01-000000.zip', 'not a zip');
    $this->artisan('backup:verify')->assertFailed()->expectsOutputToContain('not a readable zip');

    // A dump that stops part way is caught.
    $zip = openBackup($good);
    $sql = $zip->getFromName('database.sql');
    $zip->addFromString('database.sql', substr($sql, 0, intdiv(strlen($sql), 2)));
    $zip->close();
    Storage::disk('backups')->put('erp/backup-2099-01-02-000000.zip', file_get_contents($this->work.'/download.zip'));
    $this->artisan('backup:verify', ['path' => 'erp/backup-2099-01-02-000000.zip'])->assertFailed()->expectsOutputToContain('cut short');
});

test('backups are listed newest first and old ones are pruned by the keep rules', function () {
    $disk = Storage::disk('backups');
    $now = Carbon::parse('2026-12-15 01:30:00', 'UTC');
    // Every night for 400 days.
    for ($day = 0; $day < 400; $day++) {
        $disk->put('erp/backup-'.$now->copy()->subDays($day)->format('Y-m-d-His').'.zip', 'x');
    }
    $disk->put('erp/notes.txt', 'not a backup');

    $deleted = app(BackupService::class)->prune($now);
    $kept = array_keys(app(BackupService::class)->list());

    // 14 nightly (plus today), about 8 weekly, then about 12 monthly.
    expect(count($kept))->toBeGreaterThanOrEqual(33)->toBeLessThanOrEqual(37)
        ->and(count($deleted) + count($kept))->toBe(400)
        ->and($kept[0])->toBe('erp/backup-2026-12-15-013000.zip')
        ->and($kept)->toContain('erp/backup-2026-12-01-013000.zip')
        ->and($kept)->not->toContain('erp/backup-2025-11-10-013000.zip')
        ->and($disk->exists('erp/notes.txt'))->toBeTrue();

    $this->artisan('backup:list')->assertSuccessful()->expectsOutputToContain('erp/backup-2026-12-15-013000.zip');
});

test('the keep rules keep every recent backup, one a week, then one a month, and always the newest', function () {
    $now = Carbon::parse('2026-12-15 02:00:00');
    $policy = new RetentionPolicy(daily: 3, weekly: 2, monthly: 2);
    $at = fn (string $date) => Carbon::parse($date.' 01:30:00');

    $backups = [
        'today' => $at('2026-12-15'),
        'd1' => $at('2026-12-14'),
        'd2' => $at('2026-12-13'),
        // Weekly zone (12 Dec back to 28 Nov): newest per ISO week kept.
        'w50a' => $at('2026-12-11'),
        'w50b' => $at('2026-12-08'),
        'w49a' => $at('2026-12-04'),
        'w49b' => $at('2026-12-01'),
        // Monthly zone (28 Nov back to 28 Sep): newest per month kept.
        'nov' => $at('2026-11-20'),
        'nov-old' => $at('2026-11-02'),
        'oct' => $at('2026-10-15'),
        // Older than every zone.
        'aug' => $at('2026-08-01'),
    ];

    expect($policy->toDelete($backups, $now))->toEqualCanonicalizing(['w50b', 'w49b', 'nov-old', 'aug'])
        ->and($policy->toDelete(['only' => $at('2020-01-01')], $now))->toBe([]);
});

test('nightly backups are scheduled only once the backup bucket is set', function () {
    $events = fn () => collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'backup:'))
        ->filter(fn ($event) => $event->filtersPass(app()));

    config(['filesystems.disks.backups.bucket' => null]);
    expect($events())->toHaveCount(0);

    config(['filesystems.disks.backups.bucket' => 'sample-bucket']);
    expect($events()->map(fn ($event) => $event->expression)->values()->all())->toBe(['30 1 * * *', '0 4 * * 0']);
});

test('a failed backup emails the people in BACKUP_NOTIFY and keeps nothing half-written', function () {
    config(['backup.notify' => ['sample.admin@example.com'], 'mail.default' => 'array']);
    app()->instance(DatabaseDumper::class, new class extends DatabaseDumper
    {
        public function dump(string $path, ?Connection $connection = null): array
        {
            throw new RuntimeException('Sample dump failure');
        }
    });

    $this->artisan('backup:run')->assertFailed()->expectsOutputToContain('Sample dump failure');

    $sent = app('mailer')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1)
        ->and($sent[0]->getOriginalMessage()->getSubject())->toContain('The nightly backup failed')
        ->and($sent[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('sample.admin@example.com')
        ->and(Storage::disk('backups')->allFiles())->toBe([])
        ->and(File::files($this->work.'/temp'))->toBe([]);
});

test('a backup bucket that is not set up is named plainly, before any dump is made', function () {
    config(['filesystems.disks.backups' => ['driver' => 's3', 'bucket' => null, 'key' => 'sample-key', 'secret' => null, 'endpoint' => 'https://example.com']]);
    app('filesystem')->forgetDisk('backups');

    $this->artisan('backup:run')->assertFailed()
        ->expectsOutputToContain('The backup bucket is not set up: add BACKUP_S3_BUCKET, BACKUP_S3_SECRET to .env');
    expect(is_dir($this->work.'/temp'))->toBeFalse();
});
