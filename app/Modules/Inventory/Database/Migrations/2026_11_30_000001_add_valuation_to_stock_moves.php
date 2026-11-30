<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock valuation: every stock move line carries the unit cost it moved at
 * and its value in the company currency, and every move remembers the
 * journal entry it posted (or that it still waits to be posted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_move_lines', function (Blueprint $table) {
            $table->decimal('unit_cost', 20, 4)->nullable()->after('quantity');
            $table->decimal('value', 20, 4)->nullable()->after('unit_cost');
        });

        Schema::table('stock_moves', function (Blueprint $table) {
            // posted: in the books; pending: waits for accounts or an open period;
            // none: nothing to post (a transfer, or no cost). Null: moved before valuation.
            $table->string('valuation_status', 16)->nullable()->after('status');
            $table->foreignId('journal_entry_id')->nullable()->after('valuation_status')
                ->constrained('accounting_journal_entries')->nullOnDelete();
            $table->index(['company_id', 'valuation_status']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_moves', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'valuation_status']);
            $table->dropConstrainedForeignId('journal_entry_id');
            $table->dropColumn('valuation_status');
        });

        Schema::table('stock_move_lines', function (Blueprint $table) {
            $table->dropColumn(['unit_cost', 'value']);
        });
    }
};
