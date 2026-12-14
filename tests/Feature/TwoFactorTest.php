<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['auth.two_factor.enforce' => true]);
    $this->twoFactor = app(TwoFactorAuthenticator::class);
});

function twoFactorOwner(): User
{
    $user = User::factory()->create(['name' => 'Sample Owner', 'email' => 'sample.owner@example.com', 'password' => 'sample-password-1']);
    $company = Company::create(['code' => 'TFA', 'name' => 'Sample Two Factor Co', 'default_currency' => 'USD', 'status' => 'active']);
    $company->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);

    return $user;
}

function currentCode(string $secret): string
{
    return app(TwoFactorAuthenticator::class)->codeAt($secret, intdiv(time(), 30));
}

test('codes match the published RFC 6238 test values', function () {
    // RFC 6238 appendix B, SHA-1, secret "12345678901234567890" in base32; the last 6 digits.
    $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    expect($this->twoFactor->codeAt($secret, intdiv(59, 30)))->toBe('287082')
        ->and($this->twoFactor->codeAt($secret, intdiv(1111111109, 30)))->toBe('081804')
        ->and($this->twoFactor->codeAt($secret, intdiv(2000000000, 30)))->toBe('279037');

    $made = $this->twoFactor->generateSecret();
    expect($made)->toMatch('/^[A-Z2-7]{32}$/');
});

test('a code works once, the one either side is accepted, and older ones are not', function () {
    $secret = $this->twoFactor->generateSecret();
    $step = intdiv(time(), 30);

    expect($this->twoFactor->verify($secret, $this->twoFactor->codeAt($secret, $step - 3)))->toBeFalse()
        ->and($this->twoFactor->verify($secret, $this->twoFactor->codeAt($secret, $step - 1)))->toBeTrue()
        ->and($this->twoFactor->verify($secret, '12345'))->toBeFalse();

    $code = $this->twoFactor->codeAt($secret, $step);
    expect($this->twoFactor->verify($secret, substr($code, 0, 3).' '.substr($code, 3), 99))->toBeTrue()
        ->and($this->twoFactor->verify($secret, $code, 99))->toBeFalse();
});

test('owners and the super admin must use it, others may', function () {
    $owner = twoFactorOwner();
    $member = User::factory()->create();
    DB::table('company_user')->insert(['company_id' => Company::first()->id, 'user_id' => $member->id, 'role' => 'finance', 'is_active' => true]);
    $admin = User::factory()->create(['type' => 'superadmin']);

    expect($this->twoFactor->requires($owner))->toBeTrue()
        ->and($this->twoFactor->requires($admin))->toBeTrue()
        ->and($this->twoFactor->requires($member))->toBeFalse();

    config(['auth.two_factor.enforce' => false]);
    expect($this->twoFactor->requires($owner))->toBeFalse();
});

test('an owner without it is sent to set it up, and can sign out, but nothing else', function () {
    $owner = twoFactorOwner();

    $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('two-factor.show'));
    $this->actingAs($owner)->get('/erp/decisions')->assertRedirect(route('two-factor.show'));
    $this->actingAs($owner)->getJson('/dashboard')->assertForbidden();
    $this->actingAs($owner)->get(route('two-factor.show'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/two-factor')->where('required', true)->where('enabled', false)->where('setup', null));

    // Someone who is not an owner is left alone.
    $member = User::factory()->create();
    $this->actingAs($member)->get(route('two-factor.show'))->assertOk()->assertInertia(fn ($page) => $page->where('required', false));
});

test('setting it up needs a right code from the app, then shows recovery codes once', function () {
    $owner = twoFactorOwner();
    $this->actingAs($owner)->post(route('two-factor.start'))->assertRedirect(route('two-factor.show'));
    $secret = session(TwoFactorAuthenticator::SESSION_SETUP);
    expect($secret)->not->toBeEmpty();

    $this->get(route('two-factor.show'))->assertInertia(fn ($page) => $page
        ->where('setup.otpauthUrl', fn ($url) => str_starts_with($url, 'otpauth://totp/') && str_contains($url, 'secret='.$secret))
        ->where('enabled', false));

    $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
    expect($owner->fresh()->two_factor_confirmed_at)->toBeNull();

    $this->post(route('two-factor.confirm'), ['code' => currentCode($secret)])->assertRedirect(route('two-factor.show'));
    $owner->refresh();
    expect($owner->two_factor_confirmed_at)->not->toBeNull()
        ->and($owner->two_factor_secret)->toBe($secret)
        ->and($owner->twoFactorRecoveryCodes())->toHaveCount(8)
        // Stored encrypted, never in the clear.
        ->and(DB::table('users')->where('id', $owner->id)->value('two_factor_secret'))->not->toContain($secret);

    $this->get(route('two-factor.show'))->assertInertia(fn ($page) => $page->where('enabled', true)->has('recoveryCodes', 8));
    $this->get(route('two-factor.show'))->assertInertia(fn ($page) => $page->where('recoveryCodes', null)->where('recoveryCodesLeft', 8));

    // Now the rest of the system opens up.
    expect((string) $this->get('/dashboard')->headers->get('Location'))->not->toContain('two-factor')->not->toContain('login');
    // And the secret never reaches the browser.
    $this->get(route('two-factor.show'))->assertInertia(fn ($page) => $page->missing('auth.user.two_factor_secret')->missing('auth.user.two_factor_recovery_codes'));
});

test('signing in with two-factor on asks for the code before letting anyone in', function () {
    $owner = twoFactorOwner();
    $secret = $this->twoFactor->generateSecret();
    $codes = $this->twoFactor->enable($owner, $secret);

    $this->post('/login', ['email' => 'sample.owner@example.com', 'password' => 'sample-password-1'])
        ->assertRedirect(route('two-factor.challenge'));
    $this->assertGuest();
    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->get(route('two-factor.challenge'))->assertOk()->assertInertia(fn ($page) => $page->component('auth/two-factor-challenge'));

    $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('two-factor.challenge.store'), ['code' => currentCode($secret)])->assertRedirect();
    $this->assertAuthenticatedAs($owner);
    expect((string) $this->get('/dashboard')->headers->get('Location'))->not->toContain('two-factor')->not->toContain('login');

    // A recovery code works once.
    $this->post('/logout');
    Cache::flush();
    $this->post('/login', ['email' => 'sample.owner@example.com', 'password' => 'sample-password-1']);
    $this->post(route('two-factor.challenge.store'), ['recovery_code' => strtoupper($codes[0])])->assertRedirect()->assertSessionHas('success');
    $this->assertAuthenticatedAs($owner);
    expect($owner->fresh()->twoFactorRecoveryCodes())->toHaveCount(7);

    $this->post('/logout');
    $this->post('/login', ['email' => 'sample.owner@example.com', 'password' => 'sample-password-1']);
    $this->post(route('two-factor.challenge.store'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

test('the code screen stops after five wrong codes and needs the password step first', function () {
    $owner = twoFactorOwner();
    $this->twoFactor->enable($owner, $this->twoFactor->generateSecret());

    $this->post(route('two-factor.challenge.store'), ['code' => '123456'])->assertRedirect(route('login'));
    $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));

    $this->post('/login', ['email' => 'sample.owner@example.com', 'password' => 'sample-password-1']);
    foreach (range(1, 5) as $try) {
        $this->post(route('two-factor.challenge.store'), ['code' => '000000'])->assertSessionHasErrors('code');
    }
    $this->post(route('two-factor.challenge.store'), ['code' => '000000'])
        ->assertSessionHasErrors('code');
    expect(session('errors')->first('code'))->toContain('Too many wrong codes');
    $this->assertGuest();

    // The password step counts for ten minutes only.
    $this->travel(11)->minutes();
    $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
});

test('a session that skipped the code, such as a remember-me sign-in, is sent to the code screen', function () {
    $owner = twoFactorOwner();
    $this->twoFactor->enable($owner, $this->twoFactor->generateSecret());

    $this->actingAs($owner)->get('/dashboard')->assertRedirect(route('two-factor.challenge'));
    $this->assertGuest();
    $this->get(route('two-factor.challenge'))->assertOk();
});

test('owners cannot switch it off; others can with their password; the server can reset a lost phone', function () {
    $owner = twoFactorOwner();
    $this->twoFactor->enable($owner, $this->twoFactor->generateSecret());
    $this->actingAs($owner)->withSession([TwoFactorAuthenticator::SESSION_PASSED => $owner->id])
        ->delete(route('two-factor.destroy'), ['password' => 'sample-password-1'])->assertSessionHasErrors('password');
    expect($this->twoFactor->enabled($owner->fresh()))->toBeTrue();

    $this->actingAs($owner)->withSession([TwoFactorAuthenticator::SESSION_PASSED => $owner->id])
        ->post(route('two-factor.recovery-codes'), ['password' => 'wrong'])->assertSessionHasErrors('password');
    $before = $owner->fresh()->twoFactorRecoveryCodes();
    $this->post(route('two-factor.recovery-codes'), ['password' => 'sample-password-1'])->assertRedirect();
    expect($owner->fresh()->twoFactorRecoveryCodes())->toHaveCount(8)->not->toBe($before);

    $member = User::factory()->create(['password' => 'sample-password-2']);
    $this->twoFactor->enable($member, $this->twoFactor->generateSecret());
    $this->actingAs($member)->withSession([TwoFactorAuthenticator::SESSION_PASSED => $member->id])
        ->delete(route('two-factor.destroy'), ['password' => 'sample-password-2'])->assertRedirect();
    expect($this->twoFactor->enabled($member->fresh()))->toBeFalse();

    $this->artisan('two-factor:reset', ['email' => 'sample.owner@example.com', '--force' => true])
        ->expectsOutputToContain('They will be asked to set it up again')->assertSuccessful();
    expect($this->twoFactor->enabled($owner->fresh()))->toBeFalse();
});
