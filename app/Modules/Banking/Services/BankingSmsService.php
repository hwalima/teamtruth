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
 * Every alert of a kind reads the same way, in one formal bank-alert format:
 * a label (CREDIT ALERT, DEBIT ALERT, TRANSFER, FUND REQUEST), then the
 * account, amount, date and time, purpose and balance in a fixed order. The
 * facts are worked out here, once. Texts go after the database commit and
 * after the page has answered, so banking never waits on, or fails because
 * of, the SMS gateway.
 */
class BankingSmsService
{
    private const TIMEZONE = 'Africa/Harare';

    private const MAX_LENGTH = 459;

    /** Settings key for the line every text starts with. */
    public const HEADING = 'heading';

    public function __construct(private OmniflexClient $sms) {}

    public function transactionRecorded(BankTransaction $line): void
    {
        $account = $line->account()->with(['company:id,name', 'bank:id,name'])->first();
        $credit = Money::cents($line->credit) > 0;
        $f = [
            'company' => $account->company->name,
            'account' => $this->accountLabel($account),
            'number' => $account->account_number,
            'bank' => $account->bank?->name ?? 'the bank',
            'amount' => $this->money($account, $credit ? $line->credit : $line->debit),
            'purpose' => $this->purpose($line->description ?: $line->type),
            'when' => $this->when($line->transaction_date),
            'balance' => $this->money($account, Money::decimal($account->balanceCents())),
        ];
        $template = $credit
            ? 'CREDIT ALERT: {account} ({number}) has been credited with {amount} on {when}. Purpose: {purpose}. Available balance: {balance}.'
            : 'DEBIT ALERT: {account} ({number}) has been debited with {amount} on {when}. Purpose: {purpose}. Available balance: {balance}.';

        $this->queue($credit ? 'transaction.credit' : 'transaction.debit', 'on_transactions', [$account->company_id], $line, $f, $template);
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
        $template = 'TRANSFER: {amount} has been transferred from {fromCompany} ({fromNumber}) to {toCompany} ({toNumber}) on {when}. Purpose: {purpose}. Balances: {fromNumber} {fromBalance}; {toNumber} {toBalance}.';

        $this->queue('transfer', 'on_transfers', [$from->company_id, $to->company_id], $transfer, $f, $template);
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
        $template = match ($stage) {
            'submitted' => 'FUND REQUEST {ref}: {requester} has requested {amount} from {fromCompany} ({fromNumber}) to {toCompany} ({toNumber}) on {when}. Purpose: {purpose}. Status: Awaiting approval. Available balance: {fromBalance}.',
            'approved' => 'FUND REQUEST {ref}: {amount} from {fromCompany} ({fromNumber}) to {toCompany} ({toNumber}) was approved by {decider} on {when}. Purpose: {purpose}. Status: Approved. Available balance: {fromBalance}.',
            'rejected' => 'FUND REQUEST {ref}: {amount} from {fromCompany} ({fromNumber}) to {toCompany} ({toNumber}) was declined by {decider} on {when}. Purpose: {purpose}. Status: Declined. Available balance: {fromBalance}.',
            default => 'FUND REQUEST {ref}: {amount} has been paid from {fromCompany} ({fromNumber}) to {toCompany} ({toNumber}) on {when}. Purpose: {purpose}. Status: Paid. Balances: {fromNumber} {fromBalance}; {toNumber} {toBalance}.',
        };

        $this->queue('request.'.$stage, 'on_requests', [$from->company_id, $to->company_id], $request, $f, $template);
    }

    /** Sends a test text to one person straight away and returns the logged message. */
    public function sendTest(SmsRecipient $recipient): SmsMessage
    {
        $body = Str::ascii('TEST ALERT: This is a test banking alert from '.config('app.name').'. You will receive alerts in this format when money moves in the accounts you follow.');

        return $this->deliver($recipient, 'test', $body, 'template', null, $recipient->company_id, 'test-'.$recipient->id.'-'.now()->timestamp);
    }

    private function queue(string $event, string $preference, array $companyIds, Model $subject, array $facts, string $template): void
    {
        $companyIds = array_values(array_unique(array_filter($companyIds)));
        $recipients = SmsRecipient::query()->for($preference, $companyIds)->get();
        if ($recipients->isEmpty()) {
            return;
        }

        // Texts go once the money is saved, and after the page has answered.
        // Everyone gets the same wording, so the alerts read the same every time.
        $body = $this->compose($facts, $template);
        DB::afterCommit(fn () => defer(function () use ($recipients, $event, $subject, $body, $companyIds) {
            foreach ($recipients as $recipient) {
                try {
                    $this->deliver($recipient, $event, $body, 'template', $subject, $companyIds[0] ?? null, "banking-{$event}-{$subject->getKey()}-{$recipient->id}");
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }));
    }

    /** Fills the alert's one fixed template with the facts. */
    public function compose(array $facts, string $template): string
    {
        return $this->fit(strtr($template, $this->placeholders($facts)));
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

    /** The account name, with the company in front unless the name already says it. */
    private function accountLabel(BankAccount $account): string
    {
        $name = trim((string) $account->account_name);
        $company = trim((string) $account->company->name);

        return $name === '' ? $company : (str_contains(mb_strtolower($name), mb_strtolower($company)) ? $name : $company.' '.$name);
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
