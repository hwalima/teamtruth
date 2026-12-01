<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the network finally said about a text, reported by the Omniflex webhook.
        Schema::table('banking_sms_messages', function (Blueprint $table) {
            $table->string('delivery_status', 20)->nullable()->after('status'); // delivered · failed
            $table->timestamp('delivery_at')->nullable()->after('delivery_status');
            $table->string('provider_log_id', 64)->nullable()->after('delivery_at')->index();
            $table->index(['phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('banking_sms_messages', function (Blueprint $table) {
            $table->dropIndex(['phone', 'created_at']);
            $table->dropIndex(['provider_log_id']);
            $table->dropColumn(['delivery_status', 'delivery_at', 'provider_log_id']);
        });
    }
};
