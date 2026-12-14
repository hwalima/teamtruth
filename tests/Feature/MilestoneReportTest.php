<?php

use App\Models\Permission;
use App\Models\Plan;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Task;
use App\Models\TaskStage;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\View;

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

test('the milestone figures come from the board columns, so they agree with each other', function () {
    [$owner, $milestone] = milestoneReportSetup();

    $this->actingAs($owner)
        ->getJson(route('project-reports.milestone.stats', $milestone))
        ->assertOk()
        ->assertJson([
            'total_tasks' => 4,
            'completed_tasks' => 1,
            'in_progress_tasks' => 2,
            'pending_tasks' => 1,
            'completion_percentage' => 25,
            'status_stats' => ['To Do' => 1, 'In Progress' => 2, 'Done' => 1],
            'overdue_tasks' => 1,
        ])
        ->assertJsonMissingPath('total_logged_hours')
        ->assertJsonMissingPath('hours_data');
});

test('the milestone report downloads as a PDF', function () {
    [$owner, $milestone] = milestoneReportSetup();

    $response = $this->actingAs($owner)->get(route('project-reports.milestone.export', $milestone));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

test('the report page lists open work first and flags late tasks', function () {
    [$owner, $milestone] = milestoneReportSetup();
    $this->actingAs($owner);

    $data = null;
    View::composer('pdf.milestone-report', function ($view) use (&$data) {
        $data ??= $view->getData();
    });

    $this->get(route('project-reports.milestone.export', $milestone))->assertOk();
    $html = view('pdf.milestone-report', $data)->render();

    expect($html)->toContain('Open tasks (3)')
        ->and($html)->toContain('Done (1)')
        ->and($html)->toContain('2 days late')
        ->and(strpos($html, 'Sample late task'))->toBeLessThan(strpos($html, 'Sample upcoming task'))
        ->and(strpos($html, 'Sample upcoming task'))->toBeLessThan(strpos($html, 'Sample finished task'))
        ->and($html)->not->toContain('Hours');
});

test('a milestone from another workspace cannot be exported', function () {
    [$owner, $milestone] = milestoneReportSetup();
    $other = Workspace::create(['name' => 'Sample other', 'slug' => 'sample-other', 'owner_id' => $owner->id]);
    $owner->update(['current_workspace_id' => $other->id]);

    $this->actingAs($owner->refresh())
        ->get(route('project-reports.milestone.export', $milestone))
        ->assertNotFound();
});
