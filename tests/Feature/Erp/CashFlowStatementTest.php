<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Services\FinancialStatementService;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use Inertia\Testing\AssertableInertia as Assert;

function cashFlowFixture(): array
{
    $user = User::factory()->create();
    $company = Company::create(['code' => 'CFS', 'name' => 'Sample Mining', 'default_currency' => 'USD']);
    $company->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

    app(CompanyContext::class)->setActiveCompany($company);
    $accounts = [];
    foreach ([
        ['1000', 'Cash on hand', 'asset'], ['1010', 'Main bank account', 'asset'], ['1100', 'Debtors', 'asset'],
        ['1500', 'Mining equipment', 'asset'], ['2100', 'Bank loan', 'liability'], ['3000', 'Share capital', 'equity'],
        ['4000', 'Sales', 'income'], ['5000', 'Fuel', 'expense'],
    ] as [$code, $name, $type]) {
        $accounts[$code] = AccountingAccount::create(['code' => $code, 'name' => $name, 'account_type' => $type]);
    }
    $journal = AccountingJournal::create(['code' => 'GEN', 'name' => 'General journal', 'journal_type' => 'general', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany(null);

    return [$user, $company, $accounts, $journal];
}

function cashFlowEntry($test, $journal, string $date, $debit, $credit, string $amount): void
{
    $test->post(route('erp.accounting.entries.store'), [
        'journal_id' => $journal->id, 'entry_date' => $date, 'currency_code' => 'USD', 'description' => 'Test entry',
        'lines' => [
            ['account_id' => $debit->id, 'debit' => $amount, 'credit' => '0'],
            ['account_id' => $credit->id, 'debit' => '0', 'credit' => $amount],
        ],
    ])->assertSessionHasNoErrors();
}

function sameAmount(string $expected): Closure
{
    return fn ($value) => bccomp((string) $value, $expected, 4) === 0;
}

test('the cash flow statement sorts cash movements into operating, investing and financing', function () {
    [$user, $company, $a, $journal] = cashFlowFixture();
    $this->actingAs($user)->withSession(['active_erp_company_id' => $company->id]);
    foreach (['2025', '2026'] as $year) {
        $this->post(route('erp.accounting.fiscal-years.store'), ['name' => "FY $year", 'starts_on' => "$year-01-01", 'ends_on' => "$year-12-31"])->assertSessionHasNoErrors();
    }

    cashFlowEntry($this, $journal, '2025-12-01', $a['1000'], $a['3000'], '1000'); // capital, before the period
    cashFlowEntry($this, $journal, '2026-02-01', $a['1010'], $a['4000'], '500');  // cash sale
    cashFlowEntry($this, $journal, '2026-03-01', $a['5000'], $a['1000'], '80');   // fuel paid
    cashFlowEntry($this, $journal, '2026-04-01', $a['1500'], $a['1010'], '300');  // equipment bought
    cashFlowEntry($this, $journal, '2026-05-01', $a['1010'], $a['2100'], '400');  // loan received
    cashFlowEntry($this, $journal, '2026-05-15', $a['1000'], $a['1010'], '100');  // bank to cash: no movement
    cashFlowEntry($this, $journal, '2026-06-01', $a['1100'], $a['4000'], '200');  // credit sale: no cash
    cashFlowEntry($this, $journal, '2026-08-01', $a['1000'], $a['4000'], '999');  // after the period

    // With no start date the report runs from the start of the financial year.
    $this->get(route('erp.accounting.financial-reports.index', ['report' => 'cash-flow', 'as_of' => '2026-06-30']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Reports')
            ->where('report', 'cash-flow')
            ->where('from', '2026-01-01')
            ->where('data.cashAccounts', [['code' => '1000', 'name' => 'Cash on hand'], ['code' => '1010', 'name' => 'Main bank account']])
            ->where('data.sections.0.key', 'operating')
            ->has('data.sections.0.lines', 2)
            ->where('data.sections.0.lines.0.name', 'Sales')
            ->where('data.sections.0.lines.0.amount', sameAmount('500'))
            ->where('data.sections.0.lines.1.name', 'Fuel')
            ->where('data.sections.0.lines.1.amount', sameAmount('-80'))
            ->where('data.sections.0.total', sameAmount('420'))
            ->where('data.sections.1.lines.0.name', 'Mining equipment')
            ->where('data.sections.1.total', sameAmount('-300'))
            ->where('data.sections.2.lines.0.name', 'Bank loan')
            ->where('data.sections.2.total', sameAmount('400'))
            ->where('data.netChange', sameAmount('520'))
            ->where('data.openingCash', sameAmount('1000'))
            ->where('data.closingCash', sameAmount('1520'))
            ->where('data.difference', sameAmount('0')));

    // A later start leaves earlier movements in the opening balance.
    $this->get(route('erp.accounting.financial-reports.index', ['report' => 'cash-flow', 'from' => '2026-04-01', 'as_of' => '2026-06-30']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('data.openingCash', sameAmount('1420'))
            ->where('data.netChange', sameAmount('100'))
            ->where('data.closingCash', sameAmount('1520'))
            ->has('data.sections.0.lines', 0));

    $csv = $this->get(route('erp.accounting.financial-reports.export', ['report' => 'cash-flow', 'format' => 'csv', 'from' => '2026-01-01', 'as_of' => '2026-06-30']))->assertOk()->streamedContent();
    expect($csv)->toContain('"Investing activities",1500,"Mining equipment",-300.0000')
        ->and($csv)->toContain('"Net change in cash",520.0000');

    $pdf = $this->get(route('erp.accounting.financial-reports.export', ['report' => 'cash-flow', 'format' => 'pdf', 'from' => '2026-01-01', 'as_of' => '2026-06-30']))->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
});

test('accounts are placed in an activity by type and name', function (string $type, string $name, string $activity) {
    expect(FinancialStatementService::activityFor($type, $name))->toBe($activity);
})->with([
    ['equity', 'Share capital', 'financing'],
    ['liability', 'Directors loan', 'financing'],
    ['liability', 'Trade creditors', 'operating'],
    ['asset', 'Motor vehicles', 'investing'],
    ['asset', 'Accumulated depreciation', 'investing'],
    ['asset', 'Debtors', 'operating'],
    ['income', 'Sales', 'operating'],
    ['expense', 'Fuel', 'operating'],
]);
