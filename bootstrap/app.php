<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ShareGlobalSettings;
use App\Http\Middleware\CheckInstallation;
use App\Http\Middleware\DemoModeMiddleware;
use App\Http\Middleware\PreventWebResponseCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance']);

        $middleware->prepend(\App\Http\Middleware\TrustProxies::class);

        $middleware->web(append: [
            CheckInstallation::class,
            HandleAppearance::class,
            ShareGlobalSettings::class,
            \App\Http\Middleware\EnsureTwoFactor::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            DemoModeMiddleware::class,
            PreventWebResponseCaching::class,
        ]);

        // routes/api.php holds the JSON endpoints the app's own pages call
        // (media library, notifications, assistant ...). They are reached
        // from the signed-in browser, so they need the login session and
        // CSRF protection, but not the Inertia page middleware.
        $middleware->api(prepend: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);

        $middleware->alias([
            'erp.company' => \App\Modules\Core\Http\Middleware\ResolveActiveCompany::class,
            'erp.permission' => \App\Modules\Core\Http\Middleware\RequireErpPermission::class,
            'erp.module' => \App\Modules\Core\Http\Middleware\RequireErpModulePermission::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'permissions' => \App\Http\Middleware\CheckMultiplePermissions::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'landing.enabled' => \App\Http\Middleware\CheckLandingPageEnabled::class,
            'verified' => App\Http\Middleware\EnsureEmailIsVerified::class,
            'plan.access' => \App\Http\Middleware\CheckPlanAccess::class,
            'plan.limits' => \App\Http\Middleware\CheckPlanLimits::class,
            'saas.only' => \App\Http\Middleware\SaasOnly::class,
        ]);

        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Modules\Core\Http\Middleware\ResolveActiveCompany::class,
        );

        $middleware->validateCsrfTokens(
        except: [
            'install/*',
            'update/*',
            'cashfree/create-session',
            'cashfree/webhook',
            'webhooks/omniflex',
            'iclock/*',
            'ozow/create-payment',
            'payments/easebuzz/success',
            'payments/easebuzz/invoice-success',
            'payments/ozow/invoice-success',
            'payments/aamarpay/success',
            'payments/aamarpay/callback',
            'aamarpay/create-invoice-payment',
            'aamarpay/invoice/success',
            'aamarpay/invoice/success/*',
            'aamarpay/invoice/callback',
            'midtrans/invoice/success/*',
            'midtrans/invoice/callback',
            'yookassa/invoice/success/*',
            'yookassa/invoice/callback',
            'paiement/invoice/success/*',
            'paiement/invoice/callback-link',
            'cinetpay/invoice/success/*',
            'cinetpay/invoice/callback-link',
            'payhere/invoice/success/*',
            'payhere/invoice/callback-link',
            'payments/tap/success',
            'payments/tap/callback',
            'payments/benefit/success',
            'payments/benefit/callback',
            'payments/paytabs/callback',
            'payments/iyzipay/success',
            'payments/iyzipay/callback',
            'iyzipay/invoice/success',
            'iyzipay/invoice/callback',
            'khalti/invoice-payment/*',
            'khalti/invoice/success/*',
            'easebuzz/invoice-payment/*',
            'easebuzz/invoice/success/*',
            'api/media/batch'
            ],
        );

    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Keep every unexpected error (not 404s, validation or sign-in) and email
        // new ones (config/monitoring.php); the log still gets it as before.
        $exceptions->report(function (Throwable $e) {
            app(\App\Services\Monitoring\ErrorRecorder::class)->record($e);
        });
    })->create();
