<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Creditor;
use App\Modules\Accounting\Models\CreditorEntry;
use App\Modules\Accounting\Models\CreditorInstalment;
use App\Modules\Core\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out where each creditor stands: owed, paid, balance, which instalments are paid,
 * part-paid or overdue, the arrears, and when the next payment falls due.
 */
class CreditorLedgerService
{
    /** Group heading for unpaid supplier bills from Purchases. */
    public const SUPPLIER_BILLS = 'Supplier bills (Purchases)';

    /** @param  array{search?: string, category?: string, status?: string}  $filters */
    public function query(Company $company, array $filters = []): Builder
    {
        $sum = fn (string $kind) => fn ($q) => $q->where('kind', $kind);

        return Creditor::query()
            ->where('company_id', $company->id)
            ->with(['instalments', 'vendor:id,code,name'])
            ->when(trim((string) ($filters['search'] ?? '')) !== '', function (Builder $q) use ($filters) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search'])).'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $term)->orWhere('service', 'like', $term)
                    ->orWhere('project', 'like', $term)->orWhere('notes', 'like', $term));
            })
            ->when($filters['category'] ?? null, fn (Builder $q, $category) => $q->where('category', $category))
            ->withSum(['entries as owed_total' => $sum(CreditorEntry::OWED)], 'amount')
            ->withSum(['entries as paid_total' => $sum(CreditorEntry::PAID)], 'amount')
            ->withMax(['entries as last_paid_on' => $sum(CreditorEntry::PAID)], 'entry_date')
            ->orderBy('name');
    }

    /**
     * Where one creditor stands. Payments are applied to instalments oldest first.
     *
     * @return array<string, mixed>
     */
    public function row(Creditor $creditor, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $owed = round((float) ($creditor->owed_total ?? $creditor->entries()->where('kind', CreditorEntry::OWED)->sum('amount')), 2);
        $paid = round((float) ($creditor->paid_total ?? $creditor->entries()->where('kind', CreditorEntry::PAID)->sum('amount')), 2);
        $balance = round($owed - $paid, 2);
        $schedule = $this->schedule($creditor->instalments, $paid, $today);
        $dueByNow = round($creditor->instalments->filter(fn (CreditorInstalment $i) => $i->due_date->lte($today))->sum('amount'), 2);
        $arrears = $schedule === [] ? 0.0 : max(0.0, round($dueByNow - $paid, 2));
        $next = collect($schedule)->first(fn ($i) => $i['status'] !== 'paid');
        $nextDue = $next['due_date'] ?? $creditor->due_date?->toDateString();

        if ($balance <= 0) {
            $status = 'settled';
        } elseif ($schedule !== []) {
            $status = $arrears > 0 ? 'overdue' : 'on_track';
        } elseif ($creditor->due_date) {
            $status = $creditor->due_date->lt($today) ? 'overdue' : 'due';
        } else {
            $status = 'open';
        }

        return [
            'id' => $creditor->id,
            'name' => $creditor->name,
            'category' => $creditor->category,
            'service' => $creditor->service,
            'project' => $creditor->project,
            'service_dates' => $creditor->service_dates,
            'currency' => $creditor->currency_code,
            'vendor' => $creditor->vendor ? ['id' => $creditor->vendor->id, 'name' => $creditor->vendor->name] : null,
            'owed' => $owed,
            'paid' => $paid,
            'balance' => $balance,
            'arrears' => $arrears,
            'next_due' => $balance > 0 ? $nextDue : null,
            'next_amount' => $balance > 0 && $next ? $next['outstanding'] : null,
            'instalments' => count($schedule),
            'instalments_left' => collect($schedule)->where('status', '!=', 'paid')->count(),
            'status' => $status,
            'notes' => $creditor->notes,
            'last_paid_on' => $creditor->last_paid_on ? substr((string) $creditor->last_paid_on, 0, 10) : null,
            'bills' => false,
        ];
    }

    /**
     * Each instalment with what has been put towards it, oldest first.
     *
     * @return list<array{number: int, due_date: string, amount: float, paid: float, outstanding: float, balance_after: float, status: string}>
     */
    public function schedule(Collection $instalments, float $paid, CarbonImmutable $today): array
    {
        $left = $paid;
        $remaining = round($instalments->sum('amount'), 2);

        return $instalments->sortBy('number')->values()->map(function (CreditorInstalment $instalment) use (&$left, &$remaining, $today) {
            $amount = round((float) $instalment->amount, 2);
            $applied = round(min($amount, max(0.0, $left)), 2);
            $left = round($left - $applied, 2);
            $remaining = round($remaining - $amount, 2);
            $overdue = $instalment->due_date->lt($today);
            $status = match (true) {
                $applied >= $amount => 'paid',
                $applied > 0 => $overdue ? 'part_paid_overdue' : 'part_paid',
                $overdue => 'overdue',
                $instalment->due_date->lte($today->addDays(30)) => 'due_soon',
                default => 'upcoming',
            };

            return [
                'number' => (int) $instalment->number,
                'due_date' => $instalment->due_date->toDateString(),
                'amount' => $amount,
                'paid' => $applied,
                'outstanding' => round($amount - $applied, 2),
                'balance_after' => max(0.0, $remaining),
                'status' => $status,
            ];
        })->all();
    }

    /**
     * Equal monthly instalments from the first due date; the last one absorbs the rounding so
     * they add up to the total exactly. A due day past the end of a month falls on its last day.
     *
     * @return list<array{number: int, due_date: string, amount: float}>
     */
    public function plan(float $total, int $count, string $firstDue): array
    {
        $first = CarbonImmutable::parse($firstDue);
        $each = round($total / $count, 2);
        $plan = [];
        for ($n = 0; $n < $count; $n++) {
            $month = $first->startOfMonth()->addMonthsNoOverflow($n);
            $plan[] = [
                'number' => $n + 1,
                'due_date' => $month->setDay(min($first->day, $month->daysInMonth))->toDateString(),
                'amount' => $n === $count - 1 ? round($total - $each * ($count - 1), 2) : $each,
            ];
        }

        return $plan;
    }

    /** Replaces a creditor's instalment plan. */
    public function savePlan(Creditor $creditor, array $plan): void
    {
        DB::transaction(function () use ($creditor, $plan) {
            $creditor->instalments()->delete();
            foreach ($plan as $instalment) {
                $creditor->instalments()->create(['company_id' => $creditor->company_id] + $instalment);
            }
        });
        $creditor->unsetRelation('instalments');
    }

    /**
     * Unpaid supplier bills from Purchases, one line per supplier, so the list shows
     * everything owed in one place.
     *
     * @return list<array<string, mixed>>
     */
    public function supplierBills(Company $company, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        return DB::table('purchase_bills as bills')
            ->join('purchase_vendors as vendors', 'vendors.id', '=', 'bills.vendor_id')
            ->where('bills.company_id', $company->id)
            ->whereIn('bills.status', ['approved', 'partially_paid'])
            ->where('bills.amount_residual', '>', 0)
            ->groupBy('vendors.id', 'vendors.name', 'bills.currency_code')
            ->orderBy('vendors.name')
            ->get([
                'vendors.id', 'vendors.name', 'bills.currency_code',
                DB::raw('count(*) as bill_count'), DB::raw('sum(bills.total_amount) as owed'),
                DB::raw('sum(bills.amount_paid) as paid'), DB::raw('sum(bills.amount_residual) as balance'),
                DB::raw('min(bills.due_date) as next_due'),
            ])
            ->map(function ($row) use ($today) {
                $nextDue = $row->next_due ? substr((string) $row->next_due, 0, 10) : null;

                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'category' => self::SUPPLIER_BILLS,
                    'service' => $row->bill_count.' unpaid '.($row->bill_count == 1 ? 'bill' : 'bills'),
                    'project' => null,
                    'service_dates' => null,
                    'currency' => $row->currency_code,
                    'vendor' => ['id' => (int) $row->id, 'name' => $row->name],
                    'owed' => round((float) $row->owed, 2),
                    'paid' => round((float) $row->paid, 2),
                    'balance' => round((float) $row->balance, 2),
                    'arrears' => 0.0,
                    'next_due' => $nextDue,
                    'next_amount' => null,
                    'instalments' => 0,
                    'instalments_left' => 0,
                    'status' => $nextDue && $nextDue < $today->toDateString() ? 'overdue' : ($nextDue ? 'due' : 'open'),
                    'notes' => null,
                    'last_paid_on' => null,
                    'bills' => true,
                ];
            })->all();
    }

    /**
     * Rows grouped under their headings, suggested groups first, with totals in the
     * company currency (other currencies are totalled on their own).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return list<array{name: string, rows: list<array<string, mixed>>, totals: array<string, array{owed: float, paid: float, balance: float, arrears: float}>}>
     */
    public function grouped(Collection $rows): array
    {
        $order = array_flip([...Creditor::CATEGORIES, self::SUPPLIER_BILLS]);

        return $rows->groupBy('category')
            ->sortBy(fn ($group, $name) => [$order[$name] ?? 50, $name])
            ->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'rows' => $group->values()->all(),
                'totals' => $this->totals($group),
            ])->values()->all();
    }

    /** @return array<string, array{owed: float, paid: float, balance: float, arrears: float, count: int}> */
    public function totals(Collection $rows): array
    {
        return $rows->groupBy('currency')->map(fn (Collection $rows) => [
            'owed' => round($rows->sum('owed'), 2),
            'paid' => round($rows->sum('paid'), 2),
            'balance' => round($rows->sum('balance'), 2),
            'arrears' => round($rows->sum('arrears'), 2),
            'count' => $rows->count(),
        ])->all();
    }

    /**
     * A creditor's statement: every amount owed and paid in date order with a running balance.
     *
     * @return list<array{id: int, date: string, kind: string, description: string, owed: float, paid: float, balance: float, reference: ?string, notes: ?string, source: string}>
     */
    public function statement(Creditor $creditor): array
    {
        $balance = 0.0;

        return $creditor->entries()->orderBy('entry_date')->orderByRaw("case when kind = 'owed' then 0 else 1 end")->orderBy('id')->get()
            ->map(function (CreditorEntry $entry) use (&$balance) {
                $owed = $entry->kind === CreditorEntry::OWED ? round((float) $entry->amount, 2) : 0.0;
                $paid = $entry->kind === CreditorEntry::PAID ? round((float) $entry->amount, 2) : 0.0;
                $balance = round($balance + $owed - $paid, 2);

                return [
                    'id' => $entry->id,
                    'date' => $entry->entry_date->toDateString(),
                    'kind' => $entry->kind,
                    'description' => $entry->kind === CreditorEntry::OWED ? ($entry->notes ?: 'Amount owed') : ($entry->notes ?: 'Payment'),
                    'owed' => $owed,
                    'paid' => $paid,
                    'balance' => $balance,
                    'amount' => round((float) $entry->amount, 2),
                    'reference' => $entry->reference,
                    'notes' => $entry->notes,
                    'source' => $entry->source,
                ];
            })->all();
    }

    /** Records an amount owed or paid. */
    public function record(Creditor $creditor, User $actor, array $data, string $source = CreditorEntry::SOURCE_MANUAL): CreditorEntry
    {
        return $creditor->entries()->create([
            'company_id' => $creditor->company_id,
            'kind' => $data['kind'],
            'entry_date' => $data['entry_date'],
            'amount' => round((float) $data['amount'], 2),
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'source' => $source,
            'created_by' => $actor->id,
        ]);
    }
}
