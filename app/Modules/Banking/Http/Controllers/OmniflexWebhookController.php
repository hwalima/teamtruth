<?php

namespace App\Modules\Banking\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Banking\Models\SmsMessage;
use App\Modules\Banking\Models\SmsRecipient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Omniflex calls this when the network has the final word on a text
 * (message.delivered or message.failed). The body is signed with the
 * webhook secret (X-Omniflex-Signature: hex HMAC-SHA256 of the raw body);
 * anything else is refused. Omniflex gives no id for a text when it is sent,
 * so the report is matched to the latest banking text to that phone in the
 * last week, and later reports for the same Omniflex log id update that
 * same text (an "assumed delivered" text can turn out to have failed).
 */
class OmniflexWebhookController extends Controller
{
    private const EVENTS = ['message.delivered' => 'delivered', 'message.failed' => 'failed'];

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.omniflex.webhook_secret');
        $signature = strtolower(trim((string) $request->header('X-Omniflex-Signature')));
        if ($secret === '' || $signature === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        $status = self::EVENTS[$request->input('event')] ?? null;
        $phone = SmsRecipient::normalisePhone((string) $request->input('data.phone'));
        $logId = (string) $request->input('data.log_id');
        if (! $status || $phone === '') {
            return response()->json(['ok' => true, 'matched' => false]);
        }

        $message = ($logId !== '' ? SmsMessage::query()->where('provider_log_id', $logId)->first() : null)
            ?? SmsMessage::query()
                ->where('phone', $phone)
                ->whereIn('status', ['sent', 'held'])
                ->whereNull('provider_log_id')
                ->where('created_at', '>=', now()->subDays(7))
                ->latest('id')
                ->first();

        if (! $message) {
            // Not one of ours (another app on the same Omniflex account): nothing to do.
            return response()->json(['ok' => true, 'matched' => false]);
        }

        $message->forceFill([
            'delivery_status' => $status,
            'delivery_at' => now(),
            'provider_log_id' => $logId !== '' ? $logId : $message->provider_log_id,
        ])->save();

        return response()->json(['ok' => true, 'matched' => true]);
    }
}
