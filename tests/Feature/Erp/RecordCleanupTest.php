<?php

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\DataImport\Models\ExternalId;
use App\Modules\DataImport\Services\RecordCleanupService;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Purchase\Models\PurchaseVendor;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->company = Company::create(['code' => 'CLN', 'name' => 'Sample Cleanup Co', 'default_currency' => 'USD']);
    app(ErpRoleService::class)->createDefaultRoles($this->company);
    $this->company->users()->attach($this->owner->id, ['role' => 'owner', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($this->company);
    $this->cleanup = app(RecordCleanupService::class);

    $this->vendor = fn (string $code, string $name, array $extra = []) => PurchaseVendor::create(['company_id' => $this->company->id, 'code' => $code, 'name' => $name, ...$extra]);
    $this->rfq = fn (string $number) => DB::table('purchase_rfqs')->insertGetId(['company_id' => $this->company->id, 'document_number' => $number, 'currency_code' => 'USD', 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->quote = fn (int $rfq, int $vendor) => DB::table('purchase_quotations')->insertGetId(['company_id' => $this->company->id, 'purchase_rfq_id' => $rfq, 'vendor_id' => $vendor, 'created_at' => now(), 'updated_at' => now()]);
});

test('vendors that are the same business are grouped, whatever the legal ending, tax number or email', function () {
    ($this->vendor)('V1', 'Sample Hardware (Pvt) Ltd', ['email' => 'sales@sample-hardware.example']);
    ($this->vendor)('V2', 'SAMPLE HARDWARE', ['phone' => '+263 00 000 0001']);
    ($this->vendor)('V3', 'Sample Hardware Private Limited.');
    ($this->vendor)('V4', 'Hardware Depot Sample', ['email' => 'Sales@Sample-Hardware.example']);
    ($this->vendor)('V5', 'Sample Fuels', ['tax_no' => '2000-111']);
    ($this->vendor)('V6', 'Sample Fuel Services', ['tax_no' => '2000111']);
    ($this->vendor)('V7', 'Sample Timber');

    $groups = $this->cleanup->duplicateGroups($this->company, 'vendor');
    expect($groups)->toHaveCount(2);
    $codes = collect($groups)->map(fn ($g) => collect($g['records'])->pluck('code')->sort()->values()->all())->all();
    expect($codes)->toContain(['V1', 'V2', 'V3', 'V4'])->toContain(['V5', 'V6']);
    $hardware = collect($groups)->first(fn ($g) => count($g['records']) === 4);
    expect($hardware['reasons'])->toContain('Same name')->toContain('Same email');
});

test('merging moves every document to the vendor kept, fills its blanks and deletes the others', function () {
    $keep = ($this->vendor)('V1', 'Sample Hardware Ltd');
    $dupe = ($this->vendor)('V2', 'Sample Hardware', ['email' => 'sales@sample.example', 'phone' => '+263 00 000 0002']);
    $quote = ($this->quote)(($this->rfq)('RFQ-1'), $dupe->id);
    DB::table('purchase_vendor_evaluations')->insert(['company_id' => $this->company->id, 'vendor_id' => $dupe->id, 'period_year' => 2026, 'period_month' => 11, 'created_at' => now(), 'updated_at' => now()]);
    ExternalId::create(['company_id' => $this->company->id, 'source' => 'odoo', 'model' => 'res.partner', 'external_id' => '42', 'record_type' => $dupe->getMorphClass(), 'record_id' => $dupe->id]);

    expect(collect($this->cleanup->references('vendor'))->pluck(0))->toContain('purchase_quotations', 'purchase_orders', 'purchase_bills');

    $this->actingAs($this->owner)->post(route('erp.data-import.cleanup.merge'), ['type' => 'vendor', 'keep_id' => $keep->id, 'merge_ids' => [$dupe->id]])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'Merged 1 vendor'));

    expect(PurchaseVendor::find($dupe->id))->toBeNull()
        ->and(DB::table('purchase_quotations')->where('id', $quote)->value('vendor_id'))->toBe($keep->id)
        ->and(DB::table('purchase_vendor_evaluations')->count())->toBe(0)
        ->and(ExternalId::first()->record_id)->toBe($keep->id);
    $keep->refresh();
    expect($keep->email)->toBe('sales@sample.example')->and($keep->phone)->toBe('+263 00 000 0002')->and($keep->name)->toBe('Sample Hardware Ltd');
    expect(AuditEvent::query()->where('event', 'cleanup.vendor.merged')->exists())->toBeTrue();
});

test('a merge that would break a one-per-document rule is refused and changes nothing', function () {
    $keep = ($this->vendor)('V1', 'Sample Hardware');
    $dupe = ($this->vendor)('V2', 'Sample Hardware Ltd');
    $rfq = ($this->rfq)('RFQ-1');
    ($this->quote)($rfq, $keep->id);
    ($this->quote)($rfq, $dupe->id);

    $this->actingAs($this->owner)->post(route('erp.data-import.cleanup.merge'), ['type' => 'vendor', 'keep_id' => $keep->id, 'merge_ids' => [$dupe->id]])
        ->assertSessionHasErrors('merge');
    expect(PurchaseVendor::find($dupe->id))->not->toBeNull()
        ->and(DB::table('purchase_quotations')->where('vendor_id', $dupe->id)->count())->toBe(1);
});

test('customers merge too, and records from another company or without permission are refused', function () {
    $keep = Customer::create(['company_id' => $this->company->id, 'code' => 'C1', 'name' => 'Sample Builders']);
    $dupe = Customer::create(['company_id' => $this->company->id, 'code' => 'C2', 'name' => 'Sample Builders (Pvt) Ltd', 'tax_no' => '3000-222']);
    $opportunity = DB::table('sal_opportunities')->insertGetId(['company_id' => $this->company->id, 'customer_id' => $dupe->id, 'title' => 'Sample deal', 'created_at' => now(), 'updated_at' => now()]);

    $other = Company::create(['code' => 'OTH', 'name' => 'Sample Other Co']);
    $foreign = Customer::withoutGlobalScopes()->find(DB::table('inv_customers')->insertGetId(['company_id' => $other->id, 'code' => 'C9', 'name' => 'Sample Builders', 'created_at' => now(), 'updated_at' => now()]));
    $this->actingAs($this->owner)->post(route('erp.data-import.cleanup.merge'), ['type' => 'customer', 'keep_id' => $keep->id, 'merge_ids' => [$foreign->id]])
        ->assertSessionHasErrors('merge');

    $this->actingAs($this->owner)->post(route('erp.data-import.cleanup.merge'), ['type' => 'customer', 'keep_id' => $keep->id, 'merge_ids' => [$dupe->id]])
        ->assertSessionHasNoErrors();
    expect(DB::table('sal_opportunities')->where('id', $opportunity)->value('customer_id'))->toBe($keep->id)
        ->and(Customer::withTrashed()->find($dupe->id))->toBeNull()
        ->and($keep->fresh()->tax_no)->toBe('3000-222');

    $clerk = User::factory()->create();
    $this->company->users()->attach($clerk->id, ['role' => 'hr-officer', 'erp_role_id' => $this->company->erpRoles()->where('slug', 'hr-officer')->value('id'), 'is_active' => true]);
    $this->actingAs($clerk)->get(route('erp.data-import.cleanup'))->assertForbidden();
});

test('the page lists duplicates with how often each is used, and odd records to check', function () {
    $a = ($this->vendor)('V1', 'Sample Hardware');
    ($this->vendor)('V2', 'Sample Hardware Ltd');
    ($this->quote)(($this->rfq)('RFQ-1'), $a->id);
    ($this->vendor)('V3', 'Test');
    ($this->vendor)('V4', '0771 000 000');
    ($this->vendor)('V5', 'Sample  Steel ', ['email' => 'not-an-email']);
    ($this->vendor)('V6', 'Sample Cement', ['email' => 'office@sample.example']);
    ($this->vendor)('V7', 'Sample Paint', ['email' => 'office@sample.example']);
    ($this->vendor)('V8', 'Sample Glass');

    $this->actingAs($this->owner)->get(route('erp.data-import.cleanup', ['type' => 'vendor']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Erp/DataImport/Cleanup')
            ->where('counts.duplicates', 2)
            // Sorted by name: cement (same email) first, then hardware, most used first.
            ->where('groups.1.records.0.code', 'V1')
            ->where('groups.1.records.0.used', 1)
            ->where('groups.1.records.1.used', 0));

    $this->actingAs($this->owner)->get(route('erp.data-import.cleanup', ['type' => 'vendor', 'view' => 'odd']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('odd', function ($odd) {
            $issues = collect($odd)->mapWithKeys(fn ($r) => [$r['code'] => implode(' | ', $r['issues'])]);
            expect($issues->keys()->sort()->values()->all())->toBe(['V3', 'V4', 'V5', 'V6', 'V7'])
                ->and($issues['V3'])->toContain('placeholder')
                ->and($issues['V4'])->toContain('only numbers')
                ->and($issues['V5'])->toContain('Extra spaces')->toContain('not valid')
                ->and($issues['V6'])->toContain('Email also used by Sample Paint');

            return true;
        }));
});
