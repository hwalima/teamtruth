<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Accounting\Services\AccountingPostingService;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\SequenceService;
use App\Modules\Hrm\Enums\ContractStatus;
use App\Modules\Hrm\Enums\PayFrequency;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\EmployeePayComponent;
use App\Modules\Hrm\Models\PayrollSetting;
use App\Modules\Hrm\Models\PayRun;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Models\StatutoryRate;
use App\Modules\Hrm\Models\TaxBand;
use App\Modules\Hrm\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Works out monthly pay.
 *
 * For each person whose active contract is in the run's currency:
 *  - basic: the contract salary as a monthly amount (weekly × 52 / 12,
 *    fortnightly × 26 / 12), pro-rated by calendar days for anyone who starts
 *    or leaves during the month;
 *  - staff paid by attendance: overtime hours from the clock × hourly rate ×
 *    the company's multiplier, less absent days × daily rate (HR may override
 *    both); staff on a fixed salary get neither;
 *  - allowances and deductions set on their pay record;
 *  - NSSA on pay up to the ceiling (if one is entered), PAYE from the tax
 *    table on taxable pay less NSSA and pre-tax deductions, the AIDS levy on
 *    PAYE, NEC if entered; ZIMDEF and the employer's NSSA and NEC are the
 *    company's own cost.
 *
 * Rates come only from what Finance entered; a run cannot go for approval
 * until every required rate is there.
 */
class PayrollService
{
    public function __construct(private AttendanceService $attendance) {}

    public static function money(float $value): float
    {
        return round($value + 0.0, 2);
    }

    /** "2026-12" or a date → the first day of that month. */
    public static function periodStart(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse(strlen($value) === 7 ? $value.'-01' : $value)->startOfMonth();
    }

    /**
     * The tax table and statutory rates in force on a date.
     *
     * @return array{bands: Collection<int, TaxBand>, rates: array<string, float>, effective: ?string}
     */
    public function ratesFor(string $currency, CarbonImmutable $on): array
    {
        $effective = TaxBand::query()
            ->where('currency_code', $currency)
            ->whereDate('effective_from', '<=', $on->toDateString())
            ->max('effective_from');
        $bands = $effective
            ? TaxBand::query()->where('currency_code', $currency)->whereDate('effective_from', CarbonImmutable::parse($effective)->toDateString())->orderBy('lower')->get()
            : collect();

        $rates = [];
        foreach (array_keys(StatutoryRate::CODES) as $code) {
            $value = StatutoryRate::query()
                ->where('code', $code)
                ->where('currency_code', $currency)
                ->whereDate('effective_from', '<=', $on->toDateString())
                ->orderByDesc('effective_from')
                ->value('value');
            if ($value !== null) {
                $rates[$code] = (float) $value;
            }
        }

        return ['bands' => $bands, 'rates' => $rates, 'effective' => $effective ? CarbonImmutable::parse($effective)->toDateString() : null];
    }

    /** What Finance still has to enter before a run in this currency and month can be approved. */
    public function missingRates(string $currency, CarbonImmutable $period): array
    {
        $table = $this->ratesFor($currency, $period->endOfMonth());
        $missing = [];
        if ($table['bands']->isEmpty()) {
            $missing[] = __('PAYE tax table for :currency', ['currency' => $currency]);
        }
        foreach (StatutoryRate::CODES as $code => [$label, , $required]) {
            if ($required && ! array_key_exists($code, $table['rates'])) {
                $missing[] = __(':rate for :currency', ['rate' => $label, 'currency' => $currency]);
            }
        }

        return $missing;
    }

    public function paye(Collection $bands, float $income): float
    {
        if ($income <= 0) {
            return 0.0;
        }
        $band = $bands->first(fn (TaxBand $b) => $income >= (float) $b->lower && ($b->upper === null || $income <= (float) $b->upper))
            ?? $bands->filter(fn (TaxBand $b) => $income >= (float) $b->lower)->last();
        if (! $band) {
            return 0.0;
        }

        return max(0.0, self::money($income * (float) $band->rate / 100 - (float) $band->deduct));
    }

    public function createRun(User $actor, CarbonImmutable $period, string $currency, ?string $notes = null): PayRun
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        if (PayRun::query()->whereDate('period', $period->toDateString())->where('currency_code', $currency)->exists()) {
            throw ValidationException::withMessages(['period' => __('There is already a :currency pay run for :month.', ['currency' => $currency, 'month' => $period->format('F Y')])]);
        }

        return DB::transaction(function () use ($actor, $company, $period, $currency, $notes) {
            $run = PayRun::create([
                'number' => app(SequenceService::class)->next($company, 'pay_run', fiscalYear: (int) $period->format('Y')),
                'period' => $period->toDateString(),
                'currency_code' => $currency,
                'status' => 'draft',
                'notes' => $notes,
                'prepared_by' => $actor->id,
            ]);
            $this->calculate($run);

            return $run->fresh();
        });
    }

    /** People paid in this currency with a contract running in the month. */
    public function eligibleContracts(string $currency, CarbonImmutable $period): Collection
    {
        $start = $period->startOfMonth()->toDateString();
        $end = $period->endOfMonth()->toDateString();

        return Contract::query()
            ->with(['employee.workSchedule', 'employee.department', 'employee.position'])
            ->where('status', ContractStatus::Active)
            ->where('currency_code', $currency)
            ->whereDate('start_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
            ->whereHas('employee', fn ($q) => $q->where(fn ($q) => $q->whereNull('termination_date')->orWhereDate('termination_date', '>=', $start)))
            ->orderByDesc('start_date')
            ->get()
            ->unique('employee_id')
            ->sortBy(fn (Contract $c) => $c->employee->last_name.' '.$c->employee->first_name)
            ->values();
    }

    /**
     * (Re)work out every payslip in a draft or returned run. HR's overrides of
     * overtime hours and absent days are kept.
     */
    public function calculate(PayRun $run): PayRun
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['run' => __('Only a draft or returned pay run can be recalculated.')]);
        }

        return DB::transaction(function () use ($run) {
            $period = CarbonImmutable::parse($run->period)->startOfMonth();
            $settings = PayrollSetting::current();
            $table = $this->ratesFor($run->currency_code, $period->endOfMonth());
            $contracts = $this->eligibleContracts($run->currency_code, $period);
            $kept = $run->payslips()->get()->keyBy('employee_id');
            $run->payslips()->delete();

            $attendancePaid = $contracts->filter(fn (Contract $c) => $c->employee->pay_basis === 'attendance')->map->employee->values();
            $clock = $attendancePaid->isEmpty() ? [] : $this->attendance->days($attendancePaid, $period, $period->endOfMonth());
            $components = EmployeePayComponent::query()->with('component')
                ->whereIn('employee_id', $contracts->pluck('employee_id'))
                ->get()->groupBy('employee_id');
            $default = $this->attendance->defaultSchedule();

            foreach ($contracts as $contract) {
                $this->payslip($run, $contract, $period, $settings, $table, $clock[$contract->employee_id] ?? [],
                    $components->get($contract->employee_id, collect()), $kept->get($contract->employee_id), $default);
            }

            return $this->refreshTotals($run);
        });
    }

    public function refreshTotals(PayRun $run): PayRun
    {
        $slips = $run->payslips()->get();
        $run->forceFill([
            'staff_count' => $slips->count(),
            'gross_total' => self::money($slips->sum(fn ($s) => (float) $s->gross)),
            'deductions_total' => self::money($slips->sum(fn ($s) => (float) $s->total_deductions)),
            'net_total' => self::money($slips->sum(fn ($s) => (float) $s->net)),
            'employer_total' => self::money($slips->sum(fn ($s) => (float) $s->employer_cost)),
            'calculated_at' => now(),
        ])->save();

        return $run;
    }

    /** Monthly equivalent of the contract salary. */
    public static function monthlyBasic(Contract $contract): float
    {
        $salary = (float) $contract->basic_salary;

        return match ($contract->pay_frequency) {
            PayFrequency::Weekly => $salary * 52 / 12,
            PayFrequency::Biweekly => $salary * 26 / 12,
            default => $salary,
        };
    }

    private function payslip(PayRun $run, Contract $contract, CarbonImmutable $period, PayrollSetting $settings, array $table,
        array $days, Collection $components, ?Payslip $previous, ?WorkSchedule $default): Payslip
    {
        $employee = $contract->employee;
        $monthEnd = $period->endOfMonth();
        $from = collect([$period, $employee->hire_date ? CarbonImmutable::parse($employee->hire_date) : null, CarbonImmutable::parse($contract->start_date)])->filter()->max();
        $to = collect([$monthEnd, $employee->termination_date ? CarbonImmutable::parse($employee->termination_date) : null, $contract->end_date ? CarbonImmutable::parse($contract->end_date) : null])->filter()->min();
        $daysInPeriod = $period->daysInMonth;
        $daysEmployed = $to < $from ? 0 : (int) $from->diffInDays($to) + 1;

        $monthly = self::monthlyBasic($contract);
        $basicPaid = self::money($daysEmployed >= $daysInPeriod ? $monthly : $monthly * $daysEmployed / $daysInPeriod);
        $weeklyHours = (float) ($contract->working_hours_per_week ?: 40);
        $hourly = $monthly * 12 / 52 / $weeklyHours;
        $schedule = $employee->workSchedule ?? $default;
        $workDays = 0;
        for ($d = $period; $d <= $monthEnd; $d = $d->addDay()) {
            $workDays += ($schedule ? $schedule->worksOn($d->isoWeekday()) : $d->isWeekday()) ? 1 : 0;
        }
        $daily = $workDays > 0 ? $monthly / $workDays : 0.0;

        $byAttendance = $employee->pay_basis === 'attendance';
        $inRange = array_filter($days, fn ($day, $date) => $date >= $from->toDateString() && $date <= $to->toDateString(), ARRAY_FILTER_USE_BOTH);
        $summary = $this->attendance->summarize($inRange);
        $clockedOvertime = $byAttendance ? round($summary['overtime_minutes'] / 60, 2) : 0.0;
        $clockedAbsent = $byAttendance ? $summary['absent_days'] : 0;
        $overtimeHours = $byAttendance && $previous?->overtime_hours !== null ? (float) $previous->overtime_hours : null;
        $absentDays = $byAttendance && $previous?->absent_days !== null ? (float) $previous->absent_days : null;

        $lines = [];
        $add = function (string $kind, string $code, string $label, float $amount) use (&$lines) {
            $amount = self::money($amount);
            if ($amount != 0.0) {
                $lines[] = ['kind' => $kind, 'code' => $code, 'label' => $label, 'amount' => $amount, 'sort_order' => count($lines) + 1];
            }

            return $amount;
        };

        $gross = $add('earning', 'basic', $daysEmployed < $daysInPeriod ? __('Basic salary (:days of :total days)', ['days' => $daysEmployed, 'total' => $daysInPeriod]) : __('Basic salary'), $basicPaid);
        $taxable = $gross;
        $preTax = 0.0;
        if ($byAttendance) {
            $hours = $overtimeHours ?? $clockedOvertime;
            $multiplier = (float) $settings->overtime_multiplier;
            $pay = $add('earning', 'overtime', __('Overtime (:hours h × :multiplier)', ['hours' => rtrim(rtrim(number_format($hours, 2), '0'), '.'), 'multiplier' => rtrim(rtrim(number_format($multiplier, 2), '0'), '.')]), $hours * $hourly * $multiplier);
            $gross += $pay;
            $taxable += $pay;
            if ($settings->deduct_absences) {
                $absent = $absentDays ?? $clockedAbsent;
                $cut = $add('earning', 'absence', __('Unpaid absence (:days days)', ['days' => rtrim(rtrim(number_format($absent, 2), '0'), '.')]), -min($basicPaid, $absent * $daily));
                $gross += $cut;
                $taxable += $cut;
            }
        }
        foreach ($components->filter(fn ($a) => $a->component?->is_active && $a->component->kind === 'earning') as $a) {
            $value = $add('earning', 'component_'.$a->pay_component_id, $a->component->name, $this->componentValue($a, $basicPaid));
            $gross += $value;
            $taxable += $a->component->taxable ? $value : 0;
        }

        $rates = $table['rates'];
        $insurable = isset($rates['nssa_ceiling']) && $rates['nssa_ceiling'] > 0 ? min($gross, $rates['nssa_ceiling']) : $gross;
        $deductions = 0.0;
        $nssa = $add('deduction', 'nssa_employee', __('NSSA'), max(0, $insurable) * ($rates['nssa_employee'] ?? 0) / 100);
        $otherDeductions = [];
        foreach ($components->filter(fn ($a) => $a->component?->is_active && $a->component->kind === 'deduction') as $a) {
            $value = self::money($this->componentValue($a, $basicPaid));
            $otherDeductions[] = [$a, $value];
            if (! $a->component->taxable) {
                $preTax += $value;
            }
        }
        $paye = $add('deduction', 'paye', __('PAYE'), $this->paye($table['bands'], max(0, $taxable - $nssa - $preTax)));
        $aids = $add('deduction', 'aids_levy', __('AIDS levy'), $paye * ($rates['aids_levy'] ?? 0) / 100);
        $nec = $add('deduction', 'nec_employee', __('NEC levy'), max(0, $gross) * ($rates['nec_employee'] ?? 0) / 100);
        $deductions += $nssa + $paye + $aids + $nec;
        foreach ($otherDeductions as [$a, $value]) {
            $deductions += $add('deduction', 'component_'.$a->pay_component_id, $a->component->name, $value);
        }

        $employer = $add('employer', 'nssa_employer', __('NSSA (employer)'), max(0, $insurable) * ($rates['nssa_employer'] ?? 0) / 100)
            + $add('employer', 'zimdef', __('ZIMDEF'), max(0, $gross) * ($rates['zimdef'] ?? 0) / 100)
            + $add('employer', 'nec_employer', __('NEC levy (employer)'), max(0, $gross) * ($rates['nec_employer'] ?? 0) / 100);

        $slip = Payslip::create([
            'pay_run_id' => $run->id,
            'employee_id' => $employee->id,
            'snapshot' => [
                'name' => trim($employee->first_name.' '.$employee->last_name),
                'employee_number' => $employee->employee_number,
                'department' => $employee->department?->name,
                'position' => $employee->position?->name,
                'tax_number' => $employee->tax_number,
                'nssa_number' => $employee->nssa_number,
                'bank_name' => $employee->bank_name,
                'bank_account_number' => $employee->bank_account_number,
                'pay_frequency' => $contract->pay_frequency?->value,
            ],
            'pay_basis' => $byAttendance ? 'attendance' : 'fixed',
            'basic_salary' => self::money($monthly),
            'basic_paid' => $basicPaid,
            'hourly_rate' => round($hourly, 4),
            'daily_rate' => round($daily, 4),
            'days_employed' => $daysEmployed,
            'days_in_period' => $daysInPeriod,
            'clocked_overtime_hours' => $clockedOvertime,
            'clocked_absent_days' => $clockedAbsent,
            'overtime_hours' => $overtimeHours,
            'absent_days' => $absentDays,
            'adjustment_note' => $byAttendance ? $previous?->adjustment_note : null,
            'gross' => self::money($gross),
            'taxable' => self::money(max(0, $taxable - $nssa - $preTax)),
            'total_deductions' => self::money($deductions),
            'net' => self::money($gross - $deductions),
            'employer_cost' => self::money($employer),
        ]);
        $slip->lines()->createMany($lines);

        return $slip;
    }

    private function componentValue(EmployeePayComponent $assignment, float $basic): float
    {
        return $assignment->component->calculation === 'percent'
            ? $basic * (float) $assignment->amount / 100
            : (float) $assignment->amount;
    }

    /** HR's correction of the clock for one person, then the run is worked out again. */
    public function adjust(Payslip $payslip, ?float $overtimeHours, ?float $absentDays, ?string $note): PayRun
    {
        $run = $payslip->payRun;
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['run' => __('This pay run can no longer be changed.')]);
        }
        if ($payslip->pay_basis !== 'attendance') {
            throw ValidationException::withMessages(['overtime_hours' => __('This person is on a fixed salary; attendance does not change their pay.')]);
        }
        $payslip->update(['overtime_hours' => $overtimeHours, 'absent_days' => $absentDays, 'adjustment_note' => $note]);

        return $this->calculate($run);
    }

    /** Problems that stop a run from going for approval. */
    public function blockers(PayRun $run): array
    {
        $problems = $this->missingRates($run->currency_code, CarbonImmutable::parse($run->period));
        if ((int) $run->staff_count === 0) {
            $problems[] = __('Nobody is in this pay run.');
        }
        $negative = $run->payslips()->where('net', '<', 0)->count();
        if ($negative > 0) {
            $problems[] = trans_choice(':count payslip has negative net pay.|:count payslips have negative net pay.', $negative, ['count' => $negative]);
        }

        return $problems;
    }

    public function submit(PayRun $run, User $actor): PayRun
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['run' => __('This pay run has already been submitted.')]);
        }
        $this->calculate($run);
        $run->refresh();
        if ($problems = $this->blockers($run)) {
            throw ValidationException::withMessages(['run' => __('Before this pay run can go for approval: :list', ['list' => implode('; ', $problems)])]);
        }

        return DB::transaction(function () use ($run, $actor) {
            $run->update(['status' => 'in_approval', 'submitted_at' => now()]);
            try {
                app(ApprovalWorkflowService::class)->submit($run, $actor, number_format((float) $run->net_total, 4, '.', ''), $run->currency_code, [
                    'period' => $run->periodLabel(),
                    'staff_paid' => (string) $run->staff_count,
                    'gross_pay' => $run->currency_code.' '.number_format((float) $run->gross_total, 2),
                    'deductions' => $run->currency_code.' '.number_format((float) $run->deductions_total, 2),
                    'net_pay' => $run->currency_code.' '.number_format((float) $run->net_total, 2),
                    'employer_contributions' => $run->currency_code.' '.number_format((float) $run->employer_total, 2),
                ]);
            } catch (LogicException $e) {
                throw ValidationException::withMessages(['run' => __('No approval map is set up for pay runs yet. Add one under Settings → Approval workflows (document type "Pay runs").')]);
            }

            return $run->fresh();
        });
    }

    /** Post an approved run to the general ledger as one journal entry. */
    public function post(PayRun $run, User $actor): PayRun
    {
        if ($run->status !== 'approved') {
            throw ValidationException::withMessages(['run' => __('Only an approved pay run can be posted to the books.')]);
        }
        $settings = PayrollSetting::current();
        if (! $settings->readyToPost()) {
            throw ValidationException::withMessages(['run' => __('Choose the payroll journal and ledger accounts under Payroll Setup first.')]);
        }

        $sum = fn (array $codes, ?string $kind = null) => self::money(
            $run->payslips()->join('hrm_payslip_lines', 'hrm_payslip_lines.payslip_id', '=', 'hrm_payslips.id')
                ->where(fn ($q) => $q->whereIn('hrm_payslip_lines.code', $codes)->when($kind, fn ($q) => $q->orWhere(fn ($q) => $q->where('hrm_payslip_lines.kind', $kind)->where('hrm_payslip_lines.code', 'like', 'component_%'))))
                ->sum('hrm_payslip_lines.amount')
        );
        $gross = self::money((float) $run->gross_total);
        $employer = self::money((float) $run->employer_total);
        $paye = $sum(['paye', 'aids_levy']);
        $nssa = $sum(['nssa_employee', 'nssa_employer']);
        $other = $sum(['zimdef', 'nec_employee', 'nec_employer'], 'deduction');
        $net = self::money((float) $run->net_total);
        $label = __('Payroll :month', ['month' => $run->periodLabel()]);

        $lines = collect([
            [$settings->salary_expense_account_id, $gross, 0, __('Salaries and wages')],
            [$settings->employer_expense_account_id, $employer, 0, __('Employer contributions')],
            [$settings->paye_account_id, 0, $paye, __('PAYE and AIDS levy')],
            [$settings->nssa_account_id, 0, $nssa, __('NSSA')],
            [$settings->deductions_account_id, 0, $other, __('ZIMDEF, NEC and staff deductions')],
            [$settings->net_pay_account_id, 0, $net, __('Net salaries payable')],
        ])->filter(fn ($l) => $l[1] > 0 || $l[2] > 0)
            ->map(fn ($l) => ['account_id' => $l[0], 'debit' => number_format($l[1], 4, '.', ''), 'credit' => number_format($l[2], 4, '.', ''), 'description' => $l[3]])
            ->values()->all();

        return DB::transaction(function () use ($run, $actor, $settings, $lines, $label) {
            $entry = app(AccountingPostingService::class)->postSourceEntry($actor, $run, [
                'entry_date' => CarbonImmutable::parse($run->period)->endOfMonth()->toDateString(),
                'journal_id' => $settings->journal_id,
                'currency_code' => $run->currency_code,
                'description' => $label,
                'reference' => $run->number,
            ], $lines);
            $run->update(['status' => 'posted', 'journal_entry_id' => $entry->id, 'posted_at' => now()]);

            return $run->fresh();
        });
    }
}
