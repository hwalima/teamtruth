<?php

use App\Models\User;
use App\Modules\Banking\Models\Bank;
use App\Modules\Banking\Models\BankAccount;
use App\Modules\Banking\Models\BankTransaction;
use App\Modules\Banking\Models\FundRequest;
use App\Modules\Banking\Models\SmsMessage;
use App\Modules\Banking\Models\SmsRecipient;
use App\Modules\Banking\Services\BankingService;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Services\Mzitshwa\AiClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const SMS_SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

function smsJoin(Company $company, User $user, string $role): void
{
    app(ErpRoleService::class)->createDefaultRoles($company);
    $company->users()->attach($user->id, [
        'role' => $role,
        'erp_role_id' => $company->erpRoles()->where('slug', $role)->value('id'),
        'is_active' => true,
    ]);
}

function smsAccount(Company $company, string $number, string $opening): BankAccount
{
    return BankAccount::query()->create([
        'bank_id' => Bank::query()->firstOrCreate(['name' => 'Sample Bank'])->id,
        'company_id' => $company->id,
        'account_number' => $number,
        'account_name' => $company->name.' Main',
        'currency' => 'USD',
        'opening_balance' => $opening,
        'opening_date' => '2026-10-01',
        'status' => 'active',
    ]);
}

function smsRecipient(array $attributes = []): SmsRecipient
{
    return SmsRecipient::query()->create([
        'name' => 'Sample Chief',
        'title' => 'CEO',
        'phone' => '263770000001',
        ...$attributes,
    ]);
}

/** @return list<array{phone: string, message: string}> */
function smsSent(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0]->data())->filter(fn ($data) => isset($data['message']))->values()->all();
}

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $this->withoutDefer();
    config(['services.omniflex.key' => 'test-key', 'services.omniflex.url' => 'https://sms.example.test/api', 'services.omniflex.ai_wording' => false]);
    // Each test can change what the gateway answers through $this->smsReply.
    $this->smsReply = fn () => Http::response(['ok' => true, 'econet' => 1, 'netone' => 0]);
    Http::fake(['sms.example.test/*' => fn ($request) => ($this->smsReply)($request)]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:15:00', 'UTC')); // 12:15 in Harare

    $this->owner = User::factory()->create(['name' => 'Olive Owner']);
    $this->academy = Company::create(['code' => 'SAC', 'name' => 'Sample Academy']);
    $this->mining = Company::create(['code' => 'SMP', 'name' => 'Sample Mining']);
    smsJoin($this->academy, $this->owner, 'owner');
    smsJoin($this->mining, $this->owner, 'owner');
    $this->account = smsAccount($this->academy, '300301', '5000.00');

    $this->actingAs($this->owner)->withSession(['active_erp_company_id' => $this->academy->id]);
    app(CompanyContext::class)->setActiveCompany($this->academy);
});

test('every line on a statement texts the account, number, amount, purpose, date, time and new balance', function () {
    $ceo = smsRecipient();
    smsRecipient(['name' => 'Sample Finance Lead', 'phone' => '0712 000 002']);
    smsRecipient(['name' => 'Other Company', 'phone' => '263770000003', 'company_id' => $this->mining->id]);
    smsRecipient(['name' => 'Paused Person', 'phone' => '263770000004', 'active' => false]);
    smsRecipient(['name' => 'Requests Only', 'phone' => '263770000005', 'on_transactions' => false]);

    $this->post(route('erp.banking.transactions.store', $this->account), [
        'direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '250', 'description' => 'School fees from parents',
    ])->assertSessionHasNoErrors();

    $sent = smsSent();
    expect(collect($sent)->pluck('phone')->sort()->values()->all())->toBe(['263712000002', '263770000001']);
    foreach ($sent as $sms) {
        expect($sms['message'])->toContain('USD 250.00')
            ->toContain('300301')
            ->toContain('USD 5,250.00')
            ->toContain('School fees from parents')
            ->toContain('1 Dec 2026 12:15')
            ->and(mb_strlen($sms['message']))->toBeLessThanOrEqual(320);
    }
    Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('Authorization', 'Bearer test-key')
        && $request->url() === 'https://sms.example.test/api/sms/send'
        && $request->hasHeader('Idempotency-Key'));

    $log = SmsMessage::query()->where('recipient_id', $ceo->id)->sole();
    expect($log->status)->toBe('sent')
        ->and($log->event)->toBe('transaction.credit')
        ->and($log->wording)->toBe('template')
        ->and($log->subject_id)->toBe(BankTransaction::query()->sole()->id);

    // A withdrawal says money went out, with the balance after it.
    $this->post(route('erp.banking.transactions.store', $this->account), [
        'direction' => 'debit', 'transaction_date' => '2026-11-30', 'amount' => '1000.5', 'description' => 'Diesel',
    ])->assertSessionHasNoErrors();
    expect(SmsMessage::query()->where('event', 'transaction.debit')->count())->toBe(2)
        ->and(SmsMessage::query()->where('event', 'transaction.debit')->value('body'))
        ->toContain('USD 1,000.50')->toContain('USD 4,249.50')->toContain('30 Nov 2026 (entered 1 Dec 12:15)');
});

test('a transfer texts both accounts and both balances, once', function () {
    smsRecipient();
    $savings = smsAccount($this->academy, '300399', '0.00');

    $this->post(route('erp.banking.transfers.store'), [
        'from_account_id' => $this->account->id, 'to_account_id' => $savings->id, 'transfer_date' => '2026-12-01', 'amount' => '1200', 'description' => 'Move to savings',
    ])->assertSessionHasNoErrors();

    $message = SmsMessage::query()->sole();
    expect($message->event)->toBe('transfer')
        ->and($message->body)->toContain('USD 1,200.00')->toContain('300301')->toContain('300399')
        ->toContain('USD 3,800.00')->toContain('USD 1,200.00');
});

test('fund requests text when asked for, approved and paid, and the payment is not texted twice', function () {
    smsRecipient(['on_transactions' => false, 'on_transfers' => false]);
    $manager = User::factory()->create(['name' => 'Mark Manager']);
    smsJoin($this->academy, $manager, 'manager');
    $other = smsAccount($this->mining, '400401', '0.00');

    $this->post(route('erp.banking.fund-requests.store'), [
        'from_account_id' => $this->account->id, 'to_account_id' => $other->id, 'amount' => '900', 'purpose' => 'Start-up float', 'signature' => SMS_SIGNATURE,
    ])->assertSessionHasNoErrors();
    $request = FundRequest::query()->sole();

    $this->actingAs($manager)->post(route('erp.banking.fund-requests.approve', $request), ['signature' => SMS_SIGNATURE])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('erp.banking.fund-requests.transfer', $request), ['transfer_date' => '2026-12-01'])->assertSessionHasNoErrors();

    expect(SmsMessage::query()->orderBy('id')->pluck('event')->all())->toBe(['request.submitted', 'request.approved', 'request.transferred']);
    expect(SmsMessage::query()->where('event', 'request.submitted')->value('body'))->toContain('USD 900.00')->toContain('300301')->toContain('USD 5,000.00');
    expect(SmsMessage::query()->where('event', 'request.transferred')->value('body'))->toContain('USD 4,100.00')->toContain('USD 900.00')->toContain('400401');
});

test('banking never fails because of the SMS gateway', function () {
    smsRecipient();

    config(['services.omniflex.key' => null]);
    $this->post(route('erp.banking.transactions.store', $this->account), ['direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '10'])->assertSessionHasNoErrors();
    expect(SmsMessage::query()->latest('id')->value('status'))->toBe('skipped');

    config(['services.omniflex.key' => 'test-key']);
    $this->smsReply = fn () => Http::response(['error' => 'Insufficient credits'], 402);
    $this->post(route('erp.banking.transactions.store', $this->account), ['direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '10'])->assertSessionHasNoErrors();
    expect(SmsMessage::query()->latest('id')->value('status'))->toBe('failed')
        ->and(BankTransaction::query()->count())->toBe(2);

    $this->smsReply = fn () => Http::response(['status' => 'held_for_review', 'held' => true], 202);
    $this->post(route('erp.banking.transactions.store', $this->account), ['direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '10'])->assertSessionHasNoErrors();
    expect(SmsMessage::query()->latest('id')->value('status'))->toBe('held');
});

test('the AI may reword a text but never change a figure', function () {
    smsRecipient();
    config(['services.omniflex.ai_wording' => true]);
    $reply = 'Sample, fresh cash! USD 250.00 arrived in 300301 today, 1 Dec 2026 12:15, for fees. You now hold USD 5,250.00.';
    app()->instance(AiClient::class, new class($reply) extends AiClient
    {
        public function __construct(public string $reply) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function chat(array $messages, array $tools = [], float $temperature = 0.3): array
        {
            return ['content' => $this->reply, 'tool_calls' => []];
        }
    });

    $this->post(route('erp.banking.transactions.store', $this->account), ['direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '250', 'description' => 'Fees'])->assertSessionHasNoErrors();
    $first = SmsMessage::query()->latest('id')->first();
    expect($first->wording)->toBe('ai')->and($first->body)->toBe($reply);

    // A reply with a wrong balance is thrown away for the exact template.
    app(AiClient::class)->reply = 'Hi Sample, USD 250.00 came into 300301. Balance USD 9,999.00.';
    $this->post(route('erp.banking.transactions.store', $this->account), ['direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '250', 'description' => 'Fees'])->assertSessionHasNoErrors();
    $second = SmsMessage::query()->latest('id')->first();
    expect($second->wording)->toBe('template')->and($second->body)->toContain('USD 5,500.00')->not->toContain('9,999');
});

test('people on the alert list are kept on the SMS alerts screen', function () {
    $this->post(route('erp.banking.sms.store'), [
        'name' => 'Sample Chief', 'title' => 'CEO', 'phone' => '077 000 0001', 'company_id' => null,
        'active' => true, 'on_transactions' => true, 'on_transfers' => true, 'on_requests' => true,
    ])->assertSessionHasNoErrors();
    $recipient = SmsRecipient::query()->sole();
    expect($recipient->phone)->toBe('263770000001')->and($recipient->company_id)->toBeNull();

    // Telecel numbers are not carried by Omniflex.
    $this->post(route('erp.banking.sms.store'), ['name' => 'X', 'phone' => '0732 000 000'])->assertSessionHasErrors('phone');

    $this->put(route('erp.banking.sms.update', $recipient), ['name' => 'Sample Chief', 'phone' => '+263 71 000 0009', 'on_transactions' => false])->assertSessionHasNoErrors();
    expect($recipient->refresh()->phone)->toBe('263710000009')->and($recipient->on_transactions)->toBeFalse();

    $this->post(route('erp.banking.sms.test', $recipient))->assertSessionHas('success');
    expect(SmsMessage::query()->where('event', 'test')->value('status'))->toBe('sent');

    $page = $this->get(route('erp.banking.sms.index'))->assertOk()->viewData('page')['props'];
    expect($page['recipients'])->toHaveCount(1)->and($page['messages'])->toHaveCount(1)->and($page['gateway']['configured'])->toBeTrue();

    // A bank clerk can record lines but cannot see or change who is texted.
    $clerk = User::factory()->create();
    smsJoin($this->academy, $clerk, 'finance');
    $this->actingAs($clerk)->get(route('erp.banking.sms.index'))->assertForbidden();
    $this->actingAs($clerk)->delete(route('erp.banking.sms.destroy', $recipient))->assertForbidden();

    $this->actingAs($this->owner)->delete(route('erp.banking.sms.destroy', $recipient))->assertSessionHasNoErrors();
    expect(SmsRecipient::query()->count())->toBe(0);
});

test('an account statement opens on today, with the full history one click away', function () {
    app(BankingService::class)->recordTransaction($this->owner, $this->account, ['direction' => 'credit', 'transaction_date' => '2026-11-20', 'amount' => '100']);
    app(BankingService::class)->recordTransaction($this->owner, $this->account, ['direction' => 'debit', 'transaction_date' => '2026-12-01', 'amount' => '40']);

    $this->get(route('erp.banking.accounts.show', $this->account))->assertInertia(fn ($page) => $page
        ->where('statement.from', '2026-12-01')->where('statement.to', '2026-12-01')
        ->where('statement.opening', 510000)->where('statement.closing', 506000)
        ->count('statement.lines', 1));

    $this->get(route('erp.banking.accounts.show', [$this->account, 'full' => 1]))->assertInertia(fn ($page) => $page
        ->where('statement.from', '2026-10-01')->count('statement.lines', 2));
});

function omniflexReport(string $event, string $phone, string $logId, ?string $secret = 'hook-secret', ?string $signature = null): TestResponse
{
    $body = json_encode(['event' => $event, 'data' => ['campaign_id' => 'cmp_sample', 'phone' => $phone, 'log_id' => $logId], 'timestamp' => '2026-12-01T10:20:00.000Z']);
    $signature ??= hash_hmac('sha256', $body, (string) $secret);

    return test()->call('POST', route('webhooks.omniflex'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_OMNIFLEX_SIGNATURE' => $signature], $body);
}

test('signed Omniflex delivery reports mark the latest text to that phone delivered or not delivered', function () {
    config(['services.omniflex.webhook_secret' => 'hook-secret']);
    smsRecipient();
    smsRecipient(['name' => 'Sample Finance Lead', 'phone' => '263710000002']);
    foreach (['250', '300'] as $amount) {
        $this->post(route('erp.banking.transactions.store', $this->account), ['direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => $amount])->assertSessionHasNoErrors();
    }
    [$older, $latest] = SmsMessage::query()->where('phone', '263770000001')->orderBy('id')->get()->all();

    // Forged or unsigned reports are refused and change nothing.
    omniflexReport('message.delivered', '263770000001', 'log_1', signature: str_repeat('0', 64))->assertUnauthorized();
    $this->postJson(route('webhooks.omniflex'), ['event' => 'message.delivered', 'data' => ['phone' => '263770000001']])->assertUnauthorized();
    expect($latest->refresh()->delivery_status)->toBeNull();

    omniflexReport('message.delivered', '263770000001', 'log_1')->assertOk()->assertJson(['matched' => true]);
    expect($latest->refresh()->delivery_status)->toBe('delivered')
        ->and($latest->provider_log_id)->toBe('log_1')
        ->and($older->refresh()->delivery_status)->toBeNull();

    // The next report for that phone goes to the older text; a later failure for log_1 updates the same text.
    omniflexReport('message.delivered', '263770000001', 'log_2')->assertOk();
    omniflexReport('message.failed', '263770000001', 'log_1')->assertOk();
    expect($older->refresh()->delivery_status)->toBe('delivered')
        ->and($latest->refresh()->delivery_status)->toBe('failed');

    // Someone else's number on the same Omniflex account is acknowledged and ignored.
    omniflexReport('message.delivered', '263779999999', 'log_9')->assertOk()->assertJson(['matched' => false]);
    expect(SmsMessage::query()->where('phone', '263710000002')->whereNotNull('delivery_status')->count())->toBe(0);

    $page = $this->get(route('erp.banking.sms.index'))->viewData('page')['props'];
    expect(collect($page['messages'])->firstWhere('id', $latest->id)['delivery_status'])->toBe('failed')
        ->and($page['gateway']['webhook'])->toBeTrue();

    // Without a secret on the server, nothing is trusted.
    config(['services.omniflex.webhook_secret' => null]);
    omniflexReport('message.delivered', '263710000002', 'log_3', secret: '')->assertUnauthorized();
});

test('the SMS alerts screen shows the Omniflex credit left', function () {
    $this->smsReply = fn (Request $request) => str_ends_with($request->url(), '/account-balance')
        ? Http::response([['balance' => 842]])
        : Http::response(['ok' => true]);

    $page = $this->get(route('erp.banking.sms.index'))->assertOk()->viewData('page')['props'];
    expect($page['gateway']['balance'])->toBe(842.0)
        ->and($page['gateway']['webhook_url'])->toEndWith('/webhooks/omniflex');
    Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer test-key'));
});

test('every text starts with the saved heading, so people know who it is from', function () {
    $recipient = smsRecipient();

    // No heading yet: the text starts straight away.
    $this->post(route('erp.banking.sms.test', $recipient))->assertSessionHas('success');
    expect(smsSent()[0]['message'])->toStartWith('Hi ');

    $this->put(route('erp.banking.sms.settings'), ['heading' => '  From the  Sample Banking Agency '])->assertSessionHasNoErrors();
    $this->put(route('erp.banking.sms.settings'), ['heading' => str_repeat('x', 61)])->assertSessionHasErrors('heading');
    expect($this->get(route('erp.banking.sms.index'))->viewData('page')['props']['heading'])->toBe('From the  Sample Banking Agency');

    // The heading is its own first line, word for word, on real alerts as well as tests.
    $this->post(route('erp.banking.sms.test', $recipient))->assertSessionHas('success');
    $this->post(route('erp.banking.transactions.store', $this->account), [
        'direction' => 'credit', 'transaction_date' => '2026-12-01', 'amount' => '100', 'description' => 'Fees',
    ])->assertSessionHasNoErrors();
    $texts = collect(smsSent())->pluck('message');
    expect($texts)->toHaveCount(3)
        ->and($texts->get(1))->toStartWith("From the Sample Banking Agency\nHi ")
        ->and($texts->get(2))->toStartWith("From the Sample Banking Agency\n")->toContain('USD 100.00')
        ->and(SmsMessage::query()->latest('id')->value('body'))->toBe($texts->get(2));

    // A clerk without the alerts permission cannot change it.
    $clerk = User::factory()->create();
    smsJoin($this->academy, $clerk, 'finance');
    $this->actingAs($clerk)->put(route('erp.banking.sms.settings'), ['heading' => 'Spoof'])->assertForbidden();
});

test('a text Omniflex accepts but does not send is logged as not sent, with the reason', function () {
    $recipient = smsRecipient();

    // The trial account answers ok:true but blocks the number and draws no credit.
    $this->smsReply = fn () => Http::response(['ok' => true, 'econet' => 0, 'netone' => 0, 'trial_blocked' => 1, 'credits_drawn' => 0]);
    $this->post(route('erp.banking.sms.test', $recipient))->assertSessionHas('error', fn ($m) => str_contains($m, 'still on its trial'));
    $message = SmsMessage::query()->latest('id')->first();
    expect($message->status)->toBe('failed')->and($message->response)->toStartWith('Not sent: the Omniflex account is still on its trial');

    $this->smsReply = fn () => Http::response(['ok' => true, 'econet' => 0, 'netone' => 0, 'suppressed' => 1]);
    $this->post(route('erp.banking.sms.test', $recipient));
    expect(SmsMessage::query()->latest('id')->value('response'))->toStartWith('Not sent: this number has opted out');

    $this->smsReply = fn () => Http::response(['error' => 'Insufficient credits'], 402);
    $this->post(route('erp.banking.sms.test', $recipient))->assertSessionHas('error', fn ($m) => str_contains($m, 'Out of Omniflex credit'));

    // A text that really went out is still "sent".
    $this->smsReply = fn () => Http::response(['ok' => true, 'econet' => 1, 'netone' => 0, 'trial_blocked' => 0, 'credits_drawn' => 1]);
    $this->post(route('erp.banking.sms.test', $recipient))->assertSessionHas('success');
    expect(SmsMessage::query()->latest('id')->value('status'))->toBe('sent');
});
