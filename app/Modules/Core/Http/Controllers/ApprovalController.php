<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalWorkflowLink;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Models\Requisition;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $actor = $request->user();
        $service = app(ApprovalWorkflowService::class);
        $pending = $service->pendingFor($company, $actor);

        return Inertia::render('Erp/Approvals/Inbox', [
            'approvals' => $this->paginate($pending, $request),
            'counts' => [
                'pending' => $pending->count(),
                'submitted' => ApprovalRequest::query()
                    ->where('requested_by', $actor->id)
                    ->where('status', ApprovalStatus::Pending->value)
                    ->count(),
            ],
        ]);
    }

    public function show(Request $request, ApprovalRequest $approvalRequest): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $approvalRequest->load([
            'workflow.steps',
            'requester:id,name,email',
            'actions.actor:id,name,email',
            'actions.step',
            'approvable',
        ]);
        $actor = $request->user();
        $service = app(ApprovalWorkflowService::class);
        $canAct = $service->canAct($approvalRequest, $actor);
        // Its approvers at any office, those who acted on it, its requester, and
        // whoever sets up approvals for the company may open it.
        $canView = $canAct
            || (int) $approvalRequest->requested_by === (int) $actor->id
            || $approvalRequest->actions->contains(fn ($action): bool => (int) $action->actor_id === (int) $actor->id)
            || $service->isInChain($approvalRequest, $actor)
            || app(ErpRoleService::class)->allows($company, $actor, 'erp.approvals.manage');
        abort_unless($canView, 403);

        $approvable = $approvalRequest->approvable;
        $documentSummary = null;
        if ($approvable) {
            $documentSummary = [
                'type' => class_basename($approvable),
                'id' => $approvable->getKey(),
                'reference' => $approvable->getAttribute('document_number')
                    ?? $approvable->getAttribute('number')
                    ?? $approvable->getAttribute('title')
                    ?? $approvable->getAttribute('name'),
                // Approvers see exactly what was requested.
                'details' => $approvable instanceof Requisition ? $this->requisitionDetails($approvable, $actor) : null,
            ];
        }

        $stepUserIds = $approvalRequest->workflow->steps
            ->filter(fn ($step): bool => in_array($step->approver_type, ['user', 'users'], true))
            ->flatMap(fn ($step): array => ApprovalWorkflowService::idList((string) $step->approver_id))
            ->unique();
        $stepUserNames = User::query()->whereIn('id', $stepUserIds)->pluck('name', 'id');
        $approversFor = fn ($step): string => match ($step->approver_type) {
            'user', 'users' => collect(ApprovalWorkflowService::idList((string) $step->approver_id))
                ->map(fn (int $id): string => $stepUserNames[$id] ?? __('Former member'))
                ->join(', '),
            'role' => Str::headline((string) $step->approver_id),
            'department_head' => __('Department head'),
            default => (string) $step->approver_id,
        };

        return Inertia::render('Erp/Approvals/Show', [
            'approval' => [
                'id' => $approvalRequest->id,
                'status' => $approvalRequest->status->value,
                'current_step' => $approvalRequest->current_step,
                'amount' => $approvalRequest->amount,
                'currency_code' => $approvalRequest->currency_code,
                'context' => $approvalRequest->context_json ?? [],
                'submitted_at' => $approvalRequest->submitted_at,
                'completed_at' => $approvalRequest->completed_at,
                'workflow' => [
                    'name' => $approvalRequest->workflow->name,
                    'is_map' => (bool) $approvalRequest->workflow->is_map,
                    'steps' => $approvalRequest->workflow->steps->map(fn ($step): array => [
                        'step_order' => $step->step_order,
                        'name' => $step->name,
                        'approver_type' => $step->approver_type,
                        'approver_id' => $step->approver_id,
                        'approvers' => $approversFor($step),
                        'min_amount' => $step->min_amount,
                        'max_amount' => $step->max_amount,
                        'condition_json' => $step->condition_json ?? [],
                        'require_all' => $step->require_all,
                        'sla_hours' => $step->sla_hours,
                    ]),
                ],
                'requester' => $approvalRequest->requester->only(['id', 'name', 'email']),
                'document' => $documentSummary,
                'actions' => $approvalRequest->actions->map(fn ($action): array => [
                    'id' => $action->id,
                    'action' => $action->action->value,
                    'comment' => $action->comment,
                    'acted_at' => $action->acted_at,
                    'actor' => $action->actor->only(['id', 'name']),
                    'step_order' => $action->step->step_order,
                    'step_name' => $action->step->name,
                    'signature' => $action->signature_snapshot,
                ]),
            ],
            'canAct' => $canAct,
            'ownRequest' => ! $canAct && $service->blockedAsPreparer($approvalRequest, $actor),
            'routes' => $service->routesFor($approvalRequest, $actor)->map(fn (ApprovalWorkflowLink $link): array => [
                'id' => $link->id,
                'kind' => $link->kind,
                'label' => $link->label ?: match (true) {
                    $link->target === 'requester' => __('Send back to the requester'),
                    $link->kind === 'send_back' => __('Send back to :office', ['office' => $link->toStep?->name]),
                    default => __('Forward to :office', ['office' => $link->toStep?->name]),
                },
            ])->values(),
            'members' => $company->activeUsers()
                ->whereNotIn('users.id', [$actor->id, $approvalRequest->requested_by])
                ->orderBy('name')
                ->get(['users.id', 'users.name', 'users.email']),
        ]);
    }

    public function act(Request $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in([
                ApprovalActionType::Approve->value,
                ApprovalActionType::Reject->value,
                ApprovalActionType::Return->value,
                ApprovalActionType::Comment->value,
            ])],
            'comment' => ['nullable', 'string', 'max:5000'],
        ]);

        app(ApprovalWorkflowService::class)->act(
            $approvalRequest,
            $request->user(),
            ApprovalActionType::from($validated['action']),
            $validated['comment'] ?? null,
        );

        return back()->with('success', __('Approval action recorded.'));
    }

    /** Send the document along a send-back or forward line drawn on its map. */
    public function route(Request $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        $validated = $request->validate([
            'link_id' => ['required', 'integer'],
            'comment' => ['nullable', 'string', 'max:5000'],
        ]);
        $link = ApprovalWorkflowLink::query()
            ->where('workflow_id', $approvalRequest->workflow_id)
            ->findOrFail($validated['link_id']);

        app(ApprovalWorkflowService::class)->route($approvalRequest, $request->user(), $link, $validated['comment'] ?? null);

        return back()->with('success', $link->kind === 'forward' ? __('Forwarded.') : __('Sent back.'));
    }

    public function delegate(Request $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $validated = $request->validate([
            'to_user_id' => [
                'required',
                'integer',
                Rule::exists('company_user', 'user_id')->where('company_id', $company->id)->where('is_active', true),
            ],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
        ]);
        $recipient = User::query()->findOrFail($validated['to_user_id']);

        app(ApprovalWorkflowService::class)->delegate(
            $approvalRequest,
            $request->user(),
            $recipient,
            Carbon::createFromFormat('!Y-m-d\TH:i', $validated['starts_at']),
            Carbon::createFromFormat('!Y-m-d\TH:i', $validated['ends_at']),
        );

        return back()->with('success', __('Approval delegated.'));
    }

    /** @return array<string, mixed> */
    private function requisitionDetails(Requisition $requisition, User $viewer): array
    {
        $requisition->loadMissing(['lines', 'project:id,title', 'budget:id,name,code']);

        return [
            'type_label' => $requisition->typeLabel(),
            'department' => $requisition->department,
            'priority' => $requisition->priority,
            'required_by' => $requisition->required_by?->format('Y-m-d'),
            'justification' => $requisition->justification,
            'project' => $requisition->project?->title,
            'budget' => $requisition->budget?->name ?? $requisition->budget?->code,
            'currency_code' => $requisition->currency_code,
            'estimated_total' => $requisition->estimated_total,
            'url' => route('erp.requisitions.show', $requisition),
            // Anyone in the approval chain may correct the request while it waits.
            'edit_url' => $requisition->canBeEditedBy($viewer) ? route('erp.requisitions.edit', $requisition) : null,
            'lines' => $requisition->lines->map(fn ($line): array => [
                'id' => $line->id,
                'item' => $line->item,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'estimated_unit_price' => $line->estimated_unit_price,
                'estimated_total' => $line->estimated_total,
            ])->values(),
        ];
    }

    private function paginate(Collection $items, Request $request): LengthAwarePaginator
    {
        $perPage = 25;
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());
        $pageItems = $items->forPage($page, $perPage)->values();

        return new LengthAwarePaginator(
            $pageItems,
            $items->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ],
        );
    }
}
