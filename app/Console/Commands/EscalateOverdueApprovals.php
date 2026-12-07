<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Notifications\ApprovalNotification;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Runs every hour from the scheduler. A document that has sat at one approval
 * step longer than that step's target hours gets one "overdue" alert to the
 * people who can decide it, and one to the company owner(s) naming who it is
 * waiting on. Each step is escalated once; moving on resets it.
 */
class EscalateOverdueApprovals extends Command
{
    protected $signature = 'erp:approval-escalate';

    protected $description = 'Alert approvers and the company owner about approvals past their target hours';

    public function handle(CompanyContext $context, ApprovalWorkflowService $approvals): int
    {
        $escalated = 0;
        $active = $context->activeCompany();

        try {
            foreach (Company::query()->where('status', 'active')->orderBy('name')->get() as $company) {
                $context->setActiveCompany($company);
                $requests = ApprovalRequest::query()
                    ->where('status', ApprovalStatus::Pending->value)
                    ->with(['workflow.steps', 'actions', 'requester:id,name'])
                    ->get();
                foreach ($requests as $request) {
                    try {
                        $key = $request->round.':'.$request->current_step;
                        if ($request->escalated_key === $key || ! $approvals->isOverdue($request)) {
                            continue;
                        }
                        $this->escalate($request, $company, $approvals);
                        $request->forceFill(['escalated_key' => $key])->saveQuietly();
                        $escalated++;
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            }
        } finally {
            $context->setActiveCompany($active);
        }

        $this->line("Overdue approvals escalated: {$escalated}");

        return self::SUCCESS;
    }

    private function escalate(ApprovalRequest $request, Company $company, ApprovalWorkflowService $approvals): void
    {
        $waited = $approvals->waitingSince($request)->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE);
        $approvers = $approvals->waitingOn($request);
        $names = $approvers->pluck('name')->filter()->join(', ') ?: 'nobody (no one can decide this step; check the approval map)';

        $this->send($approvers, new ApprovalNotification($request, 'overdue', 'System', waited: $waited));

        $owners = $company->activeUsers()->wherePivot('role', 'owner')->get(['users.id', 'users.name', 'users.email'])
            ->reject(fn (User $owner): bool => $approvers->contains('id', $owner->id));
        $this->send($owners, new ApprovalNotification($request, 'escalated', $names, waited: $waited));
    }

    /** @param Collection<int, User> $users */
    private function send(Collection $users, ApprovalNotification $notification): void
    {
        foreach ($users as $user) {
            try {
                $user->notify($notification);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
