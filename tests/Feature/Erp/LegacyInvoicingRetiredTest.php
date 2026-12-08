<?php

use App\Http\Middleware\RetireLegacyInvoicing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

test('changing the old project invoices is switched off, looking at them is not', function () {
    $guarded = fn (string $name) => collect(Route::getRoutes()->getByName($name)->gatherMiddleware())
        ->contains(RetireLegacyInvoicing::class.':readonly');

    foreach (['invoices.create', 'invoices.store', 'invoices.edit', 'invoices.update', 'invoices.destroy', 'invoices.send'] as $name) {
        expect($guarded($name))->toBeTrue("{$name} should be read-only");
    }
    foreach (['invoices.index', 'invoices.show', 'invoices.preview'] as $name) {
        expect($guarded($name))->toBeFalse("{$name} should stay open");
    }
});

test('the read-only guard sends people back with a pointer to Receivables', function () {
    $middleware = new RetireLegacyInvoicing;
    $next = fn () => response('reached');

    $get = $middleware->handle(Request::create('/invoices/create', 'GET'), $next, 'readonly');
    expect($get->isRedirect(route('invoices.index')))->toBeTrue()
        ->and(session('error'))->toContain('Finance → Receivables');

    $json = Request::create('/invoices', 'POST');
    $json->headers->set('Accept', 'application/json');
    expect($middleware->handle($json, $next, 'readonly')->getStatusCode())->toBe(410);
});

test('the old online payment pages for project invoices are gone', function () {
    $this->get('/invoices/payment/sample-token')->assertStatus(410);
    $this->post('/invoices/payment/sample-token')->assertStatus(410);
    $this->post('/stripe/invoice-payment', ['invoice_token' => 'sample-token'])->assertStatus(410);
});
