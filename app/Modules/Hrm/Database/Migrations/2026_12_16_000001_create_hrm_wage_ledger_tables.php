<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wages owed: what each person was due for a period, less what has been paid
 * to them since, as and when money comes in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_wage_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name', 160);
            $table->string('employer', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->json('aliases')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'employer']);
            $table->index(['company_id', 'department']);
        });

        Schema::create('hrm_wage_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('wage_account_id')->constrained('hrm_wage_accounts')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('entry_date');
            $table->string('period_label', 80);
            $table->decimal('amount', 14, 2);
            $table->string('department', 120)->nullable();
            $table->string('source', 20);
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'wage_account_id', 'entry_date']);
            $table->index(['company_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_wage_entries');
        Schema::dropIfExists('hrm_wage_accounts');
    }
};
