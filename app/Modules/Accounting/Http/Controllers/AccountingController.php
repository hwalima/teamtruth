<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Accounting\Services\AccountingReportService;
use App\Modules\Accounting\Services\FiscalCalendarService;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountingController extends Controller
{
    public function index(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.view');
        $validated = $request->validate([
            'as_of' => ['nullable', 'date'],
            'ledger_from' => ['nullable', 'date_format:Y-m-d', 'required_with:ledger_to'],
            'ledger_to' => ['nullable', 'date_format:Y-m-d', 'required_with:ledger_from', 'after_or_equal:ledger_from'],
            'ledger_account_id' => [
                'nullable',
                'integer',
                Rule::exists(AccountingAccount::class, 'id')->where(function ($query) use ($company) {
                    $query->where('company_id', $company->id)
                        ->where('is_group', false);
                }),
            ],
            'profit_from' => ['nullable', 'date_format:Y-m-d', 'required_with:profit_to'],
            'profit_to' => ['nullable', 'date_format:Y-m-d', 'required_with:profit_from', 'after_or_equal:profit_from'],
        ]);
        $asOf = isset($validated['as_of'])
            ? CarbonImmutable::parse($validated['as_of'])->toDateString()
            : today()->toDateString();
        $ledgerFrom = $validated['ledger_from'] ?? today()->startOfYear()->toDateString();
        $ledgerTo = $validated['ledger_to'] ?? today()->toDateString();
        $ledgerAccountId = isset($validated['ledger_account_id']) ? (int) $validated['ledger_account_id'] : null;
        $profitFrom = $validated['profit_from'] ?? today()->startOfYear()->toDateString();
        $profitTo = $validated['profit_to'] ?? today()->toDateString();

        return Inertia::render('Erp/Accounting/Index', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'trialBalance' => app(AccountingReportService::class)->trialBalance($company, $asOf),
            'generalLedger' => app(AccountingReportService::class)->generalLedger($company, $ledgerFrom, $ledgerTo, $ledgerAccountId),
            'profitAndLoss' => app(AccountingReportService::class)->profitAndLoss($company, $profitFrom, $profitTo),
            'ledgerAccounts' => AccountingAccount::query()
                ->where('is_group', false)
                ->orderBy('code')
                ->get(['id', 'code', 'name']),
            'stats' => [
                'accounts' => AccountingAccount::query()->where('is_active', true)->count(),
                'journals' => AccountingJournal::query()->where('is_active', true)->count(),
                'openPeriods' => FiscalPeriod::query()->where('status', 'open')->count(),
                'entries' => JournalEntry::query()->count(),
            ],
            'recentEntries' => JournalEntry::query()
                ->with('journal:id,code')
                ->latest('entry_date')
                ->latest('id')
                ->limit(6)
                ->get(['id', 'journal_id', 'document_number', 'entry_date', 'description', 'debit_total']),
            'canManage' => app(ErpRoleService::class)->allows($company, $request->user(), 'erp.accounting.manage'),
        ]);
    }

    public function journals(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.view');

        return Inertia::render('Erp/Accounting/Journals', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'journals' => AccountingJournal::query()->withCount('entries')->orderBy('code')->get(),
            'canManage' => app(ErpRoleService::class)->allows($company, $request->user(), 'erp.accounting.manage'),
        ]);
    }

    public function toggleJournal(Request $request, AccountingJournal $journal): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.manage');
        $journal->update(['is_active' => ! $journal->is_active]);
        app(AuditLogService::class)->record(
            $company,
            $journal->is_active ? 'accounting.journal.reactivated' : 'accounting.journal.deactivated',
            $journal,
            actor: $request->user(),
        );

        return back()->with('success', $journal->is_active ? __('Journal reactivated.') : __('Journal deactivated. Its past entries stay as they are.'));
    }

    public function fiscalYears(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.view');

        return Inertia::render('Erp/Accounting/FiscalYears', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'fiscalYears' => FiscalYear::query()->with('periods')->orderByDesc('starts_on')->limit(20)->get(),
            'canManage' => app(ErpRoleService::class)->allows($company, $request->user(), 'erp.accounting.manage'),
        ]);
    }

    public function storeJournal(Request $request): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.manage');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('accounting_journals', 'code')->where('company_id', $company->id)],
            'name' => ['required', 'string', 'max:120'],
            'journal_type' => ['required', Rule::in(['sales', 'purchase', 'bank', 'cash', 'general', 'stock', 'payroll'])],
        ]);

        $journal = AccountingJournal::query()->create([...$validated, 'company_id' => $company->id, 'is_active' => true]);
        app(AuditLogService::class)->record(
            $company,
            'accounting.journal.created',
            $journal,
            changes: ['after' => $journal->only(['code', 'name', 'journal_type'])],
            actor: $request->user(),
        );

        return back()->with('success', __('Journal created.'));
    }

    public function storeFiscalYear(Request $request, FiscalCalendarService $service): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.manage');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('accounting_fiscal_years', 'name')->where('company_id', $company->id)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ]);

        $service->createFiscalYear($request->user(), $validated['name'], $validated['starts_on'], $validated['ends_on']);

        return back()->with('success', __('Fiscal year and monthly periods created.'));
    }

    public function lockPeriod(Request $request, FiscalPeriod $period, FiscalCalendarService $service): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.manage');
        $service->lockPeriod($period, $request->user());

        return back()->with('success', __('Accounting period locked.'));
    }

    public function postJournalEntry(Request $request, AccountingPostingService $service): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.manage');
        $validated = $request->validate([
            'journal_id' => ['required', 'integer', Rule::exists('accounting_journals', 'id')->where('company_id', $company->id)],
            'entry_date' => ['required', 'date'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'description' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.account_id' => [
                'required',
                'integer',
                Rule::exists(AccountingAccount::class, 'id')->where(function ($query) use ($company) {
                    $query->where('company_id', $company->id)
                        ->where('is_group', false)
                        ->where('is_active', true);
                }),
            ],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.project_id' => ['nullable', 'integer'],
            'lines.*.debit' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
            'lines.*.credit' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
        ]);

        $entry = $service->postManualEntry($request->user(), $validated, $validated['lines']);

        return redirect()->route('erp.accounting.entries.show', $entry)
            ->with('success', __('Journal entry :number posted.', ['number' => $entry->document_number]));
    }

    public function reverseJournalEntry(Request $request, JournalEntry $entry, AccountingPostingService $service): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizePermission($request, $company, 'erp.accounting.manage');
        $validated = $request->validate([
            'reversal_date' => ['required', 'date'],
        ]);
        $reversal = $service->reverseEntry($entry, $request->user(), $validated['reversal_date']);

        return back()->with('success', __('Journal entry reversed by :number.', ['number' => $reversal->document_number]));
    }

    private function authorizePermission(Request $request, Company $company, string $permission): void
    {
        app(ErpRoleService::class)->authorize($company, $request->user(), $permission);
    }
}
