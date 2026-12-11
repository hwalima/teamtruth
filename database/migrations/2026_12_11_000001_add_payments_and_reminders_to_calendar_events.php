<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared calendar events can now be payment reminders (an amount due on a
 * date), carry their own colour, and email their owner a reminder before
 * they start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            if (! Schema::hasColumn('calendar_events', 'kind')) {
                $table->string('kind', 20)->default('event')->after('user_id');
            }
            if (! Schema::hasColumn('calendar_events', 'amount')) {
                $table->decimal('amount', 15, 2)->nullable()->after('end_at');
                $table->string('currency', 3)->nullable()->after('amount');
                $table->boolean('is_paid')->default(false)->after('currency');
            }
            if (! Schema::hasColumn('calendar_events', 'color')) {
                $table->string('color', 7)->nullable()->after('is_paid');
            }
            if (! Schema::hasColumn('calendar_events', 'remind_minutes')) {
                $table->unsignedInteger('remind_minutes')->nullable()->after('color');
                $table->timestamp('reminded_at')->nullable()->after('remind_minutes');
                $table->index(['reminded_at', 'start_at'], 'cal_events_reminder_due');
            }
        });
    }

    public function down(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->dropIndex('cal_events_reminder_due');
            $table->dropColumn(['kind', 'amount', 'currency', 'is_paid', 'color', 'remind_minutes', 'reminded_at']);
        });
    }
};
