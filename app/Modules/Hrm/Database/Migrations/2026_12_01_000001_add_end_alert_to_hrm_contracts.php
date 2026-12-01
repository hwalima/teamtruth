<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remembers when HR was told a contract is about to end, so the daily alert tells them once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hrm_contracts', function (Blueprint $table) {
            $table->timestamp('end_alert_sent_at')->nullable()->after('end_date');
        });
    }

    public function down(): void
    {
        Schema::table('hrm_contracts', function (Blueprint $table) {
            $table->dropColumn('end_alert_sent_at');
        });
    }
};
