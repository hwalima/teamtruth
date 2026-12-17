<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowStep;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\AttendancePunch;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\PayComponent;
use App\Modules\Hrm\Models\PayrollSetting;
use App\Modules\Hrm\Models\PayRun;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Models\StatutoryRate;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use App\Modules\Hrm\Models\WorkSchedule;
use App\Modules\Hrm\Services\WagePayrollService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// All figures below are made up for the test; the app ships with no rates.
beforeEach(function () {
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $this->company = Company::create(['code' => 'SPY', 'name' => 'Sample Payroll Co', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);

    $this->owner = prMember($this->company, 'owner', 'Olivia Owner');
    $this->director = prMember($this->company, 'director', 'Dee Director');
    $this->fayUser = prMember($this->company, 'member', 'Fay Sample');
    $this->ariUser = prMember($this->company, 'member', 'Ari Sample');

    WorkSchedule::create(['name' => 'Office', 'start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60,
        'grace_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5], 'is_default' => true]);

    // Fixed salary, never clocks in.
    $this->fay = prEmployee('P1', 'Fay', $this->fayUser->id, 'fixed', '2025-01-06', 1000);
    // Paid by attendance.
    $this->ari = prEmployee('P2', 'Ari', $this->ariUser->id, 'attendance', '2025-01-06', 2100);
    // Fixed salary, joined half way through November.
    $this->kim = prEmployee('P3', 'Kim', null, 'fixed', '2026-11-16', 1500);

    $this->travelTo(Carbon::parse('2026-12-03 08:00:00', 'UTC'));
});

function prMember(Company $company, string $slug, string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

function prEmployee(string $number, string $first, ?int $userId, string $basis, string $hired, float $salary): Employee
{
    $employee = Employee::create([
        'employee_number' => $number, 'clock_id' => $number, 'first_name' => $first, 'last_name' => 'Sample',
        'status' => 'active', 'hire_date' => $hired, 'user_id' => $userId, 'pay_basis' => $basis,
    ]);
    Contract::create([
        'employee_id' => $employee->id, 'contract_type' => 'permanent', 'start_date' => $hired, 'basic_salary' => $salary,
        'currency_code' => 'USD', 'pay_frequency' => 'monthly', 'working_hours_per_week' => 40, 'status' => 'active',
    ]);

    return $employee;
}

function prActing($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

function prRates($test): void
{
    prActing($test, $test->owner)->post(route('erp.hrm.payroll.tax-tables.store'), [
        'currency_code' => 'USD', 'effective_from' => '2026-01-01',
        'bands' => [
            ['lower' => 0, 'upper' => 100, 'rate' => 0, 'deduct' => 0],
            ['lower' => 100.01, 'upper' => 1000, 'rate' => 20, 'deduct' => 20],
            ['lower' => 1000.01, 'upper' => null, 'rate' => 30, 'deduct' => 120],
        ],
    ])->assertSessionHasNoErrors();
    foreach (['aids_levy' => 3, 'nssa_employee' => 4.5, 'nssa_employer' => 4.5, 'nssa_ceiling' => 700, 'zimdef' => 1] as $code => $value) {
        $test->post(route('erp.hrm.payroll.rates.store'), ['code' => $code, 'currency_code' => 'USD', 'effective_from' => '2026-01-01', 'value' => $value])
            ->assertSessionHasNoErrors();
    }
}

/** Ari works every November weekday 08:00–17:00, misses the 10th and 11th, and stays to 20:00 on the 30th. */
function prPunches(Employee $employee): void
{
    for ($day = CarbonImmutable::parse('2026-11-01'); $day->month === 11; $day = $day->addDay()) {
        if ($day->isWeekend() || in_array($day->day, [10, 11], true)) {
            continue;
        }
        foreach (['08:00', $day->day === 30 ? '20:00' : '17:00'] as $time) {
            // As the terminal path stores them: a plain date for work_date.
            AttendancePunch::query()->insert(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'clock_id' => $employee->clock_id,
                'punched_at' => $day->toDateString().' '.$time.':00', 'work_date' => $day->toDateString(), 'source' => 'device',
                'created_at' => now(), 'updated_at' => now()]);
        }
    }
}

function prSlip(PayRun $run, Employee $employee): Payslip
{
    return $run->payslips()->with('lines')->where('employee_id', $employee->id)->firstOrFail();
}

test('fixed salaries ignore the clock; attendance pay adds overtime and deducts absences', function () {
    prRates($this);
    prPunches($this->ari);
    $housing = PayComponent::create(['name' => 'Housing', 'kind' => 'earning', 'calculation' => 'fixed', 'taxable' => true]);
    $union = PayComponent::create(['name' => 'Union', 'kind' => 'deduction', 'calculation' => 'fixed', 'taxable' => true]);
    prActing($this, $this->owner)->put(route('erp.hrm.payroll.staff.update', $this->ari), [
        'pay_basis' => 'attendance',
        'components' => [['pay_component_id' => $housing->id, 'amount' => 100], ['pay_component_id' => $union->id, 'amount' => 15]],
    ])->assertSessionHasNoErrors();

    $this->post(route('erp.hrm.payroll.runs.store'), ['period' => '2026-11', 'currency_code' => 'USD'])->assertRedirect();
    $run = PayRun::query()->firstOrFail();
    expect($run->status)->toBe('draft')->and($run->staff_count)->toBe(3)->and($run->number)->toContain('PAY/2026/');

    // Fixed salary: no clock-ins at all, full pay. NSSA on the 700 ceiling, PAYE on pay less NSSA.
    $fay = prSlip($run, $this->fay);
    expect((float) $fay->gross)->toBe(1000.0)
        ->and($fay->amountFor('absence'))->toBe(0.0)
        ->and($fay->amountFor('nssa_employee'))->toBe(31.5)
        ->and($fay->amountFor('paye'))->toBe(173.7)
        ->and($fay->amountFor('aids_levy'))->toBe(5.21)
        ->and((float) $fay->net)->toBe(789.59)
        ->and((float) $fay->employer_cost)->toBe(41.5);

    // By attendance: 3 h overtime at 1.5 × (2100 × 12 / 52 / 40), two absent days at 2100 / 21.
    $ari = prSlip($run, $this->ari);
    expect((float) $ari->clocked_overtime_hours)->toBe(3.0)
        ->and($ari->clocked_absent_days)->toBe(2)
        ->and($ari->amountFor('overtime'))->toBe(54.52)
        ->and($ari->amountFor('absence'))->toBe(-200.0)
        ->and((float) $ari->gross)->toBe(2054.52)
        ->and($ari->amountFor('paye'))->toBe(486.91)
        ->and($ari->amountFor('aids_levy'))->toBe(14.61)
        ->and((float) $ari->net)->toBe(1506.5);

    // Joined on the 16th: 15 of 30 days.
    expect((float) prSlip($run, $this->kim)->basic_paid)->toBe(750.0);

    // HR corrects Ari's clock; the run is worked out again and the change is kept.
    $this->put(route('erp.hrm.payroll.payslips.adjust', $ari), ['overtime_hours' => 5, 'absent_days' => 0, 'adjustment_note' => 'Signed overtime sheet'])
        ->assertSessionHasNoErrors();
    $ari = prSlip($run, $this->ari);
    expect($ari->amountFor('absence'))->toBe(0.0)->and($ari->amountFor('overtime'))->toBe(90.87)->and($ari->adjustment_note)->toBe('Signed overtime sheet');
    $this->post(route('erp.hrm.payroll.runs.recalculate', $run))->assertSessionHasNoErrors();
    expect((float) prSlip($run, $this->ari)->overtime_hours)->toBe(5.0);

    // Fixed-salary pay cannot be changed through the clock.
    $this->put(route('erp.hrm.payroll.payslips.adjust', prSlip($run, $this->fay)), ['overtime_hours' => 4, 'adjustment_note' => 'x'])
        ->assertSessionHasErrors('overtime_hours');
});

test('a pay run waits for the rates, goes through approval, shows on payslips and posts to the books', function () {
    prActing($this, $this->owner)->post(route('erp.hrm.payroll.runs.store'), ['period' => '2026-11', 'currency_code' => 'USD']);
    $run = PayRun::query()->firstOrFail();

    $this->get(route('erp.hrm.payroll.runs.show', $run))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Run')
            ->where('blockers', fn ($b) => collect($b)->contains(fn ($line) => str_contains($line, 'PAYE tax table'))));
    $this->post(route('erp.hrm.payroll.runs.submit', $run))->assertSessionHasErrors('run');
    expect($run->fresh()->status)->toBe('draft');

    prRates($this);
    // No approval map for pay runs yet.
    $this->post(route('erp.hrm.payroll.runs.submit', $run))->assertSessionHasErrors('run');

    $workflow = ApprovalWorkflow::create(['name' => 'Pay runs', 'approvable_type' => PayRun::class, 'is_active' => true]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 1, 'name' => 'CEO', 'approver_type' => 'user',
        'approver_id' => (string) $this->director->id, 'require_all' => false]);
    $this->post(route('erp.hrm.payroll.runs.submit', $run))->assertSessionHasNoErrors();
    $run->refresh();
    expect($run->status)->toBe('in_approval');

    // Staff cannot see payslips before approval.
    $faySlip = prSlip($run, $this->fay);
    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.payslips.pdf', $faySlip))->assertForbidden();

    $request = $run->approvalRequests()->firstOrFail();
    expect($request->context_json['net_pay'] ?? null)->toBe('USD '.number_format((float) $run->net_total, 2));
    app(ApprovalWorkflowService::class)->act($request, $this->director, ApprovalActionType::Approve);
    expect($run->fresh()->status)->toBe('approved');

    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.mine'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Mine')
            ->where('payslips.0.net', fn ($net) => (float) $net === 789.59));
    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.payslips.pdf', $faySlip))->assertOk();
    prActing($this, $this->ariUser)->get(route('erp.hrm.payroll.payslips.pdf', $faySlip))->assertForbidden();

    // Posting needs the accounts.
    prActing($this, $this->owner)->post(route('erp.hrm.payroll.runs.post', $run))->assertSessionHasErrors('run');
    $accounts = [
        'salary_expense_account_id' => ['6100', 'Salaries', 'expense'],
        'employer_expense_account_id' => ['6110', 'Employer contributions', 'expense'],
        'paye_account_id' => ['2210', 'PAYE payable', 'liability'],
        'nssa_account_id' => ['2220', 'NSSA payable', 'liability'],
        'deductions_account_id' => ['2230', 'Other payroll deductions', 'liability'],
        'net_pay_account_id' => ['2240', 'Net salaries payable', 'liability'],
    ];
    $ids = collect($accounts)->map(fn ($a) => AccountingAccount::create(['code' => $a[0], 'name' => $a[1], 'account_type' => $a[2]])->id)->all();
    $journal = AccountingJournal::create(['code' => 'PAY', 'name' => 'Payroll', 'journal_type' => 'payroll', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    $this->put(route('erp.hrm.payroll.accounts.update'), [...$ids, 'journal_id' => $journal->id])->assertSessionHasNoErrors();
    expect(PayrollSetting::current()->readyToPost())->toBeTrue();

    $this->post(route('erp.hrm.payroll.runs.post', $run))->assertSessionHasNoErrors();
    $run->refresh();
    $entry = JournalEntry::query()->findOrFail($run->journal_entry_id);
    expect($run->status)->toBe('posted')
        ->and($entry->entry_date->toDateString())->toBe('2026-11-30')
        ->and((float) $entry->debit_total)->toBe((float) $entry->credit_total)
        ->and(round((float) $entry->debit_total, 2))->toBe(round((float) $run->gross_total + (float) $run->employer_total, 2));

    // An approved run cannot be deleted or changed.
    $this->delete(route('erp.hrm.payroll.runs.destroy', $run))->assertSessionHasErrors('run');
    $this->post(route('erp.hrm.payroll.runs.recalculate', $run))->assertSessionHasErrors('run');
});

test('staff see only their own payslips; finance enters rates but HR prepares pay', function () {
    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.runs.index'))->assertForbidden();
    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.setup'))->assertForbidden();
    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.staff'))->assertForbidden();
    prActing($this, $this->fayUser)->post(route('erp.hrm.payroll.rates.store'), ['code' => 'zimdef', 'currency_code' => 'USD', 'effective_from' => '2026-01-01', 'value' => 1])
        ->assertForbidden();
    prActing($this, $this->fayUser)->get(route('erp.hrm.payroll.mine'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Mine')->where('linked', true)->where('payslips', []));

    $finance = prMember($this->company, 'finance', 'Finn Finance');
    prActing($this, $finance)->get(route('erp.hrm.payroll.setup'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Setup')
            ->where('canFinance', true)->where('canManage', false)
            ->where('missing.USD', fn ($m) => count($m) === 5));
    prActing($this, $finance)->post(route('erp.hrm.payroll.rates.store'), ['code' => 'zimdef', 'currency_code' => 'USD', 'effective_from' => '2026-01-01', 'value' => 1])
        ->assertSessionHasNoErrors();
    prActing($this, $finance)->post(route('erp.hrm.payroll.rates.store'), ['code' => 'zimdef', 'currency_code' => 'USD', 'effective_from' => '2026-01-01', 'value' => 150])
        ->assertSessionHasErrors('value');
    prActing($this, $finance)->post(route('erp.hrm.payroll.runs.store'), ['period' => '2026-11', 'currency_code' => 'USD'])->assertForbidden();
    expect(StatutoryRate::query()->count())->toBe(1);

    // Only the top band may be open-ended.
    prActing($this, $finance)->post(route('erp.hrm.payroll.tax-tables.store'), [
        'currency_code' => 'USD', 'effective_from' => '2026-01-01',
        'bands' => [['lower' => 0, 'upper' => null, 'rate' => 0], ['lower' => 100, 'upper' => null, 'rate' => 20]],
    ])->assertSessionHasErrors('bands');

    // One run per month and currency.
    prActing($this, $this->owner)->post(route('erp.hrm.payroll.runs.store'), ['period' => '2026-11', 'currency_code' => 'USD'])->assertRedirect();
    $this->post(route('erp.hrm.payroll.runs.store'), ['period' => '2026-11', 'currency_code' => 'USD'])->assertSessionHasErrors('period');

    $this->get(route('erp.hrm.payroll.runs.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Runs')->where('runs.0.period_label', 'November 2026')->where('currencies', ['USD']));
    $this->get(route('erp.hrm.payroll.staff'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Staff')
            ->where('staff', fn ($staff) => collect($staff)->firstWhere('first_name', 'Ari')['pay_basis'] === 'attendance'
                && collect($staff)->firstWhere('first_name', 'Fay')['pay_basis'] === 'fixed'));
});

test('with no contracts yet, setup works in the company currency only', function () {
    DB::table('hrm_contracts')->delete();
    foreach (['ZAR', 'EUR', 'GBP'] as $code) {
        Currency::query()->firstOrCreate(['code' => $code], ['name' => $code, 'symbol' => $code]);
    }
    expect(Currency::query()->count())->toBeGreaterThan(1);
    $finance = prMember($this->company, 'finance', 'Finn Finance');
    prActing($this, $finance)->get(route('erp.hrm.payroll.setup'))
        ->assertInertia(fn (Assert $page) => $page->where('missing', fn ($missing) => collect($missing)->keys()->all() === [$this->company->default_currency ?: 'USD'])
            // The rate and tax table forms offer only that currency, so it is the one picked.
            ->where('currencies', [$this->company->default_currency ?: 'USD']));
});

test('an approved pay run is owed on Salaries owed, and payments from a bank account post to the books', function () {
    prRates($this);
    prActing($this, $this->owner)->post(route('erp.hrm.payroll.runs.store'), ['period' => '2026-11', 'currency_code' => 'USD']);
    $run = PayRun::query()->firstOrFail();
    $workflow = ApprovalWorkflow::create(['name' => 'Pay runs', 'approvable_type' => PayRun::class, 'is_active' => true]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 1, 'name' => 'CEO', 'approver_type' => 'user',
        'approver_id' => (string) $this->director->id, 'require_all' => false]);
    $this->post(route('erp.hrm.payroll.runs.submit', $run))->assertSessionHasNoErrors();
    expect(WageEntry::query()->count())->toBe(0);
    app(ApprovalWorkflowService::class)->act($run->fresh()->approvalRequests()->firstOrFail(), $this->director, ApprovalActionType::Approve);

    // Each payslip's net pay is now owed, on that person's line (made for them).
    $run->refresh();
    $slips = $run->payslips()->where('net', '>', 0)->get();
    $owed = WageEntry::query()->where('source', 'payroll')->get();
    $fay = WageAccount::query()->where('employee_id', $this->fay->id)->firstOrFail();
    expect($owed)->toHaveCount($slips->count())
        ->and(round((float) $owed->sum('amount'), 2))->toBe(round((float) $slips->sum('net'), 2))
        ->and($fay->code)->toBe('P1')
        ->and($fay->entries()->first()->only(['kind', 'period_label', 'reference']))->toBe(['kind' => 'owed', 'period_label' => 'Nov 2026', 'reference' => $run->number])
        ->and((float) $fay->entries()->first()->amount)->toBe(789.59)
        ->and($fay->entries()->first()->entry_date->toDateString())->toBe('2026-11-30');

    // Approving again never counts it twice.
    app(WagePayrollService::class)->addPayRun($run);
    expect(WageEntry::query()->where('source', 'payroll')->count())->toBe($slips->count());

    // The books: Net salaries payable, a bank account, an open period.
    $payable = AccountingAccount::create(['code' => '2240', 'name' => 'Net salaries payable', 'account_type' => 'liability']);
    $bank = AccountingAccount::create(['code' => '1010', 'name' => 'Bank', 'account_type' => 'asset']);
    AccountingAccount::create(['code' => '1500', 'name' => 'Stock', 'account_type' => 'asset']);
    AccountingJournal::create(['code' => 'BNK', 'name' => 'Bank', 'journal_type' => 'bank', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    $balance = fn (AccountingAccount $account) => round((float) DB::table('accounting_journal_entry_lines')->where('account_id', $account->id)->sum(DB::raw('debit - credit')), 2);
    $pay = fn (array $data) => prActing($this, $this->owner)->post(route('erp.hrm.wages.entries.store'), ['wage_account_id' => $fay->id, 'kind' => 'paid', 'entry_date' => '2026-12-02'] + $data);

    // Until Net salaries payable is chosen in Payroll setup, payments cannot be posted.
    $pay(['amount' => 100, 'paid_from_account_id' => $bank->id])->assertSessionHasErrors('paid_from_account_id');
    PayrollSetting::current()->update(['net_pay_account_id' => $payable->id]);

    prActing($this, $this->owner)->get(route('erp.hrm.wages.statement', ['account' => $fay->id]))
        ->assertInertia(fn (Assert $page) => $page->where('books.canPost', true)->where('books.blocked', null)
            ->where('books.accounts', [['id' => $bank->id, 'label' => '1010 · Bank']])
            ->where('statement.lines.0.description', 'Owed for Nov 2026 · '.$run->number));

    // Only cash or bank accounts can pay.
    $pay(['amount' => 100, 'paid_from_account_id' => $payable->id])->assertSessionHasErrors('paid_from_account_id');

    $pay(['amount' => 500, 'reference' => 'EFT 1', 'paid_from_account_id' => $bank->id])->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn ($m) => str_contains($m, 'Posted to the books'));
    $payment = WageEntry::query()->where('kind', 'paid')->firstOrFail();
    expect($payment->journal_entry_id)->not->toBeNull()
        ->and($balance($payable))->toBe(500.0)
        ->and($balance($bank))->toBe(-500.0);

    // A payment not posted stays out of the books.
    $pay(['amount' => 50])->assertSessionHasNoErrors();
    expect(WageEntry::query()->where('kind', 'paid')->whereNull('journal_entry_id')->count())->toBe(1)
        ->and($balance($bank))->toBe(-500.0);

    // Correcting a posted payment reverses it and posts the corrected one.
    prActing($this, $this->owner)->put(route('erp.hrm.wages.entries.update', $payment), [
        'kind' => 'paid', 'entry_date' => '2026-12-02', 'amount' => 450, 'reference' => 'EFT 1', 'paid_from_account_id' => $bank->id,
    ])->assertSessionHasNoErrors();
    $corrected = WageEntry::query()->where('kind', 'paid')->whereNotNull('journal_entry_id')->sole();
    expect((float) $corrected->amount)->toBe(450.0)
        ->and($balance($bank))->toBe(-450.0)
        ->and($balance($payable))->toBe(450.0)
        ->and(JournalEntry::query()->whereNotNull('reversal_of_id')->count())->toBe(1);

    // A reference-only change leaves the books alone.
    prActing($this, $this->owner)->put(route('erp.hrm.wages.entries.update', $corrected), [
        'kind' => 'paid', 'entry_date' => '2026-12-02', 'amount' => 450, 'reference' => 'EFT 1A', 'paid_from_account_id' => $bank->id,
    ])->assertSessionHasNoErrors();
    expect($corrected->fresh()->reference)->toBe('EFT 1A')
        ->and(JournalEntry::query()->count())->toBe(3);

    // Removing it reverses it in the books.
    prActing($this, $this->owner)->delete(route('erp.hrm.wages.entries.destroy', $corrected))->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn ($m) => str_contains($m, 'reversed in the books'));
    expect($balance($bank))->toBe(0.0)->and($balance($payable))->toBe(0.0);

    // What she is still owed: November's net pay less the 50 not posted.
    prActing($this, $this->owner)->get(route('erp.hrm.wages.statement', ['account' => $fay->id]))
        ->assertInertia(fn (Assert $page) => $page->where('statement.balance', fn ($b) => round((float) $b, 2) === round(789.59 - 50, 2)));
});

test('pay runs in another currency do not go on Salaries owed', function () {
    Currency::query()->firstOrCreate(['code' => 'ZAR'], ['name' => 'Rand', 'symbol' => 'R']);
    $run = PayRun::create(['number' => 'PR-X', 'period' => '2026-11-01', 'currency_code' => 'ZAR', 'status' => 'approved', 'created_by' => $this->owner->id]);
    expect(app(WagePayrollService::class)->addPayRun($run)['skipped'])->toContain('ZAR')
        ->and(WageEntry::query()->count())->toBe(0);
});

test('people chosen on Salaries owed are paid together, and the register is checked against the books', function () {
    $payable = AccountingAccount::create(['code' => '2240', 'name' => 'Net salaries payable', 'account_type' => 'liability']);
    $bank = AccountingAccount::create(['code' => '1010', 'name' => 'Bank', 'account_type' => 'asset']);
    AccountingJournal::create(['code' => 'BNK', 'name' => 'Bank', 'journal_type' => 'bank', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    PayrollSetting::current()->update(['net_pay_account_id' => $payable->id]);

    $people = collect([['A1', 'Sample Ann', 300], ['A2', 'Sample Ben', 120], ['A3', 'Sample Cal', 0]])->map(function ($p) {
        $account = WageAccount::create(['code' => $p[0], 'name' => $p[1]]);
        if ($p[2] > 0) {
            $account->entries()->create(['kind' => 'owed', 'entry_date' => '2026-11-30', 'period_label' => 'Nov 2026', 'amount' => $p[2], 'source' => 'manual']);
        }

        return $account;
    });
    [$ann, $ben, $cal] = $people->all();

    // Before anything is posted: the register holds 420 typed in, the books nothing.
    prActing($this, $this->owner)->get(route('erp.hrm.wages.index'))
        ->assertInertia(fn (Assert $page) => $page->where('booksCheck.register', fn ($v) => (float) $v === 420.0)->where('booksCheck.books', fn ($v) => (float) $v === 0.0)
            ->where('booksCheck.unexplained', fn ($v) => (float) $v === 0.0)->where('books.accounts.0.label', '1010 · Bank'));

    // 100 each, never more than owed; Cal is owed nothing and is left out.
    prActing($this, $this->owner)->post(route('erp.hrm.wages.pay'), [
        'ids' => $people->pluck('id')->all(), 'mode' => 'amount', 'amount' => 100, 'entry_date' => '2026-12-05',
        'reference' => 'Batch 1', 'paid_from_account_id' => $bank->id,
    ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'to 2 people') && str_contains($m, 'Posted'));
    expect(WageEntry::query()->where('kind', 'paid')->whereNotNull('journal_entry_id')->count())->toBe(2)
        ->and($cal->entries()->count())->toBe(0);

    // Then whatever is left, not posted.
    prActing($this, $this->owner)->post(route('erp.hrm.wages.pay'), [
        'ids' => [$ann->id, $ben->id], 'mode' => 'balance', 'entry_date' => '2026-12-06',
    ])->assertSessionHasNoErrors();
    expect(round((float) $ann->entries()->where('kind', 'paid')->sum('amount'), 2))->toBe(300.0)
        ->and(round((float) $ben->entries()->where('kind', 'paid')->sum('amount'), 2))->toBe(120.0);

    // Nobody left owing: nothing to pay.
    prActing($this, $this->owner)->post(route('erp.hrm.wages.pay'), ['ids' => [$ann->id], 'mode' => 'balance', 'entry_date' => '2026-12-06'])
        ->assertSessionHasErrors('ids');

    // Register 0; books -200 (paid out of payable, never credited by payroll). Explained in full.
    prActing($this, $this->owner)->get(route('erp.hrm.wages.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->where('booksCheck.register', fn ($v) => (float) $v === 0.0)->where('booksCheck.books', fn ($v) => (float) $v === -200.0)
            ->where('booksCheck.difference', fn ($v) => (float) $v === 200.0)->where('booksCheck.unexplained', fn ($v) => (float) $v === 0.0)
            ->where('booksCheck.explained', fn ($lines) => collect($lines)->map(fn ($l) => [$l['label'], (float) $l['amount']])->all() === [
                ['Owed from spreadsheets or typed in, not through payroll', 420.0],
                ['Payments recorded without a cash or bank account', -220.0],
            ]));

    // A hand-made journal to Net salaries payable shows as unexplained.
    app(AccountingPostingService::class)->postManualEntry($this->owner, [
        'journal_id' => AccountingJournal::query()->firstOrFail()->id, 'entry_date' => '2026-12-07', 'currency_code' => 'USD',
        'description' => 'Adjustment',
    ], [
        ['account_id' => $bank->id, 'debit' => '50', 'credit' => '0'],
        ['account_id' => $payable->id, 'debit' => '0', 'credit' => '50'],
    ]);
    prActing($this, $this->owner)->get(route('erp.hrm.wages.index'))
        ->assertInertia(fn (Assert $page) => $page->where('booksCheck.unexplained', fn ($v) => (float) $v === -50.0));
});
