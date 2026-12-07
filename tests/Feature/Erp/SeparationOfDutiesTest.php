<?php

use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingJournal;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Purchase\Models\PurchasePayment;
use App\Modules\Purchase\Models\PurchaseVendor;
use App\Modules\Purchase\Services\PurchaseService;
use Illuminate\Validation\ValidationException;

test('the person who prepared a vendor payment cannot post it while someone else can', function () {
    $clerk = User::factory()->create(['name' => 'Sample Clerk']);
    $manager = User::factory()->create(['name' => 'Sample Manager']);
    $company = Company::create(['code' => 'SOD', 'name' => 'Sample Duties Co', 'default_currency' => 'USD', 'status' => 'active']);
    $company->users()->attach($clerk->id, ['role' => 'owner', 'is_active' => true]);
    $company->users()->attach($manager->id, ['role' => 'owner', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($company);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $vendor = PurchaseVendor::create(['code' => 'V-1', 'name' => 'Sample Vendor', 'currency_code' => 'USD', 'is_active' => true]);
    $journal = AccountingJournal::create(['code' => 'BNK', 'name' => 'Bank journal', 'journal_type' => 'bank', 'is_active' => true]);
    $payment = PurchasePayment::create(['document_number' => 'SOD/PAY/1', 'vendor_id' => $vendor->id, 'journal_id' => $journal->id, 'payment_method' => 'bank_transfer',
        'currency_code' => 'USD', 'exchange_rate' => '1', 'amount' => '50.0000', 'payment_date' => now()->toDateString(), 'status' => 'draft', 'created_by' => $clerk->id]);

    expect(PurchaseService::mayRelease($company, $clerk, $clerk->id, 'erp.purchase.bills'))->toBeFalse()
        ->and(PurchaseService::mayRelease($company, $manager, $clerk->id, 'erp.purchase.bills'))->toBeTrue();
    expect(fn () => app(PurchaseService::class)->postPayment($payment, $clerk))
        ->toThrow(ValidationException::class, 'someone else must post it');
    expect($payment->fresh()->status)->toBe('draft');

    // A one-person finance office is not stuck.
    $company->users()->updateExistingPivot($manager->id, ['is_active' => false]);
    expect(PurchaseService::mayRelease($company, $clerk, $clerk->id, 'erp.purchase.bills'))->toBeTrue();
});
