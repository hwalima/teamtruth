<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commands waiting for a biometric terminal (ZKTeco ADMS push).
 *
 * The terminal asks for work every few seconds (GET /iclock/getrequest); each
 * waiting command is handed over once and the terminal reports back on it
 * (POST /iclock/devicecmd). Used to put staff names and clock IDs on the
 * terminal so HR does not type them in by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hrm_attendance_device_commands')) {
            return;
        }

        Schema::create('hrm_attendance_device_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('hrm_attendance_devices')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->string('command', 500);
            $table->string('status', 10)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->integer('return_code')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'status'], 'hrm_device_commands_device_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_attendance_device_commands');
    }
};
