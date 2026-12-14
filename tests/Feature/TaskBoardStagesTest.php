<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStage;
use App\Models\User;
use App\Models\Workspace;

test('a new workspace gets a board without a Blocked column', function () {
    $owner = User::factory()->create(['type' => 'company']);
    $workspace = Workspace::create(['name' => 'Sample board', 'slug' => 'sample-board', 'owner_id' => $owner->id]);

    expect(TaskStage::forWorkspace($workspace->id)->ordered()->pluck('name')->all())
        ->toBe(['To Do', 'In Progress', 'Review', 'Done']);
});

test('removing the Blocked stage moves its tasks to In Progress and renumbers the board', function () {
    $owner = User::factory()->create(['type' => 'company']);
    $workspace = Workspace::create(['name' => 'Sample old board', 'slug' => 'sample-old-board', 'owner_id' => $owner->id]);
    TaskStage::forWorkspace($workspace->id)->where('name', 'Done')->update(['order' => 5]);
    $blocked = TaskStage::create(['workspace_id' => $workspace->id, 'name' => 'Blocked', 'color' => '#a855f7', 'order' => 4]);
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Sample project', 'status' => 'active', 'priority' => 'medium', 'created_by' => $owner->id]);
    $task = Task::create(['project_id' => $project->id, 'task_stage_id' => $blocked->id, 'title' => 'Waiting on parts', 'priority' => 'medium', 'created_by' => $owner->id]);

    (require database_path('migrations/2026_12_14_000001_remove_blocked_task_stage.php'))->up();

    $stages = TaskStage::forWorkspace($workspace->id)->ordered()->get();
    expect($stages->pluck('name')->all())->toBe(['To Do', 'In Progress', 'Review', 'Done'])
        ->and($stages->pluck('order')->all())->toBe([1, 2, 3, 4])
        ->and($task->fresh()->taskStage->name)->toBe('In Progress');
});
