<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creditors: everyone the company owes (service providers, tax, project consultants,
 * loans), what was agreed, what has been paid, and any instalment plan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_creditors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('category', 80);
            $table->string('service', 200)->nullable();
            $table->string('project', 120)->nullable();
            $table->string('service_dates', 120)->nullable();
            $table->foreignId('vendor_id')->nullable()->constrained('purchase_vendors')->nullOnDelete();
            $table->string('currency_code', 3);
            $table->date('due_date')->nullable();
            $table->string('notes', 500)->nullable();
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'category']);
        });

        Schema::create('accounting_creditor_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creditor_id')->constrained('accounting_creditors')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('entry_date');
            $table->decimal('amount', 15, 2);
            $table->string('reference', 120)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('source', 20)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['creditor_id', 'kind']);
        });

        Schema::create('accounting_creditor_instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('creditor_id')->constrained('accounting_creditors')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 15, 2);
            $table->timestamps();

            $table->unique(['creditor_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_creditor_instalments');
        Schema::dropIfExists('accounting_creditor_entries');
        Schema::dropIfExists('accounting_creditors');
    }
};
