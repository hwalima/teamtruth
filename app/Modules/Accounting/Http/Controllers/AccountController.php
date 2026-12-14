<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ListExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The chart of accounts as list, view, add and edit pages. */
class AccountController extends Controller
{
    public const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    public function index(Request $request): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $filters = $this->filters($request);

        $accounts = $this->filtered($filters)
            ->with('parent:id,code,name')
            ->withSum('lines as debit_sum', 'debit')
            ->withSum('lines as credit_sum', 'credit')
            ->orderBy('code')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AccountingAccount $account) => $this->listItem($account));

        $base = fn () => $this->filtered([...$filters, 'status' => 'all']);

        return Inertia::render('Erp/Accounting/Accounts/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'accounts' => $accounts,
            'filters' => $filters,
            'counts' => [
                'active' => $base()->where('is_active', true)->count(),
                'inactive' => $base()->where('is_active', false)->count(),
            ],
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    public function export(Request $request, string $format, ListExporter $exporter)
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $filters = $this->filters($request);

        $accounts = $this->filtered($filters)
            ->with('parent:id,code')
            ->withSum('lines as debit_sum', 'debit')
            ->withSum('lines as credit_sum', 'credit')
            ->orderBy('code')
            ->limit(5000)
            ->get();

        $rows = $accounts->map(fn (AccountingAccount $account) => [
            $account->code,
            $account->name,
            ucfirst($account->account_type),
            $account->parent?->code,
            $account->is_group ? 'Group' : 'Posting',
            $account->is_active ? 'Active' : 'Inactive',
            $account->is_group ? '' : $this->balance($account),
        ])->all();

        return $exporter->download(
            $company,
            $format,
            'Chart of accounts',
            ['Code', 'Account', 'Type', 'Parent', 'Kind', 'Status', 'Balance ('.$company->default_currency.')'],
            $rows,
            subtitle: implode(' · ', array_filter([
                ['active' => 'Active accounts', 'inactive' => 'Inactive accounts', 'all' => 'All accounts'][$filters['status']],
                $filters['type'] ? ucfirst($filters['type']).' accounts' : null,
                $filters['search'] !== '' ? 'Matching "'.$filters['search'].'"' : null,
            ])),
            numericColumns: [6],
            stats: ['Accounts' => number_format($accounts->count())],
            emptyMessage: 'No accounts match these filters.',
        );
    }

    public function show(AccountingAccount $account): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $account->load(['parent:id,code,name', 'children:id,parent_id,code,name,is_active'])
            ->loadSum('lines as debit_sum', 'debit')
            ->loadSum('lines as credit_sum', 'credit')
            ->loadCount('lines');

        $lines = JournalEntryLine::query()
            ->where('account_id', $account->id)
            ->with('journalEntry:id,document_number,entry_date,description,reference')
            ->join('accounting_journal_entries as entries', 'entries.id', '=', 'accounting_journal_entry_lines.journal_entry_id')
            ->orderByDesc('entries.entry_date')
            ->orderByDesc('accounting_journal_entry_lines.id')
            ->limit(25)
            ->get(['accounting_journal_entry_lines.*']);

        return Inertia::render('Erp/Accounting/Accounts/Show', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'account' => [
                ...$this->listItem($account),
                'children' => $account->children->sortBy('code')->values(),
                'lines_count' => $account->lines_count,
            ],
            'lines' => $lines->map(fn (JournalEntryLine $line) => [
                'id' => $line->id,
                'description' => $line->description,
                'debit' => $line->debit,
                'credit' => $line->credit,
                'entry' => $line->journalEntry,
            ]),
            'canManage' => $this->allowsErpPermission('erp.accounting.manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeErpPermission('erp.accounting.manage');

        return $this->form(null, $request->query('type'));
    }

    public function edit(AccountingAccount $account): Response
    {
        $this->authorizeErpPermission('erp.accounting.manage');

        return $this->form($account);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $validated = $this->validated($request, null);

        $account = AccountingAccount::query()->create([...$validated, 'company_id' => $company->id, 'is_active' => true]);
        app(AuditLogService::class)->record(
            $company,
            'accounting.account.created',
            $account,
            changes: ['after' => $account->only(['code', 'name', 'account_type', 'parent_id', 'is_group', 'allow_reconciliation'])],
            actor: $request->user(),
        );

        return redirect()->route('erp.accounting.accounts.show', $account)->with('success', __('Account created.'));
    }

    public function update(Request $request, AccountingAccount $account): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $validated = $this->validated($request, $account);

        $fields = ['code', 'name', 'account_type', 'parent_id', 'is_group', 'allow_reconciliation', 'is_active'];
        $before = $account->only($fields);
        $account->update($validated);
        $plain = fn (array $values) => array_map(fn ($v) => is_bool($v) ? (string) (int) $v : (string) $v, $values);
        $changed = array_keys(array_diff_assoc($plain($account->only($fields)), $plain($before)));
        if ($changed !== []) {
            app(AuditLogService::class)->record(
                $company,
                'accounting.account.updated',
                $account,
                changes: ['before' => array_intersect_key($before, array_flip($changed)), 'after' => $account->only($changed)],
                actor: $request->user(),
            );
        }

        return redirect()->route('erp.accounting.accounts.show', $account)->with('success', __('Account saved.'));
    }

    public function toggle(Request $request, AccountingAccount $account): RedirectResponse
    {
        $this->authorizeErpPermission('erp.accounting.manage');
        $company = app(CompanyContext::class)->requireActiveCompany();
        $account->update(['is_active' => ! $account->is_active]);
        app(AuditLogService::class)->record(
            $company,
            $account->is_active ? 'accounting.account.reactivated' : 'accounting.account.deactivated',
            $account,
            actor: $request->user(),
        );

        return back()->with('success', $account->is_active
            ? __('Account reactivated.')
            : __('Account deactivated. Its history stays; nothing new can be posted to it.'));
    }

    private function form(?AccountingAccount $account, mixed $type = null): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $used = $account ? $account->lines()->exists() : false;
        $hasChildren = $account ? $account->children()->exists() : false;

        return Inertia::render('Erp/Accounting/Accounts/Form', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'account' => $account?->only(['id', 'code', 'name', 'account_type', 'parent_id', 'is_group', 'allow_reconciliation', 'is_active']),
            'defaultType' => in_array($type, self::TYPES, true) ? $type : 'asset',
            'groups' => AccountingAccount::query()
                ->where('is_group', true)
                ->where('is_active', true)
                ->when($account, fn (Builder $q) => $q->whereKeyNot($account->id))
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'account_type']),
            // Posted lines fix the type; children fix it as a group.
            'locked' => ['type' => $used || $hasChildren, 'group' => $used || $hasChildren],
        ]);
    }

    private function validated(Request $request, ?AccountingAccount $account): array
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $locked = $account && ($account->lines()->exists() || $account->children()->exists());
        if ($locked) {
            $request->merge(['account_type' => $account->account_type, 'is_group' => $account->is_group]);
        }

        $validated = $request->validate([
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('accounting_accounts', 'code')->where('company_id', $company->id)->ignore($account?->id),
            ],
            'name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', Rule::in(self::TYPES)],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('accounting_accounts', 'id')
                    ->where('company_id', $company->id)
                    ->where('account_type', $request->input('account_type'))
                    ->where('is_group', true)
                    ->where('is_active', true),
            ],
            'is_group' => ['required', 'boolean'],
            'allow_reconciliation' => ['required', 'boolean'],
            ...($account ? ['is_active' => ['required', 'boolean']] : []),
        ]);

        if ($validated['is_group'] && $validated['allow_reconciliation']) {
            throw ValidationException::withMessages(['allow_reconciliation' => __('Group accounts cannot be reconciled.')]);
        }

        if ($account && isset($validated['parent_id'])) {
            // The parent may not be the account itself or one of its own sub-accounts.
            $id = (int) $validated['parent_id'];
            for ($depth = 0; $id && $depth < 50; $depth++) {
                if ($id === $account->id) {
                    throw ValidationException::withMessages(['parent_id' => __('An account cannot sit under itself or one of its own sub-accounts.')]);
                }
                $id = (int) AccountingAccount::query()->whereKey($id)->value('parent_id');
            }
        }

        return $validated;
    }

    /** @return array{search: string, status: string, type: ?string} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'type' => ['nullable', Rule::in(self::TYPES)],
        ]);

        return [
            'search' => trim((string) ($validated['search'] ?? '')),
            'status' => $validated['status'] ?? 'active',
            'type' => $validated['type'] ?? null,
        ];
    }

    private function filtered(array $filters): Builder
    {
        return AccountingAccount::query()
            ->when($filters['status'] !== 'all', fn (Builder $q) => $q->where('is_active', $filters['status'] === 'active'))
            ->when($filters['type'], fn (Builder $q, string $type) => $q->where('account_type', $type))
            ->when($filters['search'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
                $q->where(fn (Builder $w) => $w->where('code', 'like', $term)->orWhere('name', 'like', $term));
            });
    }

    private function listItem(AccountingAccount $account): array
    {
        return [
            ...$account->only(['id', 'code', 'name', 'account_type', 'is_group', 'is_active', 'allow_reconciliation', 'parent_id']),
            'parent' => $account->parent,
            'balance' => $account->is_group ? null : $this->balance($account),
        ];
    }

    /** Debit minus credit for assets and expenses; credit minus debit for the rest, so a normal balance is positive. */
    private function balance(AccountingAccount $account): string
    {
        $net = (float) ($account->debit_sum ?? 0) - (float) ($account->credit_sum ?? 0);
        if (in_array($account->account_type, ['liability', 'equity', 'income'], true)) {
            $net = -$net;
        }

        return number_format($net, 2, '.', '');
    }
}
