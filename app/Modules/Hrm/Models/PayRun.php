<?php

namespace App\Modules\Hrm\Models;

use App\Models\User;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use App\Modules\Core\Models\Concerns\HasApprovals;
use App\Modules\Hrm\Services\WagePayrollService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A month's pay for everyone paid in one currency. HR prepares it, the
 * company's approval map approves it (e.g. Finance, then the CEO), and Finance
 * posts it to the books.
 */
class PayRun extends Model
{
    use BelongsToCompany;
    use HasApprovals;

    public const STATUSES = [
        'draft' => 'Draft',
        'in_approval' => 'In approval',
        'returned' => 'Returned',
        'approved' => 'Approved',
        'posted' => 'Posted',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    protected $table = 'hrm_pay_runs';

    protected $fillable = [
        'company_id',
        'number',
        'period',
        'currency_code',
        'status',
        'staff_count',
        'gross_total',
        'deductions_total',
        'net_total',
        'employer_total',
        'notes',
        'prepared_by',
        'calculated_at',
        'submitted_at',
        'approved_at',
        'journal_entry_id',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'gross_total' => 'decimal:4',
            'deductions_total' => 'decimal:4',
            'net_total' => 'decimal:4',
            'employer_total' => 'decimal:4',
            'calculated_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function typeLabel(): string
    {
        return 'Pay run';
    }

    public function periodLabel(): string
    {
        return $this->period->format('F Y');
    }

    /** HR may still change it: recalculate, adjust, submit or delete. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    /** Staff may see their payslips once the run is approved. */
    public function isFinal(): bool
    {
        return in_array($this->status, ['approved', 'posted'], true);
    }

    public function syncApprovalStatus(ApprovalStatus $status, ?User $actor = null): void
    {
        $this->status = match ($status) {
            ApprovalStatus::Approved => 'approved',
            ApprovalStatus::Rejected => 'rejected',
            ApprovalStatus::Returned => 'returned',
            ApprovalStatus::Cancelled => 'cancelled',
            ApprovalStatus::Pending => 'in_approval',
        };
        if ($status === ApprovalStatus::Approved) {
            $this->approved_at = now();
        }
        $this->save();

        // Approved net pay is what each person is now owed; it is paid from Salaries owed.
        if ($status === ApprovalStatus::Approved) {
            app(WagePayrollService::class)->addPayRun($this, $actor);
        }
    }
}
