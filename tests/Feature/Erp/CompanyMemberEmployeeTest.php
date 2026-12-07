<?php

use App\Models\User;
use App\Modules\Core\Http\Controllers\CompanyMemberController;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Employee;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->owner = cmMember($this->company, 'owner', 'Sample Owner');
    $this->staff = cmMember($this->company, 'member', 'Sample Person Two');
    $this->travelTo(Carbon::parse('2026-12-07 08:00:00'));
});

function cmMember(Company $company, string $slug, string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, [
        'role' => $slug,
        'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

function cmActing($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

test('HR turns a company member into an employee in one step', function () {
    cmActing($this, $this->owner)->get(route('erp.companies.members.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Companies/Members')
            ->where('canMakeEmployees', true)
            ->where('members.1.employee', null));

    $response = cmActing($this, $this->owner)->post(route('erp.companies.members.employee', $this->staff));

    $employee = Employee::query()->where('user_id', $this->staff->id)->firstOrFail();
    $response->assertRedirect(route('erp.hrm.employees.edit', $employee));
    expect($employee->first_name)->toBe('Sample Person')
        ->and($employee->last_name)->toBe('Two')
        ->and($employee->employee_number)->toBe('SMP-0001')
        ->and($employee->clock_id)->toBe('1')
        ->and($employee->hire_date->toDateString())->toBe('2026-12-07')
        ->and($employee->company_id)->toBe($this->company->id);

    // A second click opens the record rather than making another.
    cmActing($this, $this->owner)->post(route('erp.companies.members.employee', $this->staff))
        ->assertRedirect(route('erp.hrm.employees.show', $employee));
    expect(Employee::query()->count())->toBe(1);

    cmActing($this, $this->owner)->get(route('erp.companies.members.index'))
        ->assertInertia(fn (Assert $page) => $page->where('members.1.employee.employee_number', 'SMP-0001')
            ->where('members.1.employee.clock_id', '1'));
});

test('only HR may do it, and only for active members of the company', function () {
    cmActing($this, $this->staff)->post(route('erp.companies.members.employee', $this->staff))->assertForbidden();

    $outsider = User::factory()->create(['name' => 'Sample Outsider']);
    cmActing($this, $this->owner)->post(route('erp.companies.members.employee', $outsider))->assertNotFound();

    $this->company->users()->updateExistingPivot($this->staff->id, ['is_active' => false]);
    cmActing($this, $this->owner)->post(route('erp.companies.members.employee', $this->staff))->assertNotFound();

    expect(Employee::query()->count())->toBe(0);
});

test('a login name is split into first names and surname', function () {
    expect(CompanyMemberController::splitName('  Sample   Person  Two '))->toBe(['Sample Person', 'Two'])
        ->and(CompanyMemberController::splitName('Sample'))->toBe(['Sample', ''])
        ->and(CompanyMemberController::splitName(''))->toBe(['New', '']);
});
