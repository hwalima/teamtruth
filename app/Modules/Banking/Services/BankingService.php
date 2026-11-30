<?php

namespace App\Modules\Banking\Services;

use App\Models\User;
use App\Modules\Banking\Models\Bank;
use App\Modules\Banking\Models\BankAccount;
use App\Modules\Banking\Models\BankTransaction;
use App\Modules\Banking\Models\BankTransfer;
use App\Modules\Banking\Models\FundRequest;
use App\Modules\Banking\Models\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Accounts, hand-entered lines and transfers between group companies. */
class BankingService
{
    public function __construct(
        private BankingAccess $access,
        private BankingAudit $trail,
    ) {}

    public function createAccount(User $user, array $data): BankAccount
    {
        $this->assertCompany($user, (int) $data['company_id']);
        $bank = Bank::query()->firstOrCreate(['name' => trim($data['bank_name'])]);

        return BankAccount::query()->create([
            'bank_id' => $bank->id,
            'company_id' => $data['company_id'],
            'account_number' => filled($data['account_number'] ?? null) ? trim($data['account_number']) : $this->nextAccountNumber(),
            'account_name' => trim($data['account_name']),
            'currency' => strtoupper($data['currency'] ?? 'USD'),
            'opening_balance' => Money::decimal(Money::cents($data['opening_balance'] ?? 0)),
            'opening_date' => $data['opening_date'] ?? now()->toDateString(),
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
            'created_by' => $user->id,
        ]);
    }

    /** Names, status and notes. The opening balance stays as imported once lines exist. */
    public function updateAccount(User $user, BankAccount $account, array $data): BankAccount
    {
        $this->access->authorize($user, $account, 'erp.banking.manage');
        $hasLines = $account->transactions()->exists();
        $changes = [
            'account_name' => trim($data['account_name']),
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'currency' => strtoupper($data['currency'] ?? $account->currency),
        ];
        if (! $hasLines) {
            $changes['opening_balance'] = Money::decimal(Money::cents($data['opening_balance'] ?? 0));
            $changes['opening_date'] = $data['opening_date'] ?? $account->opening_date;
        } elseif (array_key_exists('opening_balance', $data) && Money::cents($data['opening_balance']) !== Money::cents($account->opening_balance)) {
            throw ValidationException::withMessages(['opening_balance' => 'The opening balance cannot change once the account has lines: every balance on the statement depends on it.']);
        }
        $snapshot = fn () => array_intersect_key([
            'account_name' => $account->account_name,
            'status' => $account->status,
            'notes' => $account->notes,
            'currency' => $account->currency,
            'opening_balance' => Money::decimal(Money::cents($account->opening_balance)),
            'opening_date' => $account->opening_date?->toDateString(),
        ], $changes);
        $before = $snapshot();
        $account->update($changes);
        $account->refresh();
        $diff = BankingAudit::diff($before, $snapshot());
        if ($diff !== []) {
            $this->trail->account('banking.account.updated', $account, $user, $diff, ['summary' => 'Account '.$account->account_number.' details changed']);
        }

        return $account;
    }

    public function deleteAccount(User $user, BankAccount $account): void
    {
        $this->access->authorize($user, $account, 'erp.banking.manage');
        if ($account->transactions()->exists()) {
            throw ValidationException::withMessages(['account' => "Account {$account->account_number} has lines on it, so it cannot be deleted. Close it instead."]);
        }
        $account->delete();
    }

    public function recordTransaction(User $user, BankAccount $account, array $data): BankTransaction
    {
        $this->access->authorize($user, $account, 'erp.banking.manage');
        $amount = Money::cents($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        $isCredit = $data['direction'] === 'credit';

        return DB::transaction(function () use ($user, $account, $data, $isCredit, $amount) {
            $line = BankTransaction::query()->create([
                'account_id' => $account->id,
                'transaction_date' => $data['transaction_date'],
                'sequence' => $account->nextSequence(),
                'type' => filled($data['type'] ?? null) ? trim($data['type']) : ($isCredit ? 'Cash Dep' : 'Cash Wdl'),
                'description' => $data['description'] ?? null,
                'reference' => $data['reference'] ?? null,
                'debit' => Money::decimal($isCredit ? 0 : $amount),
                'credit' => Money::decimal($isCredit ? $amount : 0),
                'created_by' => $user->id,
            ]);
            $this->trail->line('banking.line.created', $line, $user);

            return $line;
        });
    }

    /**
     * Changes a hand-entered or imported line. Transfer lines change through
     * their transfer so both sides stay equal; a reconciled line keeps its
     * amount and date until the reconciliation is undone. The reason and every
     * changed value go on the account's paper trail.
     */
    public function updateTransaction(User $user, BankTransaction $line, array $data): BankTransaction
    {
        $this->access->authorize($user, $line->account, 'erp.banking.manage');
        if ($line->transfer_id) {
            throw ValidationException::withMessages(['transaction' => 'This line is part of a transfer. Edit the transfer so both sides change together.']);
        }
        $amount = Money::cents($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        $isCredit = $data['direction'] === 'credit';
        $before = BankingAudit::lineValues($line);
        $after = [
            'transaction_date' => substr((string) $data['transaction_date'], 0, 10),
            'type' => filled($data['type'] ?? null) ? trim($data['type']) : null,
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null,
            'debit' => Money::decimal($isCredit ? 0 : $amount),
            'credit' => Money::decimal($isCredit ? $amount : 0),
        ];
        $changes = BankingAudit::diff($before, $after);
        if ($changes === []) {
            throw ValidationException::withMessages(['transaction' => 'Nothing was changed.']);
        }
        if ($line->reconciled_at !== null && array_intersect(array_keys($changes), ['transaction_date', 'debit', 'credit']) !== []) {
            throw ValidationException::withMessages(['amount' => 'This line is reconciled, so its date and amount are locked. Undo the reconciliation first.']);
        }

        DB::transaction(function () use ($user, $line, $after, $changes, $data): void {
            $line->update($after);
            $this->trail->line('banking.line.updated', $line, $user, $changes, $data['reason'] ?? null);
        });

        return $line->refresh();
    }

    /** Hand-entered or imported lines; transfers go with their transfer. The deleted values stay on the trail. */
    public function deleteTransaction(User $user, BankTransaction $line, ?string $reason = null): void
    {
        $this->access->authorize($user, $line->account, 'erp.banking.manage');
        if ($line->transfer_id) {
            throw ValidationException::withMessages(['transaction' => 'This line is part of a transfer. Delete the transfer to remove both sides.']);
        }
        if ($line->reconciled_at !== null) {
            throw ValidationException::withMessages(['transaction' => 'This line is reconciled. Undo the reconciliation before deleting it.']);
        }
        DB::transaction(function () use ($user, $line, $reason): void {
            $this->trail->line('banking.line.deleted', $line, $user, BankingAudit::diff(BankingAudit::lineValues($line), array_fill_keys(array_keys(BankingAudit::LINE_FIELDS), null)), $reason);
            $line->delete();
        });
    }

    /**
     * Moves money between two accounts. Between different companies this only
     * runs for an approved fund request (FundRequestService passes approved).
     */
    public function transfer(User $user, array $data, bool $approved = false): BankTransfer
    {
        $from = BankAccount::query()->with('company:id,name')->findOrFail($data['from_account_id']);
        $to = BankAccount::query()->with('company:id,name')->findOrFail($data['to_account_id']);
        $this->access->authorize($user, $from, 'erp.banking.manage');
        $this->access->authorize($user, $to, 'erp.banking.manage');
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_account_id' => 'Choose a different account to transfer to.']);
        }
        if ($from->status !== 'active' || $to->status !== 'active') {
            throw ValidationException::withMessages(['from_account_id' => 'Both accounts must be active.']);
        }
        if (! $approved && (int) $from->company_id !== (int) $to->company_id) {
            throw ValidationException::withMessages(['to_account_id' => 'Moving money to another company needs a fund request approved by '.$from->company->name.'.']);
        }
        $amount = Money::cents($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }

        return DB::transaction(function () use ($user, $data, $from, $to, $amount) {
            $transfer = BankTransfer::query()->create([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'transfer_date' => $data['transfer_date'],
                'amount' => Money::decimal($amount),
                'description' => $data['description'] ?? null,
                'reference' => $data['reference'] ?? null,
                'created_by' => $user->id,
            ]);
            $note = filled($data['description'] ?? null) ? ' · '.$data['description'] : '';

            foreach ([[$from, $to, 'debit', 'Transfer out', 'to'], [$to, $from, 'credit', 'Transfer in', 'from']] as [$account, $other, $side, $type, $word]) {
                BankTransaction::query()->create([
                    'account_id' => $account->id,
                    'transaction_date' => $data['transfer_date'],
                    'sequence' => $account->nextSequence(),
                    'type' => $type,
                    'description' => "Transfer {$word} {$other->company->name} ({$other->account_number}){$note}",
                    'reference' => $data['reference'] ?? null,
                    'debit' => Money::decimal($side === 'debit' ? $amount : 0),
                    'credit' => Money::decimal($side === 'credit' ? $amount : 0),
                    'transfer_id' => $transfer->id,
                    'created_by' => $user->id,
                ]);
            }
            $this->trail->transfer('banking.transfer.created', $transfer, $user);

            return $transfer;
        });
    }

    /**
     * Changes a transfer's date, amount, description or reference on both
     * statements at once. A transfer paid out for a fund request keeps the
     * approved amount.
     */
    public function updateTransfer(User $user, BankTransfer $transfer, array $data): BankTransfer
    {
        $transfer->load(['fromAccount.company:id,name', 'toAccount.company:id,name']);
        $this->access->authorize($user, $transfer->fromAccount, 'erp.banking.manage');
        $this->access->authorize($user, $transfer->toAccount, 'erp.banking.manage');
        $amount = Money::cents($data['amount']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }

        $before = [
            'transfer_date' => $transfer->transfer_date->toDateString(),
            'amount' => Money::decimal(Money::cents($transfer->amount)),
            'description' => $transfer->description,
            'reference' => $transfer->reference,
        ];
        $after = [
            'transfer_date' => substr((string) $data['transfer_date'], 0, 10),
            'amount' => Money::decimal($amount),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null,
        ];
        $changes = BankingAudit::diff($before, $after);
        if ($changes === []) {
            throw ValidationException::withMessages(['transfer' => 'Nothing was changed.']);
        }
        if (isset($changes['amount']) && FundRequest::query()->where('transfer_id', $transfer->id)->exists()) {
            throw ValidationException::withMessages(['amount' => 'This transfer paid an approved fund request, so its amount cannot change. Delete the transfer and pay the request again instead.']);
        }

        DB::transaction(function () use ($user, $transfer, $after, $changes, $amount, $data): void {
            $transfer->update($after);
            $note = filled($after['description']) ? ' · '.$after['description'] : '';
            foreach ($transfer->transactions()->get() as $line) {
                $isOut = (int) $line->account_id === (int) $transfer->from_account_id;
                $other = $isOut ? $transfer->toAccount : $transfer->fromAccount;
                $line->update([
                    'transaction_date' => $after['transfer_date'],
                    'description' => 'Transfer '.($isOut ? 'to' : 'from')." {$other->company->name} ({$other->account_number}){$note}",
                    'reference' => $after['reference'],
                    'debit' => Money::decimal($isOut ? $amount : 0),
                    'credit' => Money::decimal($isOut ? 0 : $amount),
                ]);
            }
            $this->trail->transfer('banking.transfer.updated', $transfer, $user, $changes, $data['reason'] ?? null);
        });

        return $transfer->refresh();
    }

    public function deleteTransfer(User $user, BankTransfer $transfer): void
    {
        $this->access->authorize($user, $transfer->fromAccount, 'erp.banking.manage');
        $this->access->authorize($user, $transfer->toAccount, 'erp.banking.manage');
        DB::transaction(function () use ($transfer, $user): void {
            $this->trail->transfer('banking.transfer.deleted', $transfer, $user);
            // An approved request whose transfer is removed goes back to waiting for its transfer.
            FundRequest::query()->where('transfer_id', $transfer->id)->update([
                'status' => FundRequest::APPROVED, 'transfer_id' => null, 'transferred_by' => null, 'transferred_at' => null,
            ]);
            $transfer->transactions()->delete();
            $transfer->delete();
        });
    }

    public function nextAccountNumber(): string
    {
        $max = BankAccount::query()->pluck('account_number')->filter(fn ($n) => ctype_digit((string) $n))->map(fn ($n) => (int) $n)->max();

        return (string) (($max ?? 100100) + 1);
    }

    private function assertCompany(User $user, int $companyId): void
    {
        if (! in_array($companyId, $this->access->companyIds($user, 'erp.banking.manage'), true)) {
            throw ValidationException::withMessages(['company_id' => 'Choose a company you manage banking for.']);
        }
    }
}
