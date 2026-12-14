<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

function fakeMilestoneAi(string $content): void
{
    config([
        'mzitshwa.provider' => 'groq',
        'mzitshwa.providers.groq.api_key' => 'test-key',
        'mzitshwa.providers.groq.base_url' => 'https://ai.example.test/v1',
    ]);
    Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => $content]]]])]);
}

function sampleBriefingReply(): string
{
    return "```json\n".json_encode([
        'headline' => 'One of four tasks is done and one is two days late.',
        'looking_back' => ['Sample finished task was completed.'],
        'concerns' => ['Sample late task is two days past due.'],
        'next_two_weeks' => [
            ['focus' => 'Finish Sample late task', 'owner' => 'Sample Owner', 'by' => now()->addDays(3)->toDateString(), 'why' => 'It is already late.'],
            ['focus' => 'Start Sample new task', 'owner' => 'Someone Invented', 'by' => 'next week', 'why' => 'Nobody has started it.'],
        ],
    ])."\n```";
}

test('the review and plan is written from the milestone tasks and kept for the PDF', function () {
    [$owner, $milestone] = milestoneReportSetup();
    fakeMilestoneAi(sampleBriefingReply());
    $this->actingAs($owner);

    $this->getJson(route('project-reports.milestone.briefing', $milestone))
        ->assertOk()->assertJson(['briefing' => null, 'configured' => true]);

    $this->postJson(route('project-reports.milestone.briefing', $milestone))
        ->assertOk()
        ->assertJsonPath('briefing.headline', 'One of four tasks is done and one is two days late.')
        ->assertJsonPath('briefing.next_two_weeks.0.owner', 'Sample Owner')
        // A name that is not on the milestone and a date that is not a date are dropped.
        ->assertJsonPath('briefing.next_two_weeks.1.owner', null)
        ->assertJsonPath('briefing.next_two_weeks.1.by', null);

    Http::assertSentCount(1);
    Http::assertSent(function (HttpRequest $request) {
        $facts = $request['messages'][1]['content'];

        return str_contains($facts, 'Sample late task') && str_contains($facts, '"days_late":2') && ! str_contains($facts, 'hours');
    });

    // Read back without asking the AI again.
    $this->getJson(route('project-reports.milestone.briefing', $milestone))
        ->assertOk()->assertJsonPath('briefing.headline', 'One of four tasks is done and one is two days late.');
    Http::assertSentCount(1);

    $data = null;
    View::composer('pdf.milestone-report', function ($view) use (&$data) {
        $data ??= $view->getData();
    });
    $this->get(route('project-reports.milestone.export', [$milestone, 'briefing' => 1]))->assertOk();
    $html = view('pdf.milestone-report', $data)->render();

    expect($html)->toContain('Looking back')
        ->and($html)->toContain('Focus for the next two weeks')
        ->and($html)->toContain('Finish Sample late task')
        ->and(strpos($html, 'Looking back'))->toBeLessThan(strpos($html, 'Open tasks'))
        ->and(strpos($html, 'Open tasks'))->toBeLessThan(strpos($html, 'Focus for the next two weeks'));
});

test('the PDF leaves the review out unless it is asked for', function () {
    [$owner, $milestone] = milestoneReportSetup();
    fakeMilestoneAi(sampleBriefingReply());
    $this->actingAs($owner)->postJson(route('project-reports.milestone.briefing', $milestone))->assertOk();

    $data = null;
    View::composer('pdf.milestone-report', function ($view) use (&$data) {
        $data ??= $view->getData();
    });
    $this->get(route('project-reports.milestone.export', $milestone))->assertOk();

    expect(view('pdf.milestone-report', $data)->render())->not->toContain('Focus for the next two weeks');
});

test('an unreadable AI reply is reported, not shown', function () {
    [$owner, $milestone] = milestoneReportSetup();
    fakeMilestoneAi('Sorry, I cannot help with that.');

    $this->actingAs($owner)->postJson(route('project-reports.milestone.briefing', $milestone))
        ->assertStatus(422)
        ->assertJsonPath('message', 'The AI reply could not be read. Please try again.');
});

test('without an AI key the screen says so and nothing is sent', function () {
    [$owner, $milestone] = milestoneReportSetup();
    config(['mzitshwa.provider' => 'groq', 'mzitshwa.providers.groq.api_key' => null]);
    Http::fake();

    $this->actingAs($owner)->getJson(route('project-reports.milestone.briefing', $milestone))
        ->assertOk()->assertJson(['configured' => false]);
    $this->postJson(route('project-reports.milestone.briefing', $milestone))->assertStatus(422);
    Http::assertNothingSent();
});

test('the review waits longer, can use its own model, and says plainly when the AI is too slow', function () {
    [$owner, $milestone] = milestoneReportSetup();
    fakeMilestoneAi(sampleBriefingReply());
    config(['mzitshwa.briefing.model' => 'sample/fast-model']);

    $this->actingAs($owner)->postJson(route('project-reports.milestone.briefing', $milestone))->assertOk();
    Http::assertSent(fn (HttpRequest $request) => $request['model'] === 'sample/fast-model' && $request['max_tokens'] === 3000 && ! isset($request['chat_template_kwargs']));

    Http::fake(['ai.example.test/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out after 150001 milliseconds with 0 bytes received')]);
    $this->postJson(route('project-reports.milestone.briefing', $milestone), ['refresh' => 1])
        ->assertStatus(422)
        ->assertJsonPath('message', 'The AI service took too long to answer. It may be busy; please try again in a few minutes.');
});

test('on NVIDIA the review asks for a straight answer without long reasoning', function () {
    [$owner, $milestone] = milestoneReportSetup();
    config([
        'mzitshwa.provider' => 'nvidia',
        'mzitshwa.providers.nvidia.api_key' => 'test-key',
        'mzitshwa.providers.nvidia.base_url' => 'https://ai.example.test/v1',
    ]);
    Http::fake(['ai.example.test/*' => Http::response(['choices' => [['message' => ['content' => sampleBriefingReply()]]]])]);

    $this->actingAs($owner)->postJson(route('project-reports.milestone.briefing', $milestone))->assertOk();
    Http::assertSent(fn (HttpRequest $request) => $request['chat_template_kwargs'] === ['enable_thinking' => false]);
});
