<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each person on the salaries-owed register is linked to their employee record. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrm_wage_accounts', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->after('company_id')->constrained('hrm_employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hrm_wage_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
        });
    }
};
