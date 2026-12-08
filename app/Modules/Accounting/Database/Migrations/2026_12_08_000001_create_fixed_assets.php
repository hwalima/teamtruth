<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_asset_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->foreignId('asset_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('depreciation_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('expense_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('method', 20)->default('straight_line');
            $table->unsignedSmallInteger('useful_life_months')->nullable();
            $table->decimal('annual_rate', 7, 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('accounting_depreciation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->date('period_end');
            $table->decimal('total', 18, 4)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('accounting_journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'period_end']);
        });

        Schema::create('accounting_fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('accounting_asset_categories')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 160);
            $table->string('serial_number', 120)->nullable();
            $table->string('location', 160)->nullable();
            $table->date('acquired_on');
            $table->decimal('cost', 18, 4);
            $table->decimal('residual_value', 18, 4)->default(0);
            $table->string('method', 20);
            $table->unsignedSmallInteger('useful_life_months')->nullable();
            $table->decimal('annual_rate', 7, 4)->nullable();
            $table->date('depreciation_starts_on');
            $table->decimal('opening_depreciation', 18, 4)->default(0);
            $table->decimal('accumulated_depreciation', 18, 4)->default(0);
            $table->date('depreciated_to')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('acquisition_entry_id')->nullable()->constrained('accounting_journal_entries')->nullOnDelete();
            $table->date('disposed_on')->nullable();
            $table->decimal('disposal_proceeds', 18, 4)->nullable();
            $table->decimal('disposal_gain', 18, 4)->nullable();
            $table->foreignId('disposal_entry_id')->nullable()->constrained('accounting_journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('accounting_asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('accounting_depreciation_runs')->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained('accounting_fixed_assets')->cascadeOnDelete();
            $table->date('from_month');
            $table->date('to_month');
            $table->unsignedSmallInteger('months');
            $table->decimal('amount', 18, 4);
            $table->timestamps();
            $table->unique(['run_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_asset_depreciations');
        Schema::dropIfExists('accounting_fixed_assets');
        Schema::dropIfExists('accounting_depreciation_runs');
        Schema::dropIfExists('accounting_asset_categories');
    }
};
