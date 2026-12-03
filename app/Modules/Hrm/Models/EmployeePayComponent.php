<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's amount (or percentage) for an allowance or deduction. */
class EmployeePayComponent extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_employee_pay_components';

    protected $fillable = ['company_id', 'employee_id', 'pay_component_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class, 'pay_component_id');
    }
}
