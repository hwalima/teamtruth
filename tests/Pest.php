<?php

use App\Models\Permission;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\TaskStage;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** A workspace with one milestone of four sample tasks, for the milestone report tests. */
function milestoneReportSetup(): array
{
    $plan = Plan::create(['name' => 'Report Plan', 'price' => 10, 'duration' => 'monthly', 'is_default' => true, 'is_plan_enable' => true]);
    $owner = User::factory()->create(['type' => 'company', 'plan_id' => $plan->id, 'plan_is_active' => 1, 'name' => 'Sample Owner']);
    $workspace = Workspace::create(['name' => 'Sample reports', 'slug' => 'sample-reports', 'owner_id' => $owner->id]);
    $owner->update(['current_workspace_id' => $workspace->id]);
    foreach (['project_report_view_any', 'project_report_export'] as $name) {
        $owner->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'project_report']));
    }

    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Sample planning', 'status' => 'active', 'priority' => 'medium', 'created_by' => $owner->id]);
    $milestone = ProjectMilestone::create(['project_id' => $project->id, 'title' => 'Sample milestone', 'due_date' => now()->addDays(10)->toDateString(), 'status' => 'in_progress', 'created_by' => $owner->id]);

    $stage = fn (string $name) => TaskStage::forWorkspace($workspace->id)->where('name', $name)->value('id');
    $make = fn (string $title, string $stageName, ?string $end) => Task::create([
        'project_id' => $project->id, 'milestone_id' => $milestone->id, 'task_stage_id' => $stage($stageName),
        'title' => $title, 'priority' => 'medium', 'end_date' => $end, 'assigned_to' => $owner->id, 'created_by' => $owner->id,
    ]);
    $make('Sample finished task', 'Done', now()->subDays(3)->toDateString());
    $make('Sample late task', 'In Progress', now()->subDays(2)->toDateString());
    $make('Sample upcoming task', 'In Progress', now()->addDays(4)->toDateString());
    $make('Sample new task', 'To Do', null);

    return [$owner->refresh(), $milestone];
}

/** A workspace with two active members (returned after it), for the shared calendar tests. */
function calendarWorkspace(): array
{
    $plan = Plan::create(['name' => 'Calendar Plan', 'price' => 10, 'duration' => 'monthly', 'is_default' => true, 'is_plan_enable' => true]);
    $owner = User::factory()->create(['type' => 'company', 'plan_id' => $plan->id, 'plan_is_active' => 1]);
    $workspace = Workspace::create(['name' => 'Sample calendar workspace', 'slug' => 'sample-calendar-workspace', 'owner_id' => $owner->id]);

    $members = [];
    foreach (['first', 'second'] as $key) {
        $member = User::factory()->create();
        WorkspaceMember::create(['workspace_id' => $workspace->id, 'user_id' => $member->id, 'role' => 'member', 'status' => 'active']);
        $member->update(['current_workspace_id' => $workspace->id]);
        $members[$key] = $member->refresh();
    }

    return [$workspace, $members['first'], $members['second']];
}
