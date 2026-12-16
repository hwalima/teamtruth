<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salaries owed lines can come from an approved pay run (one per payslip), and a payment
 * can be posted to the books from a cash or bank account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrm_wage_entries', function (Blueprint $table) {
            $table->foreignId('payslip_id')->nullable()->after('source')->constrained('hrm_payslips')->nullOnDelete();
            $table->foreignId('paid_from_account_id')->nullable()->after('payslip_id')->constrained('accounting_accounts')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->after('paid_from_account_id')->constrained('accounting_journal_entries')->nullOnDelete();
            $table->unique('payslip_id');
        });
    }

    public function down(): void
    {
        Schema::table('hrm_wage_entries', function (Blueprint $table) {
            $table->dropUnique(['payslip_id']);
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropConstrainedForeignId('paid_from_account_id');
            $table->dropConstrainedForeignId('payslip_id');
        });
    }
};
