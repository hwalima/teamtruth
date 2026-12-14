<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use Inertia\Testing\AssertableInertia as Assert;

function accountingPagesFixture(): array
{
    $user = User::factory()->create();
    $company = Company::create(['code' => 'APG', 'name' => 'Sample Books Ltd', 'default_currency' => 'USD']);
    $company->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

    app(CompanyContext::class)->setActiveCompany($company);
    $assets = AccountingAccount::create(['code' => '1', 'name' => 'Assets', 'account_type' => 'asset', 'is_group' => true, 'is_active' => true]);
    $cash = AccountingAccount::create(['code' => '1000', 'name' => 'Cash', 'account_type' => 'asset', 'parent_id' => $assets->id, 'is_active' => true]);
    $equity = AccountingAccount::create(['code' => '3000', 'name' => 'Capital', 'account_type' => 'equity', 'is_active' => true]);
    $sales = AccountingAccount::create(['code' => '4000', 'name' => 'Sales', 'account_type' => 'income', 'is_active' => true]);
    $journal = AccountingJournal::create(['code' => 'GEN', 'name' => 'General journal', 'journal_type' => 'general', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany(null);

    return [$user, $company, compact('assets', 'cash', 'equity', 'sales'), $journal];
}

function postSampleEntry($test, AccountingJournal $journal, $debit, $credit, string $amount, string $description, string $date = '2026-03-10')
{
    return $test->post(route('erp.accounting.entries.store'), [
        'journal_id' => $journal->id, 'entry_date' => $date, 'currency_code' => 'USD', 'description' => $description, 'reference' => 'REF-'.$amount,
        'lines' => [
            ['account_id' => $debit->id, 'debit' => $amount, 'credit' => '0'],
            ['account_id' => $credit->id, 'debit' => '0', 'credit' => $amount],
        ],
    ]);
}

beforeEach(function () {
    [$this->user, $this->company, $this->accounts, $this->journal] = accountingPagesFixture();
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
    $this->post(route('erp.accounting.fiscal-years.store'), ['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'])
        ->assertSessionHasNoErrors();
});

test('posting an entry opens it, and the list counts posted, reversed and reversal entries', function () {
    $a = $this->accounts;
    $response = postSampleEntry($this, $this->journal, $a['cash'], $a['equity'], '500', 'Owner capital');
    $first = JournalEntry::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $response->assertRedirect(route('erp.accounting.entries.show', $first));

    postSampleEntry($this, $this->journal, $a['cash'], $a['sales'], '120', 'Cash sale')->assertSessionHasNoErrors();
    $this->post(route('erp.accounting.entries.reverse', $first), ['reversal_date' => '2026-03-11'])->assertSessionHasNoErrors();

    $this->get(route('erp.accounting.entries.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Entries/Index')
            ->has('entries.data', 3)
            ->where('counts', ['all' => 3, 'posted' => 1, 'reversed' => 1, 'reversals' => 1])
            ->where('canManage', true));

    $this->get(route('erp.accounting.entries.index', ['status' => 'reversed']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.description', 'Owner capital')
            ->where('entries.data.0.status', 'reversed')
            ->where('entries.data.0.source', 'Manual'));

    $this->get(route('erp.accounting.entries.index', ['search' => 'cash sale']))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1)->where('entries.data.0.reference', 'REF-120'));

    $this->get(route('erp.accounting.entries.index', ['from' => '2026-03-11']))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1)->where('entries.data.0.status', 'reversal'));

    $this->get(route('erp.accounting.entries.show', $first))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Entries/Show')
            ->where('entry.status', 'reversed')
            ->has('entry.lines', 2)
            ->has('entry.reversal.document_number'));

    $this->get(route('erp.accounting.entries.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Entries/Create')
            ->where('hasOpenPeriod', true)
            ->has('accounts', 3)
            ->has('journals', 1));
});

test('journal entries and the chart of accounts download as PDF and Excel', function () {
    postSampleEntry($this, $this->journal, $this->accounts['cash'], $this->accounts['equity'], '500', 'Owner capital')->assertSessionHasNoErrors();

    foreach (['erp.accounting.entries.export', 'erp.accounting.accounts.export'] as $name) {
        $this->get(route($name, ['format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $xlsx = $this->get(route($name, ['format' => 'xlsx']));
        $xlsx->assertOk();
        expect($xlsx->headers->get('Content-Type'))->toContain('spreadsheetml');
        expect($xlsx->streamedContent())->toStartWith('PK');
    }

    $this->get(route('erp.accounting.entries.export', ['format' => 'csv']))->assertNotFound();
});

test('the chart of accounts lists balances and filters by status and type', function () {
    $a = $this->accounts;
    postSampleEntry($this, $this->journal, $a['cash'], $a['sales'], '250', 'Cash sale')->assertSessionHasNoErrors();

    $this->get(route('erp.accounting.accounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Accounts/Index')
            ->has('accounts.data', 4)
            ->where('accounts.data.0.code', '1')
            ->where('accounts.data.0.balance', null)
            ->where('accounts.data.1.code', '1000')
            ->where('accounts.data.1.balance', '250.00')
            ->where('accounts.data.3.code', '4000')
            ->where('accounts.data.3.balance', '250.00')
            ->where('counts', ['active' => 4, 'inactive' => 0]));

    $this->get(route('erp.accounting.accounts.index', ['type' => 'income']))
        ->assertInertia(fn (Assert $page) => $page->has('accounts.data', 1)->where('accounts.data.0.name', 'Sales'));

    $this->post(route('erp.accounting.accounts.toggle', $a['sales']))->assertSessionHasNoErrors();
    expect($a['sales']->fresh()->is_active)->toBeFalse();

    $this->get(route('erp.accounting.accounts.index', ['status' => 'inactive']))
        ->assertInertia(fn (Assert $page) => $page->has('accounts.data', 1)->where('counts', ['active' => 3, 'inactive' => 1]));

    $this->get(route('erp.accounting.accounts.show', $a['cash']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Accounts/Show')
            ->where('account.balance', '250.00')
            ->where('account.lines_count', 1)
            ->has('lines', 1));
});

test('accounts are added and edited on their own pages, with the type fixed once posted to', function () {
    $a = $this->accounts;

    $this->get(route('erp.accounting.accounts.create', ['type' => 'expense']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Accounting/Accounts/Form')->where('defaultType', 'expense')->where('account', null));

    $this->post(route('erp.accounting.accounts.store'), [
        'code' => '5000', 'name' => 'Fuel', 'account_type' => 'expense', 'parent_id' => null, 'is_group' => false, 'allow_reconciliation' => false,
    ])->assertSessionHasNoErrors();
    $fuel = AccountingAccount::query()->withoutGlobalScopes()->where('code', '5000')->firstOrFail();
    expect($fuel->company_id)->toBe($this->company->id);

    // Unused: the type can still change.
    $this->put(route('erp.accounting.accounts.update', $fuel), [
        'code' => '5100', 'name' => 'Diesel', 'account_type' => 'asset', 'parent_id' => $a['assets']->id,
        'is_group' => false, 'allow_reconciliation' => false, 'is_active' => true,
    ])->assertRedirect(route('erp.accounting.accounts.show', $fuel));
    expect($fuel->fresh()->only(['code', 'name', 'account_type', 'parent_id']))
        ->toBe(['code' => '5100', 'name' => 'Diesel', 'account_type' => 'asset', 'parent_id' => $a['assets']->id]);

    // Posted to: the type stays as it was whatever is sent.
    postSampleEntry($this, $this->journal, $a['cash'], $a['equity'], '10', 'Float')->assertSessionHasNoErrors();
    $this->get(route('erp.accounting.accounts.edit', $a['cash']))
        ->assertInertia(fn (Assert $page) => $page->where('locked', ['type' => true, 'group' => true]));
    $this->put(route('erp.accounting.accounts.update', $a['cash']), [
        'code' => '1000', 'name' => 'Cash on hand', 'account_type' => 'expense', 'parent_id' => $a['assets']->id,
        'is_group' => false, 'allow_reconciliation' => true, 'is_active' => true,
    ])->assertSessionHasNoErrors();
    expect($a['cash']->fresh()->only(['name', 'account_type', 'allow_reconciliation']))
        ->toBe(['name' => 'Cash on hand', 'account_type' => 'asset', 'allow_reconciliation' => true]);

    // A group cannot sit under one of its own sub-accounts.
    app(CompanyContext::class)->setActiveCompany($this->company);
    $current = AccountingAccount::create(['code' => '11', 'name' => 'Current assets', 'account_type' => 'asset', 'is_group' => true, 'parent_id' => $a['assets']->id, 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany(null);
    $this->put(route('erp.accounting.accounts.update', $a['assets']), [
        'code' => '1', 'name' => 'Assets', 'account_type' => 'asset', 'parent_id' => $current->id,
        'is_group' => true, 'allow_reconciliation' => false, 'is_active' => true,
    ])->assertSessionHasErrors('parent_id');

    $this->post(route('erp.accounting.accounts.store'), [
        'code' => '1000', 'name' => 'Duplicate', 'account_type' => 'asset', 'is_group' => false, 'allow_reconciliation' => false,
    ])->assertSessionHasErrors('code');
});

test('journals and fiscal years have their own pages', function () {
    postSampleEntry($this, $this->journal, $this->accounts['cash'], $this->accounts['equity'], '5', 'Float')->assertSessionHasNoErrors();

    $this->get(route('erp.accounting.journals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Journals')
            ->has('journals', 1)
            ->where('journals.0.entries_count', 1));

    $this->post(route('erp.accounting.journals.toggle', $this->journal))->assertSessionHasNoErrors();
    expect($this->journal->fresh()->is_active)->toBeFalse();

    $this->get(route('erp.accounting.fiscal-years.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/FiscalYears')
            ->has('fiscalYears', 1)
            ->has('fiscalYears.0.periods', 12));

    $this->get(route('erp.accounting.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Index')
            ->where('stats', ['accounts' => 4, 'journals' => 0, 'openPeriods' => 12, 'entries' => 1])
            ->has('recentEntries', 1)
            ->has('ledgerAccounts', 3));
});

test('another company\'s entries and accounts are not found', function () {
    $other = Company::create(['code' => 'OTH', 'name' => 'Sample Other Ltd', 'default_currency' => 'USD']);
    $accountId = DB::table('accounting_accounts')->insertGetId([
        'company_id' => $other->id, 'code' => '9000', 'name' => 'Theirs', 'account_type' => 'asset',
        'is_group' => false, 'allow_reconciliation' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get(route('erp.accounting.accounts.show', $accountId))->assertNotFound();
    $this->get(route('erp.accounting.accounts.edit', $accountId))->assertNotFound();
    $this->post(route('erp.accounting.accounts.toggle', $accountId))->assertNotFound();
});
