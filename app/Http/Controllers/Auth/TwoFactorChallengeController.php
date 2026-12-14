<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The second step of signing in: the code from the authenticator app, or a recovery code. */
class TwoFactorChallengeController extends AuthenticatedSessionController
{
    /** The password step counts for this long. */
    private const PENDING_MINUTES = 10;

    public function form(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/two-factor-challenge');
    }

    public function verify(Request $request, TwoFactorAuthenticator $twoFactor): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->with('status', 'Your sign-in took too long. Please enter your password again.');
        }

        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'code' => 'Too many wrong codes. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $usedRecovery = filled($data['recovery_code'] ?? null);
        $ok = $usedRecovery
            ? $twoFactor->useRecoveryCode($user, (string) $data['recovery_code'])
            : filled($data['code'] ?? null) && $twoFactor->verify((string) $user->two_factor_secret, (string) $data['code'], $user->id);

        if (! $ok) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages([
                $usedRecovery ? 'recovery_code' : 'code' => $usedRecovery ? 'That recovery code is not valid or was already used.' : 'That code is not right. Check the time on your phone and use the newest code.',
            ]);
        }

        RateLimiter::clear($key);
        $remember = (bool) ($request->session()->get(TwoFactorAuthenticator::SESSION_PENDING)['remember'] ?? false);
        $request->session()->forget(TwoFactorAuthenticator::SESSION_PENDING);
        Auth::guard('web')->login($user, $remember);

        if ($usedRecovery) {
            $left = count($user->fresh()->twoFactorRecoveryCodes());
            $request->session()->flash('success', "Signed in with a recovery code. {$left} left: make new ones in Profile, Two-factor sign-in.");
        }

        return $this->completeLogin($request);
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(TwoFactorAuthenticator::SESSION_PENDING);
        if (! is_array($pending) || now()->getTimestamp() - (int) ($pending['at'] ?? 0) > self::PENDING_MINUTES * 60) {
            return null;
        }

        return User::query()->find($pending['id'] ?? 0);
    }
}
