<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Banking "manage" used to cover everything: recording lines, opening and
 * deleting accounts, changing posted lines and undoing imports. Opening
 * accounts and correcting the record now have their own permissions. The
 * Admin and Finance roles keep doing all of it; Finance Clerk and any
 * company-made role keep day-to-day banking only, until someone grants more
 * under Roles.
 */
return new class extends Migration
{
    private const NEW = ['erp.banking.accounts', 'erp.banking.correct'];

    public function up(): void
    {
        DB::table('company_erp_roles')->whereIn('slug', ['admin', 'finance'])->orderBy('id')->each(function ($role): void {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            if (in_array('*', $permissions, true)) {
                return;
            }
            $merged = array_values(array_unique([...$permissions, ...self::NEW]));
            if ($merged !== $permissions) {
                DB::table('company_erp_roles')->where('id', $role->id)->update(['permissions' => json_encode($merged)]);
            }
        });
    }

    public function down(): void
    {
        DB::table('company_erp_roles')->orderBy('id')->each(function ($role): void {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            $kept = array_values(array_diff($permissions, self::NEW));
            if ($kept !== $permissions) {
                DB::table('company_erp_roles')->where('id', $role->id)->update(['permissions' => json_encode($kept)]);
            }
        });
    }
};
