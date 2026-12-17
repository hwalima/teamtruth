<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Hrm\Enums\ContractStatus;
use App\Modules\Hrm\Enums\ContractType;
use App\Modules\Hrm\Enums\PayFrequency;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Grade;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads a grades-and-rates sheet and puts each person on their grade with a flat monthly salary.
 *
 * The sheet is read the way such lists are usually laid out:
 *  - a block per grade: a row with "Grade" and the grade number, a row with "Rate" and the monthly
 *    amount, then the names on that grade;
 *  - a heading on its own ("Management", "Students") starts a group whose people carry their own
 *    amount on their row, optionally with their own grade label ("Official");
 *  - "Employee Name" headers and "Total" rows are skipped.
 */
class GradeRateImportService
{
    public function __construct(private WageImportService $names, private AuditLogService $audit) {}

    /**
     * @return array{rows: list<array{row: int, name: string, grade: string, code: string, level: int, rate: ?float}>, warnings: list<string>}
     */
    public function read(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $rows = [];
        $warnings = [];
        $group = null;
        $rate = null;
        $others = [];

        foreach ($sheet->toArray(null, true, false, false) as $i => $cells) {
            $cells = array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v) ?? '') : $v, $cells), fn ($v) => $v !== null && $v !== ''));
            if ($cells === []) {
                continue;
            }
            $texts = array_values(array_filter($cells, fn ($v) => is_string($v) && ! is_numeric(str_replace([',', ' '], '', $v))));
            $numbers = array_values(array_map(fn ($v) => (float) str_replace([',', ' '], '', (string) $v), array_filter($cells, fn ($v) => ! in_array($v, $texts, true))));
            $lower = array_map(fn ($t) => strtolower(rtrim($t, ' :')), $texts);

            if (($at = array_search('grade', $lower, true)) !== false) {
                $label = $this->after($cells, $texts[$at]);
                if ($label !== null) {
                    $group = is_numeric($label) ? 'Grade '.(int) $label : (string) $label;
                    $rate = null;
                }

                continue;
            }
            if (in_array('rate', $lower, true)) {
                $rate = $numbers[0] ?? null;

                continue;
            }
            $first = $texts[0] ?? null;
            if ($first === null || preg_match('/^(employee name|name|total|grand total)\b/i', $first)) {
                continue;
            }
            if (count($cells) === 1 && ! str_contains($first, ' ')) {
                // A one-word heading on its own: a new group whose people carry their own amounts.
                $group = $first;
                $rate = null;

                continue;
            }

            $label = $texts[1] ?? $group;
            $amount = $numbers[0] ?? $rate;
            if ($label === null) {
                $warnings[] = 'Row '.($i + 1).": {$first} is not under a grade, so it was left out.";

                continue;
            }
            if ($amount === null || $amount <= 0) {
                $warnings[] = 'Row '.($i + 1).": {$first} has no rate.";
            }
            [$code, $level] = $this->codeFor($label, $others);
            $rows[] = ['row' => $i + 1, 'name' => $first, 'grade' => $label, 'code' => $code, 'level' => $level, 'rate' => $amount !== null ? round($amount, 2) : null];
        }

        // Named groups ("Official", "Students") sit above the numbered grades.
        $top = collect($rows)->filter(fn ($r) => str_starts_with($r['code'], 'G') && ctype_digit(substr($r['code'], 1)))->max('level') ?? 0;
        foreach ($rows as &$row) {
            if ($row['level'] < 0) {
                $row['level'] = $top + (-$row['level']);
            }
        }
        unset($row);

        $seen = [];
        foreach ($rows as $row) {
            $key = $this->names->normalise($row['name']);
            if (isset($seen[$key])) {
                $warnings[] = "{$seen[$key]} and {$row['name']} read as the same name; check that each is matched to the right person.";
            }
            $seen[$key] = $row['name'];
        }

        return ['rows' => $rows, 'warnings' => $warnings];
    }

    /**
     * Match each row to an active employee: exact names (either word order) first, then close spellings.
     * Two rows never get the same person picked for them.
     *
     * @return list<array<string, mixed>>
     */
    public function match(Company $company, array $rows): array
    {
        $employees = $this->employees($company);
        $index = [];
        foreach ($employees as $employee) {
            foreach ([$employee->full_name, $employee->first_name.' '.$employee->last_name] as $name) {
                $plain = $this->names->normalise($name);
                foreach (array_unique([$plain, $this->swapped($plain)]) as $key) {
                    if ($key !== '') {
                        $index[$key][] = $employee->id;
                    }
                }
            }
        }
        $index = array_map(fn ($ids) => array_values(array_unique($ids)), $index);

        $matched = array_map(function (array $row) use ($index) {
            $plain = $this->names->normalise($row['name']);
            $ids = $index[$plain] ?? [];
            if (count($ids) === 1) {
                return [...$row, 'match' => 'exact', 'employee_id' => $ids[0]];
            }
            if (count($ids) > 1) {
                return [...$row, 'match' => 'several', 'employee_id' => null];
            }
            $best = [];
            $bestDistance = PHP_INT_MAX;
            foreach ($index as $key => $keyIds) {
                $distance = levenshtein($plain, (string) $key);
                if ($distance > 3 || $distance > strlen($plain) * 0.2) {
                    continue;
                }
                if ($distance < $bestDistance) {
                    [$bestDistance, $best] = [$distance, $keyIds];
                } elseif ($distance === $bestDistance) {
                    $best = array_values(array_unique([...$best, ...$keyIds]));
                }
            }

            return count($best) === 1
                ? [...$row, 'match' => 'likely', 'employee_id' => $best[0]]
                : [...$row, 'match' => 'none', 'employee_id' => null];
        }, $rows);

        // The same person picked for two rows: let whoever is using the import decide.
        $counts = array_count_values(array_filter(array_column($matched, 'employee_id')));
        foreach ($matched as &$row) {
            if ($row['employee_id'] && $counts[$row['employee_id']] > 1) {
                $row['match'] = 'clash';
                $row['employee_id'] = null;
            }
        }
        unset($row);

        $byId = $employees->keyBy('id');

        return array_map(function (array $row) use ($byId) {
            $employee = $row['employee_id'] ? $byId->get($row['employee_id']) : null;

            return [...$row, 'current' => $employee ? $this->current($employee) : null];
        }, $matched);
    }

    /** @return Collection<int, Employee> */
    public function employees(Company $company): Collection
    {
        return Employee::query()->where('company_id', $company->id)->whereNull('termination_date')
            ->with(['currentContract', 'grade:id,name'])
            ->orderBy('first_name')->orderBy('last_name')->get();
    }

    /** @return array{grade: ?string, salary: ?float, frequency: ?string, currency: ?string, pay_basis: string, contract: bool} */
    public function current(Employee $employee): array
    {
        $contract = $employee->currentContract;

        return [
            'grade' => $employee->grade?->name,
            'salary' => $contract ? round((float) $contract->basic_salary, 2) : null,
            'frequency' => $contract?->pay_frequency?->value,
            'currency' => $contract?->currency_code,
            'pay_basis' => $employee->pay_basis,
            'contract' => (bool) $contract,
        ];
    }

    /**
     * Save the grades and put each chosen person on theirs.
     *
     * @param  array<int, int|null>  $choices  row number => employee id (null leaves the row out)
     * @return array{grades: int, people: int, changed: int, contracts: int}
     */
    public function apply(Company $company, User $user, array $rows, array $choices, CarbonInterface $startsOn, string $fileName): array
    {
        $currency = $company->default_currency ?: 'USD';
        $employees = $this->employees($company)->keyBy('id');

        return DB::transaction(function () use ($company, $user, $rows, $choices, $startsOn, $fileName, $currency, $employees) {
            $grades = [];
            foreach (collect($rows)->filter(fn ($r) => $r['rate'] !== null)->groupBy('code') as $code => $group) {
                $first = $group->first();
                $grade = Grade::query()->where('company_id', $company->id)
                    ->where(fn ($q) => $q->where('code', $code)->orWhereRaw('lower(name) = ?', [strtolower($first['grade'])]))
                    ->first() ?? new Grade(['company_id' => $company->id, 'code' => $code, 'created_by' => $user->id]);
                $grade->fill([
                    'name' => $grade->exists ? $grade->name : $first['grade'],
                    'level' => $first['level'],
                    'min_salary' => $group->min('rate'),
                    'max_salary' => $group->max('rate'),
                    'currency_code' => $currency,
                    'is_active' => true,
                    'updated_by' => $user->id,
                ])->save();
                $grades[$code] = $grade;
            }

            $changes = [];
            $created = 0;
            foreach ($rows as $row) {
                $employee = $employees->get($choices[$row['row']] ?? 0);
                $grade = $grades[$row['code']] ?? null;
                if (! $employee || ! $grade || $row['rate'] === null) {
                    continue;
                }
                $before = $this->current($employee);
                $employee->update(['grade_id' => $grade->id, 'pay_basis' => 'fixed']);

                $contract = $employee->currentContract;
                if ($contract) {
                    $contract->update([
                        'basic_salary' => $row['rate'],
                        'pay_frequency' => PayFrequency::Monthly,
                        'currency_code' => $currency,
                        'updated_by' => $user->id,
                    ]);
                } else {
                    Contract::query()->create([
                        'company_id' => $company->id,
                        'employee_id' => $employee->id,
                        'contract_type' => ContractType::Permanent,
                        'start_date' => $startsOn->toDateString(),
                        'basic_salary' => $row['rate'],
                        'currency_code' => $currency,
                        'pay_frequency' => PayFrequency::Monthly,
                        'working_hours_per_week' => 40,
                        'status' => ContractStatus::Active,
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);
                    $created++;
                }

                if ($before['grade'] !== $grade->name || $before['salary'] !== $row['rate'] || $before['frequency'] !== 'monthly' || $before['pay_basis'] !== 'fixed') {
                    $changes[] = [
                        'employee_id' => $employee->id,
                        'grade' => [$before['grade'], $grade->name],
                        'salary' => [$before['salary'], $row['rate']],
                        'frequency' => [$before['frequency'], 'monthly'],
                        'pay_basis' => [$before['pay_basis'], 'fixed'],
                    ];
                }
            }

            $people = collect($rows)->filter(fn ($r) => isset($choices[$r['row']]) && $employees->has($choices[$r['row']]) && $r['rate'] !== null)->count();
            $this->audit->record($company, 'hrm.payroll.rates_imported', 'grades', changes: $changes, metadata: [
                'file' => $fileName,
                'grades' => count($grades),
                'people' => $people,
                'contracts_created' => $created,
            ], actor: $user);

            return ['grades' => count($grades), 'people' => $people, 'changed' => count($changes), 'contracts' => $created];
        });
    }

    private function after(array $cells, string $text): mixed
    {
        $at = array_search($text, $cells, true);

        return $at === false ? null : ($cells[$at + 1] ?? null);
    }

    /** @return array{0: string, 1: int} code and level; named groups get a negative level placed above the numbered grades later */
    private function codeFor(string $label, array &$others): array
    {
        if (preg_match('/^grade\s*(\d+)$/i', $label, $m)) {
            return ['G'.(int) $m[1], (int) $m[1]];
        }
        $key = strtolower($label);
        if (! isset($others[$key])) {
            $others[$key] = count($others) + 1;
        }
        $code = strtoupper(substr(preg_replace('/[^a-z]/i', '', $label) ?: 'GRP', 0, 3));
        if (collect($others)->keys()->filter(fn ($k) => strtoupper(substr(preg_replace('/[^a-z]/i', '', $k), 0, 3)) === $code)->count() > 1) {
            $code .= $others[$key];
        }

        return [$code, -$others[$key]];
    }

    private function swapped(string $plain): string
    {
        $parts = explode(' ', $plain);
        if (count($parts) < 2) {
            return $plain;
        }
        $last = array_pop($parts);

        return trim($last.' '.implode(' ', $parts));
    }
}
