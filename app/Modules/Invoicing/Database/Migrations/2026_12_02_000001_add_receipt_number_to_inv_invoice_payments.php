<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every cash payment against an invoice gets a receipt number, so a branded
 * receipt can be printed for it. Older payments are numbered the first time
 * the receipts are opened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_invoice_payments', function (Blueprint $table) {
            $table->string('receipt_number', 100)->nullable()->after('invoice_id');
            $table->unique(['company_id', 'receipt_number']);
        });
    }

    public function down(): void
    {
        Schema::table('inv_invoice_payments', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'receipt_number']);
            $table->dropColumn('receipt_number');
        });
    }
};
