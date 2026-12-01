<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each company keeps its own list of requisition types (add, rename, hide),
 * starting from the standard eight. An approval workflow can be meant for
 * one requisition type; one without a type covers every other type.
 */
return new class extends Migration
{
    private const DEFAULTS = [
        'purchase' => 'Purchase',
        'store_issue' => 'Stock / Store Issue',
        'petty_cash' => 'Petty Cash / Cash Advance',
        'travel' => 'Travel',
        'leave' => 'Leave of Absence',
        'maintenance' => 'Maintenance / Fleet Job',
        'it_service' => 'IT / Service Request',
        'payment' => 'Payment Requisition',
    ];

    public function up(): void
    {
        Schema::create('requisition_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });

        Schema::table('approval_workflows', function (Blueprint $table) {
            // A requisition type key; null means every type.
            $table->string('applies_to', 40)->nullable()->after('approvable_type');
        });

        $now = now();
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $rows = [];
            $sort = 0;
            foreach (self::DEFAULTS as $key => $name) {
                $rows[] = ['company_id' => $companyId, 'key' => $key, 'name' => $name, 'is_active' => true, 'sort' => $sort++, 'created_at' => $now, 'updated_at' => $now];
            }
            // Keep any type already used on a requisition but not in the standard list.
            $used = DB::table('requisitions')->where('company_id', $companyId)->distinct()->pluck('requisition_type');
            foreach ($used as $key) {
                if (! isset(self::DEFAULTS[$key])) {
                    $rows[] = ['company_id' => $companyId, 'key' => $key, 'name' => ucwords(str_replace('_', ' ', (string) $key)), 'is_active' => true, 'sort' => $sort++, 'created_at' => $now, 'updated_at' => $now];
                }
            }
            DB::table('requisition_types')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::table('approval_workflows', function (Blueprint $table) {
            $table->dropColumn('applies_to');
        });
        Schema::dropIfExists('requisition_types');
    }
};
