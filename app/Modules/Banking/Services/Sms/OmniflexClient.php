<?php

namespace App\Modules\Banking\Services\Sms;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Sends one text through Omniflex (POST /api/sms/send, Bearer API key).
 * 200 with ok:true is sent; 202 is held by Omniflex for review and goes out
 * once they approve it; anything else failed. Never throws.
 */
class OmniflexClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.omniflex.key'));
    }

    /** Credits left on the Omniflex account (1 credit = 1 SMS part), or null when it can't be read. Cached for five minutes. */
    public function balance(): ?float
    {
        if (! $this->isConfigured()) {
            return null;
        }

        return Cache::remember('omniflex.balance', 300, function (): ?float {
            try {
                $response = Http::withToken((string) config('services.omniflex.key'))->acceptJson()->timeout(8)
                    ->get(rtrim((string) config('services.omniflex.url'), '/').'/account-balance');
            } catch (\Throwable) {
                return null;
            }
            // The documented answer is a list: [{ "balance": 842, … }].
            $balance = $response->successful() ? ($response->json('0.balance') ?? $response->json('balance')) : null;

            return is_numeric($balance) ? (float) $balance : null;
        });
    }

    /** @return array{status: 'sent'|'held'|'failed'|'skipped', response: string} */
    public function send(string $phone, string $message, ?string $idempotencyKey = null): array
    {
        if (! $this->isConfigured()) {
            return ['status' => 'skipped', 'response' => 'OMNIFLEX_API_KEY is not set in .env.'];
        }

        $payload = ['phone' => $phone, 'message' => $message];
        if (filled(config('services.omniflex.sender_id'))) {
            $payload['senderId'] = (string) config('services.omniflex.sender_id');
        }

        try {
            $request = Http::withToken((string) config('services.omniflex.key'))->acceptJson()->timeout(20);
            if ($idempotencyKey) {
                // The same key within 24 hours returns the first result instead of sending twice.
                $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
            }
            $response = $request->post(rtrim((string) config('services.omniflex.url'), '/').'/sms/send', $payload);
        } catch (\Throwable $e) {
            return ['status' => 'failed', 'response' => 'Could not reach Omniflex: '.mb_substr($e->getMessage(), 0, 200)];
        }

        $body = mb_substr($response->body(), 0, 500);
        if ($response->status() === 202 || $response->json('status') === 'held_for_review') {
            return ['status' => 'held', 'response' => "Held by Omniflex for review; it goes out once they approve it.\n".$body];
        }
        if ($response->successful() && $response->json('ok') === true) {
            // "ok" only means the request was accepted: the counts say whether a text actually went out.
            $why = $this->notSentReason((array) $response->json());

            return $why === null
                ? ['status' => 'sent', 'response' => $body]
                : ['status' => 'failed', 'response' => $why."\n".$body];
        }

        $why = match ($response->status()) {
            401 => 'Omniflex did not accept the API key (OMNIFLEX_API_KEY).',
            402 => 'Out of Omniflex credit: top up the account.',
            422 => 'Omniflex refused it: the sender name is not approved or the network is unavailable.',
            default => 'Omniflex did not send it (HTTP '.$response->status().').',
        };

        return ['status' => 'failed', 'response' => $why."\n".$body];
    }

    /**
     * Omniflex answers ok:true even when nothing was sent, with counts per
     * network and the reason (trial account, opted out, unknown number).
     * Returns why nothing went out, or null when the text was sent.
     */
    private function notSentReason(array $reply): ?string
    {
        $counts = ['econet', 'netone', 'trial_blocked', 'suppressed', 'unresolved', 'econet_failed', 'netone_rejected', 'netone_skipped'];
        if (! array_intersect($counts, array_keys($reply))) {
            return null; // An older answer without counts: trust "ok".
        }
        if ((int) ($reply['econet'] ?? 0) + (int) ($reply['netone'] ?? 0) > 0) {
            return null;
        }

        return match (true) {
            (int) ($reply['trial_blocked'] ?? 0) > 0 => 'Not sent: the Omniflex account is still on its trial, which blocks this number. Ask Omniflex to activate the account.',
            (int) ($reply['suppressed'] ?? 0) > 0 => 'Not sent: this number has opted out of texts on Omniflex.',
            (int) ($reply['unresolved'] ?? 0) > 0 => 'Not sent: Omniflex could not tell which network this number is on.',
            (int) ($reply['netone_rejected'] ?? 0) + (int) ($reply['netone_skipped'] ?? 0) > 0 => 'Not sent: NetOne refused the text.',
            (int) ($reply['econet_failed'] ?? 0) > 0 => 'Not sent: Econet refused the text.',
            default => 'Not sent: Omniflex accepted the request but sent nothing.',
        };
    }
}
