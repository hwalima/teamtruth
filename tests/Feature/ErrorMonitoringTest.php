<?php

use App\Mail\ErrorAlertMail;
use App\Models\ErrorReport;
use App\Models\User;
use App\Services\Monitoring\ErrorRecorder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['monitoring.enabled' => true, 'monitoring.notify' => ['sample.admin@example.com'], 'monitoring.max_alerts_per_hour' => 10]);
    Mail::fake();

    Route::middleware('web')->get('/_test/boom/{n}', function (string $n) {
        throw new RuntimeException("Sample failure {$n}");
    });
    Route::middleware('web')->get('/_test/other', fn () => throw new LogicException('Sample other failure'));
    Route::middleware('web')->get('/_test/missing', fn () => abort(404));
});

test('an unexpected error is kept once per place, counted, and emailed only the first time', function () {
    $user = User::factory()->create(['name' => 'Sample Monitor Person']);

    $this->actingAs($user)->get('/_test/boom/1?token=sample-secret')->assertStatus(500);
    $this->actingAs($user)->get('/_test/boom/2')->assertStatus(500);
    $this->get('/_test/boom/3')->assertStatus(500);

    $report = ErrorReport::query()->sole();
    expect($report->class)->toBe(RuntimeException::class)
        ->and($report->message)->toBe('Sample failure 1')
        ->and($report->occurrences)->toBe(3)
        ->and($report->where)->toBe('GET /_test/boom/1')
        ->and($report->user_id)->toBe($user->id)
        ->and($report->file)->toBe('tests/Feature/ErrorMonitoringTest.php')
        ->and($report->trace)->not->toBeEmpty()
        ->and($report->notified_at)->not->toBeNull();

    Mail::assertSent(ErrorAlertMail::class, 1);
    Mail::assertSent(ErrorAlertMail::class, fn (ErrorAlertMail $mail) => $mail->hasTo('sample.admin@example.com')
        && $mail->kind === ErrorAlertMail::IMMEDIATE
        && str_contains($mail->envelope()->subject, 'New error: RuntimeException'));
});

test('404s and validation errors are not recorded', function () {
    $this->get('/_test/missing')->assertNotFound();
    $this->get('/no-such-page-anywhere')->assertNotFound();

    expect(ErrorReport::count())->toBe(0);
    Mail::assertNothingSent();
});

test('an error marked fixed that comes back is emailed again', function () {
    $this->get('/_test/other')->assertStatus(500);
    $this->artisan('errors:list', ['--resolve' => 'all'])->assertSuccessful()->expectsOutputToContain('1 error(s) marked fixed');
    expect(ErrorReport::query()->open()->count())->toBe(0);

    $this->get('/_test/other')->assertStatus(500);

    $report = ErrorReport::query()->sole();
    expect($report->resolved_at)->toBeNull()->and($report->occurrences)->toBe(2);
    Mail::assertSent(ErrorAlertMail::class, 2);
    Mail::assertSent(ErrorAlertMail::class, fn (ErrorAlertMail $mail) => str_contains($mail->envelope()->subject, 'Error is back'));
});

test('immediate emails stop at the hourly limit', function () {
    config(['monitoring.max_alerts_per_hour' => 2]);
    $recorder = app(ErrorRecorder::class);

    // Five different places, so five new errors.
    foreach (range(1, 5) as $n) {
        $recorder->record(eval(str_repeat("\n", $n)."return new RuntimeException('Sample limit {$n}');"));
    }

    expect(ErrorReport::count())->toBe(5);
    Mail::assertSent(ErrorAlertMail::class, 2);
});

test('the morning digest lists the last day\'s open errors and clears old ones', function () {
    $base = ['class' => RuntimeException::class, 'message' => 'Sample', 'occurrences' => 1, 'first_seen_at' => now()->subDays(2)];
    ErrorReport::create($base + ['fingerprint' => sha1('a'), 'last_seen_at' => now()->subHours(2), 'occurrences' => 7]);
    ErrorReport::create($base + ['fingerprint' => sha1('b'), 'last_seen_at' => now()->subHours(3)]);
    ErrorReport::create($base + ['fingerprint' => sha1('c'), 'last_seen_at' => now()->subHours(1), 'resolved_at' => now()]);
    ErrorReport::create($base + ['fingerprint' => sha1('d'), 'last_seen_at' => now()->subDays(3)]);
    ErrorReport::create($base + ['fingerprint' => sha1('e'), 'last_seen_at' => now()->subDays(120), 'first_seen_at' => now()->subDays(130)]);

    $this->artisan('errors:digest')->assertSuccessful()->expectsOutputToContain('Digest of 2 error(s) emailed. 1 old error(s) deleted.');

    Mail::assertSent(ErrorAlertMail::class, fn (ErrorAlertMail $mail) => $mail->kind === ErrorAlertMail::DIGEST
        && $mail->reports->pluck('fingerprint')->all() === [sha1('a'), sha1('b')]
        && str_contains($mail->render(), 'Errors in the last 24 hours'));
    expect(ErrorReport::count())->toBe(4);

    ErrorReport::query()->update(['last_seen_at' => now()->subDays(2)]);
    Mail::fake();
    $this->artisan('errors:digest')->assertSuccessful()->expectsOutputToContain('No errors in the last 24 hours');
    Mail::assertNothingSent();
});

test('errors can be listed and shown in full on the server', function () {
    $this->get('/_test/other')->assertStatus(500);
    $report = ErrorReport::query()->sole();

    $this->artisan('errors:list')->assertSuccessful()->expectsOutputToContain('LogicException');
    $this->artisan('errors:list', ['--show' => $report->id])->assertSuccessful()
        ->expectsOutputToContain('Sample other failure')
        ->expectsOutputToContain('GET /_test/other');

    $alert = (new ErrorAlertMail(collect([$report])))->render();
    expect($alert)->toContain('A new error happened')->toContain('Sample other failure')->toContain('errors:list --resolve=ID');
});

test('monitoring never breaks error handling, even when it cannot save', function () {
    Schema::drop('error_reports');

    $this->get('/_test/boom/1')->assertStatus(500);
    $this->get('/_test/boom/2')->assertStatus(500);

    // Without the table it still emails, once per error per hour.
    Mail::assertSent(ErrorAlertMail::class, 1);
});
