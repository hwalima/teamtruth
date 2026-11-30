<?php

namespace App\Modules\Banking\Services;

use App\Models\User;
use App\Modules\Banking\Models\BankAccount;
use App\Modules\Banking\Models\BankTransaction;
use App\Modules\Banking\Models\BankTransfer;
use App\Modules\Banking\Models\Money;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Scopes\CompanyScope;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;

/**
 * The paper trail for banking: every line or transfer added, changed or
 * deleted, with who did it, when, the values before and after, and the reason.
 * Events are filed under the account's company (which may not be the one the
 * person is working in) and carry the account id so an account's history can be
 * read back, including lines that no longer exist.
 */
class BankingAudit
{
    /** Line fields shown in the trail, with their labels. */
    public const LINE_FIELDS = [
        'transaction_date' => 'Date',
        'type' => 'Txn type',
        'description' => 'Description',
        'reference' => 'Reference',
        'debit' => 'Debit',
        'credit' => 'Credit',
    ];

    public function __construct(
        private AuditLogService $audit,
        private CompanyContext $context,
    ) {}

    /** A line's values as the trail stores them: dates as Y-m-d, amounts as 2-decimal strings. */
    public static function lineValues(BankTransaction $line): array
    {
        return [
            'transaction_date' => $line->transaction_date?->toDateString(),
            'type' => $line->type,
            'description' => $line->description,
            'reference' => $line->reference,
            'debit' => Money::decimal(Money::cents($line->debit)),
            'credit' => Money::decimal(Money::cents($line->credit)),
        ];
    }

    /** "Gold sales · credit 26,900.00 on 30 Nov 2026" */
    public static function lineSummary(BankTransaction $line): string
    {
        $credit = Money::cents($line->credit);
        $label = $line->description ?: ($line->type ?: 'Line');

        return $label.' · '.($credit > 0 ? 'credit '.Money::format($credit) : 'debit '.Money::format(Money::cents($line->debit))).' on '.$line->transaction_date?->format('j M Y');
    }

    /**
     * Old and new values of the fields that changed.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $new) {
            $old = $before[$field] ?? null;
            if ((string) $old !== (string) $new) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    public function line(string $event, BankTransaction $line, User $user, array $changes = [], ?string $reason = null): void
    {
        $account = $line->account()->with('company')->first();
        $this->record($account, $event, $line, $changes, [
            'line_id' => $line->id,
            'kind' => $line->transfer_id ? 'transfer' : ($line->import_id ? 'imported' : 'manual'),
            'summary' => self::lineSummary($line),
            'reason' => filled($reason) ? trim($reason) : null,
        ], $user);
    }

    /** A transfer event goes on both accounts' trails. */
    public function transfer(string $event, BankTransfer $transfer, User $user, array $changes = [], ?string $reason = null): void
    {
        foreach ([$transfer->fromAccount()->with('company')->first(), $transfer->toAccount()->with('company')->first()] as $account) {
            $this->record($account, $event, $transfer, $changes, [
                'transfer_id' => $transfer->id,
                'summary' => 'Transfer of '.Money::format(Money::cents($transfer->amount)).' on '.$transfer->transfer_date->format('j M Y').' from '.$transfer->fromAccount->account_number.' to '.$transfer->toAccount->account_number,
                'reason' => filled($reason) ? trim($reason) : null,
            ], $user);
        }
    }

    public function account(string $event, BankAccount $account, User $user, array $changes = [], array $metadata = []): void
    {
        $this->record($account->loadMissing('company'), $event, $account, $changes, $metadata, $user);
    }

    /**
     * The account's trail, newest first: its own events plus reconciliation
     * events on its lines (those were recorded before account ids were stored).
     *
     * @param  list<int>  $lineIds
     * @return list<array<string, mixed>>
     */
    public function history(BankAccount $account, array $lineIds = [], int $limit = 200): array
    {
        return AuditEvent::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->with('actor:id,name')
            ->where('company_id', $account->company_id)
            ->where('event', 'like', 'banking.%')
            ->where(fn ($q) => $q->where('metadata->account_id', $account->id)
                ->orWhere(fn ($q) => $q->where('subject_type', BankTransaction::class)->whereIn('subject_id', array_map('strval', $lineIds))))
            ->latest('occurred_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (AuditEvent $event) => [
                'id' => $event->id,
                'event' => $event->event,
                'at' => $event->occurred_at?->toIso8601String(),
                'by' => $event->actor?->name ?? 'System',
                'line_id' => $event->metadata['line_id'] ?? ($event->subject_type === BankTransaction::class ? (int) $event->subject_id : null),
                'transfer_id' => $event->metadata['transfer_id'] ?? null,
                'reason' => $event->metadata['reason'] ?? null,
                'summary' => $event->metadata['summary'] ?? null,
                'changes' => collect($event->changes ?? [])->map(fn ($change, $field) => [
                    'field' => self::LINE_FIELDS[$field] ?? ucfirst(str_replace('_', ' ', (string) $field)),
                    'old' => is_array($change) ? ($change['old'] ?? null) : null,
                    'new' => is_array($change) ? ($change['new'] ?? null) : $change,
                ])->values()->all(),
            ])->all();
    }

    private function record(BankAccount $account, string $event, Model $subject, array $changes, array $metadata, User $user): void
    {
        $previous = $this->context->activeCompany();
        $this->context->setActiveCompany($account->company);
        try {
            $this->audit->record($account->company, $event, $subject, $changes, [
                'account_id' => $account->id,
                'account' => $account->account_number,
                ...array_filter($metadata, fn ($value) => $value !== null),
            ], $user);
        } finally {
            $this->context->setActiveCompany($previous);
        }
    }
}
