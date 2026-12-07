<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Services\ProjectFinanceService;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Budget, costs, income and billable hours for the company's workspace projects. */
class ProjectFinanceController extends Controller
{
    public function __construct(private ProjectFinanceService $projects) {}

    public function index(Request $request): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        [$from, $to] = $this->period($request);

        return Inertia::render('Erp/Accounting/Projects/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'workspaceLinked' => (bool) $company->workspace_id,
            'filters' => ['from' => $from, 'to' => $to],
            ...$this->projects->summary($company, $from, $to),
        ]);
    }

    public function show(Request $request, Project $project): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = $this->companyFor($project);
        [$from, $to] = $this->period($request);
        $canBill = $this->allowsErpPermission('erp.invoicing.manage');

        return Inertia::render('Erp/Accounting/Projects/Show', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'filters' => ['from' => $from, 'to' => $to],
            'detail' => $this->projects->detail($company, $project, $from, $to),
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
            'canBill' => $canBill,
            'customers' => $canBill ? Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'currency_code']) : [],
            'incomeAccounts' => $canBill ? AccountingAccount::query()
                ->where('account_type', 'income')->where('is_group', false)->where('is_active', true)
                ->orderBy('code')->get(['id', 'code', 'name']) : [],
        ]);
    }

    public function saveBudget(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = $this->companyFor($project);
        $data = $request->validate([
            'cost_budget' => ['required', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'income_budget' => ['required', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->projects->saveBudget($company, $project, $request->user(), $data);

        return back()->with('success', __('Budget for :project saved.', ['project' => $project->title]));
    }

    public function bill(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeErpPermission('erp.invoicing.manage');
        $company = $this->companyFor($project);
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('inv_customers', 'id')->where('company_id', $company->id)],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'integer', Rule::exists('accounting_accounts', 'id')->where('company_id', $company->id)->where('account_type', 'income')->where('is_group', false)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'rates' => ['required', 'array', 'min:1'],
            'rates.*' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,4'],
        ], [], ['rates.*' => 'rate']);

        $invoice = $this->projects->billProject($company, $project, $request->user(), $data);

        return redirect()->route('erp.invoicing.show', $invoice)
            ->with('success', __('Draft invoice :number raised for :project. Check it, then send it.', ['number' => $invoice->document_number, 'project' => $project->title]));
    }

    private function companyFor(Project $project): Company
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        abort_unless($this->projects->belongsToCompany($company, $project), 404);

        return $company;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [$data['from'] ?? null, $data['to'] ?? null];
    }
}
