<?php

namespace App\Console\Commands;

use App\Mail\ErrorAlertMail;
use App\Models\ErrorReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ErrorDigest extends Command
{
    protected $signature = 'errors:digest';

    protected $description = 'Email the errors seen in the last 24 hours (nothing is sent when there were none) and delete errors not seen for a long time';

    public function handle(): int
    {
        $pruned = ErrorReport::query()->where('last_seen_at', '<', now()->subDays((int) config('monitoring.keep_days', 90)))->delete();

        $reports = ErrorReport::query()->open()->with('user:id,name')
            ->where('last_seen_at', '>=', now()->subDay())
            ->orderByDesc('occurrences')->orderByDesc('last_seen_at')
            ->limit(50)->get();

        $to = (array) config('monitoring.notify');
        if ($reports->isEmpty()) {
            $this->info("No errors in the last 24 hours. {$pruned} old error(s) deleted.");

            return self::SUCCESS;
        }
        if ($to === []) {
            $this->warn("{$reports->count()} error(s) in the last 24 hours, but ERROR_NOTIFY / BACKUP_NOTIFY is not set, so no email was sent.");

            return self::SUCCESS;
        }

        Mail::to($to)->send(new ErrorAlertMail($reports, ErrorAlertMail::DIGEST));
        $this->info("Digest of {$reports->count()} error(s) emailed. {$pruned} old error(s) deleted.");

        return self::SUCCESS;
    }
}
