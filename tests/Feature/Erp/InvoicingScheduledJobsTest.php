<?php

use App\Console\Commands\SendInvoicePaymentReminders;
use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Models\RecurringInvoice;
use App\Modules\Invoicing\Services\InvoicingService;
use App\Notifications\InvoicePaymentReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/** @return array{user: User, company: Company, customer: Customer, revenue: AccountingAccount} */
function scheduledInvoicingSetup(): array
{
    $user = User::factory()->create(['name' => 'Sample Clerk']);
    $company = Company::create(['code' => 'SCH', 'name' => 'Sample Scheduling Co', 'default_currency' => 'USD', 'status' => 'active']);
    $company->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
    app(CompanyContext::class)->setActiveCompany($company);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $revenue = AccountingAccount::create(['code' => '4000', 'name' => 'Service revenue', 'account_type' => 'income']);
    $customer = Customer::create(['code' => 'CUST-001', 'name' => 'Sample Customer', 'email' => 'billing@sample.test', 'currency_code' => 'USD', 'is_active' => true]);

    return compact('user', 'company', 'customer', 'revenue');
}

function scheduledInvoice(User $user, Customer $customer, AccountingAccount $revenue, string $due): Invoice
{
    return app(InvoicingService::class)->createInvoice($user, [
        'customer_id' => $customer->id,
        'type' => 'invoice',
        'status' => 'sent',
        'invoice_date' => CarbonImmutable::parse($due)->subDays(30)->toDateString(),
        'due_date' => $due,
        'currency_code' => 'USD',
    ], [
        ['name' => 'Consulting', 'quantity' => 1, 'unit_price' => '100.00', 'tax_rate' => '0', 'account_id' => $revenue->id],
    ]);
}

beforeEach(function () {
    Notification::fake();
});

test('a reminder is due only in the few days after crossing 7, 14 or 30 days overdue', function () {
    $due = CarbonImmutable::parse('2026-11-01');
    $on = fn (string $date, int $sent = 0) => SendInvoicePaymentReminders::levelDue($due, $sent, CarbonImmutable::parse($date));

    expect($on('2026-11-07'))->toBeNull()
        ->and($on('2026-11-08'))->toBe(1)
        ->and($on('2026-11-10'))->toBe(1)
        ->and($on('2026-11-11'))->toBeNull()
        ->and($on('2026-11-09', 1))->toBeNull()
        ->and($on('2026-11-15', 1))->toBe(2)
        ->and($on('2026-12-01', 2))->toBe(3)
        ->and($on('2026-12-01', 3))->toBeNull()
        // Long overdue (say, imported) invoices are never caught up in a burst.
        ->and($on('2027-03-01'))->toBeNull();
});

test('the reminder job emails each level once and skips long-overdue invoices', function () {
    ['user' => $user, 'customer' => $customer, 'revenue' => $revenue] = scheduledInvoicingSetup();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00'));
    $fresh = scheduledInvoice($user, $customer, $revenue, '2026-11-30');
    $old = scheduledInvoice($user, $customer, $revenue, '2026-06-01');
    app(CompanyContext::class)->setActiveCompany(null);

    $this->artisan('invoicing:send-payment-reminders', ['--dry-run' => true])->expectsOutputToContain('would be sent: 1')->assertSuccessful();
    Notification::assertNothingSent();

    $this->artisan('invoicing:send-payment-reminders')->expectsOutputToContain('Payment reminders sent: 1')->assertSuccessful();
    Notification::assertSentTo(new AnonymousNotifiable, InvoicePaymentReminderNotification::class, function (InvoicePaymentReminderNotification $n, array $channels, AnonymousNotifiable $to) use ($fresh) {
        $mail = $n->toMail($to);

        return $n->invoice->is($fresh) && $n->reminderLevel === 1 && $channels === ['mail']
            && $to->routes['mail'] === 'billing@sample.test'
            && str_contains($mail->subject, 'First reminder')
            && str_contains(implode(' ', $mail->introLines), 'USD 100.00');
    });
    Notification::assertSentTimes(InvoicePaymentReminderNotification::class, 1);

    $this->artisan('invoicing:send-payment-reminders')->expectsOutputToContain('Payment reminders sent: 0')->assertSuccessful();
    expect(Invoice::withoutGlobalScopes()->find($fresh->id)->reminder_level)->toBe(1)
        ->and(Invoice::withoutGlobalScopes()->find($old->id)->reminder_level)->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00'));
    $this->artisan('invoicing:send-payment-reminders')->expectsOutputToContain('Payment reminders sent: 1')->assertSuccessful();
    Notification::assertSentTimes(InvoicePaymentReminderNotification::class, 2);
});

test('due recurring templates become draft invoices and move to their next date', function () {
    ['user' => $user, 'company' => $company, 'customer' => $customer, 'revenue' => $revenue] = scheduledInvoicingSetup();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 06:00'));
    $recurring = RecurringInvoice::create([
        'name' => 'Monthly support',
        'customer_id' => $customer->id,
        'currency_code' => 'USD',
        'frequency' => 'monthly',
        'interval' => 1,
        'start_date' => '2026-11-07',
        'next_run_date' => '2026-12-07',
        'occurrences_count' => 1,
        'status' => 'active',
        'template_data' => ['lines' => [['name' => 'Support retainer', 'quantity' => 1, 'unit_price' => '250.00', 'tax_rate' => '0', 'account_id' => $revenue->id]]],
        'created_by' => $user->id,
    ]);
    RecurringInvoice::create([
        'name' => 'Paused plan', 'customer_id' => $customer->id, 'currency_code' => 'USD', 'frequency' => 'monthly', 'interval' => 1,
        'start_date' => '2026-11-01', 'next_run_date' => '2026-12-01', 'status' => 'paused', 'template_data' => ['lines' => []], 'created_by' => $user->id,
    ]);
    app(CompanyContext::class)->setActiveCompany(null);

    $this->artisan('invoicing:generate-recurring')->expectsOutputToContain('Recurring invoices raised as drafts: 1')->assertSuccessful();

    $invoice = Invoice::withoutGlobalScopes()->where('company_id', $company->id)->sole();
    expect($invoice->status)->toBe('draft')
        ->and($invoice->invoice_date->toDateString())->toBe('2026-12-07')
        ->and($invoice->total_amount)->toBe('250.0000')
        ->and($invoice->created_by)->toBe($user->id);
    $recurring = RecurringInvoice::withoutGlobalScopes()->find($recurring->id);
    expect($recurring->next_run_date->toDateString())->toBe('2027-01-07')
        ->and($recurring->occurrences_count)->toBe(2);

    // Running again the same day raises nothing more.
    $this->artisan('invoicing:generate-recurring')->expectsOutputToContain('Recurring invoices raised as drafts: 0')->assertSuccessful();
    Notification::assertNothingSent();
});
