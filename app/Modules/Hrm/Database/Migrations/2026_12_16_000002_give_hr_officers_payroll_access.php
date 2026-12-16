<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * HR officers now handle payroll day to day: they see pay runs and payslips, set staff
 * pay and keep the salaries-owed ledger (imports, payments, statements). Posting pay
 * runs to the books stays with Finance. Applies to the HR Officer role in every company.
 */
return new class extends Migration
{
    private const ADDED = ['erp.hrm.payroll.view', 'erp.hrm.payroll.manage'];

    public function up(): void
    {
        $this->each(fn (array $permissions) => array_values(array_unique([...$permissions, ...self::ADDED])));
    }

    public function down(): void
    {
        $this->each(fn (array $permissions) => array_values(array_diff($permissions, self::ADDED)));
    }

    private function each(callable $change): void
    {
        DB::table('company_erp_roles')->where('slug', 'hr-officer')->orderBy('id')->each(function ($role) use ($change): void {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            if (in_array('*', $permissions, true)) {
                return;
            }
            $changed = $change($permissions);
            if ($changed !== $permissions) {
                DB::table('company_erp_roles')->where('id', $role->id)->update(['permissions' => json_encode($changed)]);
            }
        });
    }
};
