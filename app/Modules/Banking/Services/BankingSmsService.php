<?php

namespace App\Modules\Banking\Services;

use App\Modules\Banking\Models\BankAccount;
use App\Modules\Banking\Models\BankTransaction;
use App\Modules\Banking\Models\BankTransfer;
use App\Modules\Banking\Models\FundRequest;
use App\Modules\Banking\Models\Money;
use App\Modules\Banking\Models\SmsMessage;
use App\Modules\Banking\Models\SmsRecipient;
use App\Modules\Banking\Models\SmsSetting;
use App\Modules\Banking\Services\Sms\OmniflexClient;
use App\Services\Mzitshwa\AiClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * Texts the people on the banking SMS list (the CEO, the finance manager…)
 * whenever money moves: a line on a statement, a transfer, and a fund
 * request when it is asked for, decided and paid.
 *
 * The facts (account, number, amount, purpose, date and time, balance) are
 * worked out here, once. Each person gets their own wording, picked at random
 * from a set of templates and, when the AI is set up, freshly rephrased; the AI
 * text is only used if every amount, account number and balance survives word
 * for word, so a wrong figure can never go out. Texts go after the database
 * commit and after the page has answered, so banking never waits on, or fails
 * because of, the SMS gateway.
 */
class BankingSmsService
{
    private const TIMEZONE = 'Africa/Harare';

    private const MAX_LENGTH = 320;

    /** Settings key for the line every text starts with. */
    public const HEADING = 'heading';

    public function __construct(private OmniflexClient $sms, private AiClient $ai) {}

    public function transactionRecorded(BankTransaction $line): void
    {
        $account = $line->account()->with(['company:id,name', 'bank:id,name'])->first();
        $credit = Money::cents($line->credit) > 0;
        $f = [
            'company' => $account->company->name,
            'account' => $account->account_name,
            'number' => $account->account_number,
            'bank' => $account->bank?->name ?? 'the bank',
            'amount' => $this->money($account, $credit ? $line->credit : $line->debit),
            'purpose' => $this->purpose($line->description ?: $line->type),
            'when' => $this->when($line->transaction_date),
            'balance' => $this->money($account, Money::decimal($account->balanceCents())),
        ];
        $templates = $credit ? [
            'Hi {first}, money in! {amount} landed in {company} {account} ({number}) on {when}. For: {purpose}. New balance: {balance}.',
            '{company} | Deposit of {amount} to acc {number} ({account}), {when}. Purpose: {purpose}. Balance now {balance}.',
            'Good news {first}: {account} {number} at {bank} was credited {amount} for {purpose} on {when}. Balance: {balance}.',
            'Credit alert, {first}. {amount} in to {company} {account} ({number}). {purpose}. {when}. Balance: {balance}.',
        ] : [
            'Hi {first}, {amount} went out of {company} {account} ({number}) on {when}. For: {purpose}. Balance left: {balance}.',
            'Debit alert: {amount} paid from acc {number} ({account}, {bank}), {when}. Purpose: {purpose}. New balance {balance}.',
            '{first}, heads up: {company} spent {amount} from {number} on {purpose}, {when}. Balance now {balance}.',
            'Money out, {first}. {account} {number}: {amount} for {purpose}, {when}. Remaining: {balance}.',
        ];

        $this->queue($credit ? 'transaction.credit' : 'transaction.debit', 'on_transactions', [$account->company_id], $line, $f, $templates, ['amount', 'number', 'balance']);
    }

    public function transferMade(BankTransfer $transfer): void
    {
        $from = BankAccount::query()->with('company:id,name')->findOrFail($transfer->from_account_id);
        $to = BankAccount::query()->with('company:id,name')->findOrFail($transfer->to_account_id);
        $f = [
            ...$this->pair($from, $to),
            'amount' => $this->money($from, $transfer->amount),
            'purpose' => $this->purpose($transfer->description ?: 'transfer between accounts'),
            'when' => $this->when($transfer->transfer_date),
        ];
        $templates = [
            'Hi {first}, {amount} moved from {fromAccount} ({fromNumber}) to {toAccount} ({toNumber}) on {when}. {purpose}. Balances: {fromNumber} {fromBalance}, {toNumber} {toBalance}.',
            'Transfer done: {amount} from {fromCompany} {fromNumber} to {toCompany} {toNumber}, {when}. For: {purpose}. Now {fromBalance} and {toBalance}.',
            '{first}, funds shifted: {amount} out of {fromNumber}, into {toNumber} ({when}). Why: {purpose}. Left in {fromNumber}: {fromBalance}. {toNumber} now {toBalance}.',
        ];

        $this->queue('transfer', 'on_transfers', [$from->company_id, $to->company_id], $transfer, $f, $templates, ['amount', 'fromNumber', 'toNumber', 'fromBalance', 'toBalance']);
    }

    /** @param 'submitted'|'approved'|'rejected'|'transferred' $stage */
    public function fundRequest(FundRequest $request, string $stage): void
    {
        $from = BankAccount::query()->with('company:id,name')->findOrFail($request->from_account_id);
        $to = BankAccount::query()->with('company:id,name')->findOrFail($request->to_account_id);
        $f = [
            ...$this->pair($from, $to),
            'ref' => (string) $request->reference,
            'amount' => $this->money($from, $request->amount),
            'purpose' => $this->purpose($request->purpose),
            'requester' => (string) $request->requester_name,
            'decider' => (string) ($request->approver_name ?: 'the approver'),
            'when' => $this->when(CarbonImmutable::now(self::TIMEZONE)),
        ];
        [$templates, $must] = match ($stage) {
            'submitted' => [[
                'Hi {first}, approval needed: {requester} asks to move {amount} from {fromCompany} ({fromNumber}) to {toCompany} ({toNumber}). Purpose: {purpose}. Ref {ref}, {when}. Balance now {fromBalance}.',
                'New fund request {ref}, {first}: {amount} from {fromNumber} to {toCompany} {toNumber}, for {purpose}. Asked by {requester}, {when}. {fromNumber} holds {fromBalance}.',
                '{first}, {requester} has started an authorisation: {amount}, {fromCompany} to {toCompany}. Why: {purpose}. Ref {ref} ({when}). Balance on {fromNumber}: {fromBalance}.',
            ], ['amount', 'fromNumber', 'fromBalance']],
            'approved' => [[
                'Hi {first}, fund request {ref} approved by {decider}: {amount} from {fromCompany} ({fromNumber}) to {toCompany}. For {purpose}. {when}. Balance {fromBalance}.',
                'Authorised, {first}: {decider} OKd {amount} from {fromNumber} to {toNumber} ({toCompany}). {purpose}. Ref {ref}, {when}. {fromNumber} balance: {fromBalance}.',
            ], ['amount', 'fromNumber', 'fromBalance']],
            'rejected' => [[
                'Hi {first}, fund request {ref} was declined by {decider}: {amount} from {fromCompany} ({fromNumber}) to {toCompany}. Purpose was {purpose}. {when}. Balance stays {fromBalance}.',
                '{first}, no go on {ref}: {decider} turned down {amount} from {fromNumber} to {toCompany}. {purpose}. {when}. {fromNumber} still holds {fromBalance}.',
            ], ['amount', 'fromNumber', 'fromBalance']],
            default => [[
                'Done, {first}! {ref}: {amount} paid from {fromCompany} {fromNumber} to {toCompany} {toNumber} on {when}. {purpose}. Balances now {fromBalance} and {toBalance}.',
                'Authorisation complete: {ref} paid. {amount} left {fromNumber} for {toCompany} {toNumber}, {when}. For {purpose}. Balances: {fromBalance} / {toBalance}.',
                'Hi {first}, the {amount} transfer for {purpose} ({ref}) has gone through: {fromNumber} to {toNumber}, {when}. Now {fromBalance} and {toBalance}.',
            ], ['amount', 'fromNumber', 'toNumber', 'fromBalance', 'toBalance']],
        };

        $this->queue('request.'.$stage, 'on_requests', [$from->company_id, $to->company_id], $request, $f, $templates, $must);
    }

    /** Sends a test text to one person straight away and returns the logged message. */
    public function sendTest(SmsRecipient $recipient): SmsMessage
    {
        $body = Str::ascii("Hi {$recipient->firstName()}, this is a test banking alert from ".config('app.name').'. You will get a text like this when money moves in the accounts you follow.');

        return $this->deliver($recipient, 'test', $body, 'template', null, $recipient->company_id, 'test-'.$recipient->id.'-'.now()->timestamp);
    }

    private function queue(string $event, string $preference, array $companyIds, Model $subject, array $facts, array $templates, array $must): void
    {
        $companyIds = array_values(array_unique(array_filter($companyIds)));
        $recipients = SmsRecipient::query()->for($preference, $companyIds)->get();
        if ($recipients->isEmpty()) {
            return;
        }

        // Texts go once the money is saved, and after the page has answered.
        DB::afterCommit(fn () => defer(function () use ($recipients, $event, $subject, $facts, $templates, $must, $companyIds) {
            foreach ($recipients as $recipient) {
                try {
                    [$body, $wording] = $this->compose($recipient, $facts, $templates, $must);
                    $this->deliver($recipient, $event, $body, $wording, $subject, $companyIds[0] ?? null, "banking-{$event}-{$subject->getKey()}-{$recipient->id}");
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }));
    }

    /** @return array{0: string, 1: 'template'|'ai'} */
    public function compose(SmsRecipient $recipient, array $facts, array $templates, array $must): array
    {
        $facts['first'] = $recipient->firstName();
        $draft = $this->fit(strtr($templates[array_rand($templates)], $this->placeholders($facts)));

        if (! config('services.omniflex.ai_wording') || ! $this->ai->isConfigured()) {
            return [$draft, 'template'];
        }

        try {
            $reply = $this->ai->chat([
                ['role' => 'system', 'content' => 'You write short SMS alerts for a company CEO and finance manager about their bank accounts. '
                    .'Rewrite the draft in fresh, friendly, easy-to-read words, different from a typical bank alert, greeting the person by first name. '
                    .'Keep every amount, account number, balance, reference, date and time exactly as written. Plain text only, no emojis, no quotes, at most 300 characters. Reply with the SMS text only.'],
                ['role' => 'user', 'content' => "Draft: {$draft}\nFacts that must appear unchanged: ".implode('; ', array_map(fn ($key) => $facts[$key], $must))],
            ], temperature: 0.9);
            $text = $this->fit(trim((string) ($reply['content'] ?? ''), " \n\r\t\"'"));
        } catch (\Throwable) {
            return [$draft, 'template'];
        }

        foreach ($must as $key) {
            if (! str_contains($text, Str::ascii((string) $facts[$key]))) {
                return [$draft, 'template'];
            }
        }

        return $text !== '' && mb_strlen($text) <= self::MAX_LENGTH ? [$text, 'ai'] : [$draft, 'template'];
    }

    private function deliver(SmsRecipient $recipient, string $event, string $body, string $wording, ?Model $subject, ?int $companyId, string $key): SmsMessage
    {
        $phone = SmsRecipient::normalisePhone($recipient->phone);
        // The heading goes on after any AI rewording, so it is always word for word.
        $body = $this->withHeading($body);
        $result = $this->sms->send($phone, $body, $key);

        return SmsMessage::query()->create([
            'recipient_id' => $recipient->id,
            'company_id' => $companyId,
            'event' => $event,
            'phone' => $phone,
            'body' => $body,
            'status' => $result['status'],
            'wording' => $wording,
            'response' => $result['response'],
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
        ]);
    }

    /** Puts the saved heading (such as the agency name) on its own first line, so the person knows who the text is from. */
    public function withHeading(string $body): string
    {
        $heading = trim(preg_replace("/\s+/", ' ', Str::ascii((string) SmsSetting::get(self::HEADING))) ?? '');

        return $heading === '' ? $body : $heading.'
'.$body;
    }

    private function pair(BankAccount $from, BankAccount $to): array
    {
        return [
            'fromCompany' => $from->company->name,
            'fromAccount' => $from->account_name,
            'fromNumber' => $from->account_number,
            'fromBalance' => $this->money($from, Money::decimal($from->balanceCents())),
            'toCompany' => $to->company->name,
            'toAccount' => $to->account_name,
            'toNumber' => $to->account_number,
            'toBalance' => $this->money($to, Money::decimal($to->balanceCents())),
        ];
    }

    private function placeholders(array $facts): array
    {
        return collect($facts)->mapWithKeys(fn ($value, $key) => ['{'.$key.'}' => (string) $value])->all();
    }

    /** Plain characters only (an accent or emoji makes every SMS part hold 70 letters instead of 160). */
    private function fit(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', Str::ascii($text)) ?? $text;

        return trim(mb_strlen($text) > self::MAX_LENGTH ? mb_substr($text, 0, self::MAX_LENGTH - 3).'...' : $text);
    }

    private function money(BankAccount $account, mixed $amount): string
    {
        return $account->currency.' '.Money::format(Money::cents($amount));
    }

    private function purpose(?string $text): string
    {
        $text = trim((string) $text);

        return $text === '' ? 'no description' : (string) str($text)->limit(60, '...');
    }

    /** "1 Dec 2026 14:32", or "30 Nov 2026 (entered 1 Dec 14:32)" for a back-dated line. */
    private function when(mixed $date): string
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $day = CarbonImmutable::parse($date)->toDateString();
        if ($day === $now->toDateString()) {
            return $now->format('j M Y H:i');
        }

        return CarbonImmutable::parse($day)->format('j M Y').' (entered '.$now->format('j M H:i').')';
    }
}
