<?php

namespace App\Modules\Core\Models\Concerns;

use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Validation\ValidationException;

trait HasApprovals
{
    /** Set while someone in the approval chain edits the record on purpose. */
    protected static bool $editingThroughApproval = false;

    /**
     * Run an edit made by someone in the approval chain while the approval is
     * pending. Every other save is still refused until the approval ends.
     */
    public static function editThroughApproval(callable $callback): mixed
    {
        static::$editingThroughApproval = true;
        try {
            return $callback();
        } finally {
            static::$editingThroughApproval = false;
        }
    }

    protected static function bootHasApprovals(): void
    {
        static::updating(function ($model): void {
            if (! static::$editingThroughApproval && $model->approvalRequests()->where('status', ApprovalStatus::Pending->value)->exists()) {
                throw ValidationException::withMessages([
                    'approval' => 'This record cannot be edited while an approval is pending.',
                ]);
            }
        });
    }

    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }
}
