<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Hrm\Models\Contract;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Grade;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Every name and figure here is made up for the test.
beforeEach(function () {
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $this->company = Company::create(['code' => 'SPR', 'name' => 'Sample Rates Co', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->owner = User::factory()->create();
    $this->company->users()->attach($this->owner->id, ['role' => 'owner', 'erp_role_id' => $this->company->erpRoles()->where('slug', 'owner')->value('id'), 'is_active' => true]);
    $this->member = User::factory()->create();
    $this->company->users()->attach($this->member->id, ['role' => 'member', 'erp_role_id' => $this->company->erpRoles()->where('slug', 'member')->value('id'), 'is_active' => true]);
    $this->travelTo(Carbon::parse('2026-12-17 09:00:00', 'UTC'));
});

function rtEmployee(string $number, string $first, string $last, ?float $salary, string $frequency = 'monthly', string $basis = 'attendance'): Employee
{
    $employee = Employee::create([
        'employee_number' => $number, 'first_name' => $first, 'last_name' => $last,
        'status' => 'active', 'hire_date' => '2025-01-06', 'pay_basis' => $basis,
    ]);
    if ($salary !== null) {
        Contract::create([
            'employee_id' => $employee->id, 'contract_type' => 'permanent', 'start_date' => '2025-01-06', 'basic_salary' => $salary,
            'currency_code' => 'USD', 'pay_frequency' => $frequency, 'working_hours_per_week' => 40, 'status' => 'active',
        ]);
    }

    return $employee;
}

function rtAs($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

function rtSheet(): UploadedFile
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([
        [null, 'Employee Name', 'Grade ', 1],
        [null, null, 'Rate ', 300.5],
        [],
        [null, 'Sample Anna', null, null],      // surname first, has a contract
        [null, 'Samplee Ben', null, null],      // close spelling of Ben Sample, no contract
        [null, 'Nobody Known', null, null],     // not in the system
        [],
        [null, 'Employee Name', 'Grade ', 2],
        [null, null, 'Rate ', 410],
        [null, 'Sample Cara', null, null],
        [],
        [null, 'Management', null, null],
        [null, 'Sample Dan', 'Official', 900.25],
        [],
        [null, 'Students', null, null],
        [null, 'Sample Eve', null, 180],
        [],
        [null, 'Total ', null, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'rates.xlsx', null, null, true);
}

test('a grades sheet puts people on their grade with a flat monthly salary', function () {
    $anna = rtEmployee('E1', 'Anna', 'Sample', 250, 'weekly');
    $ben = rtEmployee('E2', 'Ben', 'Sample', null);
    $cara = rtEmployee('E3', 'Cara', 'Sample', 410, 'monthly', 'fixed');
    $dan = rtEmployee('E4', 'Dan', 'Sample', 700);
    $eve = rtEmployee('E5', 'Eve', 'Sample', 150);

    rtAs($this, $this->member)->get(route('erp.hrm.payroll.pay-rates'))->assertForbidden();

    rtAs($this, $this->owner)->post(route('erp.hrm.payroll.pay-rates.upload'), ['file' => rtSheet()])->assertRedirect(route('erp.hrm.payroll.pay-rates'));
    rtAs($this, $this->owner)->get(route('erp.hrm.payroll.pay-rates'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Hrm/Payroll/Rates')
            ->has('preview.rows', 6)
            ->where('preview.rows.0.grade', 'Grade 1')
            ->where('preview.rows.0.rate', fn ($v) => (float) $v === 300.5)
            ->where('preview.rows.0.match', 'exact')
            ->where('preview.rows.0.employee_id', $anna->id)
            ->where('preview.rows.1.match', 'likely')
            ->where('preview.rows.1.employee_id', $ben->id)
            ->where('preview.rows.2.match', 'none')
            ->where('preview.rows.3.grade', 'Grade 2')
            ->where('preview.rows.4.grade', 'Official')
            ->where('preview.rows.4.rate', fn ($v) => (float) $v === 900.25)
            ->where('preview.rows.5.grade', 'Students')
            ->where('preview.rows.5.rate', fn ($v) => (float) $v === 180.0)
            ->has('employees', 5));
    expect(Grade::query()->count())->toBe(0);

    // Picking the same person twice is refused.
    rtAs($this, $this->owner)->post(route('erp.hrm.payroll.pay-rates.confirm'), [
        'starts_on' => '2026-12-01', 'choices' => [4 => $anna->id, 5 => $anna->id],
    ])->assertSessionHasErrors('choices');

    $rows = [4 => $anna->id, 5 => $ben->id, 6 => null, 10 => $cara->id, 13 => $dan->id, 16 => $eve->id];
    rtAs($this, $this->owner)->post(route('erp.hrm.payroll.pay-rates.confirm'), ['starts_on' => '2026-12-01', 'choices' => $rows])
        ->assertRedirect(route('erp.hrm.payroll.staff'))->assertSessionHas('success');

    $grade = fn (Employee $e) => $e->refresh()->grade?->name;
    $salary = fn (Employee $e) => (float) $e->refresh()->currentContract->basic_salary;
    expect($grade($anna))->toBe('Grade 1')->and($salary($anna))->toBe(300.5)
        ->and($anna->currentContract->pay_frequency->value)->toBe('monthly')
        ->and($anna->pay_basis)->toBe('fixed')
        ->and($grade($ben))->toBe('Grade 1')->and($salary($ben))->toBe(300.5)
        ->and($ben->currentContract->start_date->toDateString())->toBe('2026-12-01')
        ->and($grade($cara))->toBe('Grade 2')->and($salary($cara))->toBe(410.0)
        ->and($grade($dan))->toBe('Official')->and($salary($dan))->toBe(900.25)
        ->and($grade($eve))->toBe('Students')->and($salary($eve))->toBe(180.0)
        ->and(Contract::query()->count())->toBe(5);

    $official = Grade::query()->where('name', 'Official')->sole();
    expect(Grade::query()->where('code', 'G1')->sole()->level)->toBe(1)
        ->and((float) Grade::query()->where('code', 'G2')->sole()->min_salary)->toBe(410.0)
        ->and($official->code)->toBe('OFF')->and($official->level)->toBe(3)
        ->and(Grade::query()->where('name', 'Students')->sole()->level)->toBe(4);

    // Importing the same sheet again changes nothing and makes no more grades or contracts.
    rtAs($this, $this->owner)->post(route('erp.hrm.payroll.pay-rates.upload'), ['file' => rtSheet()]);
    rtAs($this, $this->owner)->post(route('erp.hrm.payroll.pay-rates.confirm'), ['starts_on' => '2026-12-01', 'choices' => $rows])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '0 changed'));
    expect(Grade::query()->count())->toBe(4)->and(Contract::query()->count())->toBe(5);
});
