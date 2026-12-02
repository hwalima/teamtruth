<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Notifications\ApprovalDigestNotification;
use App\Modules\Core\Notifications\ApprovalNotification;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs every weekday morning from the scheduler: emails each approver one list
 * of everything still waiting for them, across every company they belong to.
 * People with nothing waiting get nothing.
 */
class SendApprovalDigest extends Command
{
    protected $signature = 'erp:approval-digest';

    protected $description = 'Email each approver a morning summary of documents waiting for their decision';

    public function handle(CompanyContext $context, ErpRoleService $roles, ApprovalWorkflowService $approvals): int
    {
        /** @var array<int, list<array<string, mixed>>> $byUser */
        $byUser = [];
        $active = $context->activeCompany();

        try {
            foreach (Company::query()->where('status', 'active')->orderBy('name')->get() as $company) {
                $context->setActiveCompany($company);
                foreach ($company->activeUsers()->get(['users.id', 'users.name', 'users.email']) as $user) {
                    try {
                        if (! $roles->allows($company, $user, 'erp.approvals.act')) {
                            continue;
                        }
                        foreach ($approvals->pendingFor($company, $user) as $approval) {
                            $byUser[$user->id][] = $this->item($approval, $company);
                        }
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            }
        } finally {
            $context->setActiveCompany($active);
        }

        $sent = 0;
        foreach ($byUser as $userId => $items) {
            $user = User::query()->find($userId);
            if (! $user || blank($user->email)) {
                continue;
            }
            usort($items, fn (array $a, array $b): int => $a['since'] <=> $b['since']);
            try {
                $user->notify(new ApprovalDigestNotification(array_map(fn (array $item): array => array_diff_key($item, ['since' => true]), $items)));
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }
        $this->line("Approval summaries sent: {$sent}");

        return self::SUCCESS;
    }

    /** @return array{company: string, document: string, requester: ?string, amount: ?string, waiting: string, overdue: bool, since: int} */
    private function item(ApprovalRequest $approval, Company $company): array
    {
        // It has been waiting at this office since the last decision moved it here.
        $since = $approval->actions
            ->whereIn('action', [ApprovalActionType::Approve, ApprovalActionType::Forward, ApprovalActionType::Return])
            ->max('acted_at') ?? $approval->submitted_at ?? $approval->created_at;
        $since = $since instanceof CarbonInterface ? $since : now()->parse($since);
        $sla = $approval->workflow->steps->firstWhere('step_order', $approval->current_step)?->sla_hours;

        return [
            'company' => $company->name,
            'document' => ApprovalNotification::documentLabel($approval),
            'requester' => $approval->requester?->name,
            'amount' => ApprovalNotification::amountOf($approval),
            'waiting' => $since->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE).($sla ? " (target {$sla}h)" : ''),
            'overdue' => $sla !== null && $since->copy()->addHours((int) $sla)->isPast(),
            'since' => $since->getTimestamp(),
        ];
    }
}
