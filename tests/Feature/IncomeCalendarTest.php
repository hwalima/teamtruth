<?php

use App\Models\CalendarEvent;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Carbon;

beforeEach(fn () => Carbon::setTestNow('2026-12-09 08:00:00'));
afterEach(fn () => Carbon::setTestNow());

function incomeEntry(int $workspaceId, int $userId, array $attributes = []): CalendarEvent
{
    return CalendarEvent::create([
        'workspace_id' => $workspaceId, 'user_id' => $userId, 'kind' => 'income', 'title' => 'Sample gold sale',
        'start_at' => '2026-12-10 09:00', 'end_at' => '2026-12-10 09:00', 'currency' => 'USD', ...$attributes,
    ]);
}

function paymentEntry(int $workspaceId, int $userId, string $title, string $due, float $amount, int $priority, array $attributes = []): CalendarEvent
{
    return CalendarEvent::create([
        'workspace_id' => $workspaceId, 'user_id' => $userId, 'kind' => 'payment', 'title' => $title,
        'start_at' => "{$due} 09:00", 'end_at' => "{$due} 09:00", 'amount' => $amount, 'currency' => 'USD', 'pay_priority' => $priority, ...$attributes,
    ]);
}

test('income can be added to repeat every few days, with an optional expected amount', function () {
    [, $member] = calendarWorkspace();

    $this->actingAs($member)->post(route('task-calendar.events.store'), [
        'kind' => 'income', 'title' => 'Sample smelt', 'start_at' => '2026-12-10T09:00', 'currency' => 'usd',
        'repeat' => 'daily', 'repeat_interval' => 2, 'repeat_until' => '2026-12-30',
    ])->assertSessionHasNoErrors();

    $event = CalendarEvent::query()->firstOrFail();
    expect($event->kind)->toBe('income')->and($event->amount)->toBeNull()->and($event->repeat_interval)->toBe(2)
        ->and($event->repeatLabel())->toBe('Every 2 days until 30 Dec 2026');

    $dates = collect($event->occurrencesBetween(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31 23:59')))->map(fn ($e) => $e->start_at->format('j'))->all();
    expect($dates)->toBe(['10', '12', '14', '16', '18', '20', '22', '24', '26', '28', '30']);

    $this->actingAs($member)->get(route('task-calendar.index'))
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->where('kind', 'income')->count() === 11
            && collect($events)->firstWhere('kind', 'income')['repeat_interval'] === 2));
});

test('the printed period totals income against payments per currency', function () {
    [$workspace, $owner] = calendarWorkspace();
    incomeEntry($workspace->id, $owner->id, ['amount' => 2000, 'received_amounts' => ['2026-12-10' => 1500]]);
    incomeEntry($workspace->id, $owner->id, ['start_at' => '2026-12-20 09:00', 'end_at' => '2026-12-20 09:00', 'amount' => 2000]);
    paymentEntry($workspace->id, $owner->id, 'Sample reagents', '2026-12-11', 600, 1);
    paymentEntry($workspace->id, $owner->id, 'Sample fuel', '2026-12-12', 400, 1, ['is_paid' => true]);

    $this->actingAs($owner)->get(route('task-calendar.print', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()
        ->assertSee('Total (USD) · 1 of 2 recorded', false)
        ->assertSee('USD 4,000.00')
        ->assertSee('Total paid (USD)')
        ->assertSee('Total payments (USD) · 2', false)
        ->assertSee('USD 1,000.00')
        ->assertSee('USD 500.00');
});

test('the amount received is recorded per date, only by the person who added the income', function () {
    [$workspace, $owner, $other] = calendarWorkspace();
    $income = incomeEntry($workspace->id, $owner->id, ['repeat' => 'daily', 'repeat_interval' => 2]);

    $this->actingAs($owner)->post(route('task-calendar.events.received', $income), ['date' => '2026-12-12', 'amount' => '1250.50'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($owner)->post(route('task-calendar.events.received', $income), ['date' => '2026-12-11', 'amount' => '10'])->assertStatus(422);
    $this->actingAs($other)->post(route('task-calendar.events.received', $income), ['date' => '2026-12-10', 'amount' => '10'])->assertForbidden();

    expect($income->refresh()->received_amounts)->toBe(['2026-12-12' => 1250.5])
        ->and($income->receivedOn('2026-12-10'))->toBeNull();

    $this->actingAs($other)->get(route('task-calendar.index'))
        ->assertInertia(fn ($page) => $page
            ->where('incomeBalances.USD.received', 1250.5)
            ->where('events', fn ($events) => collect($events)->firstWhere('occurrence_date', '2026-12-12')['received'] === 1250.5));

    $this->actingAs($owner)->post(route('task-calendar.events.received', $income), ['date' => '2026-12-12', 'amount' => ''])->assertRedirect();
    expect($income->refresh()->received_amounts)->toBeNull();
});

test('income suggests what to pay: priority first, then due date, until the money on hand runs out', function () {
    [$workspace, $owner, $other] = calendarWorkspace();
    $income = incomeEntry($workspace->id, $owner->id, ['received_amounts' => ['2026-12-10' => 1000]]);
    incomeEntry($workspace->id, $owner->id, ['title' => 'Sample earlier sale', 'start_at' => '2026-12-08 09:00', 'end_at' => '2026-12-08 09:00', 'received_amounts' => ['2026-12-08' => 300]]);
    incomeEntry($workspace->id, $owner->id, ['title' => 'Sample next sale', 'start_at' => '2026-12-12 09:00', 'end_at' => '2026-12-12 09:00']);

    $w = $workspace->id;
    paymentEntry($w, $owner->id, 'Sample paid bill', '2026-12-05', 100, 1, ['is_paid' => true]);
    paymentEntry($w, $owner->id, 'Sample statutory', '2026-12-09', 500, 2);
    paymentEntry($w, $other->id, 'Sample fuel', '2026-12-11', 600, 1);
    paymentEntry($w, $owner->id, 'Sample reagents', '2026-12-10', 200, 1);
    paymentEntry($w, $owner->id, 'Sample other', '2026-12-11', 50, 3);
    paymentEntry($w, $owner->id, 'Sample after next income', '2026-12-13', 999, 1);
    paymentEntry($w, $owner->id, 'Sample local bill', '2026-12-10', 80, 1, ['currency' => 'ZWG']);

    $response = $this->actingAs($owner)->getJson(route('task-calendar.events.suggestions', [$income, 'date' => '2026-12-10']))->assertOk();

    // 1000 + 300 received, less 100 already paid.
    expect($response->json('on_hand'))->toEqual(1200)
        ->and($response->json('received'))->toEqual(1000)
        ->and($response->json('until'))->toBe('2026-12-11')
        ->and($response->json('next_income'))->toBe('2026-12-12')
        ->and(collect($response->json('suggested'))->pluck('title')->all())->toBe(['Sample reagents', 'Sample fuel'])
        ->and($response->json('suggested_total'))->toEqual(800)
        ->and($response->json('left_after'))->toEqual(400)
        // The statutory payment (500) does not fit in 400, so it and everything after it waits.
        ->and(collect($response->json('waiting'))->pluck('title')->all())->toBe(['Sample statutory', 'Sample other'])
        ->and($response->json('waiting.0.overdue'))->toBeTrue()
        ->and($response->json('other_currencies'))->toBe(1)
        // Only the person who added a payment can mark it paid.
        ->and($response->json('suggested.0.can_mark'))->toBeTrue()
        ->and($response->json('suggested.1.can_mark'))->toBeFalse();
});

test('marking a suggested payment paid takes it off and lowers the money on hand', function () {
    [$workspace, $owner, $other] = calendarWorkspace();
    $income = incomeEntry($workspace->id, $owner->id, ['received_amounts' => ['2026-12-10' => 1000]]);
    $weekly = paymentEntry($workspace->id, $owner->id, 'Sample weekly inputs', '2026-12-10', 300, 1, ['repeat' => 'weekly']);
    $single = paymentEntry($workspace->id, $owner->id, 'Sample levy', '2026-12-11', 100, 2);

    $this->actingAs($other)->post(route('task-calendar.events.paid', $weekly), ['date' => '2026-12-10', 'is_paid' => true])->assertForbidden();
    $this->actingAs($owner)->post(route('task-calendar.events.paid', $weekly), ['date' => '2026-12-11', 'is_paid' => true])->assertStatus(422);
    $this->actingAs($owner)->post(route('task-calendar.events.paid', $weekly), ['date' => '2026-12-10', 'is_paid' => true])->assertRedirect();
    $this->actingAs($owner)->post(route('task-calendar.events.paid', $single), ['date' => '2026-12-11', 'is_paid' => true])->assertRedirect();

    expect($weekly->refresh()->paid_dates)->toBe(['2026-12-10'])->and($single->refresh()->is_paid)->toBeTrue();

    $response = $this->actingAs($owner)->getJson(route('task-calendar.events.suggestions', [$income, 'date' => '2026-12-10']))->assertOk();
    // No further income is planned, so the next 14 days count: the 17th's weekly inputs are next.
    expect($response->json('on_hand'))->toEqual(600)
        ->and($response->json('until'))->toBe('2026-12-23')
        ->and(collect($response->json('suggested'))->pluck('due')->all())->toBe(['2026-12-17'])
        ->and($response->json('left_after'))->toEqual(300);
});

test('payments keep a priority, and suggestions are only for income in your own workspace', function () {
    [$workspace, $member] = calendarWorkspace();

    $this->actingAs($member)->post(route('task-calendar.events.store'), [
        'kind' => 'payment', 'title' => 'Sample tax', 'start_at' => '2026-12-20T09:00', 'amount' => 10, 'pay_priority' => 2,
    ])->assertSessionHasNoErrors();
    $this->actingAs($member)->post(route('task-calendar.events.store'), [
        'kind' => 'payment', 'title' => 'Sample rent', 'start_at' => '2026-12-20T09:00', 'amount' => 10,
    ])->assertSessionHasNoErrors();
    $this->actingAs($member)->post(route('task-calendar.events.store'), [
        'kind' => 'payment', 'title' => 'Sample bad', 'start_at' => '2026-12-20T09:00', 'amount' => 10, 'pay_priority' => 9,
    ])->assertSessionHasErrors('pay_priority');

    expect(CalendarEvent::query()->orderBy('id')->pluck('pay_priority')->all())->toBe([2, 3]);

    $payment = CalendarEvent::query()->firstOrFail();
    $this->actingAs($member)->getJson(route('task-calendar.events.suggestions', [$payment, 'date' => '2026-12-20']))->assertNotFound();

    [$elsewhere] = (function () {
        $owner = User::factory()->create(['type' => 'company']);

        return [Workspace::create(['name' => 'Sample other workspace', 'slug' => 'sample-other-workspace', 'owner_id' => $owner->id]), $owner];
    })();
    $foreign = incomeEntry($elsewhere->id, $elsewhere->owner_id);
    $this->actingAs($member)->getJson(route('task-calendar.events.suggestions', [$foreign, 'date' => '2026-12-10']))->assertNotFound();
});

test('the gold programme command adds the three repeating income entries once', function () {
    [$workspace, $member] = calendarWorkspace();

    $this->artisan('calendar:add-gold-income', ['email' => $member->email, '--dry-run' => true])->assertSuccessful();
    expect(CalendarEvent::query()->count())->toBe(0);

    $this->artisan('calendar:add-gold-income', ['email' => $member->email, '--currency' => 'usd'])->assertSuccessful();
    $this->artisan('calendar:add-gold-income', ['email' => $member->email])->assertSuccessful();

    $entries = CalendarEvent::query()->orderBy('id')->get();
    expect($entries)->toHaveCount(3)
        ->and($entries->every(fn ($e) => $e->isIncome() && $e->workspace_id === $workspace->id && $e->user_id === $member->id && $e->repeat_until === null && $e->currency === 'USD'))->toBeTrue();

    $dec = fn (CalendarEvent $e) => collect($e->occurrencesBetween(Carbon::parse('2026-12-01'), Carbon::parse('2027-01-31 23:59')))->map(fn ($o) => $o->start_at->format('Y-m-d'))->all();
    expect(array_slice($dec($entries[0]), 0, 3))->toBe(['2026-12-10', '2026-12-12', '2026-12-14'])
        ->and($dec($entries[1]))->toBe(['2026-12-10', '2026-12-20', '2026-12-30', '2027-01-09', '2027-01-19', '2027-01-29'])
        ->and($dec($entries[2]))->toBe(['2026-12-15', '2026-12-25', '2027-01-04', '2027-01-14', '2027-01-24']);

    $this->artisan('calendar:add-gold-income', ['email' => 'nobody@example.com'])->assertFailed();
});
