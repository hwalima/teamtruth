<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clock-in / clock-out attendance from biometric terminals (ZKTeco ADMS push).
 *
 * Each terminal belongs to one company. Staff are enrolled on the terminal
 * under a numeric clock ID, stored on the employee. Every punch the terminal
 * sends is kept as it arrived (local wall-clock time, Africa/Harare); HR can
 * add a missed punch or void a wrong one, always with a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('break_minutes')->default(60);
            $table->unsignedSmallInteger('grace_minutes')->default(10);
            $table->json('work_days');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['company_id', 'is_default']);
        });

        Schema::create('hrm_attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('serial_number', 64)->unique();
            $table->string('location', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('last_punch_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hrm_attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('hrm_attendance_devices')->nullOnDelete();
            $table->string('clock_id', 20);
            $table->dateTime('punched_at');
            $table->date('work_date');
            $table->unsignedTinyInteger('state')->nullable();
            $table->unsignedTinyInteger('verify_mode')->nullable();
            $table->string('source', 10)->default('device');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'clock_id', 'punched_at']);
            $table->index(['company_id', 'work_date']);
            $table->index(['employee_id', 'work_date']);
            $table->index(['company_id', 'clock_id']);
        });

        Schema::table('hrm_employees', function (Blueprint $table) {
            $table->string('clock_id', 20)->nullable()->after('employee_number');
            $table->foreignId('work_schedule_id')->nullable()->after('cost_center_id')
                ->constrained('hrm_work_schedules')->nullOnDelete();
            $table->unique(['company_id', 'clock_id']);
        });
    }

    public function down(): void
    {
        Schema::table('hrm_employees', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'clock_id']);
            $table->dropConstrainedForeignId('work_schedule_id');
            $table->dropColumn('clock_id');
        });
        Schema::dropIfExists('hrm_attendance_punches');
        Schema::dropIfExists('hrm_attendance_devices');
        Schema::dropIfExists('hrm_work_schedules');
    }
};
