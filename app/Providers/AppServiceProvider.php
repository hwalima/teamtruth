<?php

namespace App\Providers;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\DataImport\Console\OdooImportCommand;
use App\Modules\Invoicing\Services\FiscalDeviceInterface;
use App\Modules\Invoicing\Services\NullFiscalDevice;
use App\Modules\Requisitions\Services\RequisitionTypeService;
use App\Observers\PlanObserver;
use App\Observers\UserObserver;
use App\Observers\WorkspaceObserver;
use App\Services\DynamicStorageService;
use App\Services\StorageConfigService;
use App\Services\WebhookService;
use App\Support\GlobalPermissions;
use App\Support\Inertia\TwoDecimalResponseFactory;
use App\Support\Queue\CompanyAwareQueue;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\ResponseFactory;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WebhookService::class);
        // Pages show amounts with two decimal places (see TwoDecimalResponse).
        $this->app->singleton(ResponseFactory::class, TwoDecimalResponseFactory::class);
        $this->app->scoped(CompanyContext::class);
        $this->app->scoped(RequisitionTypeService::class);
        $this->app->bind(FiscalDeviceInterface::class, NullFiscalDevice::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Notes, Google Meetings and the Media Library are open to every signed-in user.
        Gate::before(
            fn ($user, string $ability) => GlobalPermissions::grants($ability) ? true : null
        );

        $this->loadMigrationsFrom(app_path('Modules/Core/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Inventory/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Requisitions/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Purchase/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Accounting/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Invoicing/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Sales/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Hrm/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/DataImport/Database/Migrations'));
        $this->loadMigrationsFrom(app_path('Modules/Banking/Database/Migrations'));
        if ($this->app->runningInConsole()) {
            $this->commands([OdooImportCommand::class]);
        }

        // Background jobs run inside the company that queued them.
        CompanyAwareQueue::register();

        // Register the UserObserver
        User::observe(UserObserver::class);

        // Register the PlanObserver
        Plan::observe(PlanObserver::class);

        // Register the WorkspaceObserver
        Workspace::observe(WorkspaceObserver::class);

        // Configure dynamic storage disks
        try {
            DynamicStorageService::configureDynamicDisks();
        } catch (\Exception $e) {
            // Silently fail during migrations or when database is not ready
        }

        // Override Spatie media-library max_file_size dynamically from DB settings
        // This runs after auth is resolved (on actual HTTP requests)
        $this->app['events']->listen('Illuminate\Auth\Events\Authenticated', function () {
            try {
                $config = StorageConfigService::getStorageConfig();
                $maxBytes = ($config['max_file_size_mb'] ?? 2) * 1024 * 1024;
                config(['media-library.max_file_size' => $maxBytes]);
            } catch (\Exception $e) {
                // Silently fail
            }
        });

        // Configure rate limiters for login and password reset
        // Uses email+IP for login, IP for password reset - works correctly behind proxies
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by($request->input('email').'|'.$request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(3)
                ->by($request->ip());
        });
    }
}
