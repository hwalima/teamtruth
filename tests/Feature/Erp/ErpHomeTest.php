<?php

use App\Models\Permission;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskStage;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowStep;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\Requisition;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining', 'default_currency' => 'USD']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
});

function memberOf(Company $company, string $slug, ?User $user = null): User
{
    $user ??= User::factory()->create(['name' => 'Alex Sample']);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

test('signing in takes ERP staff to their company home', function () {
    $user = memberOf($this->company, 'finance-clerk');

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('start', absolute: false));
    $this->get(route('start'))->assertRedirect(route('erp.dashboard'));
    expect(session('active_erp_company_id'))->toBe($this->company->id);
});

test('people outside the ERP keep landing on the project dashboard', function () {
    $this->actingAs(User::factory()->create())->get(route('start'))->assertRedirect(route('projects.dashboard'));
});

test('the dashboard address opens the ERP home for ERP staff and the project dashboard for everyone else', function () {
    $this->actingAs(memberOf($this->company, 'finance'))->get(route('dashboard'))->assertRedirect(route('erp.dashboard'));

    $this->flushSession();
    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get(route('dashboard'))->assertRedirect(route('projects.dashboard'));
});

test('finance sees this month\'s profit, what customers and vendors are owed, and the stock value', function () {
    $this->travelTo(now()->setDay(15));
    $finance = memberOf($this->company, 'finance');
    app(CompanyContext::class)->setActiveCompany($this->company);
    foreach ([['4000', 'Sales', 'income'], ['6000', 'Rent', 'expense'], ['1000', 'Bank', 'asset']] as [$code, $name, $type]) {
        AccountingAccount::create(['code' => $code, 'name' => $name, 'account_type' => $type]);
    }
    $journal = AccountingJournal::create(['code' => 'GEN', 'name' => 'General journal', 'journal_type' => 'general', 'is_active' => true]);
    $year = FiscalYear::create(['name' => 'All years', 'starts_on' => '2020-01-01', 'ends_on' => '2039-12-31', 'status' => 'open']);
    $period = FiscalPeriod::create(['fiscal_year_id' => $year->id, 'name' => 'All periods', 'starts_on' => '2020-01-01', 'ends_on' => '2039-12-31', 'status' => 'open']);
    $entry = JournalEntry::create([
        'journal_id' => $journal->id, 'fiscal_period_id' => $period->id, 'document_number' => 'GEN/1', 'entry_date' => now()->startOfMonth()->toDateString(), 'status' => 'posted',
        'currency_code' => 'USD', 'exchange_rate' => '1', 'description' => 'Month activity',
        'debit_total' => '1400.0000', 'credit_total' => '1400.0000', 'created_by' => $finance->id, 'posted_at' => now(),
    ]);
    $line = fn (string $code, string $debit, string $credit) => JournalEntryLine::create([
        'journal_entry_id' => $entry->id, 'account_id' => AccountingAccount::query()->where('code', $code)->value('id'),
        'debit' => $debit, 'credit' => $credit,
    ]);
    $line('1000', '1000.0000', '0.0000');
    $line('4000', '0.0000', '1000.0000');
    $line('6000', '400.0000', '0.0000');
    $line('1000', '0.0000', '400.0000');

    $this->actingAs($finance)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles', function ($tiles) {
                $tiles = collect($tiles)->keyBy('key');

                return $tiles['profit-month']['value'] === 'USD 600.00'
                    && $tiles['profit-month']['group'] === 'Finance'
                    && $tiles['receivables']['value'] === '—'
                    && $tiles['payables']['value'] === '—'
                    && $tiles['stock-value']['group'] === 'Finance'
                    && $tiles->has('pipeline')
                    && ! $tiles->has('employees');
            }));
});

test('signing in returns people to the page they were opening', function () {
    $user = memberOf($this->company, 'finance-clerk');

    $this->get(route('erp.approvals.index'))->assertRedirect();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('erp.approvals.index'));
});

test('people in several companies go back to the one they used last, or choose', function () {
    $other = Company::create(['code' => 'ACM', 'name' => 'Acme Holdings', 'default_currency' => 'USD']);
    app(ErpRoleService::class)->createDefaultRoles($other);
    $user = memberOf($this->company, 'finance-clerk');
    memberOf($other, 'hr-officer', $user);

    $this->actingAs($user)->get(route('start'))->assertRedirect(route('erp.companies.index'));

    $this->post(route('erp.companies.switch', $other));
    expect($user->fresh()->last_erp_company_id)->toBe($other->id);

    $this->flushSession();
    $this->actingAs($user->fresh())->get(route('start'))->assertRedirect(route('erp.dashboard'));
    expect(session('active_erp_company_id'))->toBe($other->id);
});

test('the home shows my approvals, my requisitions and the figures my role covers', function () {
    $clerk = memberOf($this->company, 'finance-clerk');
    $requester = memberOf($this->company, 'procurement-officer');
    app(CompanyContext::class)->setActiveCompany($this->company);

    $requisition = Requisition::create([
        'document_number' => 'SMP/REQ/2026/00001', 'requisition_type' => 'purchase', 'status' => RequisitionStatus::InApproval,
        'requested_by' => $requester->id, 'department' => 'Stores', 'justification' => 'Spare parts.',
        'currency_code' => 'USD', 'estimated_total' => '120.0000',
    ]);
    $workflow = ApprovalWorkflow::create(['name' => 'Requisitions', 'approvable_type' => Requisition::class, 'currency_code' => 'USD', 'is_active' => true]);
    ApprovalWorkflowStep::create(['workflow_id' => $workflow->id, 'step_order' => 1, 'approver_type' => 'role', 'approver_id' => 'finance-clerk']);
    ApprovalRequest::create([
        'company_id' => $this->company->id, 'approvable_type' => Requisition::class, 'approvable_id' => $requisition->id,
        'workflow_id' => $workflow->id, 'status' => ApprovalStatus::Pending->value, 'current_step' => 1,
        'amount' => '120.0000', 'currency_code' => 'USD', 'requested_by' => $requester->id, 'submitted_at' => now(),
    ]);

    $this->actingAs($clerk)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Dashboard/Index')
            ->where('myWork.approvals.count', 1)
            ->where('myWork.approvals.items.0.reference', 'SMP/REQ/2026/00001')
            ->where('myWork.approvals.items.0.type', 'Requisition')
            ->where('myWork.requisitions.open', 0)
            ->where('tiles', fn ($tiles) => collect($tiles)->pluck('key')->intersect(['payables', 'receivables', 'cash'])->count() === 3
                && ! collect($tiles)->pluck('key')->contains('employees')));

    $this->actingAs($requester)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('myWork.approvals.count', 0)
            ->where('myWork.requisitions.open', 1)
            ->where('myWork.requisitions.items.0.status', 'in_approval')
            ->where('tiles', fn ($tiles) => collect($tiles)->pluck('key')->contains('orders-to-receive')
                && ! collect($tiles)->pluck('key')->contains('cash')));
});

test('the HR manager sees people figures and the HR module', function () {
    $this->actingAs(memberOf($this->company, 'hr-manager'))->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles', fn ($tiles) => collect($tiles)->pluck('key')->sort()->values()->all() === ['contracts-ending', 'employees', 'leave-to-approve', 'timesheets-to-approve'])
            ->where('modules', fn ($modules) => collect($modules)->firstWhere('key', 'hrm')['available'] === true));
});

test('the company picker shows my role in each company and opening one goes to its home', function () {
    $other = Company::create(['code' => 'ACM', 'name' => 'Acme Holdings', 'default_currency' => 'USD']);
    app(ErpRoleService::class)->createDefaultRoles($other);
    $user = memberOf($this->company, 'finance-clerk');
    memberOf($other, 'hr-officer', $user);

    $this->actingAs($user)->get(route('erp.companies.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Companies/Index')
            ->where('erpContext.activeCompany', null)
            ->where("roles.{$this->company->id}", 'Finance Clerk')
            ->where("roles.{$other->id}", 'HR Officer')
            ->where('canCreate', false));

    $this->post(route('erp.companies.switch', $other))->assertRedirect(route('erp.dashboard'));
});

test('a direct ERP link after signing in opens in the company last worked in', function () {
    $other = Company::create(['code' => 'SMB', 'name' => 'Sample Bakery', 'default_currency' => 'USD']);
    $user = memberOf($this->company, 'owner');
    $other->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
    $user->forceFill(['last_erp_company_id' => $other->id])->save();

    $this->actingAs($user)->get(route('erp.banking.index'))->assertOk();
    expect(session('active_erp_company_id'))->toBe($other->id);
});

test('with several companies and none chosen, a direct ERP link asks for the company and then carries on', function () {
    $other = Company::create(['code' => 'SMB', 'name' => 'Sample Bakery', 'default_currency' => 'USD']);
    $user = memberOf($this->company, 'owner');
    $other->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);

    $this->actingAs($user)->get(route('erp.banking.index'))->assertRedirect(route('erp.companies.index'));
    $this->post(route('erp.companies.switch', $other))->assertRedirect(route('erp.banking.index'));
    $this->get(route('erp.banking.index'))->assertOk();
});

test('people who work on projects see their open tasks and how many are late', function () {
    $owner = memberOf($this->company, 'owner');
    Permission::firstOrCreate(['name' => 'task_view_any', 'guard_name' => 'web'], ['module' => 'tasks']);
    $owner->givePermissionTo('task_view_any');
    $workspace = Workspace::create(['name' => 'Ops', 'slug' => 'ops', 'owner_id' => $owner->id]);
    $stage = TaskStage::firstOrCreate(['workspace_id' => $workspace->id, 'name' => 'To Do'], ['color' => '#999999', 'order' => 1]);
    $project = Project::create(['workspace_id' => $workspace->id, 'title' => 'Plant upgrade', 'status' => 'active', 'priority' => 'medium', 'created_by' => $owner->id]);
    $task = fn (array $values) => Task::create([
        'project_id' => $project->id, 'task_stage_id' => $stage->id, 'title' => 'Sample task', 'priority' => 'medium',
        'assigned_to' => $owner->id, 'created_by' => $owner->id, ...$values,
    ]);
    $task(['end_date' => now()->subDays(2)->toDateString(), 'progress' => 40]);
    $task(['end_date' => now()->addDays(5)->toDateString(), 'progress' => 0]);
    $task(['end_date' => now()->subDays(9)->toDateString(), 'progress' => 100]);
    $task(['assigned_to' => User::factory()->create()->id, 'progress' => 0]);

    $this->actingAs($owner)->withSession(['active_erp_company_id' => $this->company->id])
        ->get(route('erp.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tiles', function ($tiles) {
                $mine = collect($tiles)->firstWhere('key', 'my-tasks');

                return $mine['value'] === '2' && $mine['hint'] === '1 overdue' && $mine['group'] === 'Projects';
            }));
});
