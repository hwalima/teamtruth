<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weekly timesheets for employees. One timesheet per employee per week
 * (starting Monday); each row is a project/task or a non-project activity
 * with hours for each day of the week.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->date('week_start');
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected'])->default('draft');
            $table->decimal('total_hours', 6, 2)->default(0);
            $table->decimal('billable_hours', 6, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'employee_id', 'week_start']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'week_start']);
        });

        Schema::create('hrm_timesheet_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('timesheet_id')->constrained('hrm_timesheets')->cascadeOnDelete();
            $table->string('activity', 20)->default('project');
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('is_billable')->default(false);
            foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
                $table->decimal($day, 4, 2)->default(0);
            }
            $table->decimal('total_hours', 6, 2)->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_timesheet_rows');
        Schema::dropIfExists('hrm_timesheets');
    }
};
