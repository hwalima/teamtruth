<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line on an approval map. It starts where the document is raised (no from
 * step) or at an office, and ends at an office, at "fully approved" (done) or
 * back with the person who raised it (requester). An approve line is followed
 * when the office approves; send back and forward lines are choices the
 * office can pick. A condition (document type, amount range) limits a line.
 */
class ApprovalWorkflowLink extends Model
{
    use BelongsToCompany;

    public const KINDS = ['approve', 'send_back', 'forward'];

    public const TARGETS = ['step', 'done', 'requester'];

    protected $fillable = ['company_id', 'workflow_id', 'from_step_id', 'to_step_id', 'target', 'kind', 'label', 'condition_json', 'sort'];

    protected function casts(): array
    {
        return ['condition_json' => 'array', 'sort' => 'integer'];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflow::class, 'workflow_id');
    }

    public function fromStep(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflowStep::class, 'from_step_id');
    }

    public function toStep(): BelongsTo
    {
        return $this->belongsTo(ApprovalWorkflowStep::class, 'to_step_id');
    }

    /** Whether this line applies to a document with this amount and context. */
    public function matches(string $amount, array $context): bool
    {
        foreach ($this->condition_json ?? [] as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if ($key === 'min_amount') {
                if (bccomp($amount, (string) $value, 4) < 0) {
                    return false;
                }
            } elseif ($key === 'max_amount') {
                if (bccomp($amount, (string) $value, 4) > 0) {
                    return false;
                }
            } elseif (! array_key_exists($key, $context) || (string) $context[$key] !== (string) $value) {
                return false;
            }
        }

        return true;
    }
}
