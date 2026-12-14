<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactorAuthenticator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every signed-in request, however the person signed in (password, remember-me
 * cookie, invitation, payment return): someone with two-factor on must have
 * given a code in this session, and an owner or super admin without it is sent
 * to set it up before they can do anything else.
 */
class EnsureTwoFactor
{
    /** Where someone who must set up two-factor may still go. */
    private const SETUP_ROUTES = ['two-factor.show', 'two-factor.start', 'two-factor.confirm', 'two-factor.recovery-codes', 'logout'];

    public function __construct(private TwoFactorAuthenticator $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user || $request->session()->has('impersonated_by')) {
            return $next($request);
        }

        if ($this->twoFactor->enabled($user)) {
            if ((int) $request->session()->get(TwoFactorAuthenticator::SESSION_PASSED) === (int) $user->id) {
                return $next($request);
            }

            // Signed in some other way than the login form: ask for the code before going on.
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put(TwoFactorAuthenticator::SESSION_PENDING, ['id' => $user->id, 'remember' => false, 'at' => now()->getTimestamp()]);

            return $this->away($request, route('two-factor.challenge'));
        }

        if ($this->twoFactor->requires($user) && ! $request->routeIs(...self::SETUP_ROUTES)) {
            return $this->away($request, route('two-factor.show'), 'Set up two-factor sign-in to continue. Owners and the super admin must use it.');
        }

        return $next($request);
    }

    private function away(Request $request, string $url, ?string $message = null): Response
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message ?? 'Enter your two-factor code to continue.'], 403);
        }
        if ($request->header('X-Inertia')) {
            if ($message) {
                $request->session()->flash('error', $message);
            }

            return Inertia::location($url);
        }

        return $message ? redirect($url)->with('error', $message) : redirect($url);
    }
}
