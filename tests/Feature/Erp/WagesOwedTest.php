<?php

use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanySignatory;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Core\Services\ListExporter;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Position;
use App\Modules\Hrm\Models\WageAccount;
use App\Modules\Hrm\Models\WageEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function wagesWorkbook(callable $fill, string $name): UploadedFile
{
    $book = new Spreadsheet;
    $book->removeSheetByIndex(0);
    $fill($book);
    $path = tempnam(sys_get_temp_dir(), 'wages').'.xlsx';
    (new Xlsx($book))->setPreCalculateFormulas(true)->save($path);

    return new UploadedFile($path, $name, null, null, true);
}

/** Amounts owed: one row per person, one column per month, a total column, a total row. */
function owedWorkbook(): UploadedFile
{
    return wagesWorkbook(function (Spreadsheet $book) {
        $guide = $book->createSheet()->setTitle('Guide');
        $guide->setCellValue('B2', 'How this workbook works');
        $sheet = $book->createSheet()->setTitle('Summary');
        $sheet->setCellValue('A1', 'Combined monthly net salary');
        $sheet->fromArray(['Employee ID', 'Employee', 'Company', 'Jun 2026', 'Jul 2026', 'Total Jun-Jul', 'Months Paid'], null, 'A4');
        $rows = [
            ['S-001', 'Sample Alpha', 'Sample Mine', 100, 200],
            ['S-002', 'Sample Beta', 'Sample Mine', 150, 0],
            ['S-003', 'Sample Gamma', 'Sample Minerals', 80, 80],
            ['S-004', 'Other Person', 'Other Enterprises', 999, 0],
        ];
        foreach ($rows as $i => $row) {
            $r = 5 + $i;
            $sheet->fromArray($row, null, 'A'.$r);
            $sheet->setCellValue('F'.$r, "=SUM(D$r:E$r)");
            $sheet->setCellValue('G'.$r, "=COUNTIF(D$r:E$r,\">0\")");
        }
        $sheet->setCellValue('B9', 'TOTAL');
        $sheet->setCellValue('D9', '=SUM(D5:D8)');
    }, 'Net salary.xlsx');
}

/** Payments: one sheet per department, dates across the top, a total column. */
function paymentsWorkbook(array $crew = []): UploadedFile
{
    return wagesWorkbook(function (Spreadsheet $book) use ($crew) {
        $sheet = $book->createSheet()->setTitle('Crew ');
        $sheet->setCellValue('B2', 'Name');
        $sheet->setCellValue('C2', ExcelDate::PHPToExcel(new DateTime('2026-08-08')));
        $sheet->setCellValue('D2', '13 - 24 Aug');
        // E2 left blank on purpose: an amount under no heading.
        $sheet->setCellValue('F2', 'Total paid');
        $rows = $crew ?: [
            ['Sample Alpha', 50, 60, 10],      // exact
            ['Smple Beta', 40, null, null],    // close spelling
            ['Gamma Sample', 20, 30, null],    // first name and surname swapped
            ['Nobody Known', 30, null, null],  // no match
        ];
        foreach ($rows as $i => $row) {
            $r = 3 + $i;
            $sheet->fromArray($row, null, 'B'.$r);
            // The sheet's own total leaves out column E, as in the real workbook.
            $sheet->setCellValue('F'.$r, "=SUM(C$r:D$r)");
        }

        $office = $book->createSheet()->setTitle('Office');
        $office->setCellValue('B4', 'Sample Beta');
        $office->setCellValue('C3', ExcelDate::PHPToExcel(new DateTime('2026-09-05')));
        $office->setCellValue('D3', '06-14 Sep');
        $office->setCellValue('C4', 25);
        $office->setCellValue('D4', 5);
        // A total column with no heading: =SUM in every row. Must not count as a payment.
        $office->setCellValue('E4', '=SUM(C4:D4)');
    }, 'Payments.xlsx');
}

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'WGS', 'name' => 'Sample Wages Ltd', 'default_currency' => 'USD']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
});

function importOwed($test, array $employers = ['Sample Mine', 'Sample Minerals']): void
{
    $test->post(route('erp.hrm.wages.import.upload'), ['type' => 'owed', 'file' => owedWorkbook()])->assertRedirect(route('erp.hrm.wages.import'));
    $test->post(route('erp.hrm.wages.import.commit'), ['employers' => $employers])->assertRedirect(route('erp.hrm.wages.index'));
}

function previewPayments($test, ?UploadedFile $file = null): array
{
    $test->post(route('erp.hrm.wages.import.upload'), ['type' => 'payments', 'year' => 2026, 'file' => $file ?? paymentsWorkbook()])->assertRedirect();
    $preview = null;
    $test->get(route('erp.hrm.wages.import'))->assertOk()->assertInertia(function (Assert $page) use (&$preview) {
        $page->component('Erp/Hrm/Wages/Import')->where('preview.type', 'payments');
        $preview = $page->toArray()['props']['preview'];
    });

    return $preview;
}

test('amounts owed come in for the employers chosen, and importing again replaces them', function () {
    $this->post(route('erp.hrm.wages.import.upload'), ['type' => 'owed', 'file' => owedWorkbook()]);
    $this->get(route('erp.hrm.wages.import'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.type', 'owed')
            ->where('preview.sheet', 'Summary')
            ->where('preview.months', ['Jun 2026', 'Jul 2026'])
            ->where('preview.people', 4)
            ->where('preview.employers.0', ['name' => 'Other Enterprises', 'people' => 1, 'total' => 999])
            ->where('preview.employers.1', ['name' => 'Sample Mine', 'people' => 2, 'total' => 450])
            ->where('preview.employers.2', ['name' => 'Sample Minerals', 'people' => 1, 'total' => 160]));

    $this->post(route('erp.hrm.wages.import.commit'), ['employers' => ['Sample Mine', 'Sample Minerals']])
        ->assertRedirect(route('erp.hrm.wages.index'))
        ->assertSessionHas('success');

    expect(WageAccount::query()->pluck('name')->sort()->values()->all())->toBe(['Sample Alpha', 'Sample Beta', 'Sample Gamma'])
        ->and(WageEntry::query()->where('kind', 'owed')->sum('amount'))->toEqual(610)
        // A zero month is not an amount owed; June is dated at the month end.
        ->and(WageEntry::query()->where('kind', 'owed')->count())->toBe(5)
        ->and(WageEntry::query()->where('period_label', 'Jun 2026')->first()->entry_date->toDateString())->toBe('2026-06-30');

    importOwed($this);
    expect(WageEntry::query()->where('kind', 'owed')->sum('amount'))->toEqual(610)
        ->and(WageAccount::query()->count())->toBe(3);
    Storage::disk('local')->assertDirectoryEmpty('wage-imports');
});

test('payment names are matched exactly, across word order, or by close spelling for a person to confirm', function () {
    importOwed($this);
    $preview = previewPayments($this);
    $lines = collect($preview['lines'])->keyBy('name');

    expect($lines['Sample Alpha']['match'])->toBe('exact')
        ->and($lines['Gamma Sample']['match'])->toBe('exact')
        ->and($lines['Smple Beta']['match'])->toBe('likely')
        ->and($lines['Smple Beta']['suggestion'])->toBe('Sample Beta')
        ->and($lines['Nobody Known']['match'])->toBe('none')
        ->and($lines['Nobody Known']['account_id'])->toBeNull()
        // The blank-headed column is kept and reported; the sheet's own total disagrees.
        ->and($lines['Sample Alpha']['total'])->toEqual(120)
        ->and($lines['Sample Alpha']['sheetTotal'])->toEqual(110)
        ->and(collect($lines['Sample Alpha']['payments'])->pluck('date')->all())->toBe(['2026-08-08', '2026-08-24', '2026-08-24'])
        ->and($preview['undated'])->toBe(['Crew column E'])
        // The unheaded =SUM column on the Office sheet is a total, not a payment.
        ->and($lines['Sample Beta']['total'])->toEqual(30)
        ->and(collect($lines['Sample Beta']['payments'])->pluck('date')->all())->toBe(['2026-09-05', '2026-09-14']);
});

test('payments come off what is owed, with balances per person, department and employer', function () {
    importOwed($this);
    $preview = previewPayments($this);
    $choices = collect($preview['lines'])->mapWithKeys(fn ($line) => [$line['key'] => $line['account_id']])->all();

    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => $choices, 'skip_columns' => ['Crew column E']])
        ->assertRedirect(route('erp.hrm.wages.index'));

    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();
    $beta = WageAccount::query()->where('code', 'S-002')->firstOrFail();
    // Alpha 300 - 110 (E skipped) = 190; Beta 150 - 40 - 30 = 80; Gamma 160 - 50 = 110.
    $this->get(route('erp.hrm.wages.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Hrm/Wages/Index')
            ->where('totals', ['people' => 3, 'owing' => 3, 'owed' => 610, 'paid' => 230, 'balance' => 380])
            ->has('people.data', 3)
            ->where('people.data.0.name', 'Sample Alpha')
            ->where('people.data.0.balance', 190)
            ->where('people.data.0.last_paid_on', '2026-08-24')
            // Most owed first: Alpha 190, Gamma 110, Beta 80.
            ->where('people.data.1.name', 'Sample Gamma')
            ->where('people.data.2.balance', 80)
            ->where('employers', ['Sample Mine', 'Sample Minerals'])
            // Payment rounds, oldest first, and departments with the most still owed first.
            ->where('rounds', [
                ['date' => '2026-08-08', 'people' => 3, 'amount' => 110],
                ['date' => '2026-08-24', 'people' => 2, 'amount' => 90],
                ['date' => '2026-09-05', 'people' => 1, 'amount' => 25],
                ['date' => '2026-09-14', 'people' => 1, 'amount' => 5],
            ])
            ->where('departmentBars.0.name', 'Crew')
            ->where('departmentBars.1.name', 'Office')
            ->where('employerCards.0.name', 'Sample Mine'));
    $order = fn (string $sort) => $this->get(route('erp.hrm.wages.index', ['status' => 'all', 'sort' => $sort]))->viewData('page')['props']['people']['data'];
    expect(array_column($order('name'), 'name'))->toBe(['Sample Alpha', 'Sample Beta', 'Sample Gamma'])
        ->and(array_column($order('paid'), 'name'))->toBe(['Sample Alpha', 'Sample Beta', 'Sample Gamma'])
        ->and(array_column($order('recent'), 'name'))->toBe(['Sample Beta', 'Sample Alpha', 'Sample Gamma']);
    $this->get('/erp/hrm/wages')->assertRedirect('/erp/hrm/salaries');

    // The spelling on the payments sheet is remembered, and the department is set from the sheet.
    expect($beta->fresh()->aliases)->toBe(['Smple Beta'])
        ->and($beta->fresh()->department)->toBe('Office');

    $this->get(route('erp.hrm.wages.index', ['view' => 'departments']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('groups.0', ['name' => 'Crew', 'people' => 2, 'owing' => 2, 'owed' => 460, 'paid' => 160, 'balance' => 300, 'last_paid_on' => '2026-08-24'])
            ->where('groups.1.name', 'Office')
            ->where('groups.1.balance', 80));
    $this->get(route('erp.hrm.wages.index', ['view' => 'employers']))
        ->assertInertia(fn (Assert $page) => $page->where('groups.0.name', 'Sample Mine')->where('groups.0.balance', 270));

    // A person's statement runs in date order with the balance after each line.
    $this->get(route('erp.hrm.wages.statement', ['account' => $alpha->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Erp/Hrm/Wages/Statement')
            ->where('statement.owed', 300)
            ->where('statement.paid', 110)
            ->where('statement.balance', 190)
            ->where('statement.lines.0.description', 'Owed for Jun 2026')
            ->where('statement.lines.0.balance', 100)
            ->where('statement.lines.2.description', 'Paid · Crew')
            ->where('statement.lines.2.balance', 250)
            ->where('statement.lines.3.description', 'Paid (13 - 24 Aug) · Crew')
            ->where('statement.lines.3.balance', 190));

    // A department statement adds up each day's payments, with the number of people.
    $this->get(route('erp.hrm.wages.statement', ['department' => 'Crew']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scope', ['type' => 'department', 'value' => 'Crew', 'list' => null])
            ->where('statement.balance', 300)
            ->where('statement.lines.0.description', 'Owed for Jun 2026')
            ->where('statement.lines.0.owed', 180)
            ->where('statement.lines.0.people', 2)
            ->has('people', 2));
    $this->get(route('erp.hrm.wages.statement', ['employer' => 'Sample Minerals']))
        ->assertInertia(fn (Assert $page) => $page->where('statement.balance', 110));
    $this->get(route('erp.hrm.wages.statement', ['department' => 'Nowhere']))->assertNotFound();
});

test('payments recorded by hand stay when the payments sheet is imported again', function () {
    importOwed($this);
    $preview = previewPayments($this);
    $choices = collect($preview['lines'])->mapWithKeys(fn ($line) => [$line['key'] => $line['account_id']])->all();
    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => $choices]);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();

    $this->post(route('erp.hrm.wages.entries.store'), [
        'wage_account_id' => $alpha->id, 'kind' => 'paid', 'entry_date' => '2026-12-01', 'amount' => '25.50', 'reference' => 'Cash',
    ])->assertSessionHasNoErrors()->assertSessionHas('success');
    $manual = WageEntry::query()->where('source', 'manual')->firstOrFail();

    // Importing the same sheet again does not count its payments twice, and the remembered
    // spelling now matches straight away.
    $again = previewPayments($this);
    expect(collect($again['lines'])->firstWhere('name', 'Smple Beta')['match'])->toBe('exact')
        ->and($again['replaces'])->toBe(8)
        // The last import's payments come with the preview, so it can show what is new or changed.
        ->and($again['previous'])->toHaveCount(8)
        ->and(collect($again['previous'])->where('account_id', $alpha->id)->where('department', 'Crew')->pluck('date')->all())->toBe(['2026-08-08', '2026-08-24', '2026-08-24'])
        ->and(collect($again['previous'])->sum('amount'))->toEqual(240);
    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => collect($again['lines'])->mapWithKeys(fn ($l) => [$l['key'] => $l['account_id']])->all()]);
    expect((float) WageEntry::query()->where('kind', 'paid')->sum('amount'))->toBe(240.0 + 25.5)
        ->and($manual->fresh())->not->toBeNull();

    // Hand-recorded lines can be removed.
    $this->delete(route('erp.hrm.wages.entries.destroy', $manual))->assertSessionHasNoErrors();
    expect(WageEntry::query()->whereKey($manual->id)->exists())->toBeFalse();
});

test('wages owed and statements export to PDF and Excel', function () {
    importOwed($this);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();

    foreach ([
        route('erp.hrm.wages.export', ['format' => 'pdf']),
        route('erp.hrm.wages.export', ['format' => 'pdf', 'view' => 'departments']),
        route('erp.hrm.wages.statement.export', ['format' => 'pdf', 'account' => $alpha->id]),
        route('erp.hrm.wages.statement.export', ['format' => 'pdf', 'employer' => 'Sample Mine']),
    ] as $url) {
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    foreach ([
        route('erp.hrm.wages.export', ['format' => 'xlsx', 'view' => 'employers']),
        route('erp.hrm.wages.statement.export', ['format' => 'xlsx', 'account' => $alpha->id]),
    ] as $url) {
        $response = $this->get($url)->assertOk();
        expect($response->streamedContent())->toStartWith('PK');
    }
});

test('wages owed need payroll access, and another company cannot see them', function () {
    importOwed($this);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();

    $clerk = User::factory()->create();
    $this->company->users()->attach($clerk->id, ['role' => 'finance-clerk', 'is_active' => true]);
    $this->actingAs($clerk)->withSession(['active_erp_company_id' => $this->company->id]);
    $this->withExceptionHandling();
    $this->get(route('erp.hrm.wages.index'))->assertForbidden();
    $this->get(route('erp.hrm.wages.import'))->assertForbidden();

    $other = Company::create(['code' => 'OTW', 'name' => 'Other Sample Co', 'default_currency' => 'USD']);
    $other->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $other->id]);
    $this->get(route('erp.hrm.wages.statement', ['account' => $alpha->id]))->assertNotFound();
    $this->post(route('erp.hrm.wages.entries.store'), ['wage_account_id' => $alpha->id, 'kind' => 'paid', 'entry_date' => '2026-12-01', 'amount' => 5])
        ->assertSessionHasErrors('wage_account_id');
    $this->get(route('erp.hrm.wages.index'))->assertInertia(fn (Assert $page) => $page->where('totals.people', 0));
});

test('a salary statement is compiled by the HR manager, acknowledged by the employee and authorised by the owner', function () {
    Storage::fake('public');
    importOwed($this);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    $role = fn (string $slug) => $this->company->erpRoles()->where('slug', $slug)->value('id');

    // The owner's signature is on their profile and their job title on their employee record.
    $this->user->forceFill(['name' => 'Sample Owner', 'signature_path' => 'signatures/owner.png'])->save();
    Storage::disk('local')->put('signatures/owner.png', $png);
    $office = Department::create(['company_id' => $this->company->id, 'name' => 'Sample Admin', 'code' => 'ADM']);
    $job = Position::create(['company_id' => $this->company->id, 'department_id' => $office->id, 'name' => 'Sample Group Administration Manager', 'code' => 'GAM']);
    Employee::create(['company_id' => $this->company->id, 'user_id' => $this->user->id, 'employee_number' => 'X-1', 'first_name' => 'Sample', 'last_name' => 'Owner',
        'hire_date' => '2026-01-01', 'position_id' => $job->id]);

    $captured = [];
    $this->mock(ListExporter::class)->shouldReceive('download')->andReturnUsing(function (...$args) use (&$captured) {
        $captured = $args;

        return response('pdf');
    });
    $signOff = function (array $query) use (&$captured) {
        $this->get(route('erp.hrm.wages.statement.export', ['format' => 'pdf', ...$query]))->assertOk();

        return $captured['signOff'] ?? $captured[10] ?? null;
    };

    // With no HR manager yet, whoever prints it compiles it.
    $lines = $signOff(['account' => $alpha->id]);
    expect($captured[2])->toBe('Salary statement')
        ->and($lines)->toHaveCount(3)
        ->and($lines[0])->toMatchArray(['role' => 'Compiled by', 'name' => 'Sample Owner'])
        ->and($lines[1])->toMatchArray(['role' => 'Acknowledged by', 'name' => 'Sample Alpha', 'title' => 'Employee', 'signature' => null, 'date' => null])
        ->and($lines[2])->toMatchArray(['role' => 'Authorised by', 'name' => 'Sample Owner', 'title' => 'Sample Group Administration Manager', 'date' => null])
        ->and($lines[2]['signature'])->toStartWith('data:image/png;base64,');

    // The HR manager compiles it, whoever prints it, with the signature saved as a company signatory.
    $manager = User::factory()->create(['name' => 'Sample HR Manager']);
    $this->company->users()->attach($manager->id, ['role' => 'hr-manager', 'erp_role_id' => $role('hr-manager'), 'is_active' => true]);
    Storage::disk('public')->put('signatures/hr.png', $png);
    CompanySignatory::create(['company_id' => $this->company->id, 'user_id' => $manager->id, 'name' => 'Sample HR Manager', 'title' => 'Human Resources Manager', 'signature_image_path' => 'signatures/hr.png', 'is_active' => true]);
    $officer = User::factory()->create(['name' => 'Sample HR Officer']);
    $this->company->users()->attach($officer->id, ['role' => 'hr-officer', 'erp_role_id' => $role('hr-officer'), 'is_active' => true]);
    $this->actingAs($officer)->withSession(['active_erp_company_id' => $this->company->id]);

    $lines = $signOff(['employer' => 'Sample Mine']);
    expect($lines[0])->toMatchArray(['role' => 'Compiled by', 'name' => 'Sample HR Manager', 'title' => 'Human Resources Manager'])
        ->and($lines[0]['signature'])->toStartWith('data:image/png;base64,')
        ->and($lines[0]['date'])->not->toBeNull()
        ->and($lines[1])->toMatchArray(['name' => null, 'title' => 'For Sample Mine'])
        ->and($lines[2]['name'])->toBe('Sample Owner');
});

test('everyone on the register goes on the staff list, in their department', function () {
    app(CompanyContext::class)->setActiveCompany($this->company);
    // An employee already on the staff list, with the name the other way round.
    Employee::create(['company_id' => $this->company->id, 'employee_number' => 'E-7', 'first_name' => 'Gamma', 'last_name' => 'Sample', 'hire_date' => '2025-01-01']);

    importOwed($this);
    $accounts = WageAccount::query()->with('employee')->orderBy('code')->get()->keyBy('code');
    expect(Employee::query()->count())->toBe(3)
        ->and($accounts->pluck('employee_id')->filter())->toHaveCount(3)
        ->and($accounts['S-003']->employee->employee_number)->toBe('E-7')
        ->and($accounts['S-001']->employee->only(['employee_number', 'first_name', 'last_name']))->toBe(['employee_number' => 'S-001', 'first_name' => 'Alpha', 'last_name' => 'Sample'])
        ->and($accounts['S-001']->employee->hire_date->toDateString())->toBe('2026-06-01')
        ->and($accounts['S-001']->employee->department_id)->toBeNull();

    // The payments sheets name the departments; importing them places everyone.
    $preview = previewPayments($this);
    $choices = collect($preview['lines'])->mapWithKeys(fn ($line) => [$line['key'] => $line['account_id']])->all();
    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => $choices])->assertRedirect(route('erp.hrm.wages.index'));

    $departments = Department::query()->pluck('id', 'name');
    expect($departments->keys()->sort()->values()->all())->toBe(['Crew', 'Office'])
        ->and(Employee::query()->where('employee_number', 'S-001')->value('department_id'))->toBe($departments['Crew'])
        ->and(Employee::query()->where('employee_number', 'E-7')->value('department_id'))->toBe($departments['Crew']);

    // Nothing left to add; the button reports that.
    $this->get(route('erp.hrm.wages.index'))->assertInertia(fn (Assert $page) => $page->where('notOnStaffList', 0)->where('canAddEmployees', true));
    $this->post(route('erp.hrm.wages.employees.store'))->assertSessionHas('success', 'Everyone on the register is already on the staff list.');

    // Someone added by hand to the register shows up for the button.
    WageAccount::create(['company_id' => $this->company->id, 'code' => null, 'name' => 'Sample Delta K', 'department' => 'Office']);
    $this->get(route('erp.hrm.wages.index'))->assertInertia(fn (Assert $page) => $page->where('notOnStaffList', 1));
    $this->post(route('erp.hrm.wages.employees.store'))->assertSessionHas('success');
    $delta = Employee::query()->where('last_name', 'Sample')->where('first_name', 'Delta')->firstOrFail();
    expect($delta->middle_name)->toBe('K')
        ->and($delta->department_id)->toBe($departments['Office']);

    // An employee record deleted on the staff list counts as missing again, and adding
    // them brings back that same record (same number) instead of a second one.
    $alpha = Employee::query()->where('employee_number', 'S-001')->firstOrFail();
    $alpha->delete();
    $this->get(route('erp.hrm.wages.index'))->assertInertia(fn (Assert $page) => $page->where('notOnStaffList', 1));
    $this->post(route('erp.hrm.wages.employees.store'))
        ->assertSessionHas('success', fn ($message) => str_contains($message, '1 deleted employee record brought back'));
    expect(Employee::query()->whereKey($alpha->id)->exists())->toBeTrue()
        ->and(Employee::withTrashed()->where('first_name', 'Alpha')->count())->toBe(1)
        ->and(WageAccount::query()->where('code', 'S-001')->value('employee_id'))->toBe($alpha->id);
    $this->get(route('erp.hrm.wages.index'))->assertInertia(fn (Assert $page) => $page->where('notOnStaffList', 0));

    // Payroll staff without employee access cannot add people to the staff list.
    $clerk = User::factory()->create();
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    $this->company->users()->attach($clerk->id, ['role' => 'finance', 'erp_role_id' => $this->company->erpRoles()->where('slug', 'finance')->value('id'), 'is_active' => true]);
    $this->actingAs($clerk)->withSession(['active_erp_company_id' => $this->company->id]);
    $this->post(route('erp.hrm.wages.employees.store'))->assertForbidden();
});

test('a terminated employee moves to the terminated list and is still paid from there', function () {
    importOwed($this);
    $preview = previewPayments($this);
    $choices = collect($preview['lines'])->mapWithKeys(fn ($line) => [$line['key'] => $line['account_id']])->all();
    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => $choices]);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();
    Employee::query()->whereKey($alpha->employee_id)->firstOrFail()
        ->forceFill(['status' => 'terminated', 'termination_date' => '2026-11-30'])->save();

    // Current staff no longer shows them; the counts and totals cover each list on its own.
    $this->get(route('erp.hrm.wages.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.list', 'current')
            ->where('totals.people', 2)
            ->has('people.data', 2)
            ->where('lists.current.people', 2)
            ->where('lists.terminated.people', 1)
            ->where('lists.terminated.balance', fn ($balance) => (float) $balance === 180.0));

    // The terminated list has the same filters, views and totals.
    $this->get(route('erp.hrm.wages.index', ['list' => 'terminated', 'status' => 'all', 'department' => 'Crew']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.list', 'terminated')
            ->where('totals', ['people' => 1, 'owing' => 1, 'owed' => 300, 'paid' => 120, 'balance' => 180])
            ->where('people.data.0.name', 'Sample Alpha')
            ->where('people.data.0.terminated', true)
            ->where('people.data.0.terminated_on', '2026-11-30')
            ->where('rounds.0.date', '2026-08-08')
            ->where('departmentBars.0.name', 'Crew'));
    $this->get(route('erp.hrm.wages.index', ['list' => 'terminated', 'view' => 'departments']))
        ->assertInertia(fn (Assert $page) => $page->where('groups.0', fn ($group) => $group['name'] === 'Crew' && $group['people'] === 1));
    $this->get(route('erp.hrm.wages.index', ['list' => 'terminated', 'search' => 'Beta']))
        ->assertInertia(fn (Assert $page) => $page->where('totals.people', 0));

    // A payment can still be recorded, and it comes off what they are owed.
    $this->post(route('erp.hrm.wages.entries.store'), ['wage_account_id' => $alpha->id, 'kind' => 'paid', 'entry_date' => '2026-12-10', 'amount' => 90])
        ->assertSessionHasNoErrors();
    $this->get(route('erp.hrm.wages.index', ['list' => 'terminated']))
        ->assertInertia(fn (Assert $page) => $page->where('totals.balance', 90)->where('lists.terminated.balance', 90));
    $this->get(route('erp.hrm.wages.statement', ['account' => $alpha->id]))
        ->assertInertia(fn (Assert $page) => $page->where('account.terminated', true)->where('statement.balance', 90));

    // A department statement opened from the terminated list covers only terminated staff.
    $this->get(route('erp.hrm.wages.statement', ['department' => 'Crew', 'list' => 'terminated']))
        ->assertInertia(fn (Assert $page) => $page->where('scope.list', 'terminated')->has('people', 1)->where('title', 'Crew · terminated staff'));
    $this->get(route('erp.hrm.wages.statement', ['department' => 'Crew', 'list' => 'current']))
        ->assertInertia(fn (Assert $page) => $page->where('people', fn ($people) => collect($people)->pluck('name')->doesntContain('Sample Alpha')));

    // Exports follow the list.
    $captured = [];
    $this->mock(ListExporter::class)->shouldReceive('download')->andReturnUsing(function (...$args) use (&$captured) {
        $captured = $args;

        return response('file');
    });
    $this->get(route('erp.hrm.wages.export', ['format' => 'pdf', 'list' => 'terminated']))->assertOk();
    expect($captured[2])->toBe('Salaries owed to terminated staff')
        ->and($captured[4])->toHaveCount(1);
});

test('any line can be corrected or removed, imported ones included', function () {
    importOwed($this);
    $preview = previewPayments($this);
    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => collect($preview['lines'])->mapWithKeys(fn ($l) => [$l['key'] => $l['account_id']])->all()]);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();
    $imported = $alpha->entries()->where('source', 'paid_import')->where('amount', 50)->firstOrFail();

    // The statement carries each line's details, so it can be edited in place.
    $this->get(route('erp.hrm.wages.statement', ['account' => $alpha->id]))
        ->assertInertia(fn (Assert $page) => $page->where('statement.lines', fn ($lines) => collect($lines)
            ->contains(fn ($line) => $line['entry_id'] === $imported->id && $line['entry']['amount'] == 50 && $line['entry']['source'] === 'paid_import')));

    $this->put(route('erp.hrm.wages.entries.update', $imported), [
        'kind' => 'paid', 'entry_date' => '2026-08-09', 'amount' => '55.25', 'period_label' => '', 'reference' => 'Voucher 12',
    ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'spreadsheet'));
    $imported->refresh();
    expect((float) $imported->amount)->toBe(55.25)
        ->and($imported->entry_date->toDateString())->toBe('2026-08-09')
        ->and($imported->reference)->toBe('Voucher 12')
        ->and($imported->period_label)->toBe(ListExporter::date('2026-08-09'))
        ->and($imported->department)->toBe('Crew');

    $this->put(route('erp.hrm.wages.entries.update', $imported), ['kind' => 'paid', 'entry_date' => '2026-08-09', 'amount' => 0])
        ->assertSessionHasErrors('amount');

    $this->delete(route('erp.hrm.wages.entries.destroy', $imported))->assertSessionHasNoErrors();
    expect(WageEntry::query()->whereKey($imported->id)->exists())->toBeFalse();

    // Another company's lines are out of reach.
    $other = Company::create(['code' => 'OTH', 'name' => 'Sample Other Ltd', 'default_currency' => 'USD']);
    app(CompanyContext::class)->setActiveCompany($other);
    $foreignAccount = WageAccount::query()->create(['company_id' => $other->id, 'name' => 'Sample Foreign']);
    $foreign = $foreignAccount->entries()->create(['company_id' => $other->id, 'kind' => 'owed', 'entry_date' => '2026-06-30', 'period_label' => 'Jun 2026', 'amount' => 10, 'source' => 'manual']);
    $this->delete(route('erp.hrm.wages.entries.destroy', $foreign->id))->assertNotFound();
    expect(WageEntry::query()->withoutGlobalScopes()->whereKey($foreign->id)->exists())->toBeTrue();
});

test('people chosen on the list are terminated together, and can be moved back', function () {
    importOwed($this);
    $preview = previewPayments($this);
    $this->post(route('erp.hrm.wages.import.commit'), ['choices' => collect($preview['lines'])->mapWithKeys(fn ($l) => [$l['key'] => $l['account_id']])->all()]);
    $alpha = WageAccount::query()->where('code', 'S-001')->firstOrFail();

    $this->get(route('erp.hrm.wages.index'))->assertInertia(fn (Assert $page) => $page->where('canTerminate', true));

    // One person ticked.
    $this->post(route('erp.hrm.wages.terminate'), ['ids' => [$alpha->id], 'termination_date' => '2026-12-15', 'termination_reason' => 'Contract ended'])
        ->assertRedirect(route('erp.hrm.wages.index', ['list' => 'terminated']))
        ->assertSessionHas('success');
    $employee = Employee::query()->findOrFail($alpha->employee_id);
    expect($employee->status->value)->toBe('terminated')
        ->and($employee->termination_date->toDateString())->toBe('2026-12-15')
        ->and($employee->termination_reason)->toBe('Contract ended');
    $this->get(route('erp.hrm.wages.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->where('lists.current.people', 2)->where('lists.terminated.people', 1));

    // Moving back undoes the termination and keeps the hire date.
    $hired = $employee->hire_date?->toDateString();
    $this->post(route('erp.hrm.wages.reinstate'), ['all' => true, 'filters' => ['status' => 'all']])->assertRedirect(route('erp.hrm.wages.index'));
    $employee->refresh();
    expect($employee->status->value)->toBe('active')
        ->and($employee->termination_date)->toBeNull()
        ->and($employee->hire_date?->toDateString())->toBe($hired);

    // Everyone matching the filters, across pages: only Sample Mine here.
    $this->post(route('erp.hrm.wages.terminate'), ['all' => true, 'filters' => ['status' => 'all', 'employer' => 'Sample Mine'], 'termination_date' => '2026-12-16'])
        ->assertSessionHasNoErrors();
    $this->get(route('erp.hrm.wages.index', ['list' => 'terminated', 'status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->where('totals.people', 2)
            ->where('people.data', fn ($people) => collect($people)->pluck('employer')->unique()->values()->all() === ['Sample Mine']));

    // Someone already on the terminated list cannot be terminated again from the current list.
    $this->post(route('erp.hrm.wages.terminate'), ['ids' => [$alpha->id], 'termination_date' => '2026-12-16'])->assertSessionHasErrors('ids');
    $this->post(route('erp.hrm.wages.terminate'), ['termination_date' => '2026-12-16'])->assertSessionHasErrors('ids');
});
