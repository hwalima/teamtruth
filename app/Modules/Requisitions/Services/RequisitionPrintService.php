<?php

namespace App\Modules\Requisitions\Services;

use App\Http\Controllers\Settings\SignatureController;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Requisitions\Models\Requisition;
use App\View\Components\DocumentLayout;

/**
 * The approval record printed on a requisition at any stage: who raised it,
 * every decision so far with the signature of whoever approved, and which
 * office it is waiting on.
 */
class RequisitionPrintService
{
    private const LABELS = [
        'approve' => 'Approved',
        'reject' => 'Rejected',
        'return' => 'Returned to requester',
        'forward' => 'Forwarded',
        'delegate' => 'Delegated',
    ];

    /** @return array{raised: array, decisions: list<array>, waiting: ?string, status: string} */
    public function trail(Requisition $requisition): array
    {
        $requisition->loadMissing('requester');
        $request = $requisition->approvalRequests()
            ->with(['workflow.steps', 'actions' => fn ($q) => $q->with(['step', 'actor:id,name', 'toStep'])->orderBy('acted_at')->orderBy('id')])
            ->latest('id')
            ->first();

        $requester = $requisition->requester;
        $raised = [
            'name' => $requester?->name ?? '',
            'date' => $requisition->submitted_at ?? $requisition->created_at,
            'signature' => DocumentLayout::imageDataUri($requester?->signature_path, SignatureController::DISK),
        ];

        if (! $request instanceof ApprovalRequest) {
            return ['raised' => $raised, 'decisions' => [], 'waiting' => null, 'status' => 'Not yet submitted for approval'];
        }

        $decisions = $request->actions
            ->filter(fn ($action) => $action->action !== ApprovalActionType::Comment)
            ->map(function ($action): array {
                $snapshot = $action->signature_snapshot ?? [];
                $approved = $action->action === ApprovalActionType::Approve;
                $label = self::LABELS[$action->action->value] ?? ucfirst($action->action->value);
                if ($action->action === ApprovalActionType::Forward && $action->toStep) {
                    $label = 'Sent to '.$action->toStep->name;
                }

                return [
                    'office' => $action->step?->name ?: 'Approval',
                    'decision' => $label,
                    'approved' => $approved,
                    'name' => $snapshot['name'] ?? $action->actor?->name ?? '',
                    'title' => $snapshot['title'] ?? null,
                    'date' => $action->acted_at,
                    'comment' => $action->comment,
                    'signature' => $approved
                        ? DocumentLayout::imageDataUri($snapshot['signature_image_path'] ?? null, $snapshot['signature_disk'] ?? 'public')
                        : null,
                ];
            })->values()->all();

        $waiting = null;
        if ($request->status === ApprovalStatus::Pending) {
            $step = $request->workflow?->steps->firstWhere('step_order', $request->current_step);
            $waiting = $step?->name ?: 'the next approver';
        }

        return [
            'raised' => $raised,
            'decisions' => $decisions,
            'waiting' => $waiting,
            'status' => ucwords(str_replace('_', ' ', $request->status->value)),
        ];
    }
}
