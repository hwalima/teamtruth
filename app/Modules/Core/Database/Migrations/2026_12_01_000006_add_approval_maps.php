<?php

use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\ErpRoleService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval maps: each step is an office on a canvas (name and position), and
 * lines between offices say where a document goes when it is approved, sent
 * back or forwarded. Requests count rounds so an office that gets a document
 * back can approve it again. Every company also gets the CEO / Director role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_workflows', function (Blueprint $table) {
            $table->boolean('is_map')->default(false)->after('is_active');
            $table->unsignedInteger('version')->default(1)->after('is_map');
        });

        Schema::table('approval_workflow_steps', function (Blueprint $table) {
            $table->string('name', 80)->nullable()->after('step_order');
            $table->integer('pos_x')->nullable()->after('sla_hours');
            $table->integer('pos_y')->nullable()->after('pos_x');
        });

        Schema::create('approval_workflow_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('workflow_id')->constrained('approval_workflows')->cascadeOnDelete();
            // No from step: the line starts where the document is raised.
            $table->foreignId('from_step_id')->nullable()->constrained('approval_workflow_steps')->cascadeOnDelete();
            $table->foreignId('to_step_id')->nullable()->constrained('approval_workflow_steps')->cascadeOnDelete();
            // step, done (fully approved) or requester (back to whoever raised it).
            $table->string('target', 16)->default('step');
            // approve, send_back or forward.
            $table->string('kind', 16)->default('approve');
            $table->string('label', 80)->nullable();
            $table->json('condition_json')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['workflow_id', 'from_step_id']);
        });

        Schema::table('approval_requests', function (Blueprint $table) {
            $table->unsignedInteger('round')->default(1)->after('current_step');
        });

        Schema::table('approval_actions', function (Blueprint $table) {
            $table->unsignedInteger('round')->default(1)->after('action');
            $table->foreignId('to_step_id')->nullable()->after('round')->constrained('approval_workflow_steps')->nullOnDelete();
        });

        Company::query()->each(fn (Company $company) => app(ErpRoleService::class)->createDefaultRoles($company));
    }

    public function down(): void
    {
        Schema::table('approval_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('to_step_id');
            $table->dropColumn('round');
        });
        Schema::table('approval_requests', fn (Blueprint $table) => $table->dropColumn('round'));
        Schema::dropIfExists('approval_workflow_links');
        Schema::table('approval_workflow_steps', fn (Blueprint $table) => $table->dropColumn(['name', 'pos_x', 'pos_y']));
        Schema::table('approval_workflows', fn (Blueprint $table) => $table->dropColumn(['is_map', 'version']));
    }
};
