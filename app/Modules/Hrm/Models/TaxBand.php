<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a monthly PAYE table, as Finance enters it: income from lower
 * to upper is taxed at rate % less a fixed deduct amount. A table is every
 * band of one currency with the same effective date.
 */
class TaxBand extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_tax_bands';

    protected $fillable = ['company_id', 'currency_code', 'effective_from', 'lower', 'upper', 'rate', 'deduct'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'lower' => 'decimal:4',
            'upper' => 'decimal:4',
            'rate' => 'decimal:4',
            'deduct' => 'decimal:4',
        ];
    }
}
