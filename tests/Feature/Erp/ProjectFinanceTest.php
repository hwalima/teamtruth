<?php

use App\Models\Currency;
use App\Models\Project;
use App\Models\Timesheet as WorkspaceTimesheet;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\ProjectFinanceService;
use App\Modules\Banking\Models\FundRequest;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Timesheet;
use App\Modules\Hrm\Models\TimesheetRow;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Services\InvoicingService;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create(['name' => 'Sample Owner']);
    $this->company = Company::create(['code' => 'PFN', 'name' => 'Sample Mining', 'default_currency' => 'USD']);
    $this->company->users()->attach($this->owner->id, ['role' => 'owner', 'is_active' => true]);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

    $this->workspace = Workspace::create(['name' => 'Sample Projects', 'slug' => 'sample-projects', 'owner_id' => $this->owner->id]);
    $this->company->update(['workspace_id' => $this->workspace->id]);
    $this->project = Project::create(['workspace_id' => $this->workspace->id, 'title' => 'Plant upgrade', 'status' => 'active', 'priority' => 'medium', 'created_by' => $this->owner->id]);
    $this->quiet = Project::create(['workspace_id' => $this->workspace->id, 'title' => 'Access road', 'status' => 'active', 'priority' => 'medium', 'created_by' => $this->owner->id]);
    $elsewhere = Workspace::create(['name' => 'Other projects', 'slug' => 'other-projects', 'owner_id' => $this->owner->id]);
    $this->foreign = Project::create(['workspace_id' => $elsewhere->id, 'title' => 'Not ours', 'status' => 'active', 'priority' => 'medium', 'created_by' => $this->owner->id]);

    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->a = [];
    foreach ([['1010', 'Bank', 'asset'], ['1200', 'Accounts receivable', 'asset'], ['4000', 'Service revenue', 'income'], ['5000', 'Fuel', 'expense'], ['5100', 'Contractors', 'expense']] as [$code, $name, $type]) {
        $this->a[$code] = AccountingAccount::create(['code' => $code, 'name' => $name, 'account_type' => $type, 'allow_reconciliation' => $code === '1200']);
    }
    $this->journal = AccountingJournal::create(['code' => 'GEN', 'name' => 'General journal', 'journal_type' => 'general', 'is_active' => true]);
    AccountingJournal::create(['code' => 'SINV', 'name' => 'Sales journal', 'journal_type' => 'sales', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'FY 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
    $this->customer = Customer::create(['code' => 'C-1', 'name' => 'Sample Customer', 'currency_code' => 'USD', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany(null);

    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->company->id]);
});

function projectEntry($test, string $date, $debit, $credit, string $amount, ?int $projectId): void
{
    $test->post(route('erp.accounting.entries.store'), [
        'journal_id' => $test->journal->id, 'entry_date' => $date, 'currency_code' => 'USD', 'description' => 'Test entry',
        'lines' => [
            ['account_id' => $debit->id, 'debit' => $amount, 'credit' => '0', 'project_id' => $debit->account_type === 'asset' ? null : $projectId],
            ['account_id' => $credit->id, 'debit' => '0', 'credit' => $amount, 'project_id' => $credit->account_type === 'asset' ? null : $projectId],
        ],
    ])->assertSessionHasNoErrors();
}

function pfAmount(string $expected): Closure
{
    return fn ($value) => bccomp((string) $value, $expected, 4) === 0;
}

test('journal lines carry a project, and the report sets income and costs against the budget', function () {
    projectEntry($this, '2026-03-01', $this->a['5000'], $this->a['1010'], '300', $this->project->id);  // fuel for the project
    projectEntry($this, '2026-04-01', $this->a['5100'], $this->a['1010'], '450', $this->project->id);  // contractor
    projectEntry($this, '2026-05-01', $this->a['1010'], $this->a['4000'], '1000', $this->project->id); // project income
    projectEntry($this, '2026-05-02', $this->a['5000'], $this->a['1010'], '99', null);                // not a project cost

    expect(JournalEntryLine::query()->whereNotNull('project_id')->count())->toBe(3);

    $this->put(route('erp.accounting.projects.budget', $this->project), ['cost_budget' => '500', 'income_budget' => '2000', 'notes' => 'Phase one'])
        ->assertSessionHasNoErrors();

    $this->get(route('erp.accounting.projects.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Projects/Index')
            ->where('workspaceLinked', true)
            ->has('rows', 2)
            ->where('rows.0.title', 'Access road')
            ->where('rows.1.title', 'Plant upgrade')
            ->where('rows.1.income', pfAmount('1000'))
            ->where('rows.1.costs', pfAmount('750'))
            ->where('rows.1.profit', pfAmount('250'))
            ->where('rows.1.costBudget', pfAmount('500'))
            ->where('totals.costs', pfAmount('750')));

    // A date range leaves out what was posted outside it.
    $this->get(route('erp.accounting.projects.index', ['from' => '2026-04-01', 'to' => '2026-04-30']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.1.costs', pfAmount('450'))->where('rows.1.income', pfAmount('0')));

    $this->get(route('erp.accounting.projects.show', $this->project))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Accounting/Projects/Show')
            ->where('detail.costs.0.name', 'Fuel')
            ->where('detail.costs.1.name', 'Contractors')
            ->where('detail.totalCosts', pfAmount('750'))
            ->where('detail.income.0.amount', pfAmount('1000'))
            ->where('detail.budget.notes', 'Phase one')
            ->has('detail.entries', 3));
});

test('a project from another workspace is refused everywhere', function () {
    $this->post(route('erp.accounting.entries.store'), [
        'journal_id' => $this->journal->id, 'entry_date' => '2026-03-01', 'currency_code' => 'USD', 'description' => 'Test entry',
        'lines' => [
            ['account_id' => $this->a['5000']->id, 'debit' => '10', 'credit' => '0', 'project_id' => $this->foreign->id],
            ['account_id' => $this->a['1010']->id, 'debit' => '0', 'credit' => '10'],
        ],
    ])->assertSessionHasErrors('lines');
    expect(JournalEntryLine::query()->count())->toBe(0);

    $this->get(route('erp.accounting.projects.show', $this->foreign))->assertNotFound();
    $this->put(route('erp.accounting.projects.budget', $this->foreign), ['cost_budget' => '1', 'income_budget' => '0'])->assertNotFound();
});

test('approved billable hours go on a draft invoice once, and come back if it is cancelled', function () {
    app(CompanyContext::class)->setActiveCompany($this->company);
    $worker = User::factory()->create(['name' => 'Sample Worker']);
    $employee = Employee::create(['employee_number' => 'E1', 'first_name' => 'Sam', 'last_name' => 'Sample', 'status' => 'active', 'hire_date' => '2025-01-06', 'user_id' => $worker->id]);
    $other = Employee::create(['employee_number' => 'E2', 'first_name' => 'Pat', 'last_name' => 'Sample', 'status' => 'active', 'hire_date' => '2025-01-06']);

    // Old weekly HR timesheets: approved billable hours count; drafts and non-billable lines do not.
    $week = fn ($who, $status, $start = '2026-11-23') => Timesheet::create(['employee_id' => $who->id, 'week_start' => $start, 'status' => $status, 'total_hours' => 0, 'billable_hours' => 0]);
    $approved = $week($employee, 'approved');
    TimesheetRow::create(['timesheet_id' => $approved->id, 'activity' => 'project', 'project_id' => $this->project->id, 'is_billable' => true, 'mon' => 8, 'tue' => 4, 'total_hours' => 12]);
    TimesheetRow::create(['timesheet_id' => $approved->id, 'activity' => 'project', 'project_id' => $this->project->id, 'is_billable' => false, 'wed' => 3, 'total_hours' => 3]);
    $draft = $week($other, 'draft', '2026-11-30');
    TimesheetRow::create(['timesheet_id' => $draft->id, 'activity' => 'project', 'project_id' => $this->project->id, 'is_billable' => true, 'mon' => 5, 'total_hours' => 5]);
    $pat = $week($other, 'approved');
    TimesheetRow::create(['timesheet_id' => $pat->id, 'activity' => 'project', 'project_id' => $this->project->id, 'is_billable' => true, 'thu' => 6, 'total_hours' => 6]);

    // Workspace time tracking: the same person's approved entries join their HR hours.
    $sheet = WorkspaceTimesheet::create(['user_id' => $worker->id, 'workspace_id' => $this->workspace->id, 'start_date' => '2026-11-30', 'end_date' => '2026-12-06', 'status' => 'approved']);
    TimesheetEntry::create(['timesheet_id' => $sheet->id, 'project_id' => $this->project->id, 'user_id' => $worker->id, 'date' => '2026-12-01', 'hours' => 2.5, 'is_billable' => true]);
    app(CompanyContext::class)->setActiveCompany(null);

    $this->get(route('erp.accounting.projects.show', $this->project))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('detail.unbilled', 2)
            ->where('detail.unbilled.0.name', 'Pat Sample')
            ->where('detail.unbilled.0.hours', 6)
            ->where('detail.unbilled.1.key', 'e'.$employee->id)
            ->where('detail.unbilled.1.hours', 14.5)
            ->where('detail.unbilled.1.to', '2026-12-01'));

    // Only Sam is given a rate, so Pat's hours stay unbilled.
    $response = $this->post(route('erp.accounting.projects.bill', $this->project), [
        'customer_id' => $this->customer->id, 'invoice_date' => '2026-12-07', 'rates' => ['e'.$employee->id => '40'],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::query()->withoutGlobalScopes()->sole();
    $response->assertRedirect(route('erp.invoicing.show', $invoice));
    expect($invoice->status)->toBe('draft')
        ->and($invoice->project_id)->toBe($this->project->id)
        ->and((float) $invoice->total_amount)->toBe(580.0)
        ->and($invoice->lines()->withoutGlobalScopes()->sole()->name)->toBe('Plant upgrade: Sam Sample')
        ->and(TimesheetRow::query()->withoutGlobalScopes()->where('invoice_id', $invoice->id)->count())->toBe(1)
        ->and(TimesheetEntry::query()->where('invoice_id', $invoice->id)->count())->toBe(1);

    $this->get(route('erp.accounting.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->has('detail.unbilled', 1)->where('detail.invoices.0.number', $invoice->document_number));

    // Billing again with nothing left for Sam is refused.
    $this->post(route('erp.accounting.projects.bill', $this->project), [
        'customer_id' => $this->customer->id, 'invoice_date' => '2026-12-07', 'rates' => ['e'.$employee->id => '40'],
    ])->assertSessionHasErrors('rates');

    // Posting the invoice puts its income on the project.
    app(CompanyContext::class)->setActiveCompany($this->company);
    app(InvoicingService::class)->sendInvoice($this->owner, $invoice);
    app(InvoicingService::class)->postInvoice($this->owner, $invoice->fresh());
    expect(JournalEntryLine::query()->where('account_id', $this->a['4000']->id)->value('project_id'))->toBe($this->project->id);

    // A cancelled invoice gives its hours back.
    $second = Invoice::query()->create([
        'document_number' => 'INV-TEST', 'customer_id' => $this->customer->id, 'status' => 'draft', 'type' => 'invoice',
        'invoice_date' => '2026-12-07', 'due_date' => '2026-12-07', 'currency_code' => 'USD', 'exchange_rate' => 1, 'project_id' => $this->project->id,
    ]);
    TimesheetRow::query()->where('timesheet_id', $pat->id)->update(['invoice_id' => $second->id]);
    $second->update(['status' => 'cancelled']);
    expect(TimesheetRow::query()->where('timesheet_id', $pat->id)->value('invoice_id'))->toBeNull();
});

test('a fund request can name a project of the company receiving the money', function () {
    expect((new FundRequest)->isFillable('project_id'))->toBeTrue();
    app(CompanyContext::class)->setActiveCompany($this->company);
    expect(fn () => app(ProjectFinanceService::class)->assertProjects($this->company, [$this->foreign->id], 'project_id'))
        ->toThrow(ValidationException::class);
    app(ProjectFinanceService::class)->assertProjects($this->company, [$this->project->id, null]);
});

test('an invoice raised by hand can be put on a project, but not on another workspace\'s project', function () {
    $invoice = fn (?int $projectId) => [
        'customer_id' => $this->customer->id, 'type' => 'invoice', 'invoice_date' => '2026-06-01', 'due_date' => '2026-06-30',
        'currency_code' => 'USD', 'project_id' => $projectId,
        'lines' => [['name' => 'Survey work', 'quantity' => 1, 'unit_price' => 500, 'account_id' => $this->a['4000']->id]],
    ];

    $this->get(route('erp.invoicing.create'))->assertInertia(fn (Assert $page) => $page->component('Erp/Invoicing/Create')->has('projects', 2));

    $this->post(route('erp.invoicing.store'), $invoice($this->project->id))->assertSessionHasNoErrors();
    $saved = Invoice::withoutGlobalScopes()->latest('id')->first();
    expect($saved->project_id)->toBe($this->project->id);

    $this->put(route('erp.invoicing.update', $saved), $invoice($this->quiet->id))->assertSessionHasNoErrors();
    expect($saved->fresh()->project_id)->toBe($this->quiet->id);

    $this->put(route('erp.invoicing.update', $saved), $invoice(null))->assertSessionHasNoErrors();
    expect($saved->fresh()->project_id)->toBeNull();

    $this->post(route('erp.invoicing.store'), $invoice($this->foreign->id))->assertSessionHasErrors('project_id');
});
