<?php

namespace App\Modules\Hrm\Models;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One employee's hours for one week (Monday to Sunday).
 */
class Timesheet extends Model
{
    use BelongsToCompany;

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public const STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'Waiting for approval',
        'approved' => 'Approved',
        'rejected' => 'Sent back',
    ];

    protected $table = 'hrm_timesheets';

    protected $fillable = [
        'company_id',
        'employee_id',
        'week_start',
        'status',
        'total_hours',
        'billable_hours',
        'notes',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'date:Y-m-d',
            'total_hours' => 'float',
            'billable_hours' => 'float',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(TimesheetRow::class)->orderBy('sort_order')->orderBy('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }
}
