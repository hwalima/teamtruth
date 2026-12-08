<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\AssetDepreciation;
use App\Modules\Accounting\Models\DepreciationRun;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\SequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fixed asset register: buying an asset, charging depreciation month by month, and
 * selling or writing it off. Every money movement is a posted journal entry.
 *
 * Depreciation is monthly and starts in the month of the asset's start date. No
 * depreciation is charged in the month an asset is disposed of.
 */
class FixedAssetService
{
    public const METHODS = ['straight_line', 'reducing_balance'];

    public function saveCategory(Company $company, User $actor, array $data, ?AssetCategory $category = null): AssetCategory
    {
        $this->assertMethod($data);
        $category ??= new AssetCategory(['company_id' => $company->id]);
        $category->fill([
            'name' => $data['name'],
            'asset_account_id' => $data['asset_account_id'],
            'depreciation_account_id' => $data['depreciation_account_id'],
            'expense_account_id' => $data['expense_account_id'],
            'method' => $data['method'],
            'useful_life_months' => $data['method'] === 'straight_line' ? (int) $data['useful_life_months'] : null,
            'annual_rate' => $data['method'] === 'reducing_balance' ? $data['annual_rate'] : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();

        app(AuditLogService::class)->record($company, 'accounting.asset_category.saved', $category,
            changes: ['after' => $category->only(['name', 'method', 'useful_life_months', 'annual_rate', 'is_active'])], actor: $actor);

        return $category;
    }

    /**
     * Add an asset to the register. With a credit account the purchase is posted
     * (debit the category's asset account); without one the cost is taken to be in
     * the books already, for example from a vendor bill or opening balances.
     */
    public function register(Company $company, User $actor, array $data): FixedAsset
    {
        $this->assertMethod($data);
        $cost = $this->dec($data['cost']);
        $residual = $this->dec($data['residual_value'] ?? '0');
        $opening = $this->dec($data['opening_depreciation'] ?? '0');
        if (bccomp($residual, $cost, 4) >= 0) {
            throw ValidationException::withMessages(['residual_value' => __('The residual value must be less than the cost.')]);
        }
        if (bccomp($opening, bcsub($cost, $residual, 4), 4) > 0) {
            throw ValidationException::withMessages(['opening_depreciation' => __('Depreciation so far cannot be more than the cost less the residual value.')]);
        }
        $startsOn = $data['depreciation_starts_on'] ?? $data['acquired_on'];
        if ($startsOn < $data['acquired_on']) {
            throw ValidationException::withMessages(['depreciation_starts_on' => __('Depreciation cannot start before the asset was acquired.')]);
        }

        return DB::transaction(function () use ($company, $actor, $data, $cost, $residual, $opening, $startsOn): FixedAsset {
            $category = AssetCategory::query()->findOrFail($data['category_id']);
            $asset = FixedAsset::query()->create([
                'company_id' => $company->id,
                'category_id' => $category->id,
                'code' => app(SequenceService::class)->next($company, 'fixed_asset', $company->code.'/FA/', 1, 4),
                'name' => $data['name'],
                'serial_number' => $data['serial_number'] ?? null,
                'location' => $data['location'] ?? null,
                'acquired_on' => $data['acquired_on'],
                'cost' => $cost,
                'residual_value' => $residual,
                'method' => $data['method'],
                'useful_life_months' => $data['method'] === 'straight_line' ? (int) $data['useful_life_months'] : null,
                'annual_rate' => $data['method'] === 'reducing_balance' ? $data['annual_rate'] : null,
                'depreciation_starts_on' => $startsOn,
                'opening_depreciation' => $opening,
                'accumulated_depreciation' => $opening,
                'status' => 'active',
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            if (! empty($data['credit_account_id'])) {
                $entry = app(AccountingPostingService::class)->postSourceEntry($actor, $asset, [
                    'journal_id' => $this->journalId($company),
                    'entry_date' => $data['acquired_on'],
                    'currency_code' => $company->default_currency,
                    'description' => 'Fixed asset acquired: '.$asset->code.' '.$asset->name,
                    'reference' => $asset->code,
                ], [
                    ['account_id' => $category->asset_account_id, 'debit' => $cost, 'credit' => '0', 'description' => $asset->name],
                    ['account_id' => (int) $data['credit_account_id'], 'debit' => '0', 'credit' => $cost, 'description' => $asset->name],
                ]);
                $asset->update(['acquisition_entry_id' => $entry->id]);
            }

            app(AuditLogService::class)->record($company, 'accounting.fixed_asset.registered', $asset, changes: ['after' => [
                'code' => $asset->code, 'name' => $asset->name, 'cost' => $cost, 'method' => $asset->method,
                'opening_depreciation' => $opening, 'acquisition_entry_id' => $asset->acquisition_entry_id,
            ]], actor: $actor);

            return $asset;
        });
    }

    /** Name, serial number, location and notes can change; the money cannot once it is on the books. */
    public function updateDetails(Company $company, User $actor, FixedAsset $asset, array $data): void
    {
        $asset->update([
            'name' => $data['name'],
            'serial_number' => $data['serial_number'] ?? null,
            'location' => $data['location'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        app(AuditLogService::class)->record($company, 'accounting.fixed_asset.updated', $asset,
            changes: ['after' => $asset->only(['name', 'serial_number', 'location'])], actor: $actor);
    }

    /**
     * What a run for the month ending $periodEnd would charge, asset by asset.
     *
     * @return Collection<int, array{asset: FixedAsset, from: CarbonImmutable, to: CarbonImmutable, months: int, amount: string}>
     */
    public function preview(Company $company, CarbonImmutable $periodEnd, bool $lock = false): Collection
    {
        $query = FixedAsset::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->whereDate('depreciation_starts_on', '<=', $periodEnd->toDateString())
            ->where(fn ($q) => $q->whereNull('depreciated_to')->orWhereDate('depreciated_to', '<', $periodEnd->toDateString()))
            ->with('category')
            ->orderBy('code');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()
            ->map(function (FixedAsset $asset) use ($periodEnd): ?array {
                $charge = $this->chargeThrough($asset, $periodEnd);

                return $charge['months'] > 0 && bccomp($charge['amount'], '0', 4) > 0 ? ['asset' => $asset, ...$charge] : null;
            })
            ->filter()
            ->values();
    }

    /** Charge depreciation for every month up to and including the given month, in one journal entry. */
    public function run(Company $company, User $actor, string $month): DepreciationRun
    {
        $periodEnd = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth()->startOfDay();

        return DB::transaction(function () use ($company, $actor, $periodEnd): DepreciationRun {
            $later = DepreciationRun::query()->where('company_id', $company->id)
                ->whereDate('period_end', '>=', $periodEnd->toDateString())->lockForUpdate()->orderByDesc('period_end')->first();
            if ($later) {
                throw ValidationException::withMessages(['month' => __('Depreciation has already been run for :month.', ['month' => $later->period_end->format('F Y')])]);
            }

            $charges = $this->preview($company, $periodEnd, true);
            if ($charges->isEmpty()) {
                throw ValidationException::withMessages(['month' => __('No asset has depreciation due up to :month.', ['month' => $periodEnd->format('F Y')])]);
            }

            $total = $charges->reduce(fn (string $sum, array $c): string => bcadd($sum, $c['amount'], 4), '0');
            $run = DepreciationRun::query()->create([
                'company_id' => $company->id,
                'period_end' => $periodEnd->toDateString(),
                'total' => $total,
                'created_by' => $actor->id,
            ]);

            $lines = [];
            foreach ($charges->groupBy(fn (array $c): int => $c['asset']->category_id) as $group) {
                $category = $group->first()['asset']->category;
                $amount = $group->reduce(fn (string $sum, array $c): string => bcadd($sum, $c['amount'], 4), '0');
                $label = 'Depreciation: '.$category->name.' to '.$periodEnd->format('M Y');
                $lines[] = ['account_id' => $category->expense_account_id, 'debit' => $amount, 'credit' => '0', 'description' => $label];
                $lines[] = ['account_id' => $category->depreciation_account_id, 'debit' => '0', 'credit' => $amount, 'description' => $label];
            }
            $entry = app(AccountingPostingService::class)->postSourceEntry($actor, $run, [
                'journal_id' => $this->journalId($company),
                'entry_date' => $periodEnd->toDateString(),
                'currency_code' => $company->default_currency,
                'description' => 'Depreciation to '.$periodEnd->format('F Y'),
                'reference' => 'DEP '.$periodEnd->format('Y-m'),
            ], $lines);
            $run->update(['journal_entry_id' => $entry->id]);

            foreach ($charges as $charge) {
                AssetDepreciation::query()->create([
                    'company_id' => $company->id,
                    'run_id' => $run->id,
                    'asset_id' => $charge['asset']->id,
                    'from_month' => $charge['from']->toDateString(),
                    'to_month' => $charge['to']->toDateString(),
                    'months' => $charge['months'],
                    'amount' => $charge['amount'],
                ]);
                $charge['asset']->update([
                    'accumulated_depreciation' => bcadd((string) $charge['asset']->accumulated_depreciation, $charge['amount'], 4),
                    'depreciated_to' => $periodEnd->toDateString(),
                ]);
            }

            app(AuditLogService::class)->record($company, 'accounting.depreciation.run', $run, changes: ['after' => [
                'period_end' => $periodEnd->toDateString(), 'total' => $total, 'assets' => $charges->count(), 'journal_entry' => $entry->document_number,
            ]], actor: $actor);

            return $run;
        });
    }

    /** Take back the most recent run: its entry is reversed and the assets go back to where they were. */
    public function undoRun(Company $company, User $actor, DepreciationRun $run): void
    {
        DB::transaction(function () use ($company, $actor, $run): void {
            $run = DepreciationRun::query()->lockForUpdate()->with(['lines.asset', 'journalEntry'])->findOrFail($run->id);
            $latest = DepreciationRun::query()->where('company_id', $company->id)->orderByDesc('period_end')->first();
            if ($latest?->id !== $run->id) {
                throw ValidationException::withMessages(['run' => __('Only the latest depreciation run can be undone.')]);
            }
            if ($run->lines->contains(fn (AssetDepreciation $line): bool => $line->asset->status !== 'active')) {
                throw ValidationException::withMessages(['run' => __('An asset in this run has since been disposed of, so the run cannot be undone.')]);
            }

            if ($run->journalEntry) {
                app(AccountingPostingService::class)->reverseEntry($run->journalEntry, $actor, $run->period_end->toDateString());
            }
            foreach ($run->lines as $line) {
                $line->asset->update([
                    'accumulated_depreciation' => bcsub((string) $line->asset->accumulated_depreciation, (string) $line->amount, 4),
                    'depreciated_to' => CarbonImmutable::parse($line->from_month)->subMonthNoOverflow()->endOfMonth()->toDateString(),
                ]);
            }
            app(AuditLogService::class)->record($company, 'accounting.depreciation.undone', $run, changes: ['before' => [
                'period_end' => $run->period_end->toDateString(), 'total' => (string) $run->total,
            ]], actor: $actor);
            $run->delete();
        });
    }

    /**
     * Sell or write off an asset. Its cost and depreciation come off the books, any money
     * received goes to the proceeds account, and the difference is a gain or a loss.
     */
    public function dispose(Company $company, User $actor, FixedAsset $asset, array $data): FixedAsset
    {
        return DB::transaction(function () use ($company, $actor, $asset, $data): FixedAsset {
            $asset = FixedAsset::query()->lockForUpdate()->with('category')->findOrFail($asset->id);
            if ($asset->status !== 'active') {
                throw ValidationException::withMessages(['disposed_on' => __('This asset has already been disposed of.')]);
            }
            $date = CarbonImmutable::parse($data['disposed_on'])->startOfDay();
            if ($date->lt($asset->acquired_on)) {
                throw ValidationException::withMessages(['disposed_on' => __('The disposal date cannot be before the asset was acquired.')]);
            }
            $previousMonthEnd = $date->startOfMonth()->subDay();
            if (bccomp($this->chargeThrough($asset, $previousMonthEnd)['amount'], '0', 4) > 0) {
                throw ValidationException::withMessages(['disposed_on' => __('Run depreciation up to :month first.', ['month' => $previousMonthEnd->format('F Y')])]);
            }

            $proceeds = $this->dec($data['proceeds'] ?? '0');
            $bookValue = $asset->bookValue();
            $gain = bcsub($proceeds, $bookValue, 4);
            if (bccomp($proceeds, '0', 4) > 0 && empty($data['proceeds_account_id'])) {
                throw ValidationException::withMessages(['proceeds_account_id' => __('Choose the account the money went into.')]);
            }
            if (bccomp($gain, '0', 4) !== 0 && empty($data['gain_loss_account_id'])) {
                throw ValidationException::withMessages(['gain_loss_account_id' => __('Choose the account for the gain or loss.')]);
            }

            $label = 'Disposal of '.$asset->code.' '.$asset->name;
            $lines = [];
            if (bccomp((string) $asset->accumulated_depreciation, '0', 4) > 0) {
                $lines[] = ['account_id' => $asset->category->depreciation_account_id, 'debit' => (string) $asset->accumulated_depreciation, 'credit' => '0', 'description' => $label];
            }
            if (bccomp($proceeds, '0', 4) > 0) {
                $lines[] = ['account_id' => (int) $data['proceeds_account_id'], 'debit' => $proceeds, 'credit' => '0', 'description' => $label];
            }
            if (bccomp($gain, '0', 4) < 0) {
                $lines[] = ['account_id' => (int) $data['gain_loss_account_id'], 'debit' => bcmul($gain, '-1', 4), 'credit' => '0', 'description' => 'Loss on '.$label];
            }
            $lines[] = ['account_id' => $asset->category->asset_account_id, 'debit' => '0', 'credit' => (string) $asset->cost, 'description' => $label];
            if (bccomp($gain, '0', 4) > 0) {
                $lines[] = ['account_id' => (int) $data['gain_loss_account_id'], 'debit' => '0', 'credit' => $gain, 'description' => 'Gain on '.$label];
            }

            $entry = app(AccountingPostingService::class)->postManualEntry($actor, [
                'journal_id' => $this->journalId($company),
                'entry_date' => $date->toDateString(),
                'currency_code' => $company->default_currency,
                'description' => $label,
                'reference' => $asset->code,
            ], $lines);

            $asset->update([
                'status' => bccomp($proceeds, '0', 4) > 0 ? 'sold' : 'written_off',
                'disposed_on' => $date->toDateString(),
                'disposal_proceeds' => $proceeds,
                'disposal_gain' => $gain,
                'disposal_entry_id' => $entry->id,
                'notes' => trim(($asset->notes ? $asset->notes."\n" : '').($data['notes'] ?? '')) ?: null,
            ]);
            app(AuditLogService::class)->record($company, 'accounting.fixed_asset.disposed', $asset, changes: ['after' => [
                'status' => $asset->status, 'disposed_on' => $date->toDateString(), 'proceeds' => $proceeds,
                'book_value' => $bookValue, 'gain' => $gain, 'journal_entry' => $entry->document_number,
            ]], actor: $actor);

            return $asset;
        });
    }

    /**
     * The next months' charges if nothing changes, for the asset page.
     *
     * @return list<array{month: string, amount: string, bookValue: string}>
     */
    public function forecast(FixedAsset $asset, int $months = 12): array
    {
        if ($asset->status !== 'active') {
            return [];
        }
        $rows = [];
        $accumulated = (string) $asset->accumulated_depreciation;
        $month = $this->firstDueMonth($asset);
        for ($i = 0; $i < $months; $i++) {
            $amount = $this->monthlyCharge($asset, $accumulated);
            if (bccomp($amount, '0', 4) <= 0) {
                break;
            }
            $accumulated = bcadd($accumulated, $amount, 4);
            $rows[] = ['month' => $month->format('Y-m'), 'amount' => $amount, 'bookValue' => bcsub((string) $asset->cost, $accumulated, 4)];
            $month = $month->addMonthNoOverflow();
        }

        return $rows;
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable, months: int, amount: string} */
    private function chargeThrough(FixedAsset $asset, CarbonImmutable $periodEnd): array
    {
        $from = $this->firstDueMonth($asset);
        $accumulated = (string) $asset->accumulated_depreciation;
        $total = '0';
        $months = 0;
        $last = $from;
        for ($month = $from; $month->lte($periodEnd); $month = $month->addMonthNoOverflow()) {
            $amount = $this->monthlyCharge($asset, $accumulated);
            if (bccomp($amount, '0', 4) <= 0) {
                break;
            }
            $accumulated = bcadd($accumulated, $amount, 4);
            $total = bcadd($total, $amount, 4);
            $months++;
            $last = $month;
        }

        return ['from' => $from, 'to' => $last, 'months' => $months, 'amount' => $total];
    }

    private function firstDueMonth(FixedAsset $asset): CarbonImmutable
    {
        $start = CarbonImmutable::parse($asset->depreciation_starts_on)->startOfMonth();
        if ($asset->depreciated_to) {
            $next = CarbonImmutable::parse($asset->depreciated_to)->startOfMonth()->addMonthNoOverflow();
            if ($next->gt($start)) {
                return $next;
            }
        }

        return $start;
    }

    /** One month's charge given what has been charged so far, never taking the asset below its residual value. */
    private function monthlyCharge(FixedAsset $asset, string $accumulated): string
    {
        $remaining = bcsub(bcsub((string) $asset->cost, (string) $asset->residual_value, 4), $accumulated, 4);
        if (bccomp($remaining, '0', 4) <= 0) {
            return '0';
        }
        $charge = $asset->method === 'reducing_balance'
            ? bcdiv(bcmul(bcsub((string) $asset->cost, $accumulated, 4), (string) $asset->annual_rate, 6), '1200', 6)
            : bcdiv(bcsub((string) $asset->cost, (string) $asset->residual_value, 4), (string) max(1, (int) $asset->useful_life_months), 6);
        $charge = $this->round2($charge);

        return bccomp($charge, $remaining, 4) > 0 ? $remaining : $charge;
    }

    private function assertMethod(array $data): void
    {
        if (! in_array($data['method'] ?? null, self::METHODS, true)) {
            throw ValidationException::withMessages(['method' => __('Choose straight line or reducing balance.')]);
        }
        if ($data['method'] === 'straight_line' && (int) ($data['useful_life_months'] ?? 0) < 1) {
            throw ValidationException::withMessages(['useful_life_months' => __('Enter the useful life in months.')]);
        }
        if ($data['method'] === 'reducing_balance' && (float) ($data['annual_rate'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['annual_rate' => __('Enter the yearly depreciation rate.')]);
        }
    }

    private function journalId(Company $company): int
    {
        return app(LedgerAccountResolver::class)->generalJournal($company)?->id
            ?? throw ValidationException::withMessages(['journal' => __('No active journal is configured for this company.')]);
    }

    private function round2(string $value): string
    {
        return bcadd(bcadd($value, '0.005', 6), '0', 2).'00';
    }

    private function dec(mixed $value): string
    {
        return bcadd((string) ($value ?: '0'), '0', 4);
    }
}
