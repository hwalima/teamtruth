<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Authenticator-app codes (TOTP, RFC 6238: 6 digits, 30 seconds, SHA-1), the
 * kind Google and Microsoft Authenticator make, plus one-time recovery codes.
 * Company owners and the super admin must use it (see requires()).
 */
class TwoFactorAuthenticator
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    public const SESSION_PASSED = 'two_factor.passed';

    public const SESSION_PENDING = 'two_factor.pending';

    public const SESSION_SETUP = 'two_factor.setup_secret';

    /** Owners of any company and the super admin may not sign in with a password alone. */
    public function requires(User $user): bool
    {
        if (! config('auth.two_factor.enforce', true)) {
            return false;
        }

        return $user->isSuperAdmin() || DB::table('company_user')
            ->where('user_id', $user->id)->where('role', 'owner')->where('is_active', true)->exists();
    }

    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    public function generateSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $chunk) => self::ALPHABET[bindec(str_pad($chunk, 5, '0'))], str_split($bits, 5)));
    }

    /** The link the authenticator app reads from the QR code. */
    public function otpauthUrl(User $user, string $secret): string
    {
        $issuer = (string) config('app.name');

        return 'otpauth://totp/'.rawurlencode($issuer.':'.$user->email)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period='.self::PERIOD;
    }

    public function codeAt(string $secret, int $timeStep): string
    {
        $hash = hash_hmac('sha1', pack('J', $timeStep), $this->base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Accepts the current code or the one either side (phone clocks drift),
     * and never the same code twice for the same person.
     */
    public function verify(string $secret, string $code, ?int $userId = null): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }

        $now = intdiv(now()->getTimestamp(), self::PERIOD);
        foreach ([0, -1, 1] as $drift) {
            $step = $now + $drift;
            if (! hash_equals($this->codeAt($secret, $step), $code)) {
                continue;
            }
            if ($userId !== null) {
                $key = 'two_factor:last_step:'.$userId;
                if ((int) Cache::get($key, 0) >= $step) {
                    return false;
                }
                Cache::put($key, $step, now()->addMinutes(5));
            }

            return true;
        }

        return false;
    }

    /** @return list<string> */
    public function newRecoveryCodes(): array
    {
        return array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
    }

    /** Uses up a recovery code; true if it was one of the person's unused codes. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $codes = $user->twoFactorRecoveryCodes();
        foreach ($codes as $index => $candidate) {
            if ($code !== '' && hash_equals($candidate, $code)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($codes))])->save();

                return true;
            }
        }

        return false;
    }

    public function enable(User $user, string $secret): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode($codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    private function base32Decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($secret, '='))) as $char) {
            $position = strpos(self::ALPHABET, $char);
            if ($position !== false) {
                $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
            }
        }

        return implode('', array_map(fn (string $byte) => chr(bindec($byte)), array_filter(str_split($bits, 8), fn (string $byte) => strlen($byte) === 8)));
    }
}
