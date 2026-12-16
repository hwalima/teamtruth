<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\LedgerAccountResolver;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Hrm\Models\PayrollSetting;
use App\Modules\Hrm\Models\PayRun;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Joins Salaries owed to payroll and the books: an approved pay run's net pay becomes
 * what each person is owed, and a payment made from a cash or bank account is posted
 * against Net salaries payable.
 */
class WagePayrollService
{
    public function __construct(private AuditLogService $audit) {}

    /**
     * Adds each payslip's net pay to what that person is owed. Runs once per payslip,
     * so approving again never counts it twice. Only runs in the company's own currency
     * feed the register, which is kept in that currency.
     *
     * @return array{people: int, total: float, skipped: string|null}
     */
    public function addPayRun(PayRun $run, ?User $actor = null): array
    {
        $company = Company::query()->findOrFail($run->company_id);
        if (strtoupper((string) $run->currency_code) !== strtoupper((string) $company->default_currency)) {
            return ['people' => 0, 'total' => 0.0, 'skipped' => 'Pay runs in '.$run->currency_code.' are not added to Salaries owed, which is kept in '.$company->default_currency.'.'];
        }

        return DB::transaction(function () use ($run, $company, $actor) {
            $label = $run->period->format('M Y');
            $date = $run->period->copy()->endOfMonth()->toDateString();
            $done = WageEntry::query()->where('company_id', $company->id)->whereNotNull('payslip_id')
                ->whereIn('payslip_id', $run->payslips()->pluck('id'))->pluck('payslip_id')->flip();
            $people = 0;
            $total = 0.0;

            $run->payslips()->with('employee.department')->get()->each(function (Payslip $payslip) use ($company, $actor, $run, $label, $date, $done, &$people, &$total) {
                $net = round((float) $payslip->net, 2);
                if ($net <= 0 || $done->has($payslip->id) || ! $payslip->employee) {
                    return;
                }
                $account = $this->accountFor($company, $payslip);
                $account->entries()->create([
                    'company_id' => $company->id,
                    'kind' => WageEntry::OWED,
                    'entry_date' => $date,
                    'period_label' => $label,
                    'amount' => $net,
                    'source' => WageEntry::SOURCE_PAYROLL,
                    'payslip_id' => $payslip->id,
                    'reference' => $run->number,
                    'created_by' => $actor?->id,
                ]);
                $people++;
                $total += $net;
            });

            $summary = ['people' => $people, 'total' => round($total, 2), 'skipped' => null];
            if ($people > 0) {
                $this->audit->record($company, 'hrm.wages.pay_run_added', $run, metadata: $summary + ['run' => $run->number], actor: $actor);
            }

            return $summary;
        });
    }

    /** The person's line on the register, made from their employee record when they have none. */
    private function accountFor(Company $company, Payslip $payslip): WageAccount
    {
        $employee = $payslip->employee;
        $account = WageAccount::query()->where('company_id', $company->id)->where('employee_id', $employee->id)->first();
        if ($account) {
            return $account;
        }

        $codeTaken = $employee->employee_number
            && WageAccount::query()->where('company_id', $company->id)->where('code', $employee->employee_number)->exists();

        return WageAccount::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'code' => $codeTaken ? null : $employee->employee_number,
            // The register writes names surname first.
            'name' => trim(implode(' ', array_filter([$employee->last_name, $employee->first_name, $employee->middle_name]))),
            'employer' => $company->name,
            'department' => $employee->department?->name,
        ]);
    }

    /** Cash and bank accounts a salary payment can come from. */
    public function payingAccounts(Company $company): Collection
    {
        $accounts = AccountingAccount::query()->where('company_id', $company->id)->where('account_type', 'asset')
            ->where('is_active', true)->where('is_group', false)->orderBy('code')->get(['id', 'code', 'name']);
        $cash = $accounts->filter(fn (AccountingAccount $a) => in_array($a->code, ['1000', '1010'], true)
            || preg_match('/cash|bank|petty|wallet|mobile money/i', (string) $a->name));

        return $cash->values();
    }

    /** Why payments cannot be posted to the books yet, or null when they can. */
    public function cannotPost(Company $company): ?string
    {
        if (! PayrollSetting::current()->net_pay_account_id) {
            return 'Choose the "Net salaries payable" account under Payroll setup first.';
        }

        return null;
    }

    /** Posts a payment: Net salaries payable down, the cash or bank account down. */
    public function post(WageEntry $entry, User $actor): void
    {
        if ($entry->kind !== WageEntry::PAID || ! $entry->paid_from_account_id || $entry->journal_entry_id) {
            return;
        }
        $company = Company::query()->findOrFail($entry->company_id);
        if ($reason = $this->cannotPost($company)) {
            throw ValidationException::withMessages(['paid_from_account_id' => $reason]);
        }
        $entry->loadMissing('account');
        $amount = number_format((float) $entry->amount, 4, '.', '');
        $description = 'Salary payment · '.$entry->account->name;

        $journal = app(AccountingPostingService::class)->postSourceEntry($actor, $entry, [
            'journal_id' => app(LedgerAccountResolver::class)->paymentJournal($company, null)->id,
            'entry_date' => $entry->entry_date->toDateString(),
            'currency_code' => $company->default_currency,
            'description' => $description,
            'reference' => $entry->reference ?: $entry->period_label,
        ], [
            ['account_id' => PayrollSetting::current()->net_pay_account_id, 'debit' => $amount, 'credit' => '0.0000', 'description' => $description],
            ['account_id' => $entry->paid_from_account_id, 'debit' => '0.0000', 'credit' => $amount, 'description' => $description],
        ]);
        $entry->forceFill(['journal_entry_id' => $journal->id])->save();
    }

    /** Undoes a posted payment with a reversing entry dated today. */
    public function reverse(WageEntry $entry, User $actor): void
    {
        if (! $entry->journal_entry_id || ! $entry->journalEntry) {
            return;
        }
        app(AccountingPostingService::class)->reverseEntry($entry->journalEntry, $actor, now()->toDateString());
        $entry->forceFill(['journal_entry_id' => null])->save();
    }
}
