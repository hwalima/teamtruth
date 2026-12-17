<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ListExporter;
use App\Modules\Core\Services\SavedSignatures;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use App\Modules\Hrm\Services\EmployeeService;
use App\Modules\Hrm\Services\WageEmployeeService;
use App\Modules\Hrm\Services\WageImportService;
use App\Modules\Hrm\Services\WageLedgerService;
use App\Modules\Hrm\Services\WagePayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Salaries owed: what each person was due, less what has been paid as money came in,
 * with balances and statements per person, department and employer.
 */
class WageController extends Controller
{
    private const SESSION_KEY = 'hrm_wage_import';

    public function __construct(
        private WageLedgerService $ledger,
        private WageImportService $importer,
        private WageEmployeeService $staff,
        private WagePayrollService $payroll,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeView();
        $company = $this->company();
        $filters = $this->filters($request);

        $rows = null;
        $groups = null;
        if ($filters['view'] === 'people') {
            $rows = $this->peopleQuery($company, $filters)->paginate(50)->withQueryString()
                ->through(fn (WageAccount $account) => $this->ledger->row($account));
        } else {
            $groups = $this->ledger->groups($company, $filters['view'] === 'departments' ? 'department' : 'employer', $filters);
        }

        $all = $this->ledger->groups($company, 'employer', $filters);
        $byDepartment = $filters['view'] === 'departments' ? $groups : $this->ledger->groups($company, 'department', $filters);

        return Inertia::render('Erp/Hrm/Wages/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'filters' => $filters,
            'people' => $rows,
            'groups' => $groups,
            'totals' => [
                'people' => $all->sum('people'),
                'owing' => $all->sum('owing'),
                'owed' => round($all->sum('owed'), 2),
                'paid' => round($all->sum('paid'), 2),
                'balance' => round($all->sum('balance'), 2),
            ],
            'employers' => $this->ledger->employers($company),
            'departments' => $this->ledger->departments($company),
            'employerCards' => $all,
            'departmentBars' => $byDepartment->sortByDesc('balance')->values(),
            'rounds' => $this->ledger->paymentRounds($company, $filters),
            'canManage' => $this->canManage(),
            'lists' => collect([WageLedgerService::CURRENT, WageLedgerService::TERMINATED])->mapWithKeys(function (string $list) use ($company) {
                $rows = $this->ledger->accounts($company, ['list' => $list])->get()->map(fn (WageAccount $account) => $this->ledger->row($account));

                return [$list => ['people' => $rows->count(), 'balance' => round($rows->sum('balance'), 2)]];
            }),
            'notOnStaffList' => $this->staff->unlinked($company)->count(),
            'canAddEmployees' => $this->canAddEmployees(),
            'canTerminate' => $this->canTerminate(),
            'books' => $this->canManage() ? $this->booksProps($company) : null,
            'booksCheck' => $this->canManage() ? $this->payroll->booksCheck($company) : null,
        ]);
    }

    /** @return array{canPost: bool, blocked: ?string, accounts: Collection} */
    private function booksProps(Company $company): array
    {
        return [
            'canPost' => $this->canPostPayments(),
            'blocked' => $this->payroll->cannotPost($company),
            'accounts' => $this->payroll->payingAccounts($company)->map(fn ($a) => ['id' => $a->id, 'label' => trim($a->code.' · '.$a->name)])->values(),
        ];
    }

    /**
     * Pays the people chosen on the list in one go: each one's balance in full, or the same
     * amount each (never more than they are owed). Anyone owed nothing is left out.
     */
    public function pay(Request $request, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage();
        $company = $this->company();
        $data = $request->validate([
            'list' => ['nullable', Rule::in([WageLedgerService::CURRENT, WageLedgerService::TERMINATED])],
            'mode' => ['required', Rule::in(['balance', 'amount'])],
            'amount' => ['required_if:mode,amount', 'nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'entry_date' => ['required', 'date', 'before_or_equal:'.now()->addDays(31)->toDateString()],
            'period_label' => ['nullable', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
            'paid_from_account_id' => ['nullable', 'integer'],
        ]);
        $ids = $this->selectedIds($request, $company, $data['list'] ?? WageLedgerService::CURRENT);
        $paidFrom = $this->paidFrom(['kind' => WageEntry::PAID] + $data, $company, $this->payroll);

        [$people, $total] = DB::transaction(function () use ($ids, $company, $data, $paidFrom, $request) {
            $people = 0;
            $total = 0.0;
            $this->ledger->accounts($company)->whereIn('hrm_wage_accounts.id', $ids)->get()->each(function (WageAccount $account) use ($company, $data, $paidFrom, $request, &$people, &$total) {
                $balance = $this->ledger->row($account)['balance'];
                $amount = round($data['mode'] === 'balance' ? $balance : min($balance, (float) $data['amount']), 2);
                if ($amount <= 0) {
                    return;
                }
                $entry = $account->entries()->create([
                    'company_id' => $company->id,
                    'kind' => WageEntry::PAID,
                    'entry_date' => $data['entry_date'],
                    'period_label' => trim((string) ($data['period_label'] ?? '')) ?: ListExporter::date($data['entry_date']),
                    'amount' => $amount,
                    'department' => $account->department,
                    'source' => WageEntry::SOURCE_MANUAL,
                    'reference' => $data['reference'] ?? null,
                    'paid_from_account_id' => $paidFrom,
                    'created_by' => $request->user()->id,
                ]);
                $this->payroll->post($entry, $request->user());
                $people++;
                $total += $amount;
            });

            return [$people, round($total, 2)];
        });
        if ($people === 0) {
            throw ValidationException::withMessages(['ids' => 'Nobody chosen is owed anything.']);
        }
        $audit->record($company, 'hrm.wages.paid_together', $company, metadata: ['people' => $people, 'total' => $total, 'paid_from_account_id' => $paidFrom, 'date' => $data['entry_date']], actor: $request->user());

        return back()->with('success', 'Paid '.$company->default_currency.' '.number_format($total, 2).' to '.$people.' '.($people === 1 ? 'person' : 'people').'.'
            .($paidFrom ? ' Posted to the books.' : ''));
    }

    /** Everyone on the register who is not on the staff list yet is added as an employee. */
    public function addEmployees(Request $request): RedirectResponse
    {
        abort_unless($this->canAddEmployees(), 403);
        $result = $this->staff->addMissing($this->company(), $request->user());

        return back()->with('success', $this->staffMessage($result) ?: 'Everyone on the register is already on the staff list.');
    }

    public function export(Request $request, string $format, ListExporter $exporter)
    {
        $this->authorizeView();
        $company = $this->company();
        $filters = $this->filters($request);
        $money = fn ($amount) => number_format((float) $amount, 2, '.', '');

        if ($filters['view'] === 'people') {
            $rows = $this->peopleQuery($company, $filters)->limit(5000)->get()->map(fn (WageAccount $account) => $this->ledger->row($account));
            $columns = ['Code', 'Name', 'Employer', 'Department', 'Owed', 'Paid', 'Balance', 'Last paid'];
            $data = $rows->map(fn ($row) => [$row['code'], $row['name'], $row['employer'], $row['department'], $money($row['owed']), $money($row['paid']), $money($row['balance']), ListExporter::date($row['last_paid_on'])]);
            $numeric = [4, 5, 6];
        } else {
            $rows = $this->ledger->groups($company, $filters['view'] === 'departments' ? 'department' : 'employer', $filters);
            $columns = [$filters['view'] === 'departments' ? 'Department' : 'Employer', 'People', 'Still owed to', 'Owed', 'Paid', 'Balance', 'Last paid'];
            $data = $rows->map(fn ($row) => [$row['name'], $row['people'], $row['owing'], $money($row['owed']), $money($row['paid']), $money($row['balance']), ListExporter::date($row['last_paid_on'])]);
            $numeric = [1, 2, 3, 4, 5];
        }

        return $exporter->download(
            $company,
            $format,
            $filters['list'] === WageLedgerService::TERMINATED ? 'Salaries owed to terminated staff' : 'Salaries owed',
            $columns,
            $data->all(),
            subtitle: $this->filterText($filters),
            numericColumns: $numeric,
            stats: [
                'Owed' => $money($rows->sum('owed')),
                'Paid' => $money($rows->sum('paid')),
                'Still owed' => $money($rows->sum('balance')),
            ],
            landscape: true,
            emptyMessage: 'No salaries match these filters.',
        );
    }

    public function statement(Request $request): Response
    {
        $this->authorizeView();
        $company = $this->company();
        [$scope, $title, $accounts] = $this->scope($request, $company);

        return Inertia::render('Erp/Hrm/Wages/Statement', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'scope' => $scope,
            'title' => $title,
            'account' => $scope['type'] === 'person' ? $this->ledger->row($accounts->first()) + ['aliases' => $accounts->first()->aliases ?? []] : null,
            'statement' => $this->ledger->statement($company, $accounts->pluck('id'), $scope['type'] === 'person'),
            'people' => $scope['type'] === 'person' ? [] : $accounts->map(fn (WageAccount $account) => $this->ledger->row($account))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'canManage' => $this->canManage(),
            'books' => $scope['type'] === 'person' && $this->canManage() ? $this->booksProps($company) : null,
        ]);
    }

    public function statementExport(Request $request, string $format, ListExporter $exporter, SavedSignatures $signatures)
    {
        $this->authorizeView();
        $company = $this->company();
        [$scope, $title, $accounts] = $this->scope($request, $company);
        $statement = $this->ledger->statement($company, $accounts->pluck('id'), $scope['type'] === 'person');
        $money = fn ($amount) => $amount ? number_format((float) $amount, 2, '.', '') : '';
        $grouped = $scope['type'] !== 'person';

        $columns = $grouped ? ['Date', 'Description', 'People', 'Owed', 'Paid', 'Balance'] : ['Date', 'Description', 'Owed', 'Paid', 'Balance'];
        $rows = array_map(fn ($line) => $grouped
            ? [ListExporter::date($line['date']), $line['description'], $line['people'], $money($line['owed']), $money($line['paid']), number_format($line['balance'], 2, '.', '')]
            : [ListExporter::date($line['date']), $line['description'], $money($line['owed']), $money($line['paid']), number_format($line['balance'], 2, '.', '')], $statement['lines']);

        return $exporter->download(
            $company,
            $format,
            'Salary statement',
            $columns,
            $rows,
            subtitle: $title.' · as at '.ListExporter::date(now()),
            numericColumns: $grouped ? [2, 3, 4, 5] : [2, 3, 4],
            stats: [
                'Owed' => number_format($statement['owed'], 2),
                'Paid' => number_format($statement['paid'], 2),
                'Still owed' => number_format($statement['balance'], 2),
            ],
            emptyMessage: 'Nothing has been owed or paid yet.',
            signOff: $this->signOff($request, $company, $scope, $accounts, $signatures),
        );
    }

    /**
     * Compiled by the person printing the statement, acknowledged by the employee (or,
     * for a department or employer, whoever receives it), authorised by the owner.
     */
    private function signOff(Request $request, Company $company, array $scope, Collection $accounts, SavedSignatures $signatures): array
    {
        // Compiled by the company's HR manager; with none set up, by whoever prints it.
        $compiler = $signatures->hrManager($company) ?? $signatures->block($request->user(), $company, 'Human Resources');
        $owner = $signatures->owner($company);

        return [
            [
                'role' => 'Compiled by',
                ...$compiler,
                'date' => ListExporter::date(now()),
            ],
            [
                'role' => 'Acknowledged by',
                'name' => $scope['type'] === 'person' ? $accounts->first()->name : null,
                'title' => $scope['type'] === 'person' ? 'Employee' : 'For '.$scope['value'],
                'signature' => null,
                'date' => null,
            ],
            [
                'role' => 'Authorised by',
                'name' => $owner['name'] ?? null,
                'title' => $owner['title'] ?? 'Owner',
                'signature' => $owner['signature'] ?? null,
                'date' => null,
            ],
        ];
    }

    /** A payment made, or an extra amount owed, recorded by hand. */
    public function storeEntry(Request $request, AuditLogService $audit, WagePayrollService $books): RedirectResponse
    {
        $this->authorizeManage();
        $company = $this->company();
        $data = $request->validate([
            'wage_account_id' => ['required', 'integer', Rule::exists('hrm_wage_accounts', 'id')->where('company_id', $company->id)],
            ...$this->entryRules($company),
        ]);
        $account = WageAccount::query()->findOrFail($data['wage_account_id']);
        $paidFrom = $this->paidFrom($data, $company, $books);

        $entry = DB::transaction(function () use ($account, $company, $data, $paidFrom, $request, $books) {
            $entry = $account->entries()->create([
                'company_id' => $company->id,
                'kind' => $data['kind'],
                'entry_date' => $data['entry_date'],
                'period_label' => trim((string) ($data['period_label'] ?? '')) ?: ListExporter::date($data['entry_date']),
                'amount' => round((float) $data['amount'], 2),
                'department' => $data['kind'] === WageEntry::PAID ? $account->department : null,
                'source' => WageEntry::SOURCE_MANUAL,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'paid_from_account_id' => $paidFrom,
                'created_by' => $request->user()->id,
            ]);
            $books->post($entry, $request->user());

            return $entry;
        });
        $audit->record($company, 'hrm.wages.entry_recorded', $entry, changes: ['kind' => $entry->kind, 'amount' => $entry->amount, 'account' => $account->name, 'paid_from_account_id' => $paidFrom], actor: $request->user());

        return back()->with('success', ($data['kind'] === WageEntry::PAID
            ? 'Payment of '.number_format($entry->amount, 2).' recorded for '.$account->name.'.'
            : 'Amount owed of '.number_format($entry->amount, 2).' added for '.$account->name.'.').($paidFrom ? ' Posted to the books.' : ''));
    }

    /**
     * Corrects an amount owed or paid. A line from a spreadsheet can be corrected too;
     * importing that spreadsheet again replaces it with what the spreadsheet says. A payment
     * already in the books is reversed there and posted again as corrected.
     */
    public function updateEntry(Request $request, WageEntry $entry, AuditLogService $audit, WagePayrollService $books): RedirectResponse
    {
        $this->authorizeManage();
        $company = $this->company();
        abort_unless((int) $entry->company_id === (int) $company->id, 404);
        $data = $request->validate($this->entryRules($company));
        $paidFrom = $this->paidFrom($data, $company, $books, $entry);
        $before = $entry->only(['kind', 'entry_date', 'amount', 'period_label', 'reference', 'notes', 'paid_from_account_id']);
        $account = $entry->account;

        $values = [
            'kind' => $data['kind'],
            'entry_date' => $data['entry_date'],
            'amount' => round((float) $data['amount'], 2),
            'period_label' => trim((string) ($data['period_label'] ?? '')) ?: ListExporter::date($data['entry_date']),
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'paid_from_account_id' => $paidFrom,
        ];
        $saved = DB::transaction(function () use ($entry, $values, $account, $request, $books) {
            $entry->fill($values);
            if ($entry->isDirty('kind')) {
                $entry->department = $values['kind'] === WageEntry::PAID ? $account?->department : null;
            }
            $moneyChanged = $entry->isDirty(['kind', 'entry_date', 'amount', 'paid_from_account_id']);
            if (! $entry->journal_entry_id || ! $moneyChanged) {
                $entry->save();
                if (! $entry->journal_entry_id) {
                    $books->post($entry, $request->user());
                }

                return $entry;
            }

            // In the books already: reverse that posting and record the corrected line afresh.
            $original = WageEntry::query()->findOrFail($entry->id);
            $books->reverse($original, $request->user());
            $replacement = $original->replicate(['journal_entry_id']);
            $replacement->fill($entry->only(array_keys($values)) + ['department' => $entry->department]);
            $original->delete();
            $replacement->save();
            $books->post($replacement, $request->user());

            return $replacement;
        });
        $audit->record($this->company(), 'hrm.wages.entry_updated', $saved, changes: ['before' => $before, 'after' => $saved->only(array_keys($before))], actor: $request->user());

        return back()->with('success', 'Line updated.'.($saved->journal_entry_id ? ' The books show the corrected payment.' : '').$this->importNote($saved));
    }

    public function destroyEntry(Request $request, WageEntry $entry, AuditLogService $audit, WagePayrollService $books): RedirectResponse
    {
        $this->authorizeManage();
        abort_unless((int) $entry->company_id === (int) $this->company()->id, 404);
        $posted = (bool) $entry->journal_entry_id;
        DB::transaction(function () use ($entry, $request, $books) {
            $books->reverse($entry, $request->user());
            $entry->delete();
        });
        $audit->record($this->company(), 'hrm.wages.entry_deleted', $entry, changes: ['kind' => $entry->kind, 'amount' => $entry->amount, 'source' => $entry->source, 'reversed_in_books' => $posted], actor: $request->user());

        return back()->with('success', 'Line removed.'.($posted ? ' The payment was reversed in the books.' : '').$this->importNote($entry));
    }

    private function importNote(WageEntry $entry): string
    {
        return ! $entry->fromSpreadsheet() ? ''
            : ' It came from a spreadsheet: importing that spreadsheet again brings back what the spreadsheet says, so correct the spreadsheet too.';
    }

    /** @return array<string, array<int, mixed>> */
    private function entryRules(Company $company): array
    {
        return [
            'kind' => ['required', Rule::in([WageEntry::PAID, WageEntry::OWED])],
            'entry_date' => ['required', 'date', 'before_or_equal:'.now()->addDays(31)->toDateString()],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'period_label' => ['nullable', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'paid_from_account_id' => ['nullable', 'integer'],
        ];
    }

    /** The cash or bank account a payment came from, checked; null when it is not posted. */
    private function paidFrom(array $data, Company $company, WagePayrollService $books, ?WageEntry $entry = null): ?int
    {
        $id = (int) ($data['paid_from_account_id'] ?? 0);
        if ($id === 0 || $data['kind'] !== WageEntry::PAID) {
            if ($entry?->journal_entry_id && $data['kind'] === WageEntry::PAID && ! $this->canPostPayments()) {
                return $entry->paid_from_account_id; // someone without books access keeps the account as it was
            }

            return null;
        }
        if ($entry?->paid_from_account_id === $id) {
            return $id;
        }
        if (! $this->canPostPayments()) {
            throw ValidationException::withMessages(['paid_from_account_id' => 'Only Finance can post salary payments to the books.']);
        }
        if ($reason = $books->cannotPost($company)) {
            throw ValidationException::withMessages(['paid_from_account_id' => $reason]);
        }
        if (! $books->payingAccounts($company)->contains('id', $id)) {
            throw ValidationException::withMessages(['paid_from_account_id' => 'Choose one of the cash or bank accounts.']);
        }

        return $id;
    }

    private function canPostPayments(): bool
    {
        return $this->allowsErpPermission('erp.hrm.payroll.finance');
    }

    /**
     * Terminates the employees of the people selected, moving them to the terminated list
     * where what they are still owed is paid. Anyone not yet on the staff list is added first.
     */
    public function terminate(Request $request, EmployeeService $employees): RedirectResponse
    {
        abort_unless($this->canTerminate(), 403);
        $company = $this->company();
        $data = $request->validate([
            'termination_date' => ['required', 'date'],
            'termination_reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $ids = $this->selectedIds($request, $company, WageLedgerService::CURRENT);
        $this->staff->addMissing($company, $request->user(), $ids);

        $done = 0;
        WageAccount::query()->with('employee')->whereIn('id', $ids)->get()->each(function (WageAccount $account) use ($employees, $request, $data, &$done) {
            if ($account->employee && $account->employee->canBeTerminated()) {
                $employees->terminateEmployee($request->user(), $account->employee, $data);
                $done++;
            }
        });

        return redirect()->route('erp.hrm.wages.index', ['list' => WageLedgerService::TERMINATED])
            ->with('success', $done.' '.($done === 1 ? 'person' : 'people').' terminated and moved to the terminated list.');
    }

    /** Undoes a termination: the people selected go back to current staff, keeping their hire date. */
    public function reinstate(Request $request, EmployeeService $employees): RedirectResponse
    {
        abort_unless($this->canTerminate(), 403);
        $company = $this->company();
        $ids = $this->selectedIds($request, $company, WageLedgerService::TERMINATED);

        $done = 0;
        WageAccount::query()->with('employee')->whereIn('id', $ids)->get()->each(function (WageAccount $account) use ($employees, $request, &$done) {
            if ($account->employee?->status === EmployeeStatus::Terminated) {
                $employees->rehireEmployee($request->user(), $account->employee, ['rehire_date' => $account->employee->hire_date?->toDateString()]);
                $done++;
            }
        });

        return redirect()->route('erp.hrm.wages.index')
            ->with('success', $done.' '.($done === 1 ? 'person' : 'people').' moved back to current staff.');
    }

    /**
     * The people chosen on a list: those ticked, or everyone matching the list's filters.
     *
     * @return list<int>
     */
    private function selectedIds(Request $request, Company $company, string $list): array
    {
        $data = $request->validate([
            'all' => ['boolean'],
            'ids' => ['required_without:all', 'array', 'max:2000'],
            'ids.*' => ['integer'],
            'filters' => ['array'],
        ]);
        if ($data['all'] ?? false) {
            $filters = new Request($data['filters'] ?? []);
            $query = $this->peopleQuery($company, ['list' => $list] + $this->filters($filters));
        } else {
            $query = $this->ledger->accounts($company, ['list' => $list])->whereIn('id', $data['ids'] ?? []);
        }
        $ids = $query->pluck('hrm_wage_accounts.id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            throw ValidationException::withMessages(['ids' => 'Choose at least one person on this list.']);
        }

        return $ids;
    }

    /* ------------------------------------------------------------------ import */

    public function import(Request $request): Response
    {
        $this->authorizeManage();
        $company = $this->company();
        $pending = $request->session()->get(self::SESSION_KEY);
        $preview = null;

        if ($pending && Storage::disk('local')->exists($pending['path'])) {
            $path = Storage::disk('local')->path($pending['path']);
            if ($pending['type'] === 'owed') {
                $read = $this->importer->readOwed($path);
                $preview = [
                    'type' => 'owed',
                    'file' => $pending['name'],
                    'sheet' => $read['sheet'],
                    'months' => $read['months'],
                    'employers' => $read['employers'],
                    'people' => count($read['people']),
                ];
            } else {
                $read = $this->importer->readPayments($company, $path, $pending['year']);
                $preview = [
                    'type' => 'payments',
                    'file' => $pending['name'],
                    'undated' => $read['undated'],
                    'lines' => $read['lines'],
                    'accounts' => WageAccount::query()->where('company_id', $company->id)->orderBy('name')->get(['id', 'code', 'name', 'employer']),
                    'replaces' => WageEntry::query()->where('company_id', $company->id)->where('source', WageEntry::SOURCE_PAID_IMPORT)->count(),
                    // The payments from the last import, so the preview can show what is new, changed or gone.
                    'previous' => WageEntry::query()
                        ->where('company_id', $company->id)
                        ->where('source', WageEntry::SOURCE_PAID_IMPORT)
                        ->orderBy('entry_date')
                        ->get(['wage_account_id', 'department', 'entry_date', 'amount'])
                        ->map(fn (WageEntry $entry) => [
                            'account_id' => $entry->wage_account_id,
                            'department' => (string) $entry->department,
                            'date' => $entry->entry_date->toDateString(),
                            'amount' => (float) $entry->amount,
                        ])
                        ->all(),
                ];
            }
        } elseif ($pending) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return Inertia::render('Erp/Hrm/Wages/Import', [
            'company' => $company->only(['id', 'code', 'name']),
            'preview' => $preview,
            'accountCount' => WageAccount::query()->where('company_id', $company->id)->count(),
            'year' => (int) now()->year,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate([
            'type' => ['required', Rule::in(['owed', 'payments'])],
            'file' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);
        $this->forgetPending($request);

        $file = $data['file'];
        $path = $file->storeAs('wage-imports', Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'xlsx'), 'local');
        $request->session()->put(self::SESSION_KEY, [
            'type' => $data['type'],
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'year' => (int) ($data['year'] ?? now()->year),
        ]);

        return redirect()->route('erp.hrm.wages.import');
    }

    public function commit(Request $request): RedirectResponse
    {
        $this->authorizeManage();
        $company = $this->company();
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! $pending || ! Storage::disk('local')->exists($pending['path'])) {
            return redirect()->route('erp.hrm.wages.import')->withErrors(['file' => 'Upload the spreadsheet again; the earlier upload has expired.']);
        }
        $path = Storage::disk('local')->path($pending['path']);

        if ($pending['type'] === 'owed') {
            $data = $request->validate(['employers' => ['required', 'array', 'min:1'], 'employers.*' => ['string', 'max:160']]);
            $result = $this->importer->importOwed($company, $this->importer->readOwed($path), $data['employers'], $request->user());
            $message = 'Amounts owed brought in for '.$result['people'].' people, '.number_format($result['total'], 2).' in all.';
        } else {
            $data = $request->validate([
                'choices' => ['array'],
                'choices.*' => ['nullable', 'integer'],
                'skip_columns' => ['array'],
                'skip_columns.*' => ['string', 'max:200'],
            ]);
            $read = $this->importer->readPayments($company, $path, $pending['year']);
            $skip = $data['skip_columns'] ?? [];
            $read['lines'] = array_map(function ($line) use ($skip) {
                $line['payments'] = array_values(array_filter($line['payments'], fn ($payment) => ! in_array($line['department'].' column '.$payment['column'], $skip, true)));

                return $line;
            }, $read['lines']);
            $result = $this->importer->importPayments($company, $read, $data['choices'] ?? [], $request->user());
            $message = 'Payments brought in: '.$result['payments'].' payments to '.$result['people'].' people, '.number_format($result['total'], 2).' in all.'
                .($result['skipped'] ? ' '.$result['skipped'].' names were left out.' : '');
        }

        $this->forgetPending($request);
        // Everyone brought in goes on the staff list too.
        if ($this->canAddEmployees()) {
            $message = trim($message.' '.$this->staffMessage($this->staff->addMissing($company, $request->user())));
        }

        return redirect()->route('erp.hrm.wages.index')->with('success', $message);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->authorizeManage();
        $this->forgetPending($request);

        return redirect()->route('erp.hrm.wages.import');
    }

    /* ------------------------------------------------------------------ helpers */

    private function peopleQuery(Company $company, array $filters)
    {
        $query = $this->ledger->accounts($company, $filters);
        $balance = "(select coalesce(sum(case when e.kind = 'owed' then e.amount else -e.amount end), 0) from hrm_wage_entries e where e.wage_account_id = hrm_wage_accounts.id)";

        if ($filters['status'] === 'owing') {
            $query->whereRaw("$balance > 0.004");
        } elseif ($filters['status'] === 'settled') {
            $query->whereRaw("$balance <= 0.004");
        }

        return match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'paid' => $query->orderByRaw("(select coalesce(sum(e.amount), 0) from hrm_wage_entries e where e.wage_account_id = hrm_wage_accounts.id and e.kind = 'paid') desc")->orderBy('name'),
            'recent' => $query->orderByRaw("(select max(e.entry_date) from hrm_wage_entries e where e.wage_account_id = hrm_wage_accounts.id and e.kind = 'paid') desc")->orderBy('name'),
            default => $query->orderByRaw("$balance desc")->orderBy('name'),
        };
    }

    /** @return array{0: array{type: string, value: string|int}, 1: string, 2: Collection} */
    private function scope(Request $request, Company $company): array
    {
        $data = $request->validate([
            'account' => ['nullable', 'integer'],
            'department' => ['nullable', 'string', 'max:160'],
            'employer' => ['nullable', 'string', 'max:160'],
            'list' => ['nullable', Rule::in([WageLedgerService::CURRENT, WageLedgerService::TERMINATED])],
        ]);
        $list = $data['list'] ?? null;

        if (! empty($data['account'])) {
            $account = $this->ledger->accounts($company)->findOrFail($data['account']);

            return [['type' => 'person', 'value' => $account->id], $account->name.($account->code ? ' ('.$account->code.')' : ''), collect([$account])];
        }
        foreach (['department', 'employer'] as $type) {
            if (! empty($data[$type])) {
                $accounts = $this->ledger->accounts($company, [$type => $data[$type], 'list' => $list])->get();
                abort_if($accounts->isEmpty(), 404);

                return [['type' => $type, 'value' => $data[$type], 'list' => $list], $data[$type].($list === WageLedgerService::TERMINATED ? ' · terminated staff' : ''), $accounts];
            }
        }
        abort(404);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'view' => ['nullable', Rule::in(['people', 'departments', 'employers'])],
            'status' => ['nullable', Rule::in(['owing', 'settled', 'all'])],
            'employer' => ['nullable', 'string', 'max:160'],
            'department' => ['nullable', 'string', 'max:160'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', Rule::in(['balance', 'name', 'paid', 'recent'])],
            'list' => ['nullable', Rule::in([WageLedgerService::CURRENT, WageLedgerService::TERMINATED])],
        ]);

        return [
            'list' => $data['list'] ?? WageLedgerService::CURRENT,
            'view' => $data['view'] ?? 'people',
            'status' => $data['status'] ?? 'owing',
            'employer' => $data['employer'] ?? '',
            'department' => $data['department'] ?? '',
            'search' => trim((string) ($data['search'] ?? '')),
            'sort' => $data['sort'] ?? 'balance',
        ];
    }

    private function filterText(array $filters): string
    {
        return implode(' · ', array_filter([
            $filters['list'] === WageLedgerService::TERMINATED ? 'Terminated staff' : 'Current staff',
            $filters['view'] === 'people' ? ['owing' => 'People still owed', 'settled' => 'People paid in full', 'all' => 'Everyone'][$filters['status']] : 'By '.rtrim($filters['view'], 's'),
            $filters['employer'] ?: null,
            $filters['department'] ?: null,
            $filters['search'] !== '' ? 'Matching "'.$filters['search'].'"' : null,
            'As at '.ListExporter::date(now()),
        ]));
    }

    private function forgetPending(Request $request): void
    {
        $pending = $request->session()->pull(self::SESSION_KEY);
        if ($pending) {
            Storage::disk('local')->delete($pending['path']);
        }
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->requireActiveCompany();
    }

    private function canTerminate(): bool
    {
        return $this->canManage() && $this->allowsErpPermission('erp.hrm.employee.terminate');
    }

    private function canAddEmployees(): bool
    {
        return $this->canManage() && $this->allowsErpPermission('erp.hrm.employee.manage');
    }

    /** @param  array{linked: int, created: int, departments: int, placed: int}  $result */
    private function staffMessage(array $result): string
    {
        $parts = [];
        if ($result['created']) {
            $parts[] = $result['created'].' added to the staff list';
        }
        if ($result['restored'] ?? 0) {
            $parts[] = $result['restored'].' deleted employee '.($result['restored'] === 1 ? 'record' : 'records').' brought back';
        }
        if ($result['linked']) {
            $parts[] = $result['linked'].' matched to existing employees';
        }
        if ($result['placed']) {
            $parts[] = $result['placed'].' placed in their department';
        }
        if ($result['departments']) {
            $parts[] = $result['departments'].' new '.($result['departments'] === 1 ? 'department' : 'departments');
        }

        return $parts === [] ? '' : 'Staff list: '.implode(', ', $parts).'.';
    }

    private function canManage(): bool
    {
        return $this->allowsErpPermission('erp.hrm.payroll.manage') || $this->allowsErpPermission('erp.hrm.payroll.finance');
    }

    private function authorizeView(): void
    {
        abort_unless($this->canManage() || $this->allowsErpPermission('erp.hrm.payroll.view'), 403);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }
}
