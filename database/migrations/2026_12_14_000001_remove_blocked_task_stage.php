<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The task board no longer has a "Blocked" column. In every workspace, tasks in
 * that stage move to "In Progress" (or the workspace's first other stage), the
 * stage is removed, and the remaining stages are numbered 1, 2, 3… again.
 */
return new class extends Migration
{
    public function up(): void
    {
        $blocked = DB::table('task_stages')->whereRaw('LOWER(TRIM(name)) = ?', ['blocked'])->get();

        foreach ($blocked as $stage) {
            $others = DB::table('task_stages')
                ->where('workspace_id', $stage->workspace_id)
                ->where('id', '!=', $stage->id)
                ->orderBy('order')
                ->get();
            if ($others->isEmpty()) {
                continue;
            }
            $target = $others->first(fn ($other) => strtolower(trim($other->name)) === 'in progress') ?? $others->first();

            DB::table('tasks')->where('task_stage_id', $stage->id)->update(['task_stage_id' => $target->id]);

            if ($stage->is_default) {
                DB::table('task_stages')->where('id', $target->id)->update(['is_default' => true]);
            }
            DB::table('task_stages')->where('id', $stage->id)->delete();

            foreach ($others->values() as $index => $other) {
                DB::table('task_stages')->where('id', $other->id)->update(['order' => $index + 1]);
            }
        }
    }

    public function down(): void
    {
        // Tasks that were moved out of "Blocked" are not moved back.
    }
};
