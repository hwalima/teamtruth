<?php

namespace App\Modules\Hrm\Services;

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Puts everyone on the salaries-owed register on the staff list.
 *
 * Each person is matched to an existing employee by employee number (the code on the
 * register) or by name in either word order; anyone not found is added as an employee
 * in the department the payments sheets list them under, which is created if the company
 * does not have it yet. The register writes names surname first ("Sample Alpha" is
 * surname Sample), so new employees are named that way round.
 */
class WageEmployeeService
{
    public function __construct(
        private WageImportService $importer,
        private EmployeeService $employees,
        private AuditLogService $audit,
    ) {}

    /** People on the register not yet linked to an employee. */
    /** People on the register with no employee record, or whose employee record was deleted. */
    public function unlinked(Company $company, ?array $onlyIds = null): Collection
    {
        return WageAccount::query()->where('company_id', $company->id)
            ->where(fn ($q) => $q->whereNull('employee_id')->orWhereNotExists(fn ($sub) => $sub->selectRaw('1')->from('hrm_employees')
                ->whereColumn('hrm_employees.id', 'hrm_wage_accounts.employee_id')->whereNull('hrm_employees.deleted_at')))
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
            ->orderBy('name')->get();
    }

    /**
     * Adds or links everyone not yet on the staff list, and gives linked employees with no
     * department the one the payments sheets list them under (the amounts-owed sheet has
     * no departments, so people brought in from it get theirs with the payments).
     *
     * @return array{linked: int, created: int, restored: int, departments: int, placed: int}
     */
    public function addMissing(Company $company, User $user, ?array $onlyIds = null): array
    {
        $accounts = $this->unlinked($company, $onlyIds);
        $unplaced = WageAccount::query()->with('employee')->where('company_id', $company->id)->whereNotNull('employee_id')
            ->whereNotNull('department')->where('department', '!=', '')
            ->whereHas('employee', fn ($q) => $q->withoutGlobalScopes()->whereNull('department_id'))->get();
        if ($accounts->isEmpty() && $unplaced->isEmpty()) {
            return ['linked' => 0, 'created' => 0, 'restored' => 0, 'departments' => 0, 'placed' => 0];
        }

        return DB::transaction(function () use ($company, $user, $accounts, $unplaced) {
            // withoutGlobalScopes() also drops the soft-delete scope: deleted employees are left out by hand.
            $staff = Employee::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')->get();
            $byNumber = $staff->keyBy(fn (Employee $employee) => strtolower(trim((string) $employee->employee_number)));
            $byName = [];
            foreach ($staff as $employee) {
                $byName[$this->nameKey($employee->first_name.' '.$employee->middle_name.' '.$employee->last_name)][] = $employee;
            }
            $linkedIds = WageAccount::query()->where('company_id', $company->id)->whereNotNull('employee_id')->pluck('employee_id')->flip();
            $departments = Department::withoutGlobalScopes()->where('company_id', $company->id)->get();
            $firstOwed = WageEntry::query()->where('company_id', $company->id)->where('kind', WageEntry::OWED)
                ->groupBy('wage_account_id')->selectRaw('wage_account_id, min(entry_date) as first_date')->pluck('first_date', 'wage_account_id');

            $counts = ['linked' => 0, 'created' => 0, 'restored' => 0, 'departments' => 0, 'placed' => 0];
            $departmentFor = function (?string $name) use ($company, $user, $departments, &$counts): ?Department {
                if (blank($name)) {
                    return null;
                }
                $department = $departments->first(fn (Department $d) => strcasecmp(trim($d->name), trim($name)) === 0);
                if (! $department) {
                    $department = Department::withoutGlobalScopes()->create([
                        'company_id' => $company->id,
                        'name' => trim($name),
                        'code' => $this->departmentCode($name, $departments),
                        'is_active' => true,
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);
                    $departments->push($department);
                    $counts['departments']++;
                }

                return $department;
            };
            foreach ($unplaced as $account) {
                $account->employee->forceFill(['department_id' => $departmentFor($account->department)?->id, 'updated_by' => $user->id])->save();
                $counts['placed']++;
            }
            foreach ($accounts as $account) {
                // Their employee record was deleted: bring that record back rather than add them twice.
                if ($account->employee_id) {
                    $deleted = Employee::withoutGlobalScopes()->where('company_id', $company->id)->whereKey($account->employee_id)->whereNotNull('deleted_at')->first();
                    if ($deleted) {
                        $deleted->restore();
                        $deleted->forceFill(['updated_by' => $user->id])->save();
                        if (! $deleted->department_id && ($department = $departmentFor($account->department))) {
                            $deleted->forceFill(['department_id' => $department->id])->save();
                        }
                        $byNumber->put(strtolower((string) $deleted->employee_number), $deleted);
                        $linkedIds[$deleted->id] = true;
                        $counts['restored']++;

                        continue;
                    }
                }
                $code = strtolower(trim((string) $account->code));
                $candidates = $byName[$this->nameKey($account->name)] ?? [];
                $match = ($code !== '' ? $byNumber->get($code) : null)
                    ?? (count($candidates) === 1 ? $candidates[0] : null);

                if ($match && ! $linkedIds->has($match->id)) {
                    $account->update(['employee_id' => $match->id]);
                    if (! $match->department_id && ($department = $departmentFor($account->department))) {
                        $match->forceFill(['department_id' => $department->id, 'updated_by' => $user->id])->save();
                    }
                    $linkedIds[$match->id] = true;
                    $counts['linked']++;

                    continue;
                }

                $department = $departmentFor($account->department);

                [$first, $middle, $last] = $this->splitName($account->name);
                $number = $code !== '' && ! $byNumber->has($code) && mb_strlen((string) $account->code) <= 32
                    ? trim((string) $account->code)
                    : $this->employees->generateEmployeeNumber($company);
                $hired = isset($firstOwed[$account->id]) ? Carbon::parse($firstOwed[$account->id])->startOfMonth() : now();

                $employee = Employee::withoutGlobalScopes()->create([
                    'company_id' => $company->id,
                    'employee_number' => $number,
                    'first_name' => $first,
                    'middle_name' => $middle,
                    'last_name' => $last,
                    'status' => 'active',
                    'hire_date' => $hired->toDateString(),
                    'department_id' => $department?->id,
                    'created_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
                $byNumber->put(strtolower($number), $employee);
                $account->update(['employee_id' => $employee->id]);
                $linkedIds[$employee->id] = true;
                $counts['created']++;
            }

            $this->audit->record($company, 'hrm.wages.employees_added', 'wages', metadata: $counts, actor: $user);

            return $counts;
        });
    }

    /** "Sample Alpha B" (surname first) => [first "Alpha", middle "B", last "Sample"]. */
    public function splitName(string $name): array
    {
        $words = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: [], fn ($word) => $word !== ''));
        $title = fn (string $word) => mb_convert_case(mb_strtolower($word), MB_CASE_TITLE);
        if (count($words) < 2) {
            return [$title($words[0] ?? $name), null, $title($words[0] ?? $name)];
        }
        $last = $title(array_shift($words));
        $first = $title(array_shift($words));
        $middle = $words === [] ? null : implode(' ', array_map($title, $words));

        return [$first, $middle, $last];
    }

    /** Name words in a fixed order, so either word order matches. */
    private function nameKey(string $name): string
    {
        $words = explode(' ', $this->importer->normalise($name));
        sort($words);

        return implode(' ', $words);
    }

    private function departmentCode(string $name, Collection $departments): string
    {
        $base = substr(preg_replace('/[^A-Z]/', '', strtoupper($name)) ?: 'DEPT', 0, 10);
        $taken = $departments->map(fn (Department $d) => strtoupper((string) $d->code))->flip();
        $code = $base;
        for ($n = 2; $taken->has($code); $n++) {
            $code = $base.$n;
        }

        return $code;
    }
}
