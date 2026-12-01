<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People who get a text for banking activity. No company means every company in the group.
        Schema::create('banking_sms_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('title')->nullable();
            $table->string('phone', 20);
            $table->boolean('active')->default(true);
            $table->boolean('on_transactions')->default(true);
            $table->boolean('on_transfers')->default(true);
            $table->boolean('on_requests')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Every text sent (or that failed), so nobody has to guess whether an alert went out.
        Schema::create('banking_sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->nullable()->constrained('banking_sms_recipients')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('event', 40);
            $table->string('phone', 20);
            $table->text('body');
            $table->string('status', 20); // sent · held · failed · skipped
            $table->string('wording', 10)->default('template'); // template · ai
            $table->text('response')->nullable();
            $table->nullableMorphs('subject');
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banking_sms_messages');
        Schema::dropIfExists('banking_sms_recipients');
    }
};
