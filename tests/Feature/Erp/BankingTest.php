<?php

use App\Models\Permission;
use App\Models\User;
use App\Modules\Banking\Models\BankAccount;
use App\Modules\Banking\Models\BankTransaction;
use App\Modules\Banking\Models\BankTransfer;
use App\Modules\Banking\Models\StatementImport;
use App\Modules\Banking\Services\BankingService;
use App\Modules\Banking\Services\StatementImportService;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->company = Company::create(['code' => 'SMP', 'name' => 'Sample Mining']);
    $this->company->users()->attach($this->user->id, ['role' => 'owner', 'is_active' => true]);
    // Statement imports here open new companies, which needs the right to create companies.
    $this->user->givePermissionTo(Permission::query()->firstOrCreate(['name' => 'erp.company.create', 'guard_name' => 'web'], ['module' => 'erp_core']));
    $this->actingAs($this->user)->withSession(['active_erp_company_id' => $this->company->id]);
    app(CompanyContext::class)->setActiveCompany($this->company);
});

/** A statement sheet laid out like the agency's workbook: header block, formulas for the balance, a totals row. */
function statementSheet(Worksheet $sheet, string $title, string $holderLine, string $numberLine, array $opening, array $lines, array $typedBalances = []): void
{
    $sheet->setTitle($title);
    $sheet->setCellValue('A1', 'Sample Banking Agency');
    $sheet->setCellValue('A2', $holderLine);
    $sheet->setCellValue('F2', $numberLine);
    $sheet->setCellValue('A3', 'Statement Period: 01/10/26 - 31/10/26');
    $sheet->fromArray(['Date', 'Txn Type', 'Description', 'Ref No.', 'Debit', 'Credit', 'Balance'], null, 'A5');

    [$date, $credit, $balance] = $opening;
    $sheet->fromArray([$date, 'Cash Dep', 'Opening balance', null, 0, $credit], null, 'A7', true);
    $sheet->setCellValue('G7', $balance ?? '=G6+F7-E7');

    $row = 8;
    foreach ($lines as [$day, $type, $description, $debit, $credit]) {
        $sheet->fromArray([$day, $type, $description, null, $debit, $credit], null, "A{$row}", true);
        $sheet->setCellValue("G{$row}", $typedBalances[$row] ?? '=G'.($row - 1)."+F{$row}-E{$row}");
        $row++;
    }
    $sheet->setCellValue('E'.($row + 2), '=SUM(E7:E'.($row - 1).')');
    $sheet->setCellValue('F'.($row + 2), '=SUM(F7:F'.($row - 1).')');
    // Formula-only rows below the table, as in the real workbook.
    $sheet->setCellValue('G'.($row + 4), '=G'.($row + 3).'+F'.($row + 4).'-E'.($row + 4));
}

function statementWorkbook(): UploadedFile
{
    // The workbook is built once and copied for each call. Saving it again would not give the same bytes
    // (the zip inside an .xlsx stamps the save time), and duplicate detection compares the file's hash.
    static $master = null;
    if ($master === null || ! is_file($master)) {
        $master = buildStatementWorkbook();
    }
    $path = tempnam(sys_get_temp_dir(), 'stmt').'.xlsx';
    copy($master, $path);

    return new UploadedFile($path, 'Statements.xlsx', null, null, true);
}

function buildStatementWorkbook(): string
{
    $book = new Spreadsheet;
    $book->getProperties()->setCreated(1790000000)->setModified(1790000000);
    // 46296 = 1 Oct 2026.
    statementSheet($book->getActiveSheet(), 'Alpha ', 'Sample Holdings Account', 'Account No: 200201', [46296, 100, null], [
        [46296, 'Cash Dep', 'Takings', null, 250.5],
        [46297, 'Cash Wdl', 'Fuel', 80.25, null],
        [46298, 'Cash Wdl', 'Wages', 300, null],
    ]);
    statementSheet($book->createSheet(), 'Beta', 'Account Name: Sample Bakery', 'Account No: 200201', [46296, 0, 50], [
        [46297, 'Cash Dep', 'Bread sales', null, 40],
        [46298, 'Cah Dep', 'Cake sales', null, 10],
        [46299, 'Cash Wdl', 'Flour', 30, null],
        [46300, 'Cash Dep', 'Bread sales', null, 5],
    ], [9 => 95, 10 => 999]);
    $book->getSheet(1)->setCellValue('J9', 'n');
    statementSheet($book->createSheet(), 'Gamma', 'Account Name: Sample Mining', 'Account No: ', [45931, 0, 1000], [
        [46300, 'Cash Wdl', 'Drill bits', 1500, null],
    ]);

    $path = tempnam(sys_get_temp_dir(), 'stmt').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

function previewStatements(): StatementImport
{
    test()->post(route('erp.banking.imports.store'), ['file' => statementWorkbook()])->assertSessionHasNoErrors();

    return StatementImport::query()->latest('id')->firstOrFail();
}

function importStatements(): StatementImport
{
    $import = previewStatements();
    $choices = collect([0, 1, 2])->mapWithKeys(fn ($i) => [$i => ['include' => true, 'company' => $i === 2 ? (string) test()->company->id : 'new']])->all();
    test()->post(route('erp.banking.imports.commit', $import), ['choices' => $choices])->assertSessionHasNoErrors();

    return $import->refresh();
}

test('a statement workbook previews without saving and plans companies and account numbers', function () {
    $import = previewStatements();
    $this->get(route('erp.banking.imports.show', $import))->assertOk();

    $sheets = collect($import->summary['sheets'])->keyBy('index');
    expect(BankAccount::query()->count())->toBe(0)
        ->and(Company::query()->count())->toBe(1)
        ->and($sheets[0]['account_name'])->toBe('Sample Holdings')
        ->and($sheets[0]['opening']['balance'])->toBe(10000)
        ->and($sheets[0]['credits'])->toBe(25050)
        ->and($sheets[0]['debits'])->toBe(38025)
        ->and($sheets[0]['closing'])->toBe(-2975)
        ->and($sheets[0]['file_totals']['matches'])->toBeTrue()
        ->and($sheets[1]['differences'])->toHaveCount(3)
        ->and($sheets[1]['closing'])->toBe(7500)
        ->and($sheets[1]['notes'])->toContain('Cell J9 holds “n” outside the statement columns; it was not imported.')
        ->and(collect($sheets[1]['notes'])->contains(fn ($n) => str_contains($n, '“Cah Dep”')))->toBeTrue()
        ->and(collect($sheets[2]['notes'])->contains(fn ($n) => str_contains($n, 'days before the first transaction')))->toBeTrue();

    $plan = collect(app(StatementImportService::class)->plan($import, $this->user))->keyBy('index');
    expect($plan[0]['account_number'])->toBe('200201')
        ->and($plan[1]['account_number'])->toBe('200202')
        ->and($plan[2]['account_number'])->toBe('200203')
        ->and($plan[0]['company_choice'])->toBe('new')
        ->and($plan[0]['new_company_code'])->toBe('SH')
        ->and($plan[2]['company_id'])->toBe($this->company->id);
});

test('importing creates the missing companies and keeps every line as written', function () {
    $import = importStatements();
    expect($import->status)->toBe(StatementImport::IMPORTED);

    $holdings = Company::query()->where('name', 'Sample Holdings')->sole();
    expect(Company::query()->count())->toBe(3)
        ->and($holdings->users()->whereKey($this->user->id)->first()->pivot->role)->toBe('owner')
        ->and(app(CompanyContext::class)->activeCompany()->id)->toBe($this->company->id);

    $alpha = BankAccount::query()->where('account_number', '200201')->sole();
    $beta = BankAccount::query()->where('account_number', '200202')->sole();
    $gamma = BankAccount::query()->where('account_number', '200203')->sole();
    expect($alpha->company_id)->toBe($holdings->id)
        ->and($alpha->opening_balance)->toBe('100.00')
        ->and($beta->source_account_number)->toBe('200201')
        ->and($gamma->company_id)->toBe($this->company->id)
        ->and($gamma->opening_date->toDateString())->toBe('2025-10-01')
        ->and(BankTransaction::query()->count())->toBe(8)
        ->and($alpha->transactions()->orderBy('sequence')->pluck('credit')->all())->toBe(['250.50', '0.00', '0.00'])
        ->and($beta->transactions()->where('source_row', 9)->value('type'))->toBe('Cah Dep')
        ->and($beta->transactions()->where('source_row', 10)->value('stated_balance'))->toBe('999.00');

    $statement = $this->get(route('erp.banking.accounts.show', [$beta, 'full' => 1]))->assertOk()->viewData('page')['props']['statement'];
    expect($statement['opening'])->toBe(5000)
        ->and($statement['credits'])->toBe(5500)
        ->and($statement['debits'])->toBe(3000)
        ->and($statement['closing'])->toBe(7500)
        ->and(array_column($statement['lines'], 'balance'))->toBe([9000, 10000, 7000, 7500])
        ->and(count($statement['differences']))->toBe(3)
        // With no dates chosen the statement runs up to today, not to the last line.
        ->and($statement['to'])->toBe(now()->toDateString());

    $this->get(route('erp.banking.index'))->assertOk();
});

test('the same workbook cannot be imported twice, and an import can be undone', function () {
    $import = importStatements();
    $this->post(route('erp.banking.imports.store'), ['file' => statementWorkbook()])->assertSessionHasErrors('file');

    $this->post(route('erp.banking.imports.undo', $import))->assertSessionHasNoErrors();
    expect($import->refresh()->status)->toBe(StatementImport::UNDONE)
        ->and(BankAccount::query()->count())->toBe(0)
        ->and(BankTransaction::query()->count())->toBe(0)
        ->and(Company::query()->count())->toBe(3);

    $this->post(route('erp.banking.imports.store'), ['file' => statementWorkbook()])->assertSessionHasNoErrors();
});

test('statements download as PDF and Excel for a period', function () {
    importStatements();
    $alpha = BankAccount::query()->where('account_number', '200201')->sole();

    $pdf = $this->get(route('erp.banking.accounts.statement', ['account' => $alpha, 'format' => 'pdf']));
    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');

    $xlsx = $this->get(route('erp.banking.accounts.statement', ['account' => $alpha, 'format' => 'xlsx', 'from' => '2026-10-02', 'to' => '2026-10-03']));
    $xlsx->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
    file_put_contents($path, $xlsx->streamedContent());
    $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false);
    $flat = collect($rows)->flatten()->filter(fn ($v) => $v !== null)->values()->all();
    expect($flat)->toContain('200201', 'Balance brought forward', 'Fuel', 'Wages')
        ->not->toContain('Takings')
        ->and(collect($rows)->firstWhere(2, 'Balance brought forward')[6])->toBe(350.5)
        ->and(collect($rows)->firstWhere(2, 'Totals / closing balance')[6])->toBe(-29.75);
});

test('a statement carries the account holder company branding, not the active company', function () {
    importStatements();
    $alpha = BankAccount::query()->where('account_number', '200201')->sole();
    $holdings = $alpha->company;
    expect($holdings->id)->not->toBe($this->company->id);
    $holdings->branding()->create(['primary_color' => '#0a7d4f', 'accent_color' => '#f5a623']);

    $rendered = null;
    View::composer('pdf.documents.bank-statement', function ($view) use (&$rendered): void {
        $rendered = $view->getData()['company']->id;
    });
    $this->get(route('erp.banking.accounts.statement', ['account' => $alpha, 'format' => 'pdf']))->assertOk();
    expect($rendered)->toBe($holdings->id)
        ->and(app(CompanyContext::class)->activeCompany()->id)->toBe($this->company->id);

    $xlsx = $this->get(route('erp.banking.accounts.statement', ['account' => $alpha, 'format' => 'xlsx']));
    $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
    file_put_contents($path, $xlsx->streamedContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $headerRow = collect($sheet->toArray(null, true, false))->search(fn ($row) => $row[0] === 'Date') + 1;
    expect($sheet->getStyle("A{$headerRow}")->getFill()->getStartColor()->getRGB())->toBe('0A7D4F');
});

test('money moves between companies by transfer, and hand-entered lines can be removed', function () {
    importStatements();
    $alpha = BankAccount::query()->where('account_number', '200201')->sole();
    $gamma = BankAccount::query()->where('account_number', '200203')->sole();
    $transfer = ['from_account_id' => $gamma->id, 'to_account_id' => $alpha->id, 'transfer_date' => '2026-10-20', 'amount' => '120.40', 'description' => 'Float'];

    // Between companies a transfer needs an approved fund request first.
    $this->post(route('erp.banking.transfers.store'), $transfer)->assertSessionHasErrors('to_account_id');
    expect(BankTransfer::query()->count())->toBe(0);
    // Gamma is already overdrawn from its statement, so it cannot send money until some comes in.
    expect(fn () => app(BankingService::class)->transfer($this->user, $transfer, approved: true))
        ->toThrow(ValidationException::class, 'does not have the money');
    app(BankingService::class)->recordTransaction($this->user, $gamma, ['direction' => 'credit', 'transaction_date' => '2026-10-19', 'amount' => '2000']);
    app(BankingService::class)->transfer($this->user, $transfer, approved: true);

    expect($gamma->balanceCents())->toBe(-50000 + 200000 - 12040)
        ->and($alpha->balanceCents())->toBe(-2975 + 12040)
        ->and($alpha->transactions()->whereNotNull('transfer_id')->value('description'))->toContain('Transfer from Sample Mining (200203)');

    $this->post(route('erp.banking.transactions.store', $alpha), [
        'direction' => 'debit', 'transaction_date' => '2026-10-21', 'amount' => '9.75', 'description' => 'Bank charge',
    ])->assertSessionHasNoErrors();
    $manual = $alpha->transactions()->where('description', 'Bank charge')->sole();
    expect($manual->type)->toBe('Cash Wdl');

    $transferLine = $alpha->transactions()->whereNotNull('transfer_id')->first();
    $this->delete(route('erp.banking.transactions.destroy', $transferLine))->assertSessionHas('error');
    $this->delete(route('erp.banking.transactions.destroy', $manual))->assertSessionHas('success');

    $this->delete(route('erp.banking.transfers.destroy', BankTransfer::query()->sole()))->assertSessionHasNoErrors();
    expect(BankTransfer::query()->count())->toBe(0)
        ->and($alpha->balanceCents())->toBe(-2975)
        ->and($gamma->balanceCents())->toBe(-50000 + 200000);
});

test('accounts of companies without banking access stay hidden', function () {
    importStatements();
    $gamma = BankAccount::query()->where('account_number', '200203')->sole();
    $other = User::factory()->create();
    $this->company->users()->attach($other->id, ['role' => 'member', 'is_active' => true]);

    $this->actingAs($other)->get(route('erp.banking.accounts.show', $gamma))->assertForbidden();
});

test('undoing an import can keep the accounts and start them afresh from a date', function () {
    $import = importStatements();
    $alpha = BankAccount::query()->where('account_number', '200201')->sole();
    $others = BankAccount::query()->whereKeyNot($alpha->id)->get();
    $closings = $others->mapWithKeys(fn (BankAccount $a) => [$a->id => $a->balanceCents()]);
    // A December line entered already must survive and not be counted in the new opening balance.
    app(BankingService::class)->recordTransaction($this->user, $alpha, ['direction' => 'credit', 'transaction_date' => '2026-12-02', 'amount' => '40']);

    $this->get(route('erp.banking.imports.show', $import))->assertOk()
        ->assertInertia(fn ($page) => $page->has('undoAccounts', 3)->where('undoAccounts.0.other_lines', 1)->where('undoAccounts.0.balance', -2975));

    $this->post(route('erp.banking.imports.undo', $import), [
        'keep_accounts' => true, 'opening_date' => '2026-12-01', 'balances' => [$alpha->id => '1500.00'],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $alpha->refresh();
    expect($import->refresh()->status)->toBe(StatementImport::UNDONE)
        ->and($import->result['kept_accounts'])->toBeTrue()
        ->and(BankAccount::query()->count())->toBe(3)
        ->and(BankTransaction::query()->whereNotNull('import_id')->count())->toBe(0)
        ->and($alpha->opening_date->toDateString())->toBe('2026-12-01')
        ->and($alpha->import_id)->toBeNull()
        ->and($alpha->balanceCents())->toBe(154000);
    foreach ($others as $account) {
        expect($account->refresh()->balanceCents())->toBe($closings[$account->id])
            ->and($account->transactions()->count())->toBe(0);
    }

    // The same file can be brought in again later, and the account page still works.
    $this->get(route('erp.banking.accounts.show', $alpha))->assertOk();
    $this->post(route('erp.banking.imports.store'), ['file' => statementWorkbook()])->assertSessionHasNoErrors();
});

test('keeping the accounts is refused while other lines sit before the new start date', function () {
    $import = importStatements();
    $alpha = BankAccount::query()->where('account_number', '200201')->sole();
    app(BankingService::class)->recordTransaction($this->user, $alpha, ['direction' => 'credit', 'transaction_date' => '2026-11-15', 'amount' => '10']);

    $this->post(route('erp.banking.imports.undo', $import), ['keep_accounts' => true, 'opening_date' => '2026-12-01'])
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'dated before 1 Dec 2026'));
    $this->post(route('erp.banking.imports.undo', $import), ['keep_accounts' => true])->assertSessionHasErrors('opening_date');

    expect($import->refresh()->status)->toBe(StatementImport::IMPORTED)
        ->and(BankTransaction::query()->whereNotNull('import_id')->count())->toBeGreaterThan(0);
});

test('undo is refused for accounts in a company the user cannot manage banking for', function () {
    $import = importStatements();
    $other = User::factory()->create();
    $this->company->users()->attach($other->id, ['role' => 'owner', 'is_active' => true]);

    // Two of the accounts belong to companies the import created for the first user only.
    $this->actingAs($other)->withSession(['active_erp_company_id' => $this->company->id])
        ->post(route('erp.banking.imports.undo', $import), ['keep_accounts' => true, 'opening_date' => '2026-12-01'])
        ->assertForbidden();
    expect($import->refresh()->status)->toBe(StatementImport::IMPORTED);
});

test('an account opening in the future shows its statement from the opening date', function () {
    $account = app(BankingService::class)->createAccount($this->user, [
        'company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Sample Mining',
        'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => now()->addDay()->toDateString(),
    ]);

    $this->get(route('erp.banking.accounts.show', $account))->assertOk()
        ->assertInertia(fn ($page) => $page->where('statement.from', now()->addDay()->toDateString())->where('statement.to', now()->addDay()->toDateString()));
});

test('a line can be edited with a reason, and the change is on the account history', function () {
    $account = app(BankingService::class)->createAccount($this->user, [
        'company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Sample Mining', 'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => '2026-12-01',
    ]);
    $this->post(route('erp.banking.transactions.store', $account), ['direction' => 'credit', 'transaction_date' => '2026-12-02', 'amount' => '26900', 'description' => 'Gold sales'])->assertSessionHasNoErrors();
    $line = $account->transactions()->sole();

    $edit = ['direction' => 'credit', 'transaction_date' => '2026-12-03', 'amount' => '26950.50', 'type' => 'Cash Dep', 'description' => 'Gold sales', 'reference' => 'GS-1'];
    $this->put(route('erp.banking.transactions.update', $line), $edit)->assertSessionHasErrors('reason');
    $this->put(route('erp.banking.transactions.update', $line), [...$edit, 'reason' => 'Bank slip shows 26,950.50'])->assertSessionHasNoErrors();
    $this->put(route('erp.banking.transactions.update', $line), [...$edit, 'reason' => 'Again'])->assertSessionHasErrors('transaction');

    expect($line->refresh()->transaction_date->toDateString())->toBe('2026-12-03')
        ->and($account->balanceCents())->toBe(2695050);

    $this->get(route('erp.banking.accounts.show', [$account, 'full' => 1]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('statement.lines.0.edits', 1)
        ->where('statement.lines.0.last_edit.by', $this->user->name)
        ->where('history.0.event', 'banking.line.updated')
        ->where('history.0.reason', 'Bank slip shows 26,950.50')
        ->where('history.0.changes', fn ($changes) => collect($changes)->pluck('field')->sort()->values()->all() === ['Credit', 'Date', 'Reference'])
        ->where('history.1.event', 'banking.line.created'));

    $this->delete(route('erp.banking.transactions.destroy', $line), ['reason' => 'Entered on the wrong account'])->assertSessionHas('success');
    $this->get(route('erp.banking.accounts.show', [$account, 'full' => 1]))->assertInertia(fn ($page) => $page
        ->where('history.0.event', 'banking.line.deleted')
        ->where('history.0.reason', 'Entered on the wrong account')
        ->where('history.0.summary', 'Gold sales · credit 26,950.50 on 3 Dec 2026'));
});

test('imported lines can be edited and deleted, but never to spend more than is there', function () {
    importStatements();
    $alpha = BankAccount::query()->where('account_number', '200201')->sole();
    $line = $alpha->transactions()->where('description', 'Fuel')->sole();

    // Alpha's statement already ends overdrawn (-29.75); a bigger withdrawal would take it lower.
    $base = ['direction' => 'debit', 'transaction_date' => '2026-10-02', 'type' => 'Cash Wdl', 'description' => 'Fuel', 'reference' => null, 'reason' => 'Typo'];
    $this->put(route('erp.banking.transactions.update', $line), [...$base, 'amount' => '81'])->assertSessionHasErrors('amount');
    $this->put(route('erp.banking.transactions.update', $line), [...$base, 'amount' => '80.25', 'description' => 'Fuel for drill rig'])->assertSessionHasNoErrors();
    expect($line->refresh()->description)->toBe('Fuel for drill rig');

    $takings = $alpha->transactions()->where('description', 'Takings')->sole();
    $this->delete(route('erp.banking.transactions.destroy', $takings))->assertSessionHas('error', fn ($m) => str_contains($m, 'does not have the money'));

    $wages = $alpha->transactions()->where('description', 'Wages')->sole();
    $this->delete(route('erp.banking.transactions.destroy', $wages))->assertSessionHas('success');
    expect($alpha->balanceCents())->toBe(-2975 + 30000);
});

test('an account cannot be overdrawn, nor have lines before it opens', function () {
    $account = app(BankingService::class)->createAccount($this->user, [
        'company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Sample Academy', 'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => '2026-12-01',
    ]);
    $line = fn (array $data) => $this->post(route('erp.banking.transactions.store', $account), [...$data, 'description' => 'Test']);

    // Nothing is there to spend, and nothing can go in before the account opens.
    $line(['direction' => 'debit', 'transaction_date' => '2026-12-01', 'amount' => '100'])->assertSessionHasErrors('amount');
    $line(['direction' => 'credit', 'transaction_date' => '2026-11-30', 'amount' => '100'])->assertSessionHasErrors('transaction_date');

    // Spending up to what came in that day or before is fine; a cent more is not.
    $line(['direction' => 'credit', 'transaction_date' => '2026-12-02', 'amount' => '50'])->assertSessionHasNoErrors();
    $line(['direction' => 'debit', 'transaction_date' => '2026-12-01', 'amount' => '50'])->assertSessionHasErrors('amount');
    $line(['direction' => 'debit', 'transaction_date' => '2026-12-02', 'amount' => '50.01'])->assertSessionHasErrors('amount');
    $line(['direction' => 'debit', 'transaction_date' => '2026-12-02', 'amount' => '50'])->assertSessionHasNoErrors();
    expect($account->balanceCents())->toBe(0)
        ->and(BankTransaction::query()->where('account_id', $account->id)->count())->toBe(2);

    // A negative opening balance is refused too.
    $this->post(route('erp.banking.accounts.store'), [
        'company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Overdrawn', 'currency' => 'USD', 'opening_balance' => '-100', 'opening_date' => '2026-12-01',
    ])->assertSessionHasErrors('opening_balance');

    // A line already dated before the opening date shows on the statement, so it can be found and removed.
    $early = BankTransaction::query()->create(['account_id' => $account->id, 'transaction_date' => '2026-11-30', 'sequence' => 9, 'type' => 'Cash Dep', 'description' => 'Too early', 'debit' => 0, 'credit' => 5, 'created_by' => $this->user->id]);
    $this->get(route('erp.banking.accounts.show', [$account, 'full' => 1]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('statement.from', '2026-11-30')
        ->where('statement.lines.0.id', $early->id));
});

test('an account the company already has at that bank in that currency is not opened twice', function () {
    $open = fn (array $over = []) => $this->post(route('erp.banking.accounts.store'), [
        'company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Sample Mining', 'currency' => 'USD', 'opening_date' => '2026-12-01', ...$over,
    ]);

    $open()->assertSessionHasNoErrors();
    $open(['account_name' => '  sample   MINING '])->assertSessionHasErrors('account_name');
    $open(['account_name' => 'Sample Mining Payroll'])->assertSessionHasNoErrors();
    $open(['currency' => 'ZWG'])->assertSessionHasNoErrors();
    $open(['bank_name' => 'Other Bank'])->assertSessionHasNoErrors();

    expect(BankAccount::query()->count())->toBe(4);
});

test('a transfer is edited on both statements and both accounts keep the trail', function () {
    $from = app(BankingService::class)->createAccount($this->user, ['company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Main', 'currency' => 'USD', 'opening_balance' => 1000, 'opening_date' => '2026-12-01']);
    $to = app(BankingService::class)->createAccount($this->user, ['company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Petty cash', 'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => '2026-12-01']);
    $this->post(route('erp.banking.transfers.store'), ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'transfer_date' => '2026-12-02', 'amount' => '100', 'description' => 'Float'])->assertSessionHasNoErrors();
    $transfer = BankTransfer::query()->sole();

    $this->put(route('erp.banking.transfers.update', $transfer), ['transfer_date' => '2026-12-03', 'amount' => '150', 'description' => 'Float', 'reason' => 'Wrong amount keyed'])->assertSessionHasNoErrors();

    expect($from->balanceCents())->toBe(85000)->and($to->balanceCents())->toBe(15000)
        ->and($to->transactions()->sole()->transaction_date->toDateString())->toBe('2026-12-03');
    foreach ([$from, $to] as $account) {
        $this->get(route('erp.banking.accounts.show', [$account, 'full' => 1]))->assertInertia(fn ($page) => $page
            ->where('history.0.event', 'banking.transfer.updated')
            ->where('history.0.reason', 'Wrong amount keyed')
            ->where('statement.lines.0.edits', 1));
    }
});

/** A member of the test company with one of the standard roles. */
function bankingMember(Company $company, string $role): User
{
    app(ErpRoleService::class)->createDefaultRoles($company);
    $user = User::factory()->create();
    $company->users()->attach($user->id, [
        'role' => 'member',
        'erp_role_id' => $company->erpRoles()->where('slug', $role)->value('id'),
        'is_active' => true,
    ]);

    return $user;
}

test('a finance clerk records lines and moves funds, but cannot open, change or delete accounts or change what is recorded', function () {
    $banking = app(BankingService::class);
    $main = $banking->createAccount($this->user, ['company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Main', 'currency' => 'USD', 'opening_balance' => 500, 'opening_date' => '2026-12-01']);
    $petty = $banking->createAccount($this->user, ['company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Petty cash', 'currency' => 'USD', 'opening_balance' => 0, 'opening_date' => '2026-12-01']);
    expect(AuditEvent::query()->withoutGlobalScopes()->where('event', 'banking.account.opened')->count())->toBe(2);

    $clerk = bankingMember($this->company, 'finance-clerk');
    $as = fn (User $user) => $this->actingAs($user)->withSession(['active_erp_company_id' => $this->company->id]);

    // Day-to-day work goes through.
    $as($clerk)->post(route('erp.banking.transactions.store', $main), ['direction' => 'credit', 'transaction_date' => '2026-12-02', 'amount' => '100'])->assertSessionHasNoErrors();
    $as($clerk)->post(route('erp.banking.transfers.store'), ['from_account_id' => $main->id, 'to_account_id' => $petty->id, 'transfer_date' => '2026-12-02', 'amount' => '50'])->assertSessionHasNoErrors();
    $line = BankTransaction::query()->where('account_id', $main->id)->whereNull('transfer_id')->sole();
    $transfer = BankTransfer::query()->sole();

    // Accounts and the record itself stay out of reach.
    $as($clerk)->post(route('erp.banking.accounts.store'), ['company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Extra', 'currency' => 'USD', 'opening_date' => '2026-12-01'])->assertForbidden();
    $as($clerk)->put(route('erp.banking.accounts.update', $petty), ['account_name' => 'Renamed', 'currency' => 'USD', 'status' => 'closed'])->assertForbidden();
    $as($clerk)->delete(route('erp.banking.accounts.destroy', $petty))->assertForbidden();
    $as($clerk)->put(route('erp.banking.transactions.update', $line), ['direction' => 'credit', 'transaction_date' => '2026-12-02', 'amount' => '900', 'reason' => 'Typo'])->assertForbidden();
    $as($clerk)->delete(route('erp.banking.transactions.destroy', $line))->assertForbidden();
    $as($clerk)->put(route('erp.banking.transfers.update', $transfer), ['transfer_date' => '2026-12-02', 'amount' => '5', 'reason' => 'Typo'])->assertForbidden();
    $as($clerk)->delete(route('erp.banking.transfers.destroy', $transfer))->assertForbidden();
    expect(BankAccount::query()->count())->toBe(2)
        ->and($petty->refresh()->account_name)->toBe('Petty cash')
        ->and($main->balanceCents())->toBe(55000);

    // Even past the route, the service itself refuses to open an account.
    expect(fn () => $banking->createAccount($clerk, ['company_id' => $this->company->id, 'bank_name' => 'Sample Bank', 'account_name' => 'Side door', 'currency' => 'USD', 'opening_date' => '2026-12-01']))
        ->toThrow(ValidationException::class);

    // The screens only offer what the person may do.
    $as($clerk)->get(route('erp.banking.index'))->assertInertia(fn ($page) => $page
        ->where('canManage', true)->where('canOpenAccounts', false)->where('companies', [])
        ->where('accounts.0.can_manage', true)->where('accounts.0.can_edit', false)
        ->where('transfers.0.can_delete', false));
    $as($clerk)->get(route('erp.banking.accounts.show', $main))->assertInertia(fn ($page) => $page->where('canManage', true)->where('canCorrect', false));

    // Finance does all of it.
    $finance = bankingMember($this->company, 'finance');
    $as($finance)->put(route('erp.banking.transactions.update', $line), ['direction' => 'credit', 'transaction_date' => '2026-12-02', 'amount' => '90', 'reason' => 'Typo'])->assertSessionHasNoErrors();
    $as($finance)->delete(route('erp.banking.transfers.destroy', $transfer))->assertSessionHasNoErrors();
    $as($finance)->delete(route('erp.banking.accounts.destroy', $petty))->assertSessionHasNoErrors();
    expect(BankAccount::query()->whereKey($petty->id)->exists())->toBeFalse()
        ->and(AuditEvent::query()->withoutGlobalScopes()->where('event', 'banking.account.deleted')->count())->toBe(1);
});

test('a clerk statement import only brings lines into accounts that already exist, and the clerk cannot undo it', function () {
    $clerk = bankingMember($this->company, 'finance-clerk');
    $as = fn (User $user) => $this->actingAs($user)->withSession(['active_erp_company_id' => $this->company->id]);

    $as($clerk)->post(route('erp.banking.imports.store'), ['file' => statementWorkbook()])->assertSessionHasNoErrors();
    $import = StatementImport::query()->latest('id')->firstOrFail();
    $plan = app(StatementImportService::class)->plan($import, $clerk);

    // Two sheets would create companies and one would open an account: none is offered.
    expect(collect($plan)->pluck('blocked')->all())->toBe([true, true, true])
        ->and(collect($plan)->pluck('include')->all())->toBe([false, false, false]);
    $choices = [0 => ['include' => false, 'company' => 'new'], 1 => ['include' => true, 'company' => 'new'], 2 => ['include' => false, 'company' => (string) $this->company->id]];
    $as($clerk)->post(route('erp.banking.imports.commit', $import), ['choices' => $choices])->assertSessionHasErrors('choices.1.include');
    $choices[1]['include'] = false;
    $choices[2]['include'] = true;
    $as($clerk)->post(route('erp.banking.imports.commit', $import), ['choices' => $choices])->assertSessionHasErrors('choices.2.include');
    expect(Company::query()->count())->toBe(1)->and(BankAccount::query()->count())->toBe(0);

    // Once someone allowed to opens the account, the clerk brings the lines in.
    app(BankingService::class)->createAccount($this->user, ['company_id' => $this->company->id, 'bank_name' => 'Sample Banking Agency', 'account_name' => 'Sample Mining', 'currency' => 'USD', 'opening_balance' => 1000, 'opening_date' => '2025-10-01']);
    $as($clerk)->post(route('erp.banking.imports.commit', $import), ['choices' => $choices])->assertSessionHasNoErrors();
    expect($import->refresh()->status)->toBe(StatementImport::IMPORTED)
        ->and(BankAccount::query()->count())->toBe(1);

    $as($clerk)->get(route('erp.banking.imports.show', $import))->assertInertia(fn ($page) => $page->where('canUndo', false)->where('canCreateCompany', false));
    $as($clerk)->post(route('erp.banking.imports.undo', $import))->assertForbidden();
    expect($import->refresh()->status)->toBe(StatementImport::IMPORTED);
});
