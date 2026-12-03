<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's payroll rules: the overtime multiplier, whether absences are
 * deducted, and the ledger accounts a pay run posts to.
 */
class PayrollSetting extends Model
{
    use BelongsToCompany;

    protected $table = 'hrm_payroll_settings';

    /** Ledger accounts a pay run needs before it can be posted. */
    public const ACCOUNT_FIELDS = [
        'salary_expense_account_id' => 'Salaries and wages (expense)',
        'employer_expense_account_id' => 'Employer contributions (expense)',
        'paye_account_id' => 'PAYE and AIDS levy payable',
        'nssa_account_id' => 'NSSA payable',
        'deductions_account_id' => 'ZIMDEF, NEC and staff deductions payable',
        'net_pay_account_id' => 'Net salaries payable',
    ];

    protected $fillable = [
        'company_id',
        'overtime_multiplier',
        'deduct_absences',
        'journal_id',
        'salary_expense_account_id',
        'employer_expense_account_id',
        'paye_account_id',
        'nssa_account_id',
        'deductions_account_id',
        'net_pay_account_id',
    ];

    protected function casts(): array
    {
        return [
            'overtime_multiplier' => 'decimal:4',
            'deduct_absences' => 'boolean',
        ];
    }

    /** The company's settings, created with the defaults on first use. */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], ['overtime_multiplier' => 1.5, 'deduct_absences' => true]);
    }

    public function readyToPost(): bool
    {
        foreach (array_keys(self::ACCOUNT_FIELDS) as $field) {
            if (! $this->{$field}) {
                return false;
            }
        }

        return (bool) $this->journal_id;
    }
}
