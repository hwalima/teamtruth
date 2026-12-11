<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar events and payment reminders can repeat (daily, weekly, monthly or
 * yearly, optionally until a date). Each repeat of a payment is marked paid on
 * its own, and each repeat gets its own reminder email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            if (! Schema::hasColumn('calendar_events', 'repeat')) {
                $table->string('repeat', 10)->nullable()->after('remind_minutes');
                $table->date('repeat_until')->nullable()->after('repeat');
                // Dates (Y-m-d) of the repeats of a payment that have been paid.
                $table->json('paid_dates')->nullable()->after('repeat_until');
                // Start of the latest repeat whose reminder was sent.
                $table->dateTime('reminded_for')->nullable()->after('reminded_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->dropColumn(['repeat', 'repeat_until', 'paid_dates', 'reminded_for']);
        });
    }
};
