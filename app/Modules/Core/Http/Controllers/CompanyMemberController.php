<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanyErpRole;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Enums\EmployeeStatus;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Services\EmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyMemberController extends Controller
{
    public function index(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeManagement($request->user(), $company);
        $owner = $this->owner($company);
        $eligibleUsers = User::query()
            ->where('created_by', $owner->id)
            ->where('status', 'active')
            ->where('is_enable_login', true)
            ->whereNotIn('users.id', $company->activeUsers()->select('users.id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
        $members = $company->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email']);
        $rolesById = $company->erpRoles()->get()->keyBy('id');
        $employees = Employee::query()->whereIn('user_id', $members->pluck('id'))
            ->get(['id', 'user_id', 'employee_number', 'clock_id', 'status'])->keyBy('user_id');

        return Inertia::render('Erp/Companies/Members', [
            'company' => $company->only(['id', 'code', 'name']),
            'canMakeEmployees' => app(ErpRoleService::class)->allows($company, $request->user(), 'erp.hrm.employee.manage'),
            'members' => $members->map(function (User $user) use ($rolesById, $employees): array {
                $employee = $employees->get($user->id);
                $role = $rolesById->get($user->pivot->erp_role_id);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                    'erp_role_id' => $user->pivot->erp_role_id,
                    'erp_role_name' => $role?->name,
                    'is_active' => (bool) $user->pivot->is_active,
                    'employee' => $employee ? [
                        'id' => $employee->id,
                        'employee_number' => $employee->employee_number,
                        'clock_id' => $employee->clock_id,
                        'terminated' => $employee->status === EmployeeStatus::Terminated,
                    ] : null,
                ];
            }),
            'eligibleUsers' => $eligibleUsers,
            'roles' => $rolesById->values()->map(
                fn (CompanyErpRole $role): array => $role->only(['id', 'name', 'slug']),
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeManagement($request->user(), $company);
        $owner = $this->owner($company);
        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('created_by', $owner->id)
                    ->where('status', 'active')
                    ->where('is_enable_login', true)),
            ],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('company_erp_roles', 'id')->where('company_id', $company->id),
            ],
        ]);
        $role = CompanyErpRole::query()->findOrFail($validated['role_id']);
        abort_if($role->slug === 'owner', 422, 'The owner role can only be assigned to the company owner.');
        $user = User::query()->findOrFail($validated['user_id']);
        $existingMembership = $company->users()->whereKey($user->id)->first();

        DB::transaction(function () use ($company, $user, $role, $existingMembership, $request): void {
            if ($existingMembership) {
                $company->users()->updateExistingPivot($user->id, [
                    'role' => $role->slug,
                    'erp_role_id' => $role->id,
                    'is_active' => true,
                ]);
            } else {
                $company->users()->attach($user->id, [
                    'role' => $role->slug,
                    'erp_role_id' => $role->id,
                    'is_active' => true,
                ]);
            }

            app(AuditLogService::class)->record(
                $company,
                $existingMembership ? 'company.member.activated' : 'company.member.added',
                $user,
                ['role' => ['new' => $role->slug], 'erp_role_id' => ['new' => $role->id], 'is_active' => ['new' => true]],
                actor: $request->user(),
            );
        });

        return back()->with('success', __('Company member saved.'));
    }

    /**
     * Turns an active member into an employee in one step: their name is split
     * into first and last name, their login is linked, they start today, and
     * they get the next staff number and clock ID. HR then checks the rest.
     */
    public function makeEmployee(Request $request, User $user, EmployeeService $employees): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $company->activeUsers()->whereKey($user->id)->firstOrFail();

        $existing = Employee::query()->where('user_id', $user->id)->first();
        if ($existing) {
            return redirect()->route('erp.hrm.employees.show', $existing)
                ->with('success', $user->name.' is already an employee.');
        }

        [$first, $last] = self::splitName((string) $user->name);
        $employee = DB::transaction(function () use ($employees, $request, $user, $first, $last, $company): Employee {
            $employee = $employees->createEmployee($request->user(), [
                'user_id' => $user->id,
                'first_name' => $first,
                'last_name' => $last,
                'status' => EmployeeStatus::Active->value,
                'hire_date' => now()->toDateString(),
            ]);
            app(AuditLogService::class)->record(
                $company,
                'company.member.made_employee',
                $user,
                ['employee_number' => ['new' => $employee->employee_number], 'clock_id' => ['new' => $employee->clock_id]],
                actor: $request->user(),
            );

            return $employee;
        });

        return redirect()->route('erp.hrm.employees.edit', $employee)->with('success',
            "{$user->name} is now an employee: staff no. {$employee->employee_number}, clock ID {$employee->clock_id}. Their start date is set to today; check it and fill in the rest.");
    }

    /** @return array{0: string, 1: string} first name(s) and surname */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, fn ($part) => $part !== ''));
        if (count($parts) < 2) {
            return [$parts[0] ?? 'New', ''];
        }
        $last = array_pop($parts);

        return [implode(' ', $parts), $last];
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeManagement($request->user(), $company);
        $membership = $company->users()->whereKey($user->id)->firstOrFail();
        abort_unless($membership->pivot->role !== 'owner', 403, 'The company owner cannot be deactivated.');

        DB::transaction(function () use ($company, $user, $membership, $request): void {
            $company->users()->updateExistingPivot($user->id, ['is_active' => false]);
            app(AuditLogService::class)->record(
                $company,
                'company.member.deactivated',
                $user,
                ['is_active' => ['old' => (bool) $membership->pivot->is_active, 'new' => false]],
                actor: $request->user(),
            );
        });

        return back()->with('success', __('Company member deactivated.'));
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeManagement($request->user(), $company);
        $membership = $company->users()->whereKey($user->id)->firstOrFail();
        abort_unless($membership->pivot->role !== 'owner', 403, 'The company owner role cannot be changed.');
        $validated = $request->validate([
            'role_id' => [
                'required',
                'integer',
                Rule::exists('company_erp_roles', 'id')->where('company_id', $company->id),
            ],
        ]);
        $role = CompanyErpRole::query()->findOrFail($validated['role_id']);
        abort_if($role->slug === 'owner', 422, 'The owner role can only be assigned to the company owner.');

        DB::transaction(function () use ($company, $user, $membership, $role, $request): void {
            $company->users()->updateExistingPivot($user->id, [
                'role' => $role->slug,
                'erp_role_id' => $role->id,
            ]);
            app(AuditLogService::class)->record(
                $company,
                'company.member.role_updated',
                $user,
                changes: [
                    'before' => ['role' => $membership->pivot->role, 'erp_role_id' => $membership->pivot->erp_role_id],
                    'after' => ['role' => $role->slug, 'erp_role_id' => $role->id],
                ],
                actor: $request->user(),
            );
        });

        return back()->with('success', __('Company member role updated.'));
    }

    private function owner(Company $company): User
    {
        $owner = $company->users()->wherePivot('role', 'owner')->first();
        abort_unless($owner, 422, 'Assign an ERP company owner before managing members.');

        return $owner;
    }

    private function authorizeManagement(User $user, Company $company): void
    {
        app(ErpRoleService::class)->authorize($company, $user, 'erp.members.manage');
    }
}
