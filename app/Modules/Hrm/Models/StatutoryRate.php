<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * A statutory rate or limit with the date it takes effect, per currency.
 * Rates are percentages; the NSSA ceiling is a monthly amount.
 */
class StatutoryRate extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_statutory_rates';

    /** code => [label, unit, required before a pay run can be approved] */
    public const CODES = [
        'aids_levy' => ['AIDS levy (% of PAYE)', 'percent', true],
        'nssa_employee' => ['NSSA, employee share (% of pay)', 'percent', true],
        'nssa_employer' => ['NSSA, employer share (% of pay)', 'percent', true],
        'nssa_ceiling' => ['NSSA insurable earnings ceiling (monthly amount)', 'amount', false],
        'zimdef' => ['ZIMDEF, employer (% of pay)', 'percent', true],
        'nec_employee' => ['NEC levy, employee (% of pay)', 'percent', false],
        'nec_employer' => ['NEC levy, employer (% of pay)', 'percent', false],
    ];

    protected $fillable = ['company_id', 'code', 'currency_code', 'effective_from', 'value'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'value' => 'decimal:4'];
    }
}
