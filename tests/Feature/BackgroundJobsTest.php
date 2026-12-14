<?php

use App\Jobs\SendInvoiceEmail;
use App\Models\Currency;
use App\Models\User;
use App\Modules\Accounting\Models\AccountingAccount;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Models\Customer;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Invoicing\Services\InvoicingService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

/** @return array{user: User, company: Company, invoice: Invoice} */
function backgroundInvoiceSetup(?string $customerEmail = 'billing@sample.test'): array
{
    $user = User::factory()->create(['name' => 'Sample Billing Clerk']);
    $company = Company::create(['code' => 'BGJ', 'name' => 'Sample Background Co', 'default_currency' => 'USD', 'status' => 'active']);
    $company->users()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
    Permission::findOrCreate('erp.invoicing.manage', 'web');
    $user->givePermissionTo('erp.invoicing.manage');
    app(CompanyContext::class)->setActiveCompany($company);
    Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);
    $revenue = AccountingAccount::create(['code' => '4000', 'name' => 'Service revenue', 'account_type' => 'income']);
    $customer = Customer::create(['code' => 'CUST-BG', 'name' => 'Sample Customer', 'email' => $customerEmail, 'currency_code' => 'USD', 'is_active' => true]);
    $invoice = app(InvoicingService::class)->createInvoice($user, [
        'customer_id' => $customer->id,
        'type' => 'invoice',
        'status' => 'draft',
        'invoice_date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'currency_code' => 'USD',
    ], [
        ['name' => 'Consulting', 'quantity' => 1, 'unit_price' => '250.00', 'tax_rate' => '0', 'account_id' => $revenue->id],
    ]);
    app(CompanyContext::class)->setActiveCompany(null);

    return compact('user', 'company', 'invoice');
}

test('sending an invoice answers at once and the worker emails it with the PDF attached', function () {
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    app('mail.manager')->forgetMailers();
    ['user' => $user, 'company' => $company, 'invoice' => $invoice] = backgroundInvoiceSetup();

    $this->actingAs($user)->withSession(['active_erp_company_id' => $company->id])
        ->post(route('erp.invoicing.send', $invoice))
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'billing@sample.test'));

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(0);
    $payload = json_decode(DB::table('jobs')->value('payload'), true);
    expect($payload['company_id'])->toBe($company->id)->and($payload['displayName'])->toBe(SendInvoiceEmail::class);

    // The worker has no session: the job brings its company with it.
    app(CompanyContext::class)->setActiveCompany(null);
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--memory' => 4096])->assertSuccessful();

    expect(DB::table('failed_jobs')->count())->toBe(0);
    $sent = app('mailer')->getSymfonyTransport()->messages();
    expect($sent)->toHaveCount(1);
    $email = $sent[0]->getOriginalMessage();
    expect($email->getTo()[0]->getAddress())->toBe('billing@sample.test')
        ->and($email->getSubject())->toContain('Invoice '.$invoice->document_number)
        ->and(collect($email->getAttachments())->map(fn ($part) => $part->getFilename())->all())->toBe(['invoice-'.$invoice->document_number.'.pdf'])
        ->and(str_starts_with($email->getAttachments()[0]->getBody(), '%PDF'))->toBeTrue()
        ->and(Storage::disk('local')->files('temp'))->toBe([]);

    app(CompanyContext::class)->setActiveCompany($company);
    expect($invoice->fresh()->status)->toBe('sent');
});

test('an invoice whose customer has no email is marked sent without queuing an email', function () {
    Queue::fake();
    ['user' => $user, 'company' => $company, 'invoice' => $invoice] = backgroundInvoiceSetup(null);

    $this->actingAs($user)->withSession(['active_erp_company_id' => $company->id])
        ->post(route('erp.invoicing.send', $invoice))
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'no email address'));

    Queue::assertNothingPushed();
});

test('an invoice that cannot be sent queues no email', function () {
    Queue::fake();
    ['user' => $user, 'company' => $company, 'invoice' => $invoice] = backgroundInvoiceSetup();
    app(CompanyContext::class)->setActiveCompany($company);
    $invoice->forceFill(['status' => 'void'])->saveQuietly();
    app(CompanyContext::class)->setActiveCompany(null);

    $this->actingAs($user)->withSession(['active_erp_company_id' => $company->id])
        ->post(route('erp.invoicing.send', $invoice))
        ->assertSessionHasErrors('invoice');

    Queue::assertNothingPushed();
});

test('the scheduler starts a worker every minute that stops when the queue is empty', function () {
    $events = collect(app(Schedule::class)->events());
    $worker = $events->first(fn ($event) => str_contains($event->command ?? '', 'queue:work'));

    expect($worker)->not->toBeNull()
        ->and($worker->expression)->toBe('* * * * *')
        ->and($worker->command)->toContain('--stop-when-empty')->toContain('--max-time=55')->toContain('--tries=3')
        ->and($worker->runInBackground)->toBeTrue()
        ->and($worker->withoutOverlapping)->toBeTrue()
        ->and($events->contains(fn ($event) => str_contains($event->command ?? '', 'queue:prune-failed')))->toBeTrue();
});
