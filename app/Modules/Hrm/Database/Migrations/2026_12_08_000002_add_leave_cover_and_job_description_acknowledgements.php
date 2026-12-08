<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The fewest people a department needs at work; the leave calendar warns below it.
        // Safe to run again after a run that stopped part-way (MySQL cannot roll back table changes).
        if (! Schema::hasColumn('hrm_departments', 'min_staff')) {
            Schema::table('hrm_departments', function (Blueprint $table) {
                $table->unsignedSmallInteger('min_staff')->nullable()->after('head_id');
            });
        }

        // One row per employee who confirmed reading a published job description version.
        // A half-made, empty table from a stopped run is rebuilt.
        Schema::dropIfExists('hrm_job_description_acknowledgements');
        Schema::create('hrm_job_description_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_description_id')->constrained('hrm_job_descriptions')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hrm_employees')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->unique(['job_description_id', 'employee_id'], 'hrm_jd_ack_unique');
            $table->index(['company_id', 'employee_id'], 'hrm_jd_ack_company_employee');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_job_description_acknowledgements');
        Schema::table('hrm_departments', function (Blueprint $table) {
            $table->dropColumn('min_staff');
        });
    }
};
