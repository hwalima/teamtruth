<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('inventory_products', 'reorder_level')) {
            return;
        }
        Schema::table('inventory_products', function (Blueprint $table): void {
            // Below or at this quantity on hand the product shows as low stock. Empty: never.
            $table->decimal('reorder_level', 18, 4)->nullable()->after('cost_price');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventory_products', 'reorder_level')) {
            Schema::table('inventory_products', fn (Blueprint $table) => $table->dropColumn('reorder_level'));
        }
    }
};
