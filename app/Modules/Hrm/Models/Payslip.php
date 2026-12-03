<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's pay for a pay run. The name, number, department, position and
 * bank details are copied in when it is worked out, so the payslip still reads
 * the same after the person's record changes.
 */
class Payslip extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_payslips';

    protected $fillable = [
        'company_id',
        'pay_run_id',
        'employee_id',
        'snapshot',
        'pay_basis',
        'basic_salary',
        'basic_paid',
        'hourly_rate',
        'daily_rate',
        'days_employed',
        'days_in_period',
        'clocked_overtime_hours',
        'clocked_absent_days',
        'overtime_hours',
        'absent_days',
        'adjustment_note',
        'gross',
        'taxable',
        'total_deductions',
        'net',
        'employer_cost',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'basic_salary' => 'decimal:4',
            'basic_paid' => 'decimal:4',
            'hourly_rate' => 'decimal:4',
            'daily_rate' => 'decimal:4',
            'clocked_overtime_hours' => 'decimal:2',
            'overtime_hours' => 'decimal:2',
            'absent_days' => 'decimal:2',
            'gross' => 'decimal:4',
            'taxable' => 'decimal:4',
            'total_deductions' => 'decimal:4',
            'net' => 'decimal:4',
            'employer_cost' => 'decimal:4',
        ];
    }

    public function payRun(): BelongsTo
    {
        return $this->belongsTo(PayRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('sort_order');
    }

    /** Total of the lines with this code, e.g. 'paye'. */
    public function amountFor(string $code): float
    {
        return (float) $this->lines->where('code', $code)->sum('amount');
    }
}
