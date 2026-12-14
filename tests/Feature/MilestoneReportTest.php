<?php

use App\Models\Workspace;
use Illuminate\Support\Facades\View;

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
