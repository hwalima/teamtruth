<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\Company;
use App\Modules\Hrm\Services\ExpiryAlertService;
use Illuminate\Console\Command;
use Throwable;

/** Runs every morning from the scheduler: tells HR about expiring documents and ending contracts. */
class SendHrExpiryAlerts extends Command
{
    protected $signature = 'hrm:expiry-alerts {--company= : Only this company (its code or id)}';

    protected $description = 'Alert HR about employee documents about to expire and contracts about to end';

    public function handle(ExpiryAlertService $alerts): int
    {
        $only = $this->option('company');
        $companies = Company::query()->where('status', 'active')
            ->when($only, fn ($q) => $q->where(fn ($w) => $w->where('code', $only)->orWhere('id', $only)))
            ->orderBy('name')->get();

        $failed = false;
        foreach ($companies as $company) {
            try {
                $result = $alerts->run($company);
                $this->line(sprintf('%s: %d document(s), %d contract(s), %d person(s) told', $company->name, $result['documents'], $result['contracts'], $result['recipients']));
            } catch (Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error("{$company->name}: {$exception->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
