<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shared calendar gains income entries (money expected on a date, with the
 * amount actually received recorded per date), a priority on payments so the
 * calendar can suggest what to pay first, and repeats every n days/weeks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            if (! Schema::hasColumn('calendar_events', 'received_amounts')) {
                // Income only: {"Y-m-d": amount received on that date}.
                $table->json('received_amounts')->nullable()->after('paid_dates');
            }
            if (! Schema::hasColumn('calendar_events', 'pay_priority')) {
                // Payments only: 1 inputs & consumables, 2 statutory, 3 other.
                $table->unsignedTinyInteger('pay_priority')->nullable()->after('is_paid');
            }
            if (! Schema::hasColumn('calendar_events', 'repeat_interval')) {
                $table->unsignedSmallInteger('repeat_interval')->default(1)->after('repeat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->dropColumn(['received_amounts', 'pay_priority', 'repeat_interval']);
        });
    }
};
