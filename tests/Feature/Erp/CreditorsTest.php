<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\Creditor;
use App\Modules\Accounting\Models\CreditorEntry;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseVendor;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Every name and figure here is made up for the test.
beforeEach(function () {
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $this->company = Company::create(['code' => 'SCR', 'name' => 'Sample Creditors Co', 'default_currency' => 'USD', 'status' => 'active']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->finance = crMember($this->company, 'finance', 'Fin Sample');
    $this->director = crMember($this->company, 'director', 'Dir Sample');
    $this->member = crMember($this->company, 'member', 'Mem Sample');
    $this->travelTo(Carbon::parse('2026-12-17 09:00:00', 'UTC'));
});

function crMember(Company $company, string $slug, string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $company->users()->attach($user->id, ['role' => $slug, 'erp_role_id' => $company->erpRoles()->where('slug', $slug)->value('id'), 'is_active' => true]);

    return $user;
}

function crAs($test, User $user)
{
    return $test->actingAs($user)->withSession(['active_erp_company_id' => $test->company->id]);
}

/** A creditors list laid out the usual way: group headings, creditors, Total rows; plus a Payments sheet. */
function crWorkbook(array $list, array $payments = []): UploadedFile
{
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Creditors');
    $sheet->fromArray([['CREDITORS LIST'], [], ['Creditor Name', 'Nature of Service', 'Date(s) Service Provided', 'Total Owed', 'Total Paid', 'Balance Owing', 'Next Due Date', 'Notes', 'Instalments', 'First Instalment Due']]);
    $sheet->fromArray($list, null, 'A4');
    if ($payments !== []) {
        $book->createSheet()->setTitle('Payments')->fromArray([['Creditor', 'Date', 'Reference', 'Note', 'Amount'], ...$payments]);
    }
    $path = tempnam(sys_get_temp_dir(), 'cr').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'creditors.xlsx', null, null, true);
}

test('a creditors list imports into groups with payments, instalments and arrears', function () {
    $file = crWorkbook([
        ['Service Providers'],
        ['Sample Chemicals', 'Supply of chemicals', '', '4,941.00', '0.00', '4,941.00', '', 'Over Due'],
        ['Sample Telecom', '', '', 1000, 300, 600, '', 'Pending'],
        ['Total', '', '', 5941, 300, 5641],
        ['Projects'],
        ['Sample Architects', 'Architect', '', 1000, 150, 850, '', '', 10, '2026-09-30'],
        ['Total', '', '', 1000, 150, 850],
        ['Loans'],
        ['Sample Bank Loan', 'Loan facility', '', 7000, 0, 7000, '21-Dec-2026', 'Pending 2 instalments'],
        ['GRAND TOTAL', '', '', 13941, 450, 13491],
    ], [
        ['Sample Architects', '2026-09-14', 'EFT 1', '', 100],
        ['Sample Architects', '2026-11-03', 'EFT 2', '', 50],
    ]);

    crAs($this, $this->finance)->post(route('erp.accounting.creditors.import.upload'), ['file' => $file])->assertRedirect(route('erp.accounting.creditors.import'));
    crAs($this, $this->finance)->get(route('erp.accounting.creditors.import'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Accounting/Creditors/Import')
            ->has('preview.creditors', 4)
            ->where('preview.creditors.0.category', 'Service providers')
            ->where('preview.creditors.2.instalments', 10)
            ->where('preview.creditors.2.payments', 2)
            // Telecom: 1000 less 300 is 700, not the 600 the sheet says.
            ->where('preview.warnings', fn ($w) => collect($w)->contains(fn ($line) => str_contains($line, 'Sample Telecom'))));
    expect(Creditor::query()->count())->toBe(0);

    crAs($this, $this->finance)->post(route('erp.accounting.creditors.import.confirm'), ['as_at' => '2026-12-17'])->assertSessionHasNoErrors();
    expect(Creditor::query()->count())->toBe(4);

    $architects = Creditor::query()->where('name', 'Sample Architects')->firstOrFail();
    expect($architects->category)->toBe('Projects')
        ->and($architects->instalments()->count())->toBe(10)
        ->and(round((float) $architects->instalments()->sum('amount'), 2))->toBe(1000.0)
        // The 30th in February falls on the last day of the month.
        ->and($architects->instalments()->where('number', 6)->first()->due_date->toDateString())->toBe('2027-02-28');

    crAs($this, $this->director)->get(route('erp.accounting.creditors.show', $architects))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Accounting/Creditors/Show')
            ->where('creditor.paid', fn ($v) => (float) $v === 150.0)
            ->where('creditor.arrears', fn ($v) => (float) $v === 150.0)
            ->where('creditor.status', 'overdue')
            ->where('creditor.next_due', '2026-10-30')
            ->where('schedule.0.status', 'paid')
            ->where('schedule.1.status', 'part_paid_overdue')
            ->where('schedule.2.status', 'overdue')
            ->where('schedule.3.status', 'due_soon')
            ->where('schedule.4.status', 'upcoming')
            ->where('canManage', false)
            ->has('statement', 3));

    crAs($this, $this->director)->get(route('erp.accounting.creditors.index'))
        ->assertInertia(fn (Assert $page) => $page->component('Erp/Accounting/Creditors/Index')
            ->where('groups.0.name', 'Service providers')
            ->where('groups.1.name', 'Projects')
            ->where('groups.2.name', 'Loans')
            ->where('totals.USD.balance', fn ($v) => (float) $v === 13491.0)
            ->where('overdue', 1)
            ->where('dueSoon.0.name', 'Sample Bank Loan'));

    // A payment typed in by hand survives importing the file again; imported lines are replaced.
    crAs($this, $this->finance)->post(route('erp.accounting.creditors.entries.store', $architects), [
        'kind' => 'paid', 'entry_date' => '2026-12-10', 'amount' => 25, 'reference' => 'Cash',
    ])->assertSessionHasNoErrors();
    crAs($this, $this->finance)->post(route('erp.accounting.creditors.import.upload'), ['file' => crWorkbook([
        ['Projects'],
        ['Sample Architects', 'Architect', '', 1000, 150, 850, '', '', 10, '2026-09-30'],
    ], [['Sample Architects', '2026-09-14', 'EFT 1', '', 100], ['Sample Architects', '2026-11-03', 'EFT 2', '', 50]])]);
    crAs($this, $this->finance)->post(route('erp.accounting.creditors.import.confirm'), ['as_at' => '2026-12-17'])->assertSessionHasNoErrors();
    expect(Creditor::query()->count())->toBe(4)
        ->and(round((float) $architects->entries()->where('kind', 'paid')->sum('amount'), 2))->toBe(175.0)
        ->and($architects->entries()->where('source', 'manual')->count())->toBe(1);

    // Exports.
    crAs($this, $this->director)->get(route('erp.accounting.creditors.export', ['format' => 'xlsx']))->assertOk();
    crAs($this, $this->director)->get(route('erp.accounting.creditors.statement', ['creditor' => $architects->id, 'format' => 'xlsx']))->assertOk();
});

test('creditors are added, paid, corrected and given a plan by finance only', function () {
    crAs($this, $this->member)->get(route('erp.accounting.creditors.index'))->assertForbidden();
    crAs($this, $this->director)->post(route('erp.accounting.creditors.store'), ['name' => 'Sample Supplier', 'category' => 'Service providers', 'currency_code' => 'USD'])
        ->assertForbidden();

    crAs($this, $this->finance)->post(route('erp.accounting.creditors.store'), [
        'name' => 'Sample Supplier', 'category' => 'Service providers', 'service' => 'Transport', 'currency_code' => 'USD',
        'amount' => 2750, 'entry_date' => '2026-12-01', 'due_date' => '2026-12-31',
    ])->assertSessionHasNoErrors();
    $creditor = Creditor::query()->sole();
    // Names are unique per company.
    crAs($this, $this->finance)->post(route('erp.accounting.creditors.store'), ['name' => 'Sample Supplier', 'category' => 'Loans', 'currency_code' => 'USD'])
        ->assertSessionHasErrors('name');

    crAs($this, $this->finance)->post(route('erp.accounting.creditors.entries.store', $creditor), ['kind' => 'paid', 'entry_date' => '2026-12-05', 'amount' => 750])
        ->assertSessionHasNoErrors();
    $payment = CreditorEntry::query()->where('kind', 'paid')->sole();
    crAs($this, $this->finance)->put(route('erp.accounting.creditors.entries.update', $payment), ['kind' => 'paid', 'entry_date' => '2026-12-05', 'amount' => 700])
        ->assertSessionHasNoErrors();

    crAs($this, $this->finance)->get(route('erp.accounting.creditors.show', $creditor))
        ->assertInertia(fn (Assert $page) => $page->where('creditor.balance', fn ($v) => (float) $v === 2050.0)
            ->where('creditor.status', 'due')->where('creditor.next_due', '2026-12-31'));

    // Spread the rest over 4 months: 512.50 each.
    crAs($this, $this->finance)->put(route('erp.accounting.creditors.plan', $creditor), ['count' => 4, 'first_due' => '2026-12-31', 'total' => 2050])
        ->assertSessionHasNoErrors();
    expect($creditor->instalments()->pluck('amount')->map(fn ($a) => (float) $a)->all())->toBe([512.5, 512.5, 512.5, 512.5]);

    crAs($this, $this->finance)->put(route('erp.accounting.creditors.plan', $creditor), ['count' => 0])->assertSessionHasNoErrors();
    expect($creditor->instalments()->count())->toBe(0);

    crAs($this, $this->finance)->delete(route('erp.accounting.creditors.entries.destroy', $payment))->assertSessionHasNoErrors();
    crAs($this, $this->finance)->delete(route('erp.accounting.creditors.destroy', $creditor))->assertRedirect(route('erp.accounting.creditors.index'));
    expect(Creditor::query()->count())->toBe(0)->and(CreditorEntry::query()->count())->toBe(0);
});

test('unpaid supplier bills from purchases show beside the creditors', function () {
    $vendor = PurchaseVendor::create(['code' => 'V1', 'name' => 'Sample Vendor', 'currency_code' => 'USD', 'is_active' => true]);
    PurchaseBill::create([
        'document_number' => 'BILL-1', 'vendor_id' => $vendor->id, 'status' => 'partially_paid', 'currency_code' => 'USD', 'exchange_rate' => 1,
        'untaxed_amount' => 500, 'tax_amount' => 0, 'total_amount' => 500, 'amount_paid' => 200, 'amount_residual' => 300,
        'bill_date' => '2026-11-01', 'due_date' => '2026-12-01', 'created_by' => $this->finance->id,
    ]);

    crAs($this, $this->director)->get(route('erp.accounting.creditors.index'))
        ->assertInertia(fn (Assert $page) => $page->where('hasBills', true)
            ->where('groups.0.name', 'Supplier bills (Purchases)')
            ->where('groups.0.rows.0.balance', fn ($v) => (float) $v === 300.0)
            ->where('groups.0.rows.0.status', 'overdue'));
    crAs($this, $this->director)->get(route('erp.accounting.creditors.index', ['bills' => '0']))
        ->assertInertia(fn (Assert $page) => $page->has('groups', 0));
});
