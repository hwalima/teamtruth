<?php

namespace App\Modules\Requisitions\Models;

use App\Models\Project;
use App\Models\User;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use App\Modules\Core\Models\Concerns\HasApprovals;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\ErpBudget\ErpBudget;
use App\Modules\Requisitions\Services\BudgetService;
use App\Modules\Requisitions\Services\RequisitionTypeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Requisition extends Model
{
    use BelongsToCompany;
    use HasApprovals;

    /** Statuses a requester may still delete from; approved and later never. */
    public const DELETABLE_STATUSES = [
        RequisitionStatus::Draft,
        RequisitionStatus::Returned,
        RequisitionStatus::InApproval,
        RequisitionStatus::Rejected,
        RequisitionStatus::Cancelled,
    ];

    public const TYPES = [
        'purchase' => 'Purchase',
        'store_issue' => 'Stock / Store Issue',
        'petty_cash' => 'Petty Cash / Cash Advance',
        'travel' => 'Travel',
        'leave' => 'Leave of Absence',
        'maintenance' => 'Maintenance / Fleet Job',
        'it_service' => 'IT / Service Request',
        'payment' => 'Payment Requisition',
    ];

    protected $fillable = [
        'company_id',
        'document_number',
        'requisition_type',
        'status',
        'requested_by',
        'department',
        'cost_center',
        'required_by',
        'priority',
        'justification',
        'currency_code',
        'estimated_total',
        'submitted_at',
        'project_id',
        'budget_id',
    ];

    /** The type's name as this company calls it. */
    public function typeLabel(): string
    {
        $company = $this->company;

        return $company
            ? app(RequisitionTypeService::class)->label($company, $this->requisition_type)
            : (self::TYPES[$this->requisition_type] ?? (string) $this->requisition_type);
    }

    protected function casts(): array
    {
        return [
            'status' => RequisitionStatus::class,
            'required_by' => 'date',
            'submitted_at' => 'datetime',
            'estimated_total' => 'decimal:4',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(ErpBudget::class, 'budget_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RequisitionLine::class)->orderBy('sort_order');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RequisitionAttachment::class);
    }

    public function syncApprovalStatus(ApprovalStatus $status, ?User $actor = null): void
    {
        $oldStatus = $this->status;
        $newStatus = match ($status) {
            ApprovalStatus::Approved => RequisitionStatus::Approved,
            ApprovalStatus::Rejected => RequisitionStatus::Rejected,
            ApprovalStatus::Returned => RequisitionStatus::Returned,
            ApprovalStatus::Cancelled => RequisitionStatus::Cancelled,
            ApprovalStatus::Pending => RequisitionStatus::InApproval,
        };

        // Handle budget based on approval outcome
        if ($actor) {
            $budgetService = app(BudgetService::class);

            if ($status === ApprovalStatus::Approved) {
                // Confirm budget reservation when approved
                $budgetService->confirmBudgetReservation($this, $actor);
            } elseif (in_array($status, [ApprovalStatus::Rejected, ApprovalStatus::Returned, ApprovalStatus::Cancelled], true)) {
                // Release budget reservation when rejected, returned, or cancelled
                $budgetService->releaseBudgetReservation($this, $actor);
            }
        }

        $this->status = $newStatus;
        $this->save();
    }

    /** The requester's own draft or returned request: theirs to change and submit. */
    public function isEditableBy(User $user): bool
    {
        return (int) $this->requested_by === (int) $user->id
            && in_array($this->status, [RequisitionStatus::Draft, RequisitionStatus::Returned], true);
    }

    /** The approval waiting on this requisition, if any. */
    public function pendingApproval(): ?ApprovalRequest
    {
        return $this->approvalRequests()->where('status', ApprovalStatus::Pending->value)->latest('id')->first();
    }

    /**
     * Who may change it: the requester while it is a draft or returned, and
     * the requester or anyone in the approval chain while it is waiting for
     * approval. Once approved or rejected nobody edits it.
     */
    public function canBeEditedBy(User $user): bool
    {
        if ($this->isEditableBy($user)) {
            return true;
        }
        if ($this->status !== RequisitionStatus::InApproval) {
            return false;
        }
        $approval = $this->pendingApproval();
        if ($approval === null) {
            return false;
        }

        return (int) $this->requested_by === (int) $user->id
            || app(ApprovalWorkflowService::class)->isInChain($approval, $user);
    }

    /** Only the requester deletes, and never once it has been approved. */
    public function canBeDeletedBy(User $user): bool
    {
        return (int) $this->requested_by === (int) $user->id
            && in_array($this->status, self::DELETABLE_STATUSES, true);
    }
}
