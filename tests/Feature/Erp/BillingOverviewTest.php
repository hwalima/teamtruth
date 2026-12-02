<?php

use App\Http\Controllers\Settings\SignatureController;
use App\Models\Currency;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Models\CompanySignatory;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Invoicing\Events\InvoicePaymentRecorded;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\InvoicePayment;
use App\Modules\Invoicing\Services\InvoicingService;
use App\Modules\Sales\Models\Quotation;
use App\View\Components\DocumentLayout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $this->company = Company::create(['code' => 'BIL', 'name' => 'Billing Works', 'default_currency' => 'USD']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    $this->member = function (string $role): User {
        $user = User::factory()->create();
        $this->company->users()->attach($user->id, ['role' => $role, 'erp_role_id' => $this->company->erpRoles()->where('slug', $role)->value('id'), 'is_active' => true]);

        return $user;
    };
    $this->owner = ($this->member)('owner');
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->customer = Customer::create(['company_id' => $this->company->id, 'code' => 'C-1', 'name' => 'Sample Traders', 'currency_code' => 'USD', 'is_active' => true]);
    $this->other = Customer::create(['company_id' => $this->company->id, 'code' => 'C-2', 'name' => 'Other Buyer', 'currency_code' => 'USD', 'is_active' => true]);

    $this->invoice = fn (Customer $customer, string $number, string $total, string $date, string $status = 'sent') => Invoice::create([
        'company_id' => $this->company->id, 'document_number' => $number, 'customer_id' => $customer->id, 'status' => $status, 'type' => 'invoice',
        'invoice_date' => $date, 'due_date' => $date, 'currency_code' => 'USD', 'exchange_rate' => 1,
        'subtotal' => $total, 'total_amount' => $total, 'paid_amount' => 0, 'balance_due' => $total,
    ]);
    $this->payment = fn (Invoice $invoice, string $amount, string $date, array $extra = []) => InvoicePayment::create([
        'company_id' => $this->company->id, 'invoice_id' => $invoice->id, 'payment_date' => $date, 'currency_code' => 'USD',
        'exchange_rate' => 1, 'amount' => $amount, 'base_amount' => $amount, 'payment_method' => 'cash', ...$extra,
    ]);
    $this->as = fn (User $user) => $this->actingAs($user)->withSession(['active_erp_company_id' => $this->company->id]);
});

test('recording a payment issues a numbered receipt that prints in the company branding', function () {
    Event::fake([InvoicePaymentRecorded::class]);
    $invoice = ($this->invoice)($this->customer, 'BIL/INV/1', '500.00', now()->toDateString());

    $payment = app(InvoicingService::class)->recordPayment($this->owner, $invoice, ['amount' => '200.00', 'payment_date' => now()->toDateString(), 'payment_method' => 'bank']);
    expect($payment->receipt_number)->toBe('BIL/RCT/'.now()->year.'/00001');

    ($this->as)($this->owner)->get(route('erp.invoicing.receipts.pdf', $payment))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="receipt-bil-rct-'.now()->year.'-00001.pdf"');

    // People without invoicing access cannot print it.
    ($this->as)(($this->member)('member'))->get(route('erp.invoicing.receipts.pdf', $payment))->assertForbidden();
});

test('the receipts list searches, filters by date and totals what is shown, numbering older payments', function () {
    $first = ($this->invoice)($this->customer, 'BIL/INV/1', '500.00', '2026-11-01');
    $second = ($this->invoice)($this->other, 'BIL/INV/2', '300.00', '2026-11-20');
    ($this->payment)($first, '100.00', '2026-11-02');
    ($this->payment)($first, '150.00', '2026-11-25', ['reference' => 'EFT-77']);
    ($this->payment)($second, '300.00', '2026-11-26');

    ($this->as)($this->owner)->get(route('erp.invoicing.receipts.index'))
        ->assertInertia(fn ($page) => $page
            ->component('Erp/Invoicing/Receipts/Index')
            ->has('receipts.data', 3)
            ->where('totals.0.total', '550.00')
            ->where('receipts.data.2.receipt_number', 'BIL/RCT/'.now()->year.'/00001'));
    expect(InvoicePayment::query()->whereNull('receipt_number')->count())->toBe(0);

    ($this->as)($this->owner)->get(route('erp.invoicing.receipts.index', ['q' => 'Sample', 'from' => '2026-11-20']))
        ->assertInertia(fn ($page) => $page->has('receipts.data', 1)->where('totals.0.total', '150.00')->where('totals.0.count', 1));
    ($this->as)($this->owner)->get(route('erp.invoicing.receipts.index', ['q' => 'EFT-77']))
        ->assertInertia(fn ($page) => $page->has('receipts.data', 1));
});

test('the overview counts quotations, issued invoices and money received for the period', function () {
    $in = ($this->invoice)($this->customer, 'BIL/INV/1', '500.00', '2026-11-05');
    ($this->invoice)($this->customer, 'BIL/INV/2', '900.00', '2026-11-06', 'draft');
    ($this->invoice)($this->customer, 'BIL/INV/3', '700.00', '2026-10-06');
    ($this->payment)($in, '200.00', '2026-11-10');
    foreach (['BIL/QT/1' => ['converted', '450.00'], 'BIL/QT/2' => ['cancelled', '99.00']] as $number => [$status, $total]) {
        Quotation::create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'document_number' => $number, 'status' => $status, 'currency_code' => 'USD', 'total' => $total, 'created_by' => $this->owner->id])
            ->forceFill(['created_at' => '2026-11-03 09:00:00'])->save();
    }

    ($this->as)($this->owner)->get(route('erp.invoicing.overview', ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']))
        ->assertInertia(fn ($page) => $page
            ->component('Erp/Invoicing/Overview')
            ->where('showQuotations', true)
            ->where('currencies.0.code', 'USD')
            ->where('currencies.0.quotations', ['count' => 1, 'total' => '450.00', 'won_count' => 1, 'won_total' => '450.00'])
            ->where('currencies.0.invoices', ['count' => 1, 'total' => '500.00', 'outstanding' => '500.00'])
            ->where('currencies.0.receipts', ['count' => 1, 'total' => '200.00']));

    // A finance clerk works invoices but not sales: no quotation figures.
    ($this->as)(($this->member)('finance-clerk'))->get(route('erp.invoicing.overview', ['period' => 'all']))
        ->assertInertia(fn ($page) => $page->where('showQuotations', false)->where('currencies.0.quotations.count', 0)->where('currencies.0.invoices.count', 2));
});

test('the quotation list filters by the date it was raised', function () {
    foreach (['BIL/QT/1' => '2026-10-01', 'BIL/QT/2' => '2026-11-15'] as $number => $date) {
        Quotation::create(['company_id' => $this->company->id, 'customer_id' => $this->customer->id, 'document_number' => $number, 'status' => 'draft', 'currency_code' => 'USD', 'total' => '10.00', 'created_by' => $this->owner->id])
            ->forceFill(['created_at' => $date.' 08:00:00'])->save();
    }

    ($this->as)($this->owner)->get(route('erp.sales.quotations.index', ['from' => '2026-11-01']))
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)->where('quotations.data.0.document_number', 'BIL/QT/2')->where('filters.from', '2026-11-01'));
});

test('a signatory linked to a member with no image of their own prints that member\'s personal signature', function () {
    Storage::fake(SignatureController::DISK);
    $path = UploadedFile::fake()->image('sig.png', 200, 80)->store('signatures/'.$this->owner->id, SignatureController::DISK);
    $this->owner->forceFill(['signature_path' => $path])->save();
    CompanySignatory::create(['company_id' => $this->company->id, 'user_id' => $this->owner->id, 'name' => 'Pat Signer', 'title' => 'Director', 'is_active' => true, 'sort_order' => 1]);

    $layout = new DocumentLayout($this->company->fresh(), 'Invoice', 'invoice');

    expect($layout->signatories->first()->signature_data_uri)->toStartWith('data:image/png;base64,');
});
