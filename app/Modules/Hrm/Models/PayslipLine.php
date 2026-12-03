<?php

namespace App\Modules\Hrm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a payslip. Kinds: earning (adds to gross; absences are a
 * negative earning), deduction (taken from pay) and employer (the company's
 * own contributions, shown for the record but not taken from pay).
 */
class PayslipLine extends Model
{
    protected $table = 'hrm_payslip_lines';

    public $timestamps = false;

    protected $fillable = ['payslip_id', 'kind', 'code', 'label', 'amount', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
