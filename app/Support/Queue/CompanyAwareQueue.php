<?php

namespace App\Support\Queue;

use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * Company records are only readable inside an active company (CompanyScope).
 * A background job has no session, so the company active when the job was
 * queued travels in the job and is made active again before the job runs.
 */
class CompanyAwareQueue
{
    public static function register(): void
    {
        Queue::createPayloadUsing(fn (): array => [
            'company_id' => app(CompanyContext::class)->activeCompany()?->getKey(),
        ]);

        // On the sync queue the job runs inside the same request, whose company is already set.
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            if ($event->connectionName === 'sync') {
                return;
            }
            $companyId = $event->job->payload()['company_id'] ?? null;
            app(CompanyContext::class)->setActiveCompany($companyId ? Company::query()->find($companyId) : null);
        });
    }
}
