<?php

namespace App\Services\Monitoring;

use App\Mail\ErrorAlertMail;
use App\Models\ErrorReport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps each unexpected error in error_reports (one row per error and place)
 * and emails the first sighting. It never throws: a failure here must not
 * hide or replace the error being reported.
 */
class ErrorRecorder
{
    private static bool $recording = false;

    public function record(Throwable $e): void
    {
        // An error raised while recording (e.g. the database is down) is not recorded again.
        if (self::$recording || ! config('monitoring.enabled')) {
            return;
        }
        self::$recording = true;

        try {
            $fingerprint = $this->fingerprint($e);
            $report = null;
            $alert = false;

            try {
                [$report, $alert] = $this->store($e, $fingerprint);
            } catch (Throwable) {
                // Without the database, alert once an hour per error from the cache instead.
                try {
                    $alert = Cache::add('monitoring:seen:'.$fingerprint, 1, now()->addHour());
                } catch (Throwable) {
                    $alert = false;
                }
            }

            if ($alert && $this->withinHourlyLimit()) {
                $this->alert($report ?? $this->unsaved($e, $fingerprint));
            }
        } catch (Throwable) {
            // Never let monitoring break error handling.
        } finally {
            self::$recording = false;
        }
    }

    public function fingerprint(Throwable $e): string
    {
        return sha1(get_class($e).'|'.$this->relativeFile($e->getFile()).'|'.$e->getLine());
    }

    /** @return array{0: ErrorReport, 1: bool} the report, and whether to email now */
    private function store(Throwable $e, string $fingerprint): array
    {
        $now = now();
        $report = ErrorReport::query()->where('fingerprint', $fingerprint)->first();

        if ($report === null) {
            $report = ErrorReport::create([
                'fingerprint' => $fingerprint,
                'occurrences' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ] + $this->details($e));

            return [$report, true];
        }

        // A fixed error that comes back is news again.
        $reopened = $report->resolved_at !== null;
        $report->forceFill([
            'occurrences' => $report->occurrences + 1,
            'last_seen_at' => $now,
            'resolved_at' => null,
        ] + ($reopened ? $this->details($e) : []))->save();

        return [$report, $reopened];
    }

    /** @return array<string, mixed> */
    private function details(Throwable $e): array
    {
        return [
            'class' => get_class($e),
            'message' => Str::limit(trim($e->getMessage()) ?: '(no message)', 2000),
            'file' => $this->relativeFile($e->getFile()),
            'line' => $e->getLine(),
            'where' => Str::limit($this->where(), 250),
            'user_id' => $this->userId(),
            'trace' => $this->trace($e),
        ];
    }

    private function unsaved(Throwable $e, string $fingerprint): ErrorReport
    {
        return (new ErrorReport)->forceFill([
            'fingerprint' => $fingerprint,
            'occurrences' => 1,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ] + $this->details($e));
    }

    private function alert(ErrorReport $report): void
    {
        $to = (array) config('monitoring.notify');
        if ($to === []) {
            return;
        }

        Mail::to($to)->send(new ErrorAlertMail(collect([$report]), ErrorAlertMail::IMMEDIATE));

        if ($report->exists) {
            $report->forceFill(['notified_at' => now()])->save();
        }
    }

    private function withinHourlyLimit(): bool
    {
        try {
            $key = 'monitoring:alerts:'.now()->format('YmdH');
            Cache::add($key, 0, now()->addHours(2));

            return Cache::increment($key) <= (int) config('monitoring.max_alerts_per_hour', 10);
        } catch (Throwable) {
            return true;
        }
    }

    /** Where it happened: the page (without its query string) or the console command. */
    private function where(): string
    {
        $request = request();
        if (app()->runningInConsole() && $request->route() === null) {
            $argv = array_slice((array) ($_SERVER['argv'] ?? []), 1);

            return 'php artisan '.implode(' ', array_slice($argv, 0, 3));
        }

        return $request->method().' /'.ltrim($request->path(), '/');
    }

    private function userId(): ?int
    {
        try {
            return Auth::id();
        } catch (Throwable) {
            return null;
        }
    }

    private function trace(Throwable $e): string
    {
        $lines = [];
        foreach (array_slice($e->getTrace(), 0, 25) as $i => $frame) {
            $place = isset($frame['file']) ? $this->relativeFile($frame['file']).':'.($frame['line'] ?? '?') : '[internal]';
            $call = ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '');
            $lines[] = "#{$i} {$place} {$call}()";
        }
        $previous = $e->getPrevious();
        if ($previous) {
            $lines[] = 'Caused by '.get_class($previous).': '.Str::limit($previous->getMessage(), 300).' at '.$this->relativeFile($previous->getFile()).':'.$previous->getLine();
        }

        return implode("\n", $lines);
    }

    private function relativeFile(string $file): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        return Str::after(str_replace('\\', '/', $file), $base);
    }
}
