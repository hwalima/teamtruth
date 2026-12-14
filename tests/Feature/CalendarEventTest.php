<?php

use App\Models\CalendarEvent;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Notifications\CalendarEventReminderNotification;
use Illuminate\Support\Facades\Notification;

test('workspace members can add shared calendar events', function () {
    // Create a plan
    $plan = Plan::create([
        'name' => 'Test Plan',
        'price' => 10,
        'duration' => 'monthly',
        'is_default' => true,
        'is_plan_enable' => true,
    ]);

    // Create owner user with active plan
    $owner = User::factory()->create(['type' => 'company', 'plan_id' => $plan->id, 'plan_is_active' => 1]);
    $member = User::factory()->create();

    $workspace = Workspace::create([
        'name' => 'Calendar test workspace',
        'slug' => 'calendar-test-workspace',
        'owner_id' => $owner->id,
    ]);

    WorkspaceMember::create([
        'workspace_id' => $workspace->id,
        'user_id' => $member->id,
        'role' => 'member',
        'status' => 'active',
    ]);

    $member->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($member)
        ->post(route('task-calendar.events.store'), [
            'title' => 'Team planning',
            'description' => 'Review the upcoming sprint.',
            'start_at' => '2026-10-08T09:00',
            'end_at' => '2026-10-08T10:00',
        ])
        ->assertRedirect(route('task-calendar.index'));

    $this->assertDatabaseHas('calendar_events', [
        'workspace_id' => $workspace->id,
        'user_id' => $member->id,
        'title' => 'Team planning',
        'description' => 'Review the upcoming sprint.',
    ]);
});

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

test('anyone in the workspace can open the calendar and add a payment reminder', function () {
    [$workspace, $member] = calendarWorkspace();

    $this->actingAs($member)->get(route('task-calendar.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('calendar/index')->where('canManageEvents', true));

    $this->actingAs($member)->post(route('task-calendar.events.store'), [
        'kind' => 'payment',
        'title' => 'Sample rent',
        'start_at' => '2026-12-20T09:00',
        'amount' => '1500',
        'currency' => 'usd',
        'color' => '#EF4444',
        'remind_minutes' => 1440,
    ])->assertSessionHasNoErrors()->assertRedirect(route('task-calendar.index'));

    $event = CalendarEvent::query()->firstOrFail();
    expect($event->kind)->toBe('payment')
        ->and((float) $event->amount)->toBe(1500.0)
        ->and($event->currency)->toBe('USD')
        ->and($event->color)->toBe('#ef4444')
        ->and($event->remind_minutes)->toBe(1440)
        ->and($event->end_at->eq($event->start_at))->toBeTrue();

    $this->actingAs($member)->get(route('task-calendar.index'))
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->contains(
            fn ($e) => ($e['event_id'] ?? null) === $event->id && $e['can_edit'] === true && $e['start'] === '2026-12-20T09:00:00'
        )));

    $this->actingAs($member)->post(route('task-calendar.events.store'), ['kind' => 'payment', 'title' => 'No amount', 'start_at' => '2026-12-20T09:00'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($member)->post(route('task-calendar.events.store'), ['title' => 'Bad colour', 'start_at' => '2026-12-20T09:00', 'color' => 'red'])
        ->assertSessionHasErrors('color');
});

test('only the owner or a super admin can change or delete an event', function () {
    [$workspace, $owner, $other] = calendarWorkspace();
    $event = CalendarEvent::create(['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'title' => 'Sample review', 'start_at' => '2026-12-21 10:00', 'end_at' => '2026-12-21 11:00']);
    $update = ['title' => 'Changed', 'start_at' => '2026-12-21T10:00', 'end_at' => '2026-12-21T12:00'];

    $this->actingAs($other)->get(route('task-calendar.index'))
        ->assertInertia(fn ($page) => $page->where('events', fn ($events) => collect($events)->firstWhere('event_id', $event->id)['can_edit'] === false));
    $this->actingAs($other)->put(route('task-calendar.events.update', $event), $update)->assertForbidden();
    $this->actingAs($other)->delete(route('task-calendar.events.destroy', $event))->assertForbidden();
    expect($event->refresh()->title)->toBe('Sample review');

    $this->actingAs($owner)->put(route('task-calendar.events.update', $event), $update)->assertSessionHasNoErrors()->assertRedirect();
    expect($event->refresh()->title)->toBe('Changed');

    $admin = User::factory()->create(['type' => 'superadmin']);
    $this->actingAs($admin)->delete(route('task-calendar.events.destroy', $event))->assertRedirect();
    expect(CalendarEvent::query()->count())->toBe(0);
});

test('editing a payment can mark it paid and resets the reminder when the date moves', function () {
    [$workspace, $owner] = calendarWorkspace();
    $event = CalendarEvent::create([
        'workspace_id' => $workspace->id, 'user_id' => $owner->id, 'kind' => 'payment', 'title' => 'Sample insurance',
        'start_at' => '2026-12-22 09:00', 'end_at' => '2026-12-22 09:00', 'amount' => 200, 'currency' => 'USD',
        'remind_minutes' => 60, 'reminded_at' => now(),
    ]);

    $this->actingAs($owner)->put(route('task-calendar.events.update', $event), [
        'kind' => 'payment', 'title' => 'Sample insurance', 'start_at' => '2026-12-23T09:00', 'amount' => 200, 'currency' => 'USD',
        'remind_minutes' => 60, 'is_paid' => 1,
    ])->assertSessionHasNoErrors();

    expect($event->refresh()->is_paid)->toBeTrue()->and($event->reminded_at)->toBeNull();
});

test('the printed period lists the amounts still due per currency', function () {
    [$workspace, $owner] = calendarWorkspace();
    $base = ['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'kind' => 'payment'];
    CalendarEvent::create([...$base, 'title' => 'Sample supplier A', 'start_at' => '2026-12-05 09:00', 'end_at' => '2026-12-05 09:00', 'amount' => 1000, 'currency' => 'USD']);
    CalendarEvent::create([...$base, 'title' => 'Sample supplier B', 'start_at' => '2026-12-15 09:00', 'end_at' => '2026-12-15 09:00', 'amount' => 250.5, 'currency' => 'USD']);
    CalendarEvent::create([...$base, 'title' => 'Sample paid bill', 'start_at' => '2026-12-16 09:00', 'end_at' => '2026-12-16 09:00', 'amount' => 999, 'currency' => 'USD', 'is_paid' => true]);
    CalendarEvent::create([...$base, 'title' => 'Sample local bill', 'start_at' => '2026-12-18 09:00', 'end_at' => '2026-12-18 09:00', 'amount' => 300, 'currency' => 'ZWG']);
    CalendarEvent::create([...$base, 'title' => 'Sample next month', 'start_at' => '2027-01-05 09:00', 'end_at' => '2027-01-05 09:00', 'amount' => 5000, 'currency' => 'USD']);
    CalendarEvent::create(['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'title' => 'Sample meeting', 'start_at' => '2026-12-10 14:00', 'end_at' => '2026-12-10 15:00']);

    $this->actingAs($owner)->get(route('task-calendar.print', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()
        ->assertSee('USD 1,250.50')
        ->assertSee('ZWG 300.00')
        ->assertSee('USD 999.00 already paid')
        ->assertSee('Sample meeting')
        ->assertDontSee('Sample next month');
});

test('reminders are emailed to the owner once, when their time comes', function () {
    Notification::fake();
    [$workspace, $owner] = calendarWorkspace();
    $now = CalendarEvent::wallClockNow();
    $base = ['workspace_id' => $workspace->id, 'user_id' => $owner->id];

    $due = CalendarEvent::create([...$base, 'kind' => 'payment', 'title' => 'Sample due tomorrow', 'start_at' => $now->copy()->addHours(20), 'end_at' => $now->copy()->addHours(20), 'amount' => 50, 'currency' => 'USD', 'remind_minutes' => 1440]);
    CalendarEvent::create([...$base, 'title' => 'Sample later', 'start_at' => $now->copy()->addDays(3), 'end_at' => $now->copy()->addDays(3), 'remind_minutes' => 1440]);
    CalendarEvent::create([...$base, 'kind' => 'payment', 'title' => 'Sample paid', 'start_at' => $now->copy()->addHour(), 'end_at' => $now->copy()->addHour(), 'amount' => 5, 'is_paid' => true, 'remind_minutes' => 1440]);
    CalendarEvent::create([...$base, 'title' => 'Sample no reminder', 'start_at' => $now->copy()->addHour(), 'end_at' => $now->copy()->addHour()]);

    $this->artisan('calendar:send-reminders')->assertSuccessful();
    $this->artisan('calendar:send-reminders')->assertSuccessful();

    Notification::assertSentToTimes($owner, CalendarEventReminderNotification::class, 1);
    Notification::assertSentTo($owner, CalendarEventReminderNotification::class, function ($notification, $channels) use ($due, $owner) {
        $mail = $notification->toMail($owner);

        return $notification->event->is($due) && in_array('mail', $channels, true)
            && str_contains($mail->subject, 'Payment reminder') && str_contains(implode(' ', $mail->introLines), 'USD 50.00');
    });
    expect($due->refresh()->reminded_at)->not->toBeNull();
});

test('a monthly payment repeats until its end date, keeps month ends and is paid one month at a time', function () {
    [$workspace, $owner] = calendarWorkspace();

    $this->actingAs($owner)->post(route('task-calendar.events.store'), [
        'kind' => 'payment', 'title' => 'Sample rent', 'start_at' => '2026-01-31T09:00', 'amount' => 100, 'currency' => 'USD',
        'repeat' => 'monthly', 'repeat_until' => '2026-05-15',
    ])->assertSessionHasNoErrors();
    $event = CalendarEvent::query()->firstOrFail();
    expect($event->repeat)->toBe('monthly')->and($event->repeat_until->toDateString())->toBe('2026-05-15');

    $this->actingAs($owner)->get(route('task-calendar.index'))
        ->assertInertia(fn ($page) => $page->where('events', function ($events) use ($event) {
            $repeats = collect($events)->where('event_id', $event->id);

            return $repeats->pluck('start')->all() === ['2026-01-31T09:00:00', '2026-02-28T09:00:00', '2026-03-31T09:00:00', '2026-04-30T09:00:00']
                && $repeats->pluck('id')->unique()->count() === 4
                && $repeats->every(fn ($e) => $e['series_start'] === '2026-01-31T09:00:00' && $e['repeat_label'] === 'Every month until 15 May 2026');
        }));

    // Marking the March repeat paid leaves the others due.
    $this->actingAs($owner)->put(route('task-calendar.events.update', $event), [
        'kind' => 'payment', 'title' => 'Sample rent', 'start_at' => '2026-01-31T09:00', 'amount' => 100, 'currency' => 'USD',
        'repeat' => 'monthly', 'repeat_until' => '2026-05-15', 'is_paid' => 1, 'occurrence_date' => '2026-03-31',
    ])->assertSessionHasNoErrors();
    expect($event->refresh()->paid_dates)->toBe(['2026-03-31'])->and($event->is_paid)->toBeFalse();

    $this->actingAs($owner)->get(route('task-calendar.print', ['from' => '2026-01-01', 'to' => '2026-06-30']))
        ->assertOk()
        ->assertSee('USD 300.00')
        ->assertSee('USD 100.00 already paid')
        ->assertSee('Every month until 15 May 2026');

    $this->actingAs($owner)->post(route('task-calendar.events.store'), [
        'title' => 'Bad end', 'start_at' => '2026-03-10T09:00', 'repeat' => 'weekly', 'repeat_until' => '2026-03-01',
    ])->assertSessionHasErrors('repeat_until');
});

test('a repeating event emails a reminder for each repeat, but not for a repeat already paid', function () {
    Notification::fake();
    [$workspace, $owner] = calendarWorkspace();
    $now = CalendarEvent::wallClockNow();
    $first = $now->copy()->subDays(7)->addHours(20);
    $base = ['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'start_at' => $first, 'end_at' => $first, 'remind_minutes' => 1440, 'repeat' => 'weekly'];

    $weekly = CalendarEvent::create([...$base, 'title' => 'Sample weekly meeting']);
    CalendarEvent::create([...$base, 'kind' => 'payment', 'title' => 'Sample weekly wages', 'amount' => 10, 'currency' => 'USD',
        'paid_dates' => [$first->copy()->addWeek()->toDateString()]]);

    $this->artisan('calendar:send-reminders')->assertSuccessful();
    $this->artisan('calendar:send-reminders')->assertSuccessful();
    Notification::assertSentToTimes($owner, CalendarEventReminderNotification::class, 1);
    Notification::assertSentTo($owner, CalendarEventReminderNotification::class,
        fn ($notification) => $notification->event->title === 'Sample weekly meeting' && $notification->event->start_at->eq($first->copy()->addWeek()));
    expect($weekly->refresh()->reminded_for->eq($first->copy()->addWeek()))->toBeTrue();

    // A week later the next repeat of both is reminded.
    $this->travel(7)->days();
    $this->artisan('calendar:send-reminders')->assertSuccessful();
    Notification::assertSentToTimes($owner, CalendarEventReminderNotification::class, 3);
});

test('someone whose company role has no project management can still open the calendar', function () {
    [$workspace, $member] = calendarWorkspace();
    $company = Company::create(['code' => 'CAL1', 'name' => 'Sample Finance Company']);
    $role = CompanyErpRole::create([
        'company_id' => $company->id, 'name' => 'Finance only', 'slug' => 'finance-only', 'permissions' => ['erp.dashboard.view'],
    ]);
    $company->users()->attach($member->id, ['role' => $role->slug, 'erp_role_id' => $role->id, 'is_active' => true]);

    $this->actingAs($member)
        ->withSession(['active_erp_company_id' => $company->id])
        ->get(route('task-calendar.index'))
        ->assertOk();

    $this->actingAs($member)
        ->withSession(['active_erp_company_id' => $company->id])
        ->post(route('task-calendar.events.store'), [
            'title' => 'Sample supplier payment',
            'start_at' => '2026-12-20T09:00',
            'end_at' => '2026-12-20T10:00',
        ])
        ->assertRedirect(route('task-calendar.index'));
});
