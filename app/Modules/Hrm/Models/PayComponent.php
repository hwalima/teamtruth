<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An allowance or a deduction the company uses, e.g. a housing allowance or a
 * union subscription. Each person's amount is set on their pay record: a fixed
 * sum, or a percentage of their basic salary.
 */
class PayComponent extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_pay_components';

    public const KINDS = ['earning' => 'Allowance (adds to pay)', 'deduction' => 'Deduction (taken from pay)'];

    public const CALCULATIONS = ['fixed' => 'Fixed amount', 'percent' => '% of basic salary'];

    protected $fillable = ['company_id', 'name', 'kind', 'calculation', 'taxable', 'is_active'];

    protected function casts(): array
    {
        return ['taxable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeePayComponent::class);
    }
}
