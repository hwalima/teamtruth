<?php

namespace App\Modules\Core\Services;

use App\Http\Controllers\Settings\SignatureController;
use App\Models\User;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalAction;
use App\Modules\Core\Models\ApprovalDelegation;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowLink;
use App\Modules\Core\Models\ApprovalWorkflowStep;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanySignatory;
use App\Modules\Core\Notifications\ApprovalNotification;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Throwable;

use function Illuminate\Support\defer;

class ApprovalWorkflowService
{
    public function submit(
        Model $approvable,
        User $requester,
        string $amount = '0',
        ?string $currencyCode = null,
        array $context = [],
    ): ApprovalRequest {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->assertBelongsToCompany($approvable, $company);

        if (! preg_match('/^\d{1,16}(?:\.\d{1,4})?$/', $amount)) {
            throw new InvalidArgumentException('Approval amounts must be non-negative decimal strings with at most 4 decimal places.');
        }

        $request = DB::transaction(function () use ($approvable, $requester, $amount, $currencyCode, $context, $company): ApprovalRequest {
            // A workflow meant for this requisition type wins over one for every type.
            $type = isset($context['requisition_type']) ? (string) $context['requisition_type'] : null;
            $workflow = ApprovalWorkflow::query()
                ->where('approvable_type', $approvable::class)
                ->where('is_active', true)
                ->where(fn ($q) => $type !== null
                    ? $q->whereNull('applies_to')->orWhere('applies_to', $type)
                    : $q->whereNull('applies_to'))
                ->orderByRaw('CASE WHEN applies_to IS NULL THEN 1 ELSE 0 END')
                ->orderBy('id')
                ->first();

            if (! $workflow) {
                throw new LogicException('No active approval workflow is configured for this document type.');
            }

            $hasAmountThresholds = $workflow->steps()
                ->where(fn ($query) => $query->whereNotNull('min_amount')->orWhereNotNull('max_amount'))
                ->exists()
                || ($workflow->is_map && $workflow->links()->get()->contains(
                    fn (ApprovalWorkflowLink $link): bool => isset($link->condition_json['min_amount']) || isset($link->condition_json['max_amount'])
                ));
            if ($hasAmountThresholds && (! $workflow->currency_code || strtoupper((string) $currencyCode) !== $workflow->currency_code)) {
                throw new LogicException('The approval amount must use the workflow threshold currency.');
            }

            $this->assertCompanyMember($requester, $company);
            if ($workflow->is_map) {
                // On a map the document starts where the first matching line from "raised" leads.
                $landing = $this->land($workflow, $this->followApprove($workflow, null, $amount, $context), $amount, $context, $company, (int) $requester->id);
                if ($landing['target'] !== 'step') {
                    throw new LogicException('No approval steps apply to this amount and document context.');
                }
                $firstStep = (int) $landing['step']->step_order;
            } else {
                $steps = $this->applicableSteps($workflow, $amount, $context);
                if ($steps->isEmpty()) {
                    throw new LogicException('No approval steps apply to this amount and document context.');
                }
                foreach ($steps as $step) {
                    if ($this->eligibleUserIds($step, $company, (int) $requester->id, $context)->isEmpty()) {
                        throw new LogicException("Approval step {$step->id} has no eligible approver other than the requester.");
                    }
                }
                $firstStep = (int) $steps->min('step_order');
            }

            if (ApprovalRequest::query()
                ->where('approvable_type', $approvable::class)
                ->where('approvable_id', $approvable->getKey())
                ->where('status', ApprovalStatus::Pending->value)
                ->exists()) {
                throw new LogicException('This document already has a pending approval request.');
            }

            $request = ApprovalRequest::create([
                'company_id' => $company->id,
                'approvable_type' => $approvable::class,
                'approvable_id' => $approvable->getKey(),
                'workflow_id' => $workflow->id,
                'status' => ApprovalStatus::Pending,
                'current_step' => $firstStep,
                'round' => 1,
                'amount' => $amount,
                'currency_code' => $currencyCode ? strtoupper($currencyCode) : null,
                'context_json' => $context,
                'requested_by' => $requester->getKey(),
                'submitted_at' => now(),
            ]);

            app(AuditLogService::class)->record(
                $company,
                'approval.submitted',
                $request,
                ['status' => ['new' => ApprovalStatus::Pending->value]],
                metadata: ['workflow_id' => $workflow->id],
                actor: $requester,
            );

            return $request;
        });
        $this->announce($request, null, $requester);

        return $request;
    }

    public function act(
        ApprovalRequest $approvalRequest,
        User $actor,
        ApprovalActionType $action,
        ?string $comment = null,
        ?array $signatureSnapshot = null,
    ): ApprovalRequest {
        if (! in_array($action, [ApprovalActionType::Approve, ApprovalActionType::Reject, ApprovalActionType::Return, ApprovalActionType::Comment], true)) {
            throw new InvalidArgumentException('Use the delegation method to delegate an approval.');
        }

        if (in_array($action, [ApprovalActionType::Reject, ApprovalActionType::Return], true) && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['comment' => 'A comment is required for rejection or return.']);
        }

        $before = $this->stateOf($approvalRequest);
        $result = DB::transaction(function () use ($approvalRequest, $actor, $action, $comment, $signatureSnapshot): ApprovalRequest {
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($approvalRequest->getKey());

            if ($request->status !== ApprovalStatus::Pending) {
                throw new LogicException('Only pending approval requests can receive actions.');
            }

            $company = app(CompanyContext::class)->requireActiveCompany();
            $this->assertCompanyMember($actor, $company);
            $steps = $this->currentSteps($request);

            $step = $steps->first(fn (ApprovalWorkflowStep $candidate): bool => $this->isEligible(
                $candidate,
                $actor,
                $company,
                (int) $request->requested_by,
                $request->context_json ?? [],
            ));
            if (! $step) {
                throw new AuthorizationException('You are not an approver for the current step.');
            }
            if ($action !== ApprovalActionType::Comment && $this->preparedBy($request, $actor)) {
                throw new AuthorizationException('You prepared this document, so someone else must decide on it. You can delegate your approval.');
            }

            if ($request->actions()
                ->where('step_id', $step->id)
                ->where('round', $request->round)
                ->where('actor_id', $actor->id)
                ->whereIn('action', [
                    ApprovalActionType::Approve->value,
                    ApprovalActionType::Reject->value,
                    ApprovalActionType::Return->value,
                ])
                ->exists()) {
                throw new LogicException('You have already acted on this approval step.');
            }

            ApprovalAction::create([
                'company_id' => $company->id,
                'request_id' => $request->id,
                'step_id' => $step->id,
                'actor_id' => $actor->id,
                'action' => $action,
                'round' => $request->round,
                'comment' => $comment,
                'acted_at' => now(),
                'signature_snapshot' => $signatureSnapshot ?? $this->signatureSnapshot($actor, $company),
            ]);
            app(AuditLogService::class)->record(
                $company,
                'approval.actioned',
                $request,
                ['action' => ['new' => $action->value]],
                metadata: ['step_id' => $step->id, 'comment' => $comment],
                actor: $actor,
            );

            if ($action === ApprovalActionType::Reject || $action === ApprovalActionType::Return) {
                $request->status = $action === ApprovalActionType::Reject
                    ? ApprovalStatus::Rejected
                    : ApprovalStatus::Returned;
                $request->completed_at = now();
                $request->save();
                $this->syncApprovableStatus($request, $actor);
                app(AuditLogService::class)->record(
                    $company,
                    'approval.status_changed',
                    $request,
                    ['status' => [
                        'old' => ApprovalStatus::Pending->value,
                        'new' => $request->status->value,
                    ]],
                    actor: $actor,
                );

                return $request->fresh();
            }

            if ($action === ApprovalActionType::Comment) {
                return $request->fresh();
            }

            $this->advanceIfComplete($request, $steps, $actor);
            $request = $request->fresh();
            $this->syncApprovableStatus($request, $actor);

            return $request;
        });
        $this->announce($result, $before, $actor, $comment);

        return $result;
    }

    public function delegate(
        ApprovalRequest $approvalRequest,
        User $from,
        User $to,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
    ): ApprovalDelegation {
        if ($startsAt->greaterThanOrEqualTo($endsAt) || $endsAt->lessThanOrEqualTo(now())) {
            throw new InvalidArgumentException('The delegation end time must be in the future and after its start time.');
        }

        return DB::transaction(function () use ($approvalRequest, $from, $to, $startsAt, $endsAt): ApprovalDelegation {
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($approvalRequest->getKey());
            if ($request->status !== ApprovalStatus::Pending) {
                throw new LogicException('Only pending approvals can be delegated.');
            }

            $company = app(CompanyContext::class)->requireActiveCompany();
            $this->assertCompanyMember($from, $company);
            $this->assertCompanyMember($to, $company);
            $steps = $this->currentSteps($request);
            $step = $steps->first(fn (ApprovalWorkflowStep $candidate): bool => $this->isEligible(
                $candidate,
                $from,
                $company,
                (int) $request->requested_by,
                $request->context_json ?? [],
            ));

            if (! $step || $from->is($to) || (int) $request->requested_by === (int) $to->id) {
                throw new AuthorizationException('Only a current approver can delegate to another company member.');
            }

            $delegation = ApprovalDelegation::create([
                'company_id' => $company->id,
                'from_user_id' => $from->id,
                'to_user_id' => $to->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'created_by' => $from->id,
            ]);
            app(AuditLogService::class)->record(
                $company,
                'approval.delegated',
                $request,
                [],
                metadata: [
                    'to_user_id' => $to->id,
                    'starts_at' => $startsAt->toISOString(),
                    'ends_at' => $endsAt->toISOString(),
                ],
                actor: $from,
            );

            ApprovalAction::create([
                'company_id' => $company->id,
                'request_id' => $request->id,
                'step_id' => $step->id,
                'actor_id' => $from->id,
                'action' => ApprovalActionType::Delegate,
                'round' => $request->round,
                'comment' => sprintf('Delegated to user %d until %s.', $to->id, $endsAt->toISOString()),
                'acted_at' => now(),
            ]);

            return $delegation;
        });
    }

    /**
     * Approval requests waiting on this person in the company right now, oldest
     * first, including those delegated to them.
     *
     * @return Collection<int, ApprovalRequest>
     */
    public function pendingFor(Company $company, User $actor): Collection
    {
        $delegatedFromIds = ApprovalDelegation::query()
            ->where('to_user_id', $actor->id)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->pluck('from_user_id')
            ->map(fn ($id): int => (int) $id);
        $candidateUserIds = $delegatedFromIds->push((int) $actor->id)->unique()->values();
        $candidateRoles = $company->activeUsers()
            ->whereIn('users.id', $candidateUserIds)
            ->pluck('company_user.role')
            ->unique()
            ->values();

        return ApprovalRequest::query()
            ->where('status', ApprovalStatus::Pending->value)
            ->whereHas('workflow.steps', function ($steps) use ($candidateUserIds, $candidateRoles): void {
                $steps->whereColumn('approval_workflow_steps.step_order', 'approval_requests.current_step')
                    ->where(fn ($query) => $query
                        ->whereNull('approval_workflow_steps.min_amount')
                        ->orWhereColumn('approval_workflow_steps.min_amount', '<=', 'approval_requests.amount'))
                    ->where(fn ($query) => $query
                        ->whereNull('approval_workflow_steps.max_amount')
                        ->orWhereColumn('approval_workflow_steps.max_amount', '>=', 'approval_requests.amount'))
                    ->where(function ($query) use ($candidateUserIds, $candidateRoles): void {
                        $query->where(fn ($direct) => $direct
                            ->where('approver_type', 'user')
                            ->whereIn('approver_id', $candidateUserIds))
                            ->orWhere(fn ($role) => $role
                                ->where('approver_type', 'role')
                                ->whereIn('approver_id', $candidateRoles))
                            // Any of several named people, stored as ",3,8,".
                            ->orWhere(fn ($people) => $people
                                ->where('approver_type', 'users')
                                ->where(function ($ids) use ($candidateUserIds): void {
                                    foreach ($candidateUserIds as $id) {
                                        $ids->orWhere('approver_id', 'like', "%,{$id},%");
                                    }
                                }))
                            // Worked out per document; canAct() below checks the person.
                            ->orWhere('approver_type', 'department_head');
                    });
            })
            ->with(['workflow.steps', 'requester:id,name', 'actions.actor:id,name', 'actions.step'])
            ->orderBy('submitted_at')
            ->get()
            ->filter(fn (ApprovalRequest $approval): bool => $this->canAct($approval, $actor))
            ->values();
    }

    public function canAct(ApprovalRequest $request, User $actor): bool
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        if ($request->status !== ApprovalStatus::Pending
            || (int) $request->company_id !== (int) $company->id
            || ! $company->activeUsers()->whereKey($actor->getKey())->exists()
            || $this->preparedBy($request, $actor)) {
            return false;
        }

        $steps = $this->currentSteps($request);

        foreach ($steps as $step) {
            if (! $this->isEligible($step, $actor, $company, (int) $request->requested_by, $request->context_json ?? [])) {
                continue;
            }

            if ($request->actions()
                ->where('step_id', $step->id)
                ->where('round', $request->round)
                ->where('actor_id', $actor->id)
                ->whereIn('action', [
                    ApprovalActionType::Approve->value,
                    ApprovalActionType::Reject->value,
                    ApprovalActionType::Return->value,
                ])
                ->exists()) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Whether the person approves at any step of this request's workflow,
     * directly or by delegation. The requester is never part of the chain.
     */
    public function isInChain(ApprovalRequest $request, User $user): bool
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        if ((int) $request->company_id !== (int) $company->id) {
            return false;
        }
        $context = $request->context_json ?? [];
        $steps = $request->workflow->is_map
            ? $request->workflow->steps
            : $this->applicableSteps($request->workflow, (string) $request->amount, $context);

        foreach ($steps as $step) {
            if ($this->isEligible($step, $user, $company, (int) $request->requested_by, $context)) {
                return true;
            }
        }

        return false;
    }

    /** Add a note to the request's activity at the step it sits on now. */
    public function note(ApprovalRequest $request, User $actor, string $comment): void
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $step = $this->currentSteps($request)->first()
            ?? $request->workflow->steps()->where('step_order', $request->current_step)->first();
        if (! $step) {
            return;
        }

        ApprovalAction::create([
            'company_id' => $company->id,
            'request_id' => $request->id,
            'step_id' => $step->id,
            'actor_id' => $actor->id,
            'action' => ApprovalActionType::Comment,
            'round' => $request->round,
            'comment' => $comment,
            'acted_at' => now(),
            'signature_snapshot' => $this->signatureSnapshot($actor, $company),
        ]);
    }

    private function applicableSteps(ApprovalWorkflow $workflow, string $amount, array $context): Collection
    {
        return $workflow->steps()
            ->where(fn ($query) => $query->whereNull('min_amount')->orWhere('min_amount', '<=', $amount))
            ->where(fn ($query) => $query->whereNull('max_amount')->orWhere('max_amount', '>=', $amount))
            ->get()
            ->filter(function (ApprovalWorkflowStep $step) use ($context): bool {
                foreach ($step->condition_json ?? [] as $key => $value) {
                    if (! array_key_exists($key, $context) || $context[$key] != $value) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }

    private function advanceIfComplete(ApprovalRequest $request, Collection $currentSteps, User $actor): void
    {
        foreach ($currentSteps as $step) {
            $eligibleIds = $this->eligibleUserIds(
                $step,
                app(CompanyContext::class)->requireActiveCompany(),
                (int) $request->requested_by,
                $request->context_json ?? [],
            );
            if ($eligibleIds->isEmpty()) {
                throw new LogicException("Approval step {$step->id} has no active approvers.");
            }

            $approvedActions = $request->actions()
                ->where('step_id', $step->id)
                ->where('round', $request->round)
                ->where('action', ApprovalActionType::Approve->value)
                ->get(['actor_id', 'acted_at']);
            $approvedIds = $approvedActions->flatMap(function (ApprovalAction $action) use ($eligibleIds): array {
                $actorId = (int) $action->actor_id;
                if ($eligibleIds->contains($actorId)) {
                    return [$actorId];
                }

                return ApprovalDelegation::query()
                    ->where('to_user_id', $actorId)
                    ->whereIn('from_user_id', $eligibleIds)
                    ->where('starts_at', '<=', $action->acted_at)
                    ->where('ends_at', '>', $action->acted_at)
                    ->pluck('from_user_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
            })->unique();

            $stepComplete = $step->require_all
                ? $eligibleIds->diff($approvedIds)->isEmpty()
                : $approvedIds->isNotEmpty();

            if (! $stepComplete) {
                return;
            }
        }

        if ($request->workflow->is_map) {
            $this->moveAlongMap($request, $currentSteps->first(), $actor);

            return;
        }

        $allSteps = $this->applicableSteps(
            $request->workflow,
            (string) $request->amount,
            $request->context_json ?? [],
        );
        $nextStep = $allSteps->where('step_order', '>', $request->current_step)->min('step_order');

        $previousStep = $request->current_step;
        if ($nextStep === null) {
            $request->status = ApprovalStatus::Approved;
            $request->completed_at = now();
        } else {
            $request->current_step = (int) $nextStep;
        }

        $request->save();

        app(AuditLogService::class)->record(
            app(CompanyContext::class)->requireActiveCompany(),
            $nextStep === null ? 'approval.status_changed' : 'approval.step_advanced',
            $request,
            $nextStep === null
                ? ['status' => ['old' => ApprovalStatus::Pending->value, 'new' => ApprovalStatus::Approved->value]]
                : ['current_step' => ['old' => $previousStep, 'new' => (int) $nextStep]],
            actor: $actor,
        );
    }

    private function isEligible(
        ApprovalWorkflowStep $step,
        User $user,
        Company $company,
        ?int $excludedUserId = null,
        array $context = [],
    ): bool {
        $eligibleIds = $this->eligibleUserIds($step, $company, $excludedUserId, $context);

        if (ApprovalDelegation::query()
            ->where('company_id', $company->id)
            ->whereIn('from_user_id', $eligibleIds)
            ->where('to_user_id', $user->id)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->exists()) {
            return true;
        }

        return $eligibleIds->contains((int) $user->id);
    }

    private function eligibleUserIds(
        ApprovalWorkflowStep $step,
        Company $company,
        ?int $excludedUserId = null,
        array $context = [],
        bool $excludeRequester = true,
    ): Collection {
        $members = $company->activeUsers()->select('users.id', 'company_user.role');

        $userIds = match ($step->approver_type) {
            'user' => $members->where('users.id', (int) $step->approver_id)->pluck('users.id')->map(fn ($id): int => (int) $id),
            'role' => $members->wherePivot('role', (string) $step->approver_id)->pluck('users.id')->map(fn ($id): int => (int) $id),
            'users' => $members->whereIn('users.id', self::idList($step->approver_id))->pluck('users.id')->map(fn ($id): int => (int) $id),
            'department_head' => $members->whereIn('users.id', $this->departmentHeadIds($excludedUserId, $context))->pluck('users.id')->map(fn ($id): int => (int) $id),
            default => throw new LogicException("Unsupported approver type '{$step->approver_type}'."),
        };

        return $excludedUserId === null || ! $excludeRequester
            ? $userIds
            : $userIds->reject(fn (int $id): bool => $id === $excludedUserId)->values();
    }

    /**
     * The send-back and forward lines the person can take from where the
     * document sits now on an approval map (none on a straight list).
     *
     * @return Collection<int, ApprovalWorkflowLink>
     */
    public function routesFor(ApprovalRequest $request, User $actor): Collection
    {
        if (! $request->workflow?->is_map || ! $this->canAct($request, $actor)) {
            return collect();
        }
        $current = $this->currentSteps($request)->first();

        return $request->workflow->links()
            ->with('toStep')
            ->where('from_step_id', $current?->id)
            ->whereIn('kind', ['send_back', 'forward'])
            ->get()
            ->filter(fn (ApprovalWorkflowLink $link): bool => $link->matches((string) $request->amount, $request->context_json ?? []))
            ->values();
    }

    /**
     * Send the document along a send-back or forward line chosen by the office
     * holding it: back to an earlier office, on to another office, or back to
     * whoever raised it.
     */
    public function route(ApprovalRequest $approvalRequest, User $actor, ApprovalWorkflowLink $link, ?string $comment = null): ApprovalRequest
    {
        if (! in_array($link->kind, ['send_back', 'forward'], true) || $link->target === 'done') {
            throw new InvalidArgumentException('Only send-back and forward lines can be chosen.');
        }
        if ($link->kind === 'send_back' && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['comment' => 'Say why it is being sent back.']);
        }

        $before = $this->stateOf($approvalRequest);
        $result = DB::transaction(function () use ($approvalRequest, $actor, $link, $comment): ApprovalRequest {
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($approvalRequest->getKey());
            if (! $this->routesFor($request, $actor)->contains('id', $link->id)) {
                throw new AuthorizationException('You cannot send this document along that line.');
            }

            $company = app(CompanyContext::class)->requireActiveCompany();
            $step = $this->currentSteps($request)->first();
            ApprovalAction::create([
                'company_id' => $company->id,
                'request_id' => $request->id,
                'step_id' => $step->id,
                'actor_id' => $actor->id,
                'action' => $link->kind === 'forward' ? ApprovalActionType::Forward : ApprovalActionType::Return,
                'round' => $request->round,
                'to_step_id' => $link->target === 'step' ? $link->to_step_id : null,
                'comment' => $comment,
                'acted_at' => now(),
                'signature_snapshot' => $this->signatureSnapshot($actor, $company),
            ]);

            if ($link->target === 'requester') {
                $request->status = ApprovalStatus::Returned;
                $request->completed_at = now();
                $request->save();
                $this->syncApprovableStatus($request, $actor);
            } else {
                $to = $link->toStep;
                if (! $to || $this->eligibleUserIds($to, $company, (int) $request->requested_by, $request->context_json ?? [])->isEmpty()) {
                    throw new LogicException('Nobody can act at the office this line leads to.');
                }
                $this->moveTo($request, $to, $actor);
            }

            app(AuditLogService::class)->record(
                $company,
                'approval.routed',
                $request,
                [],
                metadata: ['link_id' => $link->id, 'kind' => $link->kind, 'target' => $link->target, 'comment' => $comment],
                actor: $actor,
            );

            return $request->fresh();
        });
        $this->announce($result, $before, $actor, $comment);

        return $result;
    }

    /** When the document reached the office it sits at now (the last decision that moved it, or when it was raised). */
    public function waitingSince(ApprovalRequest $request): CarbonInterface
    {
        $since = $request->actions
            ->whereIn('action', [ApprovalActionType::Approve, ApprovalActionType::Forward, ApprovalActionType::Return])
            ->max('acted_at') ?? $request->submitted_at ?? $request->created_at;

        return $since instanceof CarbonInterface ? $since : now()->parse($since);
    }

    /** The target hours set on the office the document sits at, if any. */
    public function targetHours(ApprovalRequest $request): ?int
    {
        $sla = $request->workflow?->steps->firstWhere('step_order', $request->current_step)?->sla_hours;

        return $sla ? (int) $sla : null;
    }

    /** True once a document has sat at its current office longer than that office's target hours. */
    public function isOverdue(ApprovalRequest $request): bool
    {
        $sla = $this->targetHours($request);

        return $sla !== null && $this->waitingSince($request)->copy()->addHours($sla)->isPast();
    }

    /**
     * The people who can decide the document where it sits now, and anyone
     * they have delegated to, leaving out whoever has already acted there.
     *
     * @return Collection<int, User>
     */
    public function waitingOn(ApprovalRequest $request): Collection
    {
        if ($request->status !== ApprovalStatus::Pending) {
            return collect();
        }
        $company = Company::query()->findOrFail($request->company_id);
        $steps = $this->currentSteps($request);
        $ids = $steps->flatMap(fn (ApprovalWorkflowStep $step) => $this->eligibleUserIds($step, $company, (int) $request->requested_by, $request->context_json ?? []))->unique();
        $delegates = ApprovalDelegation::query()
            ->where('company_id', $company->id)
            ->whereIn('from_user_id', $ids)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->pluck('to_user_id')
            ->map(fn ($id): int => (int) $id);
        $acted = $request->actions()
            ->where('round', $request->round)
            ->whereIn('step_id', $steps->pluck('id'))
            ->whereIn('action', [ApprovalActionType::Approve->value, ApprovalActionType::Reject->value, ApprovalActionType::Return->value])
            ->pluck('actor_id')
            ->map(fn ($id): int => (int) $id);

        return User::query()->whereIn('id', $ids->merge($delegates)->unique()->diff($acted)->diff($this->preparerIds($request))->values())->get();
    }

    /**
     * Separation of duties: whoever prepared the document (its requester,
     * preparer or creator, which may not be the person who submitted it) never
     * decides on it.
     */
    /**
     * Whether this person would approve the office the document sits at now,
     * but may not because they raised or prepared it.
     */
    public function blockedAsPreparer(ApprovalRequest $request, User $user): bool
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        if ($request->status !== ApprovalStatus::Pending
            || (int) $request->company_id !== (int) $company->id
            || ((int) $request->requested_by !== (int) $user->id && ! $this->preparedBy($request, $user))) {
            return false;
        }

        return $this->currentSteps($request)->contains(
            fn (ApprovalWorkflowStep $step): bool => $this->isEligible($step, $user, $company, null, $request->context_json ?? [])
        );
    }

    public function preparedBy(ApprovalRequest $request, User $user): bool
    {
        return in_array((int) $user->id, $this->preparerIds($request), true);
    }

    /** @return array<int, int> */
    private function preparerIds(ApprovalRequest $request): array
    {
        $document = $request->approvable()->withoutGlobalScopes()->first();
        if (! $document) {
            return [];
        }

        return collect(['requested_by', 'prepared_by', 'created_by'])
            ->map(fn (string $column) => $document->getAttribute($column))
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()->values()->all();
    }

    /** @return array{status: ApprovalStatus, step: int, round: int} */
    private function stateOf(ApprovalRequest $request): array
    {
        $fresh = ApprovalRequest::query()->findOrFail($request->getKey());

        return ['status' => $fresh->status, 'step' => (int) $fresh->current_step, 'round' => (int) $fresh->round];
    }

    /**
     * Emails and in-app notices after a change: the approvers when the document
     * reaches a new office, the requester when it is approved, returned or
     * rejected. They go after the save and after the page has answered, and a
     * mail problem never undoes a decision.
     *
     * @param  array{status: ApprovalStatus, step: int, round: int}|null  $before
     */
    private function announce(ApprovalRequest $request, ?array $before, User $actor, ?string $comment = null): void
    {
        try {
            if ($request->status === ApprovalStatus::Pending) {
                $moved = $before === null
                    || $before['status'] !== ApprovalStatus::Pending
                    || $before['step'] !== (int) $request->current_step
                    || $before['round'] !== (int) $request->round;
                if (! $moved) {
                    return;
                }
                $event = 'waiting';
                $recipients = $this->waitingOn($request)->reject(fn (User $user): bool => (int) $user->id === (int) $actor->id);
            } elseif ($before !== null && $before['status'] === ApprovalStatus::Pending
                && in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Returned, ApprovalStatus::Rejected], true)) {
                $event = $request->status->value;
                $recipients = User::query()->whereKey($request->requested_by)->whereKeyNot($actor->id)->get();
            } else {
                return;
            }
        } catch (Throwable $exception) {
            report($exception);

            return;
        }
        if ($recipients->isEmpty()) {
            return;
        }

        $notification = new ApprovalNotification($request, $event, (string) $actor->name, $event === 'waiting' ? null : $comment);
        DB::afterCommit(fn () => defer(function () use ($recipients, $notification): void {
            foreach ($recipients as $user) {
                try {
                    $user->notify($notification);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }));
    }

    /** @return list<int> */
    public static function idList(?string $value): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $value))));
    }

    /**
     * The steps holding the document now. On a map that is exactly the office
     * it was sent to; on a straight list, the steps at the current order that
     * apply to its amount and context.
     */
    private function currentSteps(ApprovalRequest $request): Collection
    {
        if ($request->workflow->is_map) {
            return $request->workflow->steps()->where('step_order', $request->current_step)->get();
        }

        return $this->applicableSteps(
            $request->workflow,
            (string) $request->amount,
            $request->context_json ?? [],
        )->where('step_order', $request->current_step)->values();
    }

    /** Where the approve line out of a step (or out of "raised" when null) leads. */
    private function followApprove(ApprovalWorkflow $workflow, ?int $fromStepId, string $amount, array $context): array
    {
        $links = $workflow->links()
            ->with('toStep')
            ->where('kind', 'approve')
            ->when($fromStepId === null, fn ($q) => $q->whereNull('from_step_id'), fn ($q) => $q->where('from_step_id', $fromStepId))
            ->get();
        // Lines with conditions win over plain ones; among equals, the drawing order.
        $link = $links->filter(fn (ApprovalWorkflowLink $l): bool => ! empty($l->condition_json) && $l->matches($amount, $context))->first()
            ?? $links->first(fn (ApprovalWorkflowLink $l): bool => empty($l->condition_json));

        if (! $link) {
            if ($fromStepId === null) {
                throw new LogicException('No line from "Raised" applies to this document.');
            }

            return ['target' => 'done', 'step' => null];
        }

        return ['target' => $link->target, 'step' => $link->target === 'step' ? $link->toStep : null];
    }

    /**
     * Walk on past offices that don't apply to this document, or whose only
     * approver is the person who raised it, until an office that can act (or
     * the end of the map).
     */
    private function land(ApprovalWorkflow $workflow, array $landing, string $amount, array $context, Company $company, int $requesterId): array
    {
        $seen = [];
        while ($landing['target'] === 'step') {
            $step = $landing['step'];
            if (! $step || isset($seen[$step->id])) {
                throw new LogicException('The approval map goes round in a circle.');
            }
            $seen[$step->id] = true;

            if ($this->stepApplies($step, $amount, $context)) {
                if ($this->eligibleUserIds($step, $company, $requesterId, $context)->isNotEmpty()) {
                    return $landing;
                }
                if (! $this->eligibleUserIds($step, $company, $requesterId, $context, false)->contains($requesterId)) {
                    $label = $step->name ?: "step {$step->id}";
                    throw new LogicException("Nobody can approve at \"{$label}\" yet: add people to that office.");
                }
            }
            $landing = $this->followApprove($workflow, (int) $step->id, $amount, $context);
        }

        return $landing;
    }

    private function moveAlongMap(ApprovalRequest $request, ApprovalWorkflowStep $from, User $actor): void
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $amount = (string) $request->amount;
        $context = $request->context_json ?? [];
        $landing = $this->land($request->workflow, $this->followApprove($request->workflow, (int) $from->id, $amount, $context), $amount, $context, $company, (int) $request->requested_by);

        if ($landing['target'] === 'step') {
            $this->moveTo($request, $landing['step'], $actor);

            return;
        }

        $request->status = $landing['target'] === 'requester' ? ApprovalStatus::Returned : ApprovalStatus::Approved;
        $request->completed_at = now();
        $request->save();
        app(AuditLogService::class)->record(
            $company,
            'approval.status_changed',
            $request,
            ['status' => ['old' => ApprovalStatus::Pending->value, 'new' => $request->status->value]],
            actor: $actor,
        );
    }

    /** Hand the document to an office; a new round so it can approve again if it had it before. */
    private function moveTo(ApprovalRequest $request, ApprovalWorkflowStep $to, User $actor): void
    {
        $previous = $request->current_step;
        $request->current_step = (int) $to->step_order;
        $request->round = (int) $request->round + 1;
        $request->save();
        app(AuditLogService::class)->record(
            app(CompanyContext::class)->requireActiveCompany(),
            'approval.step_advanced',
            $request,
            ['current_step' => ['old' => $previous, 'new' => (int) $to->step_order]],
            actor: $actor,
        );
    }

    private function stepApplies(ApprovalWorkflowStep $step, string $amount, array $context): bool
    {
        if ($step->min_amount !== null && bccomp($amount, (string) $step->min_amount, 4) < 0) {
            return false;
        }
        if ($step->max_amount !== null && bccomp($amount, (string) $step->max_amount, 4) > 0) {
            return false;
        }
        foreach ($step->condition_json ?? [] as $key => $value) {
            if (! array_key_exists($key, $context) || $context[$key] != $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * The head of the requester's department: from their staff record, else
     * the department named on the document, else their line manager.
     *
     * @return list<int>
     */
    private function departmentHeadIds(?int $requesterId, array $context): array
    {
        $employee = $requesterId ? Employee::query()->with(['department.head', 'lineManager'])->where('user_id', $requesterId)->first() : null;
        $head = $employee?->department?->head;
        if (! $head && filled($context['department'] ?? null)) {
            $head = Department::query()->with('head')->where('name', (string) $context['department'])->first()?->head;
        }
        $head ??= $employee?->lineManager;

        return $head?->user_id ? [(int) $head->user_id] : [];
    }

    private function assertBelongsToCompany(Model $approvable, Company $company): void
    {
        if ((int) $approvable->getAttribute('company_id') !== (int) $company->id) {
            throw new AuthorizationException('The document does not belong to the active company.');
        }
    }

    private function assertCompanyMember(User $user, Company $company): void
    {
        if (! $company->activeUsers()->whereKey($user->getKey())->exists()) {
            throw new AuthorizationException('The user is not an active member of this company.');
        }
    }

    private function signatureSnapshot(User $actor, Company $company): array
    {
        $signatory = CompanySignatory::query()
            ->where('company_id', $company->id)
            ->where('user_id', $actor->id)
            ->where('is_active', true)
            ->first();

        // A signature set up for the company wins; otherwise the person's own.
        $ownSignature = ! $signatory?->signature_image_path && $actor->signature_path;

        return [
            'user_id' => $actor->id,
            'name' => $signatory?->name ?? $actor->name,
            'title' => $signatory?->title,
            'signature_image_path' => $ownSignature ? $actor->signature_path : $signatory?->signature_image_path,
            'signature_disk' => $ownSignature ? SignatureController::DISK : 'public',
        ];
    }

    private function syncApprovableStatus(ApprovalRequest $request, ?User $actor = null): void
    {
        if ($request->status === ApprovalStatus::Pending) {
            return;
        }

        $approvable = $request->approvable;
        if ($approvable && method_exists($approvable, 'syncApprovalStatus')) {
            $approvable->syncApprovalStatus($request->status, $actor);
        }
    }
}
