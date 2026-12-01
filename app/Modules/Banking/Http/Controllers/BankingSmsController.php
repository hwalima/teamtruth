<?php

namespace App\Modules\Banking\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Banking\Models\SmsMessage;
use App\Modules\Banking\Models\SmsRecipient;
use App\Modules\Banking\Models\SmsSetting;
use App\Modules\Banking\Services\BankingAccess;
use App\Modules\Banking\Services\BankingSmsService;
use App\Modules\Banking\Services\Sms\OmniflexClient;
use App\Services\Mzitshwa\AiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Who gets a text when money moves, and the texts that went out. */
class BankingSmsController extends Controller
{
    public function __construct(private BankingAccess $access) {}

    public function index(Request $request, OmniflexClient $sms, AiClient $ai): Response
    {
        $ids = $this->companyIds($request->user());

        return Inertia::render('Erp/Banking/Sms', [
            'recipients' => SmsRecipient::query()->with('company:id,name')
                ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $ids))
                ->orderByDesc('active')->orderBy('name')->get()
                ->map(fn (SmsRecipient $r) => [
                    ...$r->only(['id', 'company_id', 'name', 'title', 'phone', 'active', 'on_transactions', 'on_transfers', 'on_requests']),
                    'company' => $r->company?->name,
                ]),
            'messages' => SmsMessage::query()->with('recipient:id,name')
                ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $ids))
                ->latest('id')->limit(50)->get()
                ->map(fn (SmsMessage $m) => [
                    ...$m->only(['id', 'event', 'phone', 'body', 'status', 'delivery_status', 'wording', 'response']),
                    'delivery_at' => $m->delivery_at?->toIso8601String(),
                    'recipient' => $m->recipient?->name,
                    'sent_at' => $m->created_at?->toIso8601String(),
                ]),
            'companies' => $this->access->companies($request->user(), 'erp.banking.alerts')->map->only(['id', 'name'])->values(),
            'heading' => (string) SmsSetting::get(BankingSmsService::HEADING, ''),
            'gateway' => [
                'configured' => $sms->isConfigured(),
                'ai' => (bool) config('services.omniflex.ai_wording') && $ai->isConfigured(),
                'balance' => $sms->balance(),
                'webhook' => filled(config('services.omniflex.webhook_secret')),
                'webhook_url' => route('webhooks.omniflex'),
            ],
        ]);
    }

    /** The line every text starts with, such as the name of the agency sending it. */
    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['heading' => ['nullable', 'string', 'max:60']]);
        SmsSetting::put(BankingSmsService::HEADING, trim((string) ($data['heading'] ?? '')));

        return back()->with('success', 'Message heading saved.');
    }

    public function store(Request $request): RedirectResponse
    {
        SmsRecipient::query()->create([...$this->validated($request), 'created_by' => $request->user()->id]);

        return back()->with('success', 'Added to the SMS alert list.');
    }

    public function update(Request $request, SmsRecipient $recipient): RedirectResponse
    {
        $this->authorizeRecipient($request->user(), $recipient);
        $recipient->update($this->validated($request));

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, SmsRecipient $recipient): RedirectResponse
    {
        $this->authorizeRecipient($request->user(), $recipient);
        $recipient->delete();

        return back()->with('success', 'Removed from the SMS alert list.');
    }

    public function test(Request $request, SmsRecipient $recipient, BankingSmsService $alerts): RedirectResponse
    {
        $this->authorizeRecipient($request->user(), $recipient);
        $message = $alerts->sendTest($recipient);

        return match ($message->status) {
            'sent' => back()->with('success', "Test text sent to {$recipient->name}."),
            'held' => back()->with('success', "Omniflex is holding the test text to {$recipient->name} for review; it goes out once they approve it."),
            'skipped' => back()->with('error', 'No text sent: add OMNIFLEX_API_KEY to the server .env file first.'),
            default => back()->with('error', "No test text went to {$recipient->name}. ".strtok((string) $message->response, '
')),
        };
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'integer', Rule::in($this->companyIds($request->user()))],
            'name' => ['required', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{9,20}$/'],
            'active' => ['boolean'],
            'on_transactions' => ['boolean'],
            'on_transfers' => ['boolean'],
            'on_requests' => ['boolean'],
        ], ['phone.regex' => 'Enter a mobile number such as 0771 234 567 or +263 77 123 4567.']);
        $data['phone'] = SmsRecipient::normalisePhone($data['phone']);
        if (! preg_match('/^2637[1789]\d{7}$/', $data['phone'])) {
            throw ValidationException::withMessages(['phone' => 'Enter an Econet or NetOne mobile number (071, 077, 078 or 079), such as 0771 234 567.']);
        }

        return $data;
    }

    private function authorizeRecipient(User $user, SmsRecipient $recipient): void
    {
        abort_unless($recipient->company_id === null || in_array((int) $recipient->company_id, $this->companyIds($user), true), 403);
    }

    /** @return list<int> */
    private function companyIds(User $user): array
    {
        return $this->access->companyIds($user, 'erp.banking.alerts');
    }
}
