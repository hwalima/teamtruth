<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables whose rows can be charged to a workspace project. */
    private const TAGGED = ['accounting_journal_entry_lines', 'purchase_bill_lines', 'inv_invoices'];

    public function up(): void
    {
        foreach (self::TAGGED as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
                $table->index(['company_id', 'project_id']);
            });
        }

        // A fund request is for a project of the company receiving the money.
        Schema::table('banking_fund_requests', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
        });

        // The invoice billable hours went out on (HR timesheets and workspace time tracking), so hours are billed once.
        foreach (['hrm_timesheet_rows', 'timesheet_entries'] as $hours) {
            Schema::table($hours, function (Blueprint $table): void {
                $table->foreignId('invoice_id')->nullable()->constrained('inv_invoices')->nullOnDelete();
            });
        }

        Schema::create('accounting_project_budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->decimal('cost_budget', 18, 4)->default(0);
            $table->decimal('income_budget', 18, 4)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_project_budgets');
        foreach (['hrm_timesheet_rows', 'timesheet_entries'] as $hours) {
            Schema::table($hours, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('invoice_id');
            });
        }
        Schema::table('banking_fund_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });
        foreach (self::TAGGED as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropIndex(['company_id', 'project_id']);
                $table->dropConstrainedForeignId('project_id');
            });
        }
    }
};
