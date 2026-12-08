<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\DepreciationRun;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create(['name' => 'Sample Owner']);
    $this->company = Company::create(['code' => 'FAS', 'name' => 'Sample Holdings', 'default_currency' => 'USD']);
    $this->company->users()->attach($this->owner->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->a = [];
    foreach ([
        ['1010', 'Bank', 'asset'], ['1500', 'Vehicles', 'asset'], ['1590', 'Accumulated depreciation', 'asset'],
        ['2000', 'Accounts payable', 'liability'], ['4900', 'Gain on disposal', 'income'],
        ['6100', 'Depreciation', 'expense'], ['6900', 'Loss on disposal', 'expense'],
    ] as [$code, $name, $type]) {
        $this->a[$code] = AccountingAccount::create(['code' => $code, 'name' => $name, 'account_type' => $type]);
    }
    AccountingJournal::create(['code' => 'GEN', 'name' => 'General journal', 'journal_type' => 'general', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    app(CompanyContext::class)->setActiveCompany(null);

    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id]);

    $this->post(route('erp.accounting.asset-categories.store'), [
        'name' => 'Vehicles', 'asset_account_id' => $this->a['1500']->id, 'depreciation_account_id' => $this->a['1590']->id,
        'expense_account_id' => $this->a['6100']->id, 'method' => 'straight_line', 'useful_life_months' => 24,
    ])->assertSessionHasNoErrors();
    $this->category = AssetCategory::withoutGlobalScopes()->where('name', 'Vehicles')->firstOrFail();
});

function faAmount(string $expected): Closure
{
    return fn ($value) => bccomp((string) $value, $expected, 4) === 0;
}

function faRegister($test, array $data): FixedAsset
{
    $test->post(route('erp.accounting.assets.store'), [
        'category_id' => $test->category->id, 'method' => 'straight_line', 'useful_life_months' => 24, ...$data,
    ])->assertSessionHasNoErrors();

    return FixedAsset::withoutGlobalScopes()->latest('id')->firstOrFail();
}

/** Sum of debits less credits on one account across all posted entries. */
function faBalance(AccountingAccount $account): string
{
    return JournalEntryLine::withoutGlobalScopes()->where('account_id', $account->id)->get()
        ->reduce(fn (string $sum, $line) => bcsub(bcadd($sum, (string) $line->debit, 4), (string) $line->credit, 4), '0');
}

test('a bought asset is posted, then depreciated month by month in one entry per run', function () {
    $truck = faRegister($this, ['name' => 'Sample truck', 'acquired_on' => '2026-03-15', 'cost' => '12000', 'credit_account_id' => $this->a['2000']->id]);

    expect($truck->code)->toBe('FAS/FA/0001')
        ->and($truck->acquisition_entry_id)->not->toBeNull()
        ->and(faBalance($this->a['1500']))->toBe('12000.0000')
        ->and(faBalance($this->a['2000']))->toBe('-12000.0000');

    // The preview catches up March to May.
    $this->get(route('erp.accounting.depreciation.index', ['month' => '2026-05']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Assets/Depreciation')
            ->has('preview', 1)
            ->where('preview.0.from', '2026-03')
            ->where('preview.0.months', 3)
            ->where('previewTotal', faAmount('1500')));

    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-05'])->assertSessionHasNoErrors();
    $truck->refresh();
    expect((string) $truck->accumulated_depreciation)->toBe('1500.0000')
        ->and($truck->depreciated_to->toDateString())->toBe('2026-05-31')
        ->and(faBalance($this->a['6100']))->toBe('1500.0000')
        ->and(faBalance($this->a['1590']))->toBe('-1500.0000');

    // The same month, or an earlier one, cannot be run twice.
    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-05'])->assertSessionHasErrors('month');
    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-04'])->assertSessionHasErrors('month');

    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-06'])->assertSessionHasNoErrors();
    expect((string) $truck->fresh()->accumulated_depreciation)->toBe('2000.0000');

    // Only the latest run can be undone; undoing it reverses the entry.
    $may = DepreciationRun::withoutGlobalScopes()->whereDate('period_end', '2026-05-31')->firstOrFail();
    $june = DepreciationRun::withoutGlobalScopes()->whereDate('period_end', '2026-06-30')->firstOrFail();
    $this->delete(route('erp.accounting.depreciation.undo', $may))->assertSessionHasErrors('run');
    $this->delete(route('erp.accounting.depreciation.undo', $june))->assertSessionHasNoErrors();
    $truck->refresh();
    expect((string) $truck->accumulated_depreciation)->toBe('1500.0000')
        ->and($truck->depreciated_to->toDateString())->toBe('2026-05-31')
        ->and(faBalance($this->a['6100']))->toBe('1500.0000')
        ->and(DepreciationRun::withoutGlobalScopes()->count())->toBe(1);

    $this->get(route('erp.accounting.assets.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Assets/Index')
            ->has('assets', 1)
            ->where('assets.0.bookValue', faAmount('10500'))
            ->where('totals.depreciation', faAmount('1500')));

    $this->get(route('erp.accounting.assets.show', $truck))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Assets/Show')
            ->has('history', 1)
            ->where('forecast.0.month', '2026-06')
            ->where('forecast.0.amount', faAmount('500')));

    $csv = $this->get(route('erp.accounting.assets.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('Sample truck')->toContain('10500.0000');
});

test('reducing balance and assets already part depreciated stop at the residual value', function () {
    $press = faRegister($this, ['name' => 'Sample press', 'acquired_on' => '2026-01-10', 'cost' => '10000', 'method' => 'reducing_balance', 'annual_rate' => '24']);
    $old = faRegister($this, [
        'name' => 'Sample old van', 'acquired_on' => '2020-01-01', 'depreciation_starts_on' => '2026-01-01',
        'cost' => '5000', 'residual_value' => '200', 'opening_depreciation' => '4500', 'useful_life_months' => 10,
    ]);
    expect($press->acquisition_entry_id)->toBeNull(); // no credit account: already in the books

    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-01'])->assertSessionHasNoErrors();
    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-02'])->assertSessionHasNoErrors();

    // 10,000 × 24% ÷ 12 = 200, then 9,800 × 2% = 196.
    expect((string) $press->fresh()->accumulated_depreciation)->toBe('396.0000')
        // 4,800 ÷ 10 = 480 a month, but only 300 was left above the residual value.
        ->and((string) $old->fresh()->accumulated_depreciation)->toBe('4800.0000')
        ->and(faBalance($this->a['6100']))->toBe('696.0000');

    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-03'])->assertSessionHasNoErrors();
    expect((string) $old->fresh()->accumulated_depreciation)->toBe('4800.0000');

    // Bad figures are refused.
    $this->post(route('erp.accounting.assets.store'), ['category_id' => $this->category->id, 'name' => 'X', 'acquired_on' => '2026-01-01', 'cost' => '100', 'residual_value' => '100', 'method' => 'straight_line', 'useful_life_months' => 12])
        ->assertSessionHasErrors('residual_value');
    $this->post(route('erp.accounting.assets.store'), ['category_id' => $this->category->id, 'name' => 'X', 'acquired_on' => '2026-01-01', 'cost' => '100', 'method' => 'reducing_balance'])
        ->assertSessionHasErrors('annual_rate');
});

test('selling an asset takes it off the books with a gain, and a write-off books a loss', function () {
    $truck = faRegister($this, ['name' => 'Sample truck', 'acquired_on' => '2026-01-05', 'cost' => '12000', 'credit_account_id' => $this->a['1010']->id]);
    $laptop = faRegister($this, ['name' => 'Sample laptop', 'acquired_on' => '2026-01-05', 'cost' => '2400', 'useful_life_months' => 12, 'credit_account_id' => $this->a['1010']->id]);

    // Depreciation for March is still to be run, so an April sale is refused.
    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-02'])->assertSessionHasNoErrors();
    $this->post(route('erp.accounting.assets.dispose', $truck), ['disposed_on' => '2026-04-10', 'proceeds' => '12000', 'proceeds_account_id' => $this->a['1010']->id, 'gain_loss_account_id' => $this->a['4900']->id])
        ->assertSessionHasErrors('disposed_on');
    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-03'])->assertSessionHasNoErrors();

    // Truck: cost 12,000, depreciated 1,500, book value 10,500, sold for 11,000.
    $this->post(route('erp.accounting.assets.dispose', $truck), ['disposed_on' => '2026-04-10', 'proceeds' => '11000', 'proceeds_account_id' => $this->a['1010']->id])
        ->assertSessionHasErrors('gain_loss_account_id');
    $this->post(route('erp.accounting.assets.dispose', $truck), ['disposed_on' => '2026-04-10', 'proceeds' => '11000', 'proceeds_account_id' => $this->a['1010']->id, 'gain_loss_account_id' => $this->a['4900']->id])
        ->assertSessionHasNoErrors();
    $truck->refresh();
    expect($truck->status)->toBe('sold')
        ->and((string) $truck->disposal_gain)->toBe('500.0000')
        ->and(faBalance($this->a['4900']))->toBe('-500.0000');

    // Laptop: 2,400 over 12 months, 600 charged, written off for nothing.
    $this->post(route('erp.accounting.assets.dispose', $laptop), ['disposed_on' => '2026-04-20', 'gain_loss_account_id' => $this->a['6900']->id])
        ->assertSessionHasNoErrors();
    expect($laptop->fresh()->status)->toBe('written_off')
        ->and(faBalance($this->a['6900']))->toBe('1800.0000')
        // Both assets are gone from the asset and depreciation accounts.
        ->and(faBalance($this->a['1500']))->toBe('0.0000')
        ->and(faBalance($this->a['1590']))->toBe('0.0000');

    // Disposed assets are not depreciated, and a disposal cannot be repeated.
    $this->post(route('erp.accounting.depreciation.run'), ['month' => '2026-04'])->assertSessionHasErrors('month');
    $this->post(route('erp.accounting.assets.dispose', $laptop), ['disposed_on' => '2026-04-21'])->assertSessionHasErrors('disposed_on');

    // Every entry balances.
    JournalEntry::withoutGlobalScopes()->get()->each(fn ($entry) => expect(bccomp((string) $entry->debit_total, (string) $entry->credit_total, 4))->toBe(0));
});

test('assets, categories and runs of another company are not reachable', function () {
    $other = Company::create(['code' => 'OTH', 'name' => 'Sample Other', 'default_currency' => 'USD']);
    app(CompanyContext::class)->setActiveCompany($other);
    $account = AccountingAccount::create(['code' => '1500', 'name' => 'Plant', 'account_type' => 'asset']);
    $acc = AccountingAccount::create(['code' => '1590', 'name' => 'Acc dep', 'account_type' => 'asset']);
    $exp = AccountingAccount::create(['code' => '6100', 'name' => 'Dep', 'account_type' => 'expense']);
    $category = AssetCategory::create(['name' => 'Plant', 'asset_account_id' => $account->id, 'depreciation_account_id' => $acc->id, 'expense_account_id' => $exp->id, 'method' => 'straight_line', 'useful_life_months' => 12]);
    $asset = FixedAsset::create(['category_id' => $category->id, 'code' => 'OTH/FA/0001', 'name' => 'Theirs', 'acquired_on' => '2026-01-01', 'cost' => '100', 'method' => 'straight_line', 'useful_life_months' => 12, 'depreciation_starts_on' => '2026-01-01']);
    app(CompanyContext::class)->setActiveCompany(null);

    $this->get(route('erp.accounting.assets.show', $asset))->assertNotFound();
    $this->post(route('erp.accounting.assets.dispose', $asset), ['disposed_on' => '2026-02-01'])->assertNotFound();
    $this->put(route('erp.accounting.asset-categories.update', $category), ['name' => 'Mine'])->assertNotFound();
    $this->post(route('erp.accounting.assets.store'), ['category_id' => $category->id, 'name' => 'X', 'acquired_on' => '2026-01-01', 'cost' => '100', 'method' => 'straight_line', 'useful_life_months' => 12])
        ->assertSessionHasErrors('category_id');
    // Their accounts cannot be used on our categories.
    $this->post(route('erp.accounting.asset-categories.store'), ['name' => 'Plant', 'asset_account_id' => $account->id, 'depreciation_account_id' => $this->a['1590']->id, 'expense_account_id' => $this->a['6100']->id, 'method' => 'straight_line', 'useful_life_months' => 12])
        ->assertSessionHasErrors('asset_account_id');
});
