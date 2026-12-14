<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Profile, Two-factor sign-in: set up the authenticator app, recovery codes, switch off. */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorAuthenticator $twoFactor) {}

    public function show(Request $request): Response
    {
        $user = $request->user();
        $secret = $request->session()->get(TwoFactorAuthenticator::SESSION_SETUP);

        return Inertia::render('settings/two-factor', [
            'enabled' => $this->twoFactor->enabled($user),
            'required' => $this->twoFactor->requires($user),
            'confirmedAt' => $user->two_factor_confirmed_at?->timezone('Africa/Harare')->format('j M Y'),
            'recoveryCodesLeft' => count($user->twoFactorRecoveryCodes()),
            'setup' => ! $this->twoFactor->enabled($user) && $secret ? [
                'secret' => trim(chunk_split($secret, 4, ' ')),
                'otpauthUrl' => $this->twoFactor->otpauthUrl($user, $secret),
            ] : null,
            // Shown once, straight after they are made.
            'recoveryCodes' => $request->session()->get('two_factor.new_codes'),
        ]);
    }

    /** Makes a new secret for the app to scan. Nothing changes until a code from it is confirmed. */
    public function start(Request $request): RedirectResponse
    {
        if ($this->twoFactor->enabled($request->user())) {
            return redirect()->route('two-factor.show');
        }
        $request->session()->put(TwoFactorAuthenticator::SESSION_SETUP, $this->twoFactor->generateSecret());

        return redirect()->route('two-factor.show');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $request->user();
        $secret = $request->session()->get(TwoFactorAuthenticator::SESSION_SETUP);
        if (! $secret) {
            throw ValidationException::withMessages(['code' => 'Start the setup again.']);
        }
        if (! $this->twoFactor->verify($secret, $data['code'], $user->id)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and use the newest code.']);
        }

        $codes = $this->twoFactor->enable($user, $secret);
        $request->session()->forget(TwoFactorAuthenticator::SESSION_SETUP);
        $request->session()->put(TwoFactorAuthenticator::SESSION_PASSED, $user->id);
        $request->session()->flash('two_factor.new_codes', $codes);
        $this->audit($request, 'two_factor.enabled');

        return redirect()->route('two-factor.show')->with('success', 'Two-factor sign-in is on. Save your recovery codes now.');
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $this->twoFactor->enabled($user)) {
            return redirect()->route('two-factor.show');
        }
        $this->confirmPassword($request);

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => json_encode($codes)])->save();
        $request->session()->flash('two_factor.new_codes', $codes);
        $this->audit($request, 'two_factor.recovery_codes_renewed');

        return redirect()->route('two-factor.show')->with('success', 'New recovery codes made. The old ones no longer work.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($this->twoFactor->requires($user)) {
            throw ValidationException::withMessages(['password' => 'Owners and the super admin must keep two-factor sign-in on.']);
        }
        $this->confirmPassword($request);

        $this->twoFactor->disable($user);
        $this->audit($request, 'two_factor.disabled');

        return redirect()->route('two-factor.show')->with('success', 'Two-factor sign-in is off.');
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);
    }

    private function audit(Request $request, string $event): void
    {
        Log::info('Two-factor: '.$event, ['user_id' => $request->user()->id, 'ip' => $request->ip()]);
    }
}
