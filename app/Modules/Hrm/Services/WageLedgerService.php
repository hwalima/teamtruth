<?php

namespace App\Modules\Hrm\Services;

use App\Modules\Core\Models\Company;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Balances and statements for salaries owed: per person, per department and per employer. */
class WageLedgerService
{
    public const NO_DEPARTMENT = 'No department';

    public const NO_EMPLOYER = 'No employer';

    public const CURRENT = 'current';

    public const TERMINATED = 'terminated';

    /**
     * People with what each was owed, has been paid, and still is owed.
     *
     * The register is two lists: current staff, and people whose employee record is
     * terminated. Someone terminated while still owed moves to the terminated list and is
     * paid from there. Leave the list out to cover both.
     */
    public function accounts(Company $company, array $filters = []): Builder
    {
        $sum = fn (string $kind) => fn ($query) => $query->where('kind', $kind);
        $terminated = fn ($q) => $q->where('status', EmployeeStatus::Terminated->value);

        return WageAccount::query()
            ->where('company_id', $company->id)
            ->with(['employee' => fn ($q) => $q->select(['id', 'status', 'termination_date'])])
            ->when(($filters['list'] ?? null) === self::TERMINATED, fn (Builder $q) => $q->whereHas('employee', $terminated))
            ->when(($filters['list'] ?? null) === self::CURRENT, fn (Builder $q) => $q->whereDoesntHave('employee', $terminated))
            ->when($filters['employer'] ?? null, fn (Builder $q, $employer) => $this->whereGroup($q, 'employer', $employer, self::NO_EMPLOYER))
            ->when($filters['department'] ?? null, fn (Builder $q, $department) => $this->whereGroup($q, 'department', $department, self::NO_DEPARTMENT))
            ->when(trim((string) ($filters['search'] ?? '')) !== '', function (Builder $q) use ($filters) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search'])).'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('aliases', 'like', $term));
            })
            ->withSum(['entries as owed_total' => $sum(WageEntry::OWED)], 'amount')
            ->withSum(['entries as paid_total' => $sum(WageEntry::PAID)], 'amount')
            ->withMax(['entries as last_paid_on' => $sum(WageEntry::PAID)], 'entry_date');
    }

    /** @return array{id: int, code: ?string, name: string, employer: ?string, department: ?string, owed: float, paid: float, balance: float, last_paid_on: ?string, terminated_on: ?string, terminated: bool} */
    public function row(WageAccount $account): array
    {
        $owed = round((float) $account->owed_total, 2);
        $paid = round((float) $account->paid_total, 2);

        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'employer' => $account->employer,
            'department' => $account->department,
            'owed' => $owed,
            'paid' => $paid,
            'balance' => round($owed - $paid, 2),
            'last_paid_on' => $account->last_paid_on ? substr((string) $account->last_paid_on, 0, 10) : null,
            'terminated_on' => $this->terminatedOn($account),
            'terminated' => $this->isTerminated($account),
        ];
    }

    public function isTerminated(WageAccount $account): bool
    {
        return $account->employee?->status === EmployeeStatus::Terminated;
    }

    private function terminatedOn(WageAccount $account): ?string
    {
        return $this->isTerminated($account) ? $account->employee->termination_date?->toDateString() : null;
    }

    /**
     * Totals per department or per employer.
     *
     * @return Collection<int, array{name: string, people: int, owing: int, owed: float, paid: float, balance: float, last_paid_on: ?string}>
     */
    public function groups(Company $company, string $by, array $filters = []): Collection
    {
        $empty = $by === 'employer' ? self::NO_EMPLOYER : self::NO_DEPARTMENT;

        return $this->accounts($company, $filters)->get()
            ->map(fn (WageAccount $account) => $this->row($account))
            ->groupBy(fn (array $row) => $row[$by] ?: $empty)
            ->map(fn (Collection $rows, string $name) => [
                'name' => $name,
                'people' => $rows->count(),
                'owing' => $rows->where('balance', '>', 0.004)->count(),
                'owed' => round($rows->sum('owed'), 2),
                'paid' => round($rows->sum('paid'), 2),
                'balance' => round($rows->sum('balance'), 2),
                'last_paid_on' => $rows->pluck('last_paid_on')->filter()->max(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * A statement: every amount owed and paid in date order with the running balance.
     * For a department or employer, entries on the same day for the same period are
     * added together, with the number of people.
     *
     * @return array{lines: list<array{date: string, description: string, owed: float, paid: float, balance: float, people: int, entry_id: ?int, manual: bool}>, owed: float, paid: float, balance: float}
     */
    public function statement(Company $company, Collection $accountIds, bool $perPerson): array
    {
        $entries = WageEntry::query()
            ->when($perPerson, fn ($q) => $q->with(['paidFrom:id,code,name', 'journalEntry:id,document_number']))
            ->where('company_id', $company->id)
            ->whereIn('wage_account_id', $accountIds)
            ->orderBy('entry_date')
            ->orderByRaw("case when kind = 'owed' then 0 else 1 end")
            ->orderBy('id')
            ->get();

        $lines = $perPerson
            ? $entries->map(fn (WageEntry $entry) => [
                'date' => $entry->entry_date->toDateString(),
                'description' => $this->describe($entry),
                'kind' => $entry->kind,
                'amount' => (float) $entry->amount,
                'people' => 1,
                'entry_id' => $entry->id,
                'manual' => $entry->source === WageEntry::SOURCE_MANUAL,
                'entry' => [
                    'kind' => $entry->kind,
                    'date' => $entry->entry_date->toDateString(),
                    'amount' => round((float) $entry->amount, 2),
                    'period_label' => $entry->period_label,
                    'reference' => $entry->reference,
                    'notes' => $entry->notes,
                    'source' => $entry->source,
                    'paid_from_account_id' => $entry->paid_from_account_id,
                    'paid_from' => $entry->paidFrom ? trim($entry->paidFrom->code.' '.$entry->paidFrom->name) : null,
                    'journal' => $entry->journalEntry?->document_number,
                ],
            ])
            : $entries->groupBy(fn (WageEntry $entry) => implode('|', [$entry->entry_date->toDateString(), $entry->kind, $entry->period_label, $entry->department]))
                ->map(fn (Collection $group) => [
                    'date' => $group->first()->entry_date->toDateString(),
                    'description' => $this->describe($group->first()),
                    'kind' => $group->first()->kind,
                    'amount' => round((float) $group->sum('amount'), 2),
                    'people' => $group->pluck('wage_account_id')->unique()->count(),
                    'entry_id' => null,
                    'manual' => false,
                    'entry' => null,
                ])->values();

        $balance = 0.0;
        $rows = [];
        foreach ($lines as $line) {
            $owed = $line['kind'] === WageEntry::OWED ? $line['amount'] : 0.0;
            $paid = $line['kind'] === WageEntry::PAID ? $line['amount'] : 0.0;
            $balance = round($balance + $owed - $paid, 2);
            $rows[] = ['date' => $line['date'], 'description' => $line['description'], 'owed' => $owed, 'paid' => $paid, 'balance' => $balance,
                'people' => $line['people'], 'entry_id' => $line['entry_id'], 'manual' => $line['manual'], 'entry' => $line['entry']];
        }

        $owed = round((float) $entries->where('kind', WageEntry::OWED)->sum('amount'), 2);
        $paid = round((float) $entries->where('kind', WageEntry::PAID)->sum('amount'), 2);

        return ['lines' => $rows, 'owed' => $owed, 'paid' => $paid, 'balance' => round($owed - $paid, 2)];
    }

    /**
     * The latest payment rounds: each payment date with how many people were paid and how much,
     * among the people these filters select.
     *
     * @return list<array{date: string, people: int, amount: float}>
     */
    public function paymentRounds(Company $company, array $filters = [], int $limit = 8): array
    {
        $ids = $this->accounts($company, $filters)->pluck('id');

        return WageEntry::query()
            ->where('company_id', $company->id)
            ->where('kind', WageEntry::PAID)
            ->whereIn('wage_account_id', $ids)
            ->selectRaw('entry_date, count(distinct wage_account_id) as people, sum(amount) as amount')
            ->groupBy('entry_date')
            ->orderByDesc('entry_date')
            ->limit($limit)
            ->get()
            ->map(fn (WageEntry $round) => [
                'date' => substr((string) $round->getRawOriginal('entry_date'), 0, 10),
                'people' => (int) $round->people,
                'amount' => round((float) $round->amount, 2),
            ])
            ->reverse()
            ->values()
            ->all();
    }

    /** @return list<string> */
    public function employers(Company $company): array
    {
        return $this->distinct($company, 'employer', self::NO_EMPLOYER);
    }

    /** @return list<string> */
    public function departments(Company $company): array
    {
        return $this->distinct($company, 'department', self::NO_DEPARTMENT);
    }

    private function describe(WageEntry $entry): string
    {
        if ($entry->kind === WageEntry::OWED) {
            return (filled($entry->period_label) ? 'Owed for '.$entry->period_label : 'Owed').($entry->reference ? ' · '.$entry->reference : '');
        }
        $parts = ['Paid'];
        if (filled($entry->period_label) && $entry->period_label !== $entry->entry_date->format('j M Y')) {
            $parts[] = '('.$entry->period_label.')';
        }
        if ($entry->department) {
            $parts[] = '· '.$entry->department;
        }
        if ($entry->reference) {
            $parts[] = '· '.$entry->reference;
        }

        return implode(' ', $parts);
    }

    private function whereGroup(Builder $query, string $column, string $value, string $empty): Builder
    {
        return $value === $empty
            ? $query->where(fn (Builder $q) => $q->whereNull($column)->orWhere($column, ''))
            : $query->where($column, $value);
    }

    /** @return list<string> */
    private function distinct(Company $company, string $column, string $empty): array
    {
        $values = WageAccount::query()->where('company_id', $company->id)->distinct()->orderBy($column)->pluck($column)
            ->map(fn ($value) => $value ?: $empty)->unique()->values();

        return $values->all();
    }
}
