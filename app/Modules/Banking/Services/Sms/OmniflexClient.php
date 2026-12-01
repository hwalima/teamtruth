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
            return ['status' => 'held', 'response' => $body];
        }
        if ($response->successful() && $response->json('ok') === true) {
            return ['status' => 'sent', 'response' => $body];
        }

        return ['status' => 'failed', 'response' => 'HTTP '.$response->status().' '.$body];
    }
}
