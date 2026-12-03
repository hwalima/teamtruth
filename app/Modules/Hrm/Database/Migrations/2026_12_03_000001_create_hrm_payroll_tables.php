<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly payroll.
 *
 * Each person is paid in their contract's currency; a pay run covers one month
 * in one currency. Staff are either on a fixed salary (paid in full whatever
 * the clock says) or paid by attendance (overtime added, absences deducted).
 * Tax bands and statutory rates are entered by Finance with an effective date;
 * none are assumed. A pay run goes through the company's approval map.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A first attempt on MySQL stopped part-way (an index name was too
        // long) and MySQL keeps tables created before the failure. These
        // tables are new and hold nothing yet, so clear any partial set and
        // build it again.
        $this->dropTables();

        if (! Schema::hasColumn('hrm_employees', 'pay_basis')) {
            Schema::table('hrm_employees', function (Blueprint $table) {
                $table->string('pay_basis', 12)->default('fixed')->after('work_schedule_id');
            });
        }

        Schema::create('hrm_payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('overtime_multiplier', 6, 4)->default(1.5);
            $table->boolean('deduct_absences')->default(true);
            $table->foreignId('journal_id')->nullable()->constrained('accounting_journals')->nullOnDelete();
            $table->foreignId('salary_expense_account_id')->nullable()->constrained('accounting_accounts')->nullOnDelete();
            $table->foreignId('employer_expense_account_id')->nullable()->constrained('accounting_accounts')->nullOnDelete();
            $table->foreignId('paye_account_id')->nullable()->constrained('accounting_accounts')->nullOnDelete();
            $table->foreignId('nssa_account_id')->nullable()->constrained('accounting_accounts')->nullOnDelete();
            $table->foreignId('deductions_account_id')->nullable()->constrained('accounting_accounts')->nullOnDelete();
            $table->foreignId('net_pay_account_id')->nullable()->constrained('accounting_accounts')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hrm_pay_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('kind', 10);
            $table->string('calculation', 10)->default('fixed');
            $table->boolean('taxable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('hrm_employee_pay_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->foreignId('pay_component_id')->constrained('hrm_pay_components')->cascadeOnDelete();
            $table->decimal('amount', 18, 4);
            $table->timestamps();

            $table->unique(['employee_id', 'pay_component_id'], 'hrm_employee_pay_components_unique');
        });

        Schema::create('hrm_tax_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('currency_code', 3);
            $table->date('effective_from');
            $table->decimal('lower', 18, 4);
            $table->decimal('upper', 18, 4)->nullable();
            $table->decimal('rate', 9, 4);
            $table->decimal('deduct', 18, 4)->default(0);
            $table->timestamps();

            $table->index(['company_id', 'currency_code', 'effective_from']);
        });

        Schema::create('hrm_statutory_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('currency_code', 3);
            $table->date('effective_from');
            $table->decimal('value', 18, 4);
            $table->timestamps();

            $table->unique(['company_id', 'code', 'currency_code', 'effective_from'], 'hrm_statutory_rates_unique');
        });

        Schema::create('hrm_pay_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('number', 60);
            $table->date('period');
            $table->string('currency_code', 3);
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('staff_count')->default(0);
            $table->decimal('gross_total', 18, 4)->default(0);
            $table->decimal('deductions_total', 18, 4)->default(0);
            $table->decimal('net_total', 18, 4)->default(0);
            $table->decimal('employer_total', 18, 4)->default(0);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('accounting_journal_entries')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'period', 'currency_code']);
        });

        Schema::create('hrm_payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pay_run_id')->constrained('hrm_pay_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->restrictOnDelete();
            $table->json('snapshot');
            $table->string('pay_basis', 12);
            $table->decimal('basic_salary', 18, 4);
            $table->decimal('basic_paid', 18, 4);
            $table->decimal('hourly_rate', 18, 4)->default(0);
            $table->decimal('daily_rate', 18, 4)->default(0);
            $table->unsignedSmallInteger('days_employed')->default(0);
            $table->unsignedSmallInteger('days_in_period')->default(0);
            $table->decimal('clocked_overtime_hours', 8, 2)->default(0);
            $table->unsignedSmallInteger('clocked_absent_days')->default(0);
            $table->decimal('overtime_hours', 8, 2)->nullable();
            $table->decimal('absent_days', 6, 2)->nullable();
            $table->string('adjustment_note', 500)->nullable();
            $table->decimal('gross', 18, 4)->default(0);
            $table->decimal('taxable', 18, 4)->default(0);
            $table->decimal('total_deductions', 18, 4)->default(0);
            $table->decimal('net', 18, 4)->default(0);
            $table->decimal('employer_cost', 18, 4)->default(0);
            $table->timestamps();

            $table->unique(['pay_run_id', 'employee_id']);
        });

        Schema::create('hrm_payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained('hrm_payslips')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('code', 30);
            $table->string('label', 120);
            $table->decimal('amount', 18, 4);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        $this->dropTables();
        if (Schema::hasColumn('hrm_employees', 'pay_basis')) {
            Schema::table('hrm_employees', function (Blueprint $table) {
                $table->dropColumn('pay_basis');
            });
        }
    }

    private function dropTables(): void
    {
        Schema::dropIfExists('hrm_payslip_lines');
        Schema::dropIfExists('hrm_payslips');
        Schema::dropIfExists('hrm_pay_runs');
        Schema::dropIfExists('hrm_statutory_rates');
        Schema::dropIfExists('hrm_tax_bands');
        Schema::dropIfExists('hrm_employee_pay_components');
        Schema::dropIfExists('hrm_pay_components');
        Schema::dropIfExists('hrm_payroll_settings');
    }
};
