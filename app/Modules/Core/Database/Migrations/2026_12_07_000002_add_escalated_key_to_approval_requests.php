<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which stop ("round:step") an approval was last escalated at, so
 * the hourly escalation sends one overdue alert per stop, not one per hour.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('approval_requests', 'escalated_key')) {
            return;
        }
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->string('escalated_key', 40)->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('approval_requests', 'escalated_key')) {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->dropColumn('escalated_key');
            });
        }
    }
};
