<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The highest payment reminder sent for an invoice (0 = none, 1 first,
 * 2 second, 3 final) and when, so each reminder goes once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('inv_invoices', 'reminder_level')) {
            return;
        }
        Schema::table('inv_invoices', function (Blueprint $table) {
            $table->unsignedTinyInteger('reminder_level')->default(0)->after('balance_due');
            $table->timestamp('reminded_at')->nullable()->after('reminder_level');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('inv_invoices', 'reminder_level')) {
            Schema::table('inv_invoices', function (Blueprint $table) {
                $table->dropColumn(['reminder_level', 'reminded_at']);
            });
        }
    }
};
