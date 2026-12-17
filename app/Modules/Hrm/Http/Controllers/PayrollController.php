<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Models\Currency;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Hrm\Enums\ContractStatus;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeePayComponent;
use App\Modules\Hrm\Models\PayComponent;
use App\Modules\Hrm\Models\PayrollSetting;
use App\Modules\Hrm\Models\PayRun;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Models\StatutoryRate;
use App\Modules\Hrm\Models\TaxBand;
use App\Modules\Hrm\Services\GradeRateImportService;
use App\Modules\Hrm\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Payroll: setup (rules, allowances and deductions, tax tables, statutory
 * rates, ledger accounts), each person's pay, monthly pay runs and payslips.
 */
class PayrollController extends HrmController
{
    public function __construct(private PayrollService $payroll) {}

    private function canManage(): bool
    {
        return $this->allowsErpPermission('erp.hrm.payroll.manage');
    }

    private function canFinance(): bool
    {
        return $this->allowsErpPermission('erp.hrm.payroll.finance');
    }

    private function currencies(): array
    {
        return Currency::query()->orderBy('code')->pluck('code')->all();
    }

    /**
     * Currencies payroll works in: the company's own currency first, then any other on
     * active contracts or earlier pay runs. Never every currency in the system: setup
     * offers only these and lists the rates still missing for each.
     */
    private function payCurrencies(): array
    {
        $company = $this->company();
        $default = $company->default_currency ?: 'USD';
        $others = DB::table('hrm_contracts')->where('company_id', $company->id)
            ->where('status', ContractStatus::Active->value)->whereNotNull('currency_code')->distinct()->pluck('currency_code')
            ->merge(PayRun::query()->distinct()->pluck('currency_code'))
            ->filter()->unique()->reject(fn ($code) => $code === $default)->sort()->values()->all();

        return [$default, ...$others];
    }

    // ---- Setup -------------------------------------------------------

    public function setup(): InertiaResponse
    {
        abort_unless($this->canManage() || $this->canFinance(), 403);
        $settings = PayrollSetting::current();

        $tables = TaxBand::query()->orderBy('currency_code')->orderByDesc('effective_from')->orderBy('lower')->get()
            ->groupBy(fn (TaxBand $b) => $b->currency_code.'|'.$b->effective_from->toDateString())
            ->map(fn ($bands, $key) => [
                'currency_code' => explode('|', $key)[0],
                'effective_from' => explode('|', $key)[1],
                'bands' => $bands->map(fn (TaxBand $b) => $b->only(['lower', 'upper', 'rate', 'deduct']))->values(),
            ])->values();

        $payCurrencies = $this->payCurrencies();

        return Inertia::render('Erp/Hrm/Payroll/Setup', [
            'company' => ['name' => $this->company()->name],
            'settings' => $settings->only(['overtime_multiplier', 'deduct_absences', 'journal_id', ...array_keys(PayrollSetting::ACCOUNT_FIELDS)]),
            'accountFields' => PayrollSetting::ACCOUNT_FIELDS,
            'accounts' => AccountingAccount::query()->where('is_active', true)->where('is_group', false)->orderBy('code')
                ->get(['id', 'code', 'name', 'account_type']),
            'journals' => AccountingJournal::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'components' => PayComponent::query()->withCount('assignments')->orderBy('kind')->orderBy('name')->get(),
            'kinds' => PayComponent::KINDS,
            'calculations' => PayComponent::CALCULATIONS,
            'taxTables' => $tables,
            'rates' => StatutoryRate::query()->orderBy('code')->orderBy('currency_code')->orderByDesc('effective_from')->get()
                ->map(fn (StatutoryRate $r) => [...$r->only(['id', 'code', 'currency_code', 'value']), 'effective_from' => $r->effective_from->toDateString()]),
            'rateCodes' => collect(StatutoryRate::CODES)->map(fn ($c) => ['label' => $c[0], 'unit' => $c[1], 'required' => $c[2]]),
            'currencies' => $payCurrencies,
            'missing' => collect($payCurrencies)->mapWithKeys(fn ($c) => [$c => $this->payroll->missingRates($c, CarbonImmutable::now()->startOfMonth())]),
            'canManage' => $this->canManage(),
            'canFinance' => $this->canFinance(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($this->canManage(), 403);
        $data = $request->validate([
            'overtime_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
            'deduct_absences' => ['boolean'],
        ]);
        PayrollSetting::current()->update($data);

        return back()->with('success', __('Payroll rules saved.'));
    }

    public function updateAccounts(Request $request): RedirectResponse
    {
        abort_unless($this->canFinance(), 403);
        $company = $this->company()->id;
        $account = Rule::exists('accounting_accounts', 'id')->where(fn ($q) => $q->where('company_id', $company)->where('is_group', false));
        $rules = ['journal_id' => ['nullable', Rule::exists('accounting_journals', 'id')->where('company_id', $company)]];
        foreach (array_keys(PayrollSetting::ACCOUNT_FIELDS) as $field) {
            $rules[$field] = ['nullable', $account];
        }
        PayrollSetting::current()->update($request->validate($rules));

        return back()->with('success', __('Payroll accounts saved.'));
    }

    public function storeComponent(Request $request): RedirectResponse
    {
        abort_unless($this->canManage(), 403);
        PayComponent::create($this->componentData($request));

        return back()->with('success', __('Saved.'));
    }

    public function updateComponent(Request $request, PayComponent $component): RedirectResponse
    {
        abort_unless($this->canManage(), 403);
        $component->update($this->componentData($request, $component));

        return back()->with('success', __('Saved.'));
    }

    public function destroyComponent(PayComponent $component): RedirectResponse
    {
        abort_unless($this->canManage(), 403);
        $component->delete();

        return back()->with('success', __('Removed. Payslips already worked out keep it.'));
    }

    private function componentData(Request $request, ?PayComponent $component = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('hrm_pay_components', 'name')->where('company_id', $this->company()->id)->ignore($component?->id)],
            'kind' => ['required', Rule::in(array_keys(PayComponent::KINDS))],
            'calculation' => ['required', Rule::in(array_keys(PayComponent::CALCULATIONS))],
            'taxable' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
    }

    /** Save a whole PAYE table for one currency and effective date, replacing any table with that date. */
    public function storeTaxTable(Request $request): RedirectResponse
    {
        abort_unless($this->canFinance(), 403);
        $data = $request->validate([
            'currency_code' => ['required', Rule::in($this->currencies())],
            'effective_from' => ['required', 'date'],
            'bands' => ['required', 'array', 'min:1', 'max:20'],
            'bands.*.lower' => ['required', 'numeric', 'min:0'],
            'bands.*.upper' => ['nullable', 'numeric', 'gt:bands.*.lower'],
            'bands.*.rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'bands.*.deduct' => ['nullable', 'numeric', 'min:0'],
        ]);
        $bands = collect($data['bands'])->sortBy(fn ($b) => (float) $b['lower'])->values();
        foreach ($bands as $i => $band) {
            if ($band['upper'] === null && $i < $bands->count() - 1) {
                return back()->withErrors(['bands' => __('Only the top band may be left open-ended.')]);
            }
        }
        $date = CarbonImmutable::parse($data['effective_from'])->toDateString();

        DB::transaction(function () use ($data, $bands, $date) {
            TaxBand::query()->where('currency_code', $data['currency_code'])->whereDate('effective_from', $date)->delete();
            foreach ($bands as $band) {
                TaxBand::create([
                    'currency_code' => $data['currency_code'],
                    'effective_from' => $date,
                    'lower' => $band['lower'],
                    'upper' => $band['upper'],
                    'rate' => $band['rate'],
                    'deduct' => $band['deduct'] ?? 0,
                ]);
            }
        });

        return back()->with('success', __('PAYE table saved.'));
    }

    public function destroyTaxTable(Request $request): RedirectResponse
    {
        abort_unless($this->canFinance(), 403);
        $data = $request->validate(['currency_code' => ['required', 'string', 'size:3'], 'effective_from' => ['required', 'date']]);
        TaxBand::query()->where('currency_code', $data['currency_code'])
            ->whereDate('effective_from', CarbonImmutable::parse($data['effective_from'])->toDateString())->delete();

        return back()->with('success', __('PAYE table removed.'));
    }

    public function storeRate(Request $request): RedirectResponse
    {
        abort_unless($this->canFinance(), 403);
        $data = $request->validate([
            'code' => ['required', Rule::in(array_keys(StatutoryRate::CODES))],
            'currency_code' => ['required', Rule::in($this->currencies())],
            'effective_from' => ['required', 'date'],
            'value' => ['required', 'numeric', 'min:0', (StatutoryRate::CODES[$request->input('code')][1] ?? 'percent') === 'percent' ? 'max:100' : 'max:999999999'],
        ]);
        StatutoryRate::query()->updateOrCreate(
            ['code' => $data['code'], 'currency_code' => $data['currency_code'], 'effective_from' => CarbonImmutable::parse($data['effective_from'])->toDateString()],
            ['value' => $data['value']],
        );

        return back()->with('success', __('Rate saved.'));
    }

    public function destroyRate(StatutoryRate $rate): RedirectResponse
    {
        abort_unless($this->canFinance(), 403);
        $rate->delete();

        return back()->with('success', __('Rate removed.'));
    }

    // ---- Staff pay ---------------------------------------------------

    public function staff(Request $request): InertiaResponse
    {
        $search = trim((string) $request->query('search', ''));
        $employees = Employee::query()
            ->whereNull('termination_date')
            ->with(['currentContract', 'department:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")->orWhere('employee_number', 'like', "%{$search}%")))
            ->orderBy('first_name')->orderBy('last_name')
            ->get();
        $assignments = EmployeePayComponent::query()->whereIn('employee_id', $employees->pluck('id'))->get()->groupBy('employee_id');

        return Inertia::render('Erp/Hrm/Payroll/Staff', [
            'staff' => $employees->map(fn (Employee $e) => [
                'id' => $e->id,
                'employee_number' => $e->employee_number,
                'first_name' => $e->first_name,
                'last_name' => $e->last_name,
                'department' => $e->department?->name,
                'pay_basis' => $e->pay_basis,
                'contract' => $e->currentContract ? [
                    'basic_salary' => $e->currentContract->basic_salary,
                    'currency_code' => $e->currentContract->currency_code,
                    'pay_frequency' => $e->currentContract->pay_frequency?->value,
                    'monthly' => round(PayrollService::monthlyBasic($e->currentContract), 2),
                ] : null,
                'components' => $assignments->get($e->id, collect())->map(fn ($a) => ['pay_component_id' => $a->pay_component_id, 'amount' => $a->amount])->values(),
            ]),
            'components' => PayComponent::query()->where('is_active', true)->orderBy('kind')->orderBy('name')->get(['id', 'name', 'kind', 'calculation']),
            'payBases' => Employee::PAY_BASES,
            'filters' => ['search' => $search],
        ]);
    }

    public function updateStaff(Request $request, Employee $employee): RedirectResponse
    {
        $company = $this->company()->id;
        $data = $request->validate([
            'pay_basis' => ['required', Rule::in(array_keys(Employee::PAY_BASES))],
            'components' => ['array', 'max:30'],
            'components.*.pay_component_id' => ['required', 'distinct', Rule::exists('hrm_pay_components', 'id')->where('company_id', $company)],
            'components.*.amount' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        DB::transaction(function () use ($employee, $data) {
            $employee->update(['pay_basis' => $data['pay_basis']]);
            EmployeePayComponent::query()->where('employee_id', $employee->id)->delete();
            foreach ($data['components'] ?? [] as $row) {
                EmployeePayComponent::create(['employee_id' => $employee->id, 'pay_component_id' => $row['pay_component_id'], 'amount' => $row['amount']]);
            }
        });

        return back()->with('success', __('Pay details saved for :name.', ['name' => $employee->full_name]));
    }

    // ---- Grades and pay rates from a spreadsheet ---------------------

    private const RATES_SESSION = 'hrm.payroll.rates_import';

    public function rates(Request $request, GradeRateImportService $importer): InertiaResponse
    {
        $company = $this->company();
        $pending = $request->session()->get(self::RATES_SESSION);
        $preview = null;
        if ($pending && Storage::disk('local')->exists($pending['path'])) {
            $read = $importer->read(Storage::disk('local')->path($pending['path']));
            $preview = ['file' => $pending['name'], 'warnings' => $read['warnings'], 'rows' => $importer->match($company, $read['rows'])];
        } elseif ($pending) {
            $request->session()->forget(self::RATES_SESSION);
        }

        return Inertia::render('Erp/Hrm/Payroll/Rates', [
            'preview' => $preview,
            'employees' => $preview ? $importer->employees($company)->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => $e->full_name,
                'number' => $e->employee_number,
                'current' => $importer->current($e),
            ])->values() : [],
            'currency' => $company->default_currency ?: 'USD',
            'today' => now()->toDateString(),
        ]);
    }

    public function uploadRates(Request $request): RedirectResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv']]);
        $this->forgetRates($request);
        $file = $data['file'];
        $path = $file->storeAs('rate-imports', Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'xlsx'), 'local');
        $request->session()->put(self::RATES_SESSION, ['path' => $path, 'name' => $file->getClientOriginalName()]);

        return redirect()->route('erp.hrm.payroll.pay-rates');
    }

    public function confirmRates(Request $request, GradeRateImportService $importer): RedirectResponse
    {
        $company = $this->company();
        $pending = $request->session()->get(self::RATES_SESSION);
        if (! $pending || ! Storage::disk('local')->exists($pending['path'])) {
            return redirect()->route('erp.hrm.payroll.pay-rates')->withErrors(['file' => __('Upload the spreadsheet again; the earlier upload has expired.')]);
        }
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'choices' => ['array'],
            'choices.*' => ['nullable', 'integer'],
        ]);
        $choices = collect($data['choices'] ?? [])->filter()->map(fn ($id) => (int) $id);
        if ($choices->count() !== $choices->unique()->count()) {
            return back()->withErrors(['choices' => __('The same person is picked for more than one row. Each person can be on one row only.')]);
        }

        $read = $importer->read(Storage::disk('local')->path($pending['path']));
        $result = $importer->apply($company, $request->user(), $read['rows'], $choices->all(), CarbonImmutable::parse($data['starts_on']), $pending['name']);
        $this->forgetRates($request);

        return redirect()->route('erp.hrm.payroll.staff')->with('success', __(':people people put on their grade and rate (:changed changed, :contracts new contracts); :grades grades saved.', $result));
    }

    public function cancelRates(Request $request): RedirectResponse
    {
        $this->forgetRates($request);

        return redirect()->route('erp.hrm.payroll.pay-rates');
    }

    private function forgetRates(Request $request): void
    {
        $pending = $request->session()->pull(self::RATES_SESSION);
        if ($pending) {
            Storage::disk('local')->delete($pending['path']);
        }
    }

    // ---- Pay runs ----------------------------------------------------

    public function index(): InertiaResponse
    {
        $month = CarbonImmutable::now()->startOfMonth();

        return Inertia::render('Erp/Hrm/Payroll/Runs', [
            'runs' => PayRun::query()->with('preparer:id,name')->orderByDesc('period')->orderBy('currency_code')->get()
                ->map(fn (PayRun $r) => [
                    ...$r->only(['id', 'number', 'currency_code', 'status', 'staff_count', 'gross_total', 'net_total', 'deductions_total']),
                    'period' => $r->period->format('Y-m'),
                    'period_label' => $r->periodLabel(),
                    'preparer' => $r->preparer?->name,
                ]),
            'statuses' => PayRun::STATUSES,
            'currencies' => $this->payCurrencies(),
            'defaultMonth' => $month->format('Y-m'),
            'canManage' => $this->canManage(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'currency_code' => ['required', Rule::in($this->currencies())],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $run = $this->payroll->createRun($request->user(), PayrollService::periodStart($data['period']), $data['currency_code'], $data['notes'] ?? null);

        return redirect()->route('erp.hrm.payroll.runs.show', $run)->with('success', __('Pay run worked out. Check it, then send it for approval.'));
    }

    public function show(PayRun $run): InertiaResponse
    {
        $run->load(['payslips.lines', 'preparer:id,name', 'journalEntry:id,document_number']);
        $approval = $run->approvalRequests()->latest('id')->first();

        return Inertia::render('Erp/Hrm/Payroll/Run', [
            'run' => [
                ...$run->only(['id', 'number', 'currency_code', 'status', 'staff_count', 'gross_total', 'deductions_total', 'net_total', 'employer_total', 'notes']),
                'period' => $run->period->format('Y-m'),
                'period_label' => $run->periodLabel(),
                'preparer' => $run->preparer?->name,
                'calculated_at' => $run->calculated_at?->toIso8601String(),
                'submitted_at' => $run->submitted_at?->toIso8601String(),
                'approved_at' => $run->approved_at?->toIso8601String(),
                'posted_at' => $run->posted_at?->toIso8601String(),
                'journal_entry' => $run->journalEntry?->document_number,
                'approval_id' => $approval?->id,
            ],
            'payslips' => $run->payslips->sortBy('snapshot.name')->values()->map(fn (Payslip $p) => [
                ...$p->only(['id', 'employee_id', 'snapshot', 'pay_basis', 'basic_salary', 'basic_paid', 'hourly_rate', 'daily_rate', 'days_employed', 'days_in_period',
                    'clocked_overtime_hours', 'clocked_absent_days', 'overtime_hours', 'absent_days', 'adjustment_note', 'gross', 'taxable', 'total_deductions', 'net', 'employer_cost']),
                'lines' => $p->lines->map->only(['kind', 'code', 'label', 'amount'])->values(),
            ]),
            'statuses' => PayRun::STATUSES,
            'blockers' => $run->isEditable() ? $this->payroll->blockers($run) : [],
            'settings' => PayrollSetting::current()->only(['overtime_multiplier', 'deduct_absences']),
            'readyToPost' => PayrollSetting::current()->readyToPost(),
            'canManage' => $this->canManage(),
            'canFinance' => $this->canFinance(),
        ]);
    }

    public function recalculate(PayRun $run): RedirectResponse
    {
        $this->payroll->calculate($run);

        return back()->with('success', __('Pay run worked out again from the latest contracts, pay details and clock-ins.'));
    }

    public function adjust(Request $request, Payslip $payslip): RedirectResponse
    {
        $data = $request->validate([
            'overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'absent_days' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'adjustment_note' => ['required_with:overtime_hours,absent_days', 'nullable', 'string', 'max:500'],
        ]);
        $this->payroll->adjust($payslip, isset($data['overtime_hours']) ? (float) $data['overtime_hours'] : null,
            isset($data['absent_days']) ? (float) $data['absent_days'] : null, $data['adjustment_note'] ?? null);

        return back()->with('success', __('Adjusted and worked out again.'));
    }

    public function submit(Request $request, PayRun $run): RedirectResponse
    {
        $this->payroll->submit($run, $request->user());

        return back()->with('success', __('Sent for approval.'));
    }

    public function post(Request $request, PayRun $run): RedirectResponse
    {
        abort_unless($this->canFinance(), 403);
        $this->payroll->post($run, $request->user());

        return back()->with('success', __('Posted to the books.'));
    }

    public function destroy(PayRun $run): RedirectResponse
    {
        if (! in_array($run->status, ['draft', 'returned', 'rejected', 'cancelled'], true)) {
            return back()->withErrors(['run' => __('A pay run in approval, approved or posted cannot be deleted.')]);
        }
        // Its approval history stays on record.
        $run->delete();

        return redirect()->route('erp.hrm.payroll.runs.index')->with('success', __('Pay run deleted.'));
    }

    // ---- Payslips ----------------------------------------------------

    /** Everyone's own payslips from approved pay runs. */
    public function mine(Request $request): InertiaResponse
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        $slips = $employee
            ? Payslip::query()->where('employee_id', $employee->id)
                ->whereHas('payRun', fn ($q) => $q->whereIn('status', ['approved', 'posted']))
                ->with('payRun:id,period,currency_code,number')
                ->get()->sortByDesc(fn ($p) => $p->payRun->period)->values()
            : collect();

        return Inertia::render('Erp/Hrm/Payroll/Mine', [
            'linked' => $employee !== null,
            'payslips' => $slips->map(fn (Payslip $p) => [
                'id' => $p->id,
                'period_label' => $p->payRun->periodLabel(),
                'currency_code' => $p->payRun->currency_code,
                'gross' => $p->gross,
                'total_deductions' => $p->total_deductions,
                'net' => $p->net,
            ]),
        ]);
    }

    public function pdf(Request $request, Payslip $payslip): Response
    {
        $payslip->load(['payRun', 'lines']);
        $own = (int) Employee::query()->where('user_id', $request->user()->id)->value('id') === (int) $payslip->employee_id;
        abort_unless(
            $this->allowsErpPermission('erp.hrm.payroll.view') || $this->canManage() || $this->canFinance() || ($own && $payslip->payRun->isFinal()),
            403,
        );

        $company = $this->company();
        $name = str_replace(['/', '\\', ' '], '-', 'payslip-'.$payslip->payRun->period->format('Y-m').'-'.($payslip->snapshot['employee_number'] ?? $payslip->employee_id)).'.pdf';

        return Pdf::loadView('pdf.payslip', ['payslip' => $payslip, 'run' => $payslip->payRun, 'company' => $company])
            ->setPaper('a4')
            ->stream($name);
    }
}
