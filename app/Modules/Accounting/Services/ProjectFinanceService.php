<?php

namespace App\Modules\Accounting\Services;

use App\Models\Project;
use App\Models\User;
use App\Modules\Accounting\Models\ProjectBudget;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\TimesheetRow;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Services\InvoicingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Money against workspace projects: costs and income from the ledger lines
 * tagged with a project, the finance budget for each project, and billing
 * approved billable timesheet hours to the customer.
 */
class ProjectFinanceService
{
    private const SCALE = 4;

    /** The projects in the company's linked workspace. */
    public function projects(Company $company): Collection
    {
        if (! $company->workspace_id) {
            return collect();
        }

        return Project::query()
            ->where('workspace_id', $company->workspace_id)
            ->orderBy('title')
            ->get(['id', 'title', 'status']);
    }

    /** @return list<array{id: int, title: string}> */
    public function options(Company $company): array
    {
        return $this->projects($company)->map(fn (Project $project) => ['id' => $project->id, 'title' => $project->title])->values()->all();
    }

    /**
     * Refuse project ids that are not in the company's workspace.
     *
     * @param  array<int|string|null>  $projectIds
     */
    public function assertProjects(Company $company, array $projectIds, string $field = 'lines'): void
    {
        $ids = collect($projectIds)->filter()->map(fn ($id) => (int) $id)->unique();
        if ($ids->isEmpty()) {
            return;
        }
        $known = $company->workspace_id
            ? Project::query()->where('workspace_id', $company->workspace_id)->whereIn('id', $ids)->count()
            : 0;
        if ($known !== $ids->count()) {
            throw ValidationException::withMessages([$field => __('Choose a project from this company\'s project workspace.')]);
        }
    }

    public function belongsToCompany(Company $company, Project $project): bool
    {
        return $company->workspace_id !== null && (int) $project->workspace_id === (int) $company->workspace_id;
    }

    /**
     * Budget, income, costs and hours for each project.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, string>}
     */
    public function summary(Company $company, ?string $from, ?string $to): array
    {
        $projects = $this->projects($company);
        $ids = $projects->pluck('id')->all();
        $money = $ids === [] ? collect() : $this->ledger($company, $from, $to)
            ->whereIn('lines.project_id', $ids)
            ->groupBy('lines.project_id')
            ->select('lines.project_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN accounts.account_type = 'income' THEN lines.credit - lines.debit ELSE 0 END), 0) as income")
            ->selectRaw("COALESCE(SUM(CASE WHEN accounts.account_type = 'expense' THEN lines.debit - lines.credit ELSE 0 END), 0) as costs")
            ->get()
            ->keyBy('project_id');
        $budgets = ProjectBudget::query()->where('company_id', $company->id)->get()->keyBy('project_id');
        $hours = $this->hoursByProject($company, $ids);

        $rows = [];
        $totals = ['costBudget' => '0.0000', 'incomeBudget' => '0.0000', 'income' => '0.0000', 'costs' => '0.0000', 'profit' => '0.0000'];
        foreach ($projects as $project) {
            $income = self::dec($money->get($project->id)?->income);
            $costs = self::dec($money->get($project->id)?->costs);
            $budget = $budgets->get($project->id);
            $row = [
                'id' => $project->id,
                'title' => $project->title,
                'status' => $project->status,
                'costBudget' => self::dec($budget?->cost_budget),
                'incomeBudget' => self::dec($budget?->income_budget),
                'income' => $income,
                'costs' => $costs,
                'profit' => bcsub($income, $costs, self::SCALE),
                'unbilledHours' => round($hours[$project->id]['unbilled'] ?? 0, 2),
                'billedHours' => round($hours[$project->id]['billed'] ?? 0, 2),
            ];
            foreach (array_keys($totals) as $key) {
                $totals[$key] = bcadd($totals[$key], $row[$key], self::SCALE);
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * One project's income and costs by account, against its budget, with
     * the billable hours waiting to be invoiced.
     */
    public function detail(Company $company, Project $project, ?string $from, ?string $to): array
    {
        $accounts = $this->ledger($company, $from, $to)
            ->where('lines.project_id', $project->id)
            ->whereIn('accounts.account_type', ['income', 'expense'])
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.account_type')
            ->orderBy('accounts.code')
            ->select(['accounts.id', 'accounts.code', 'accounts.name', 'accounts.account_type'])
            ->selectRaw('COALESCE(SUM(lines.debit), 0) as debit, COALESCE(SUM(lines.credit), 0) as credit')
            ->get()
            ->map(fn ($row) => [
                'code' => $row->code,
                'name' => $row->name,
                'type' => $row->account_type,
                'amount' => $row->account_type === 'income'
                    ? bcsub(self::dec($row->credit), self::dec($row->debit), self::SCALE)
                    : bcsub(self::dec($row->debit), self::dec($row->credit), self::SCALE),
            ])
            ->filter(fn (array $row) => bccomp($row['amount'], '0', self::SCALE) !== 0)
            ->values();

        $income = $accounts->where('type', 'income')->values()->all();
        $costs = $accounts->where('type', 'expense')->values()->all();
        $totalIncome = self::total(array_column($income, 'amount'));
        $totalCosts = self::total(array_column($costs, 'amount'));
        $budget = ProjectBudget::query()->where('company_id', $company->id)->where('project_id', $project->id)->first();

        $entries = $this->ledger($company, $from, $to)
            ->where('lines.project_id', $project->id)
            ->whereIn('accounts.account_type', ['income', 'expense'])
            ->orderByDesc('entries.entry_date')
            ->orderByDesc('lines.id')
            ->limit(50)
            ->get(['entries.id as entry_id', 'entries.entry_date', 'entries.document_number', 'entries.description as entry_description', 'lines.description', 'accounts.code', 'accounts.name', 'lines.debit', 'lines.credit'])
            ->map(fn ($row) => [
                'entryId' => (int) $row->entry_id,
                'date' => substr((string) $row->entry_date, 0, 10),
                'number' => $row->document_number,
                'description' => $row->description ?: $row->entry_description,
                'account' => trim($row->code.' '.$row->name),
                'debit' => self::dec($row->debit),
                'credit' => self::dec($row->credit),
            ])->all();

        return [
            'project' => ['id' => $project->id, 'title' => $project->title, 'status' => $project->status],
            'income' => $income,
            'costs' => $costs,
            'totalIncome' => $totalIncome,
            'totalCosts' => $totalCosts,
            'profit' => bcsub($totalIncome, $totalCosts, self::SCALE),
            'budget' => [
                'costBudget' => self::dec($budget?->cost_budget),
                'incomeBudget' => self::dec($budget?->income_budget),
                'notes' => $budget?->notes,
            ],
            'entries' => $entries,
            'unbilled' => $this->unbilledByPerson($company, $project),
            'invoices' => Invoice::query()
                ->where('company_id', $company->id)
                ->where('project_id', $project->id)
                ->with('customer:id,name')
                ->latest('invoice_date')
                ->limit(20)
                ->get(['id', 'document_number', 'customer_id', 'invoice_date', 'status', 'currency_code', 'total_amount'])
                ->map(fn (Invoice $invoice) => [
                    'id' => $invoice->id,
                    'number' => $invoice->document_number,
                    'customer' => $invoice->customer?->name,
                    'date' => $invoice->invoice_date?->toDateString(),
                    'status' => $invoice->status,
                    'currency' => $invoice->currency_code,
                    'total' => (string) $invoice->total_amount,
                ])->all(),
        ];
    }

    public function saveBudget(Company $company, Project $project, User $actor, array $data): ProjectBudget
    {
        $budget = ProjectBudget::query()->firstOrNew(['company_id' => $company->id, 'project_id' => $project->id]);
        $before = $budget->exists ? $budget->only(['cost_budget', 'income_budget']) : null;
        $budget->fill([
            'cost_budget' => $data['cost_budget'] ?? 0,
            'income_budget' => $data['income_budget'] ?? 0,
            'notes' => $data['notes'] ?? null,
            'updated_by' => $actor->id,
        ])->save();

        app(AuditLogService::class)->record(
            $company,
            'accounting.project_budget.saved',
            $budget,
            changes: ['before' => $before, 'after' => $budget->only(['project_id', 'cost_budget', 'income_budget'])],
            actor: $actor,
        );

        return $budget;
    }

    /**
     * Approved billable hours on the project not yet on an invoice, by person.
     * Hours come from the old weekly HR timesheets and from the workspace's
     * time tracking; someone in both is shown once, under their employee record.
     *
     * @return list<array{key: string, name: string, hours: float, from: string, to: string}>
     */
    public function unbilledByPerson(Company $company, Project $project): array
    {
        return $this->unbilledItems($company, $project)
            ->groupBy('person')
            ->map(fn (Collection $items, string $person) => [
                'key' => $person,
                'name' => $items->first()['name'],
                'hours' => round((float) $items->sum('hours'), 2),
                'from' => $items->min('from'),
                'to' => $items->max('to'),
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * Put the project's unbilled hours on a draft invoice, one line per
     * person at the rate given for them, and mark those hours billed.
     * People given no rate stay unbilled.
     *
     * @param  array{customer_id: int, invoice_date: string, currency_code?: string|null, account_id?: int|null, rates: array<string, string|float>, notes?: string|null}  $data
     */
    public function billProject(Company $company, Project $project, User $actor, array $data): Invoice
    {
        return DB::transaction(function () use ($company, $project, $actor, $data): Invoice {
            $rates = collect($data['rates'] ?? [])->mapWithKeys(fn ($rate, $person) => [(string) $person => (string) $rate]);
            $chosen = $this->unbilledItems($company, $project, lock: true)->filter(fn (array $item) => $rates->has($item['person']));
            if ($chosen->isEmpty()) {
                throw ValidationException::withMessages(['rates' => __('There are no approved billable hours on this project to bill.')]);
            }

            $lines = [];
            foreach ($chosen->groupBy('person')->sortKeys() as $person => $items) {
                $lines[] = [
                    'name' => $project->title.': '.$items->first()['name'],
                    'description' => 'Billable hours from '.$items->min('from').' to '.$items->max('to'),
                    'quantity' => number_format((float) $items->sum('hours'), 2, '.', ''),
                    'unit' => 'hours',
                    'unit_price' => $rates->get($person),
                    'account_id' => $data['account_id'] ?? null,
                    'tax_rate' => 0,
                ];
            }

            $invoice = app(InvoicingService::class)->createInvoice($actor, [
                'customer_id' => $data['customer_id'],
                'invoice_date' => $data['invoice_date'],
                'currency_code' => $data['currency_code'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], $lines);
            $invoice->project_id = $project->id;
            $invoice->save();

            TimesheetRow::query()->whereIn('id', $chosen->where('source', 'hr')->pluck('id'))->update(['invoice_id' => $invoice->id]);
            DB::table('timesheet_entries')->whereIn('id', $chosen->where('source', 'workspace')->pluck('id'))->update(['invoice_id' => $invoice->id]);

            app(AuditLogService::class)->record(
                $company,
                'accounting.project.billed',
                $invoice,
                changes: ['after' => ['project_id' => $project->id, 'hours' => round((float) $chosen->sum('hours'), 2), 'time_lines' => $chosen->count()]],
                actor: $actor,
            );

            return $invoice;
        });
    }

    /**
     * Every approved, billable, not yet invoiced piece of time on the project.
     *
     * @return Collection<int, array{source: string, id: int, person: string, name: string, hours: float, from: string, to: string}>
     */
    private function unbilledItems(Company $company, Project $project, bool $lock = false): Collection
    {
        $hr = TimesheetRow::query()
            ->where('company_id', $company->id)
            ->where('project_id', $project->id)
            ->where('is_billable', true)
            ->whereNull('invoice_id')
            ->where('total_hours', '>', 0)
            ->whereHas('timesheet', fn ($q) => $q->where('status', 'approved'))
            ->with('timesheet.employee')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()
            ->map(fn (TimesheetRow $row) => [
                'source' => 'hr',
                'id' => $row->id,
                'person' => 'e'.$row->timesheet->employee_id,
                'name' => $row->timesheet->employee?->full_name ?? 'Employee '.$row->timesheet->employee_id,
                'hours' => (float) $row->total_hours,
                'from' => $row->timesheet->week_start->toDateString(),
                'to' => $row->timesheet->week_start->copy()->addDays(6)->toDateString(),
            ]);

        $workspace = DB::table('timesheet_entries as entries')
            ->join('timesheets as sheets', 'sheets.id', '=', 'entries.timesheet_id')
            ->leftJoin('users', 'users.id', '=', 'entries.user_id')
            ->where('entries.project_id', $project->id)
            ->where('entries.is_billable', true)
            ->whereNull('entries.invoice_id')
            ->where('entries.hours', '>', 0)
            ->where('sheets.status', 'approved')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['entries.id', 'entries.user_id', 'entries.date', 'entries.hours', 'users.name']);
        $employees = $workspace->isEmpty() ? collect() : Employee::query()
            ->where('company_id', $company->id)
            ->whereIn('user_id', $workspace->pluck('user_id')->filter()->unique())
            ->get()
            ->keyBy('user_id');

        return $hr->concat($workspace->map(function ($entry) use ($employees): array {
            $employee = $employees->get($entry->user_id);
            $date = substr((string) $entry->date, 0, 10);

            return [
                'source' => 'workspace',
                'id' => (int) $entry->id,
                'person' => $employee ? 'e'.$employee->id : 'u'.$entry->user_id,
                'name' => $employee?->full_name ?? ($entry->name ?: 'User '.$entry->user_id),
                'hours' => (float) $entry->hours,
                'from' => $date,
                'to' => $date,
            ];
        }))->values();
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<int, array{unbilled: float, billed: float}>
     */
    private function hoursByProject(Company $company, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $sums = 'COALESCE(SUM(CASE WHEN %1$s.invoice_id IS NULL THEN %1$s.%2$s ELSE 0 END), 0) as unbilled, COALESCE(SUM(CASE WHEN %1$s.invoice_id IS NULL THEN 0 ELSE %1$s.%2$s END), 0) as billed';

        $hr = DB::table('hrm_timesheet_rows as rows')
            ->join('hrm_timesheets as sheets', 'sheets.id', '=', 'rows.timesheet_id')
            ->where('rows.company_id', $company->id)
            ->whereIn('rows.project_id', $projectIds)
            ->where('rows.is_billable', true)
            ->where('sheets.status', 'approved')
            ->groupBy('rows.project_id')
            ->select('rows.project_id')
            ->selectRaw(sprintf($sums, 'rows', 'total_hours'))
            ->get();
        $workspace = DB::table('timesheet_entries as entries')
            ->join('timesheets as sheets', 'sheets.id', '=', 'entries.timesheet_id')
            ->whereIn('entries.project_id', $projectIds)
            ->where('entries.is_billable', true)
            ->where('sheets.status', 'approved')
            ->groupBy('entries.project_id')
            ->select('entries.project_id')
            ->selectRaw(sprintf($sums, 'entries', 'hours'))
            ->get();

        $hours = [];
        foreach ($hr->concat($workspace) as $row) {
            $hours[(int) $row->project_id] ??= ['unbilled' => 0.0, 'billed' => 0.0];
            $hours[(int) $row->project_id]['unbilled'] += (float) $row->unbilled;
            $hours[(int) $row->project_id]['billed'] += (float) $row->billed;
        }

        return $hours;
    }

    private function ledger(Company $company, ?string $from, ?string $to)
    {
        return DB::table('accounting_journal_entry_lines as lines')
            ->join('accounting_journal_entries as entries', 'entries.id', '=', 'lines.journal_entry_id')
            ->join('accounting_accounts as accounts', 'accounts.id', '=', 'lines.account_id')
            ->where('lines.company_id', $company->id)
            ->where('entries.company_id', $company->id)
            ->where('entries.status', 'posted')
            ->when($from, fn ($query) => $query->where('entries.entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->where('entries.entry_date', '<=', $to));
    }

    /** @param  list<string>  $amounts */
    private static function total(array $amounts): string
    {
        return array_reduce($amounts, fn (string $total, string $amount) => bcadd($total, $amount, self::SCALE), '0.0000');
    }

    private static function dec(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.0000';
        }

        return bcadd(is_float($value) ? number_format($value, self::SCALE, '.', '') : (string) $value, '0', self::SCALE);
    }
}
