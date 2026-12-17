<?php

use App\Http\Controllers\AamarpayPaymentController;
use App\Http\Controllers\AuthorizeNetPaymentController;
use App\Http\Controllers\BankPaymentController;
use App\Http\Controllers\BenefitPaymentController;
use App\Http\Controllers\BudgetCategoryController;
use App\Http\Controllers\BudgetDashboardController;
use App\Http\Controllers\BudgetRevisionController;
use App\Http\Controllers\BugAttachmentController;
use App\Http\Controllers\BugCommentController;
use App\Http\Controllers\BugController;
use App\Http\Controllers\BugStatusController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CashfreeController;
use App\Http\Controllers\ChatGptController;
use App\Http\Controllers\CinetPayPaymentController;
use App\Http\Controllers\CoinGatePaymentController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractTypeController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\CustomerReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EasebuzzPaymentController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\ExpenseApprovalController;
use App\Http\Controllers\ExpenseManagementController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\ExpenseReportController;
use App\Http\Controllers\ExpenseWorkflowController;
use App\Http\Controllers\ExportImportController;
use App\Http\Controllers\FedaPayPaymentController;
use App\Http\Controllers\FlutterwavePaymentController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\GoogleMeetingController;
use App\Http\Controllers\IctTicketController;
use App\Http\Controllers\ImpersonateController;
use App\Http\Controllers\InAppNotificationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\InvoicePreviewController;
use App\Http\Controllers\IyzipayPaymentController;
use App\Http\Controllers\KhaltiPaymentController;
use App\Http\Controllers\LandingPage\CustomPageController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\MercadoPagoController;
use App\Http\Controllers\MidtransPaymentController;
use App\Http\Controllers\MolliePaymentController;
use App\Http\Controllers\MzitshwaController;
use App\Http\Controllers\NepalstePaymentController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NotificationTemplateController;
use App\Http\Controllers\OzowPaymentController;
use App\Http\Controllers\PaiementPaymentController;
use App\Http\Controllers\PayfastPaymentController;
use App\Http\Controllers\PayHerePaymentController;
use App\Http\Controllers\PayPalPaymentController;
use App\Http\Controllers\PaystackPaymentController;
use App\Http\Controllers\PayTabsPaymentController;
use App\Http\Controllers\PayTRPaymentController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PlanOrderController;
use App\Http\Controllers\PlanRequestController;
use App\Http\Controllers\ProjectAttachmentController;
use App\Http\Controllers\ProjectBudgetController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectExpenseController;
use App\Http\Controllers\ProjectInvitationController;
use App\Http\Controllers\ProjectMilestoneController;
use App\Http\Controllers\ProjectNoteController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\RazorpayController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\Settings\GoogleMeetSettingsController;
use App\Http\Controllers\Settings\ZoomSettingsController;
use App\Http\Controllers\SkrillPaymentController;
use App\Http\Controllers\StripePaymentController;
use App\Http\Controllers\TapPaymentController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Controllers\TaskChecklistController;
use App\Http\Controllers\TaskCommentController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskStageController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\TimerController;
use App\Http\Controllers\TimesheetApprovalController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\TimesheetEntryController;
use App\Http\Controllers\TimesheetReportController;
use App\Http\Controllers\TodoAttachmentController;
use App\Http\Controllers\TodoCommentController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\ToyyibPayPaymentController;
use App\Http\Controllers\TranslationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkloadController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceInvitationController;
use App\Http\Controllers\XenditPaymentController;
use App\Http\Controllers\YooKassaPaymentController;
use App\Http\Controllers\ZoomMeetingController;
use App\Http\Middleware\RetireLegacyInvoicing;
use App\Http\Middleware\VerifyCsrfToken;
use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\Accounting\Http\Controllers\AccountingReportExportController;
use App\Modules\Accounting\Http\Controllers\CreditorController;
use App\Modules\Accounting\Http\Controllers\FinancialReportController;
use App\Modules\Accounting\Http\Controllers\FixedAssetController;
use App\Modules\Accounting\Http\Controllers\JournalEntryController;
use App\Modules\Accounting\Http\Controllers\ProjectFinanceController;
use App\Modules\Banking\Http\Controllers\BankingController;
use App\Modules\Banking\Http\Controllers\BankingDashboardController;
use App\Modules\Banking\Http\Controllers\BankingSmsController;
use App\Modules\Banking\Http\Controllers\FundRequestController;
use App\Modules\Banking\Http\Controllers\OmniflexWebhookController;
use App\Modules\Banking\Http\Controllers\StatementExportController;
use App\Modules\Banking\Http\Controllers\StatementImportController;
use App\Modules\Core\Http\Controllers\ApprovalController;
use App\Modules\Core\Http\Controllers\ApprovalWorkflowController;
use App\Modules\Core\Http\Controllers\CompanyBrandingController;
use App\Modules\Core\Http\Controllers\CompanyErpRoleController;
use App\Modules\Core\Http\Controllers\CompanyMemberController;
use App\Modules\Core\Http\Controllers\CompanySignatoryController;
use App\Modules\Core\Http\Controllers\DecisionDeskController;
use App\Modules\Core\Http\Controllers\ErpDashboardController;
use App\Modules\Core\Http\Controllers\ExchangeRateController;
use App\Modules\Core\Http\Controllers\StartController;
use App\Modules\DataImport\Http\Controllers\DataImportController;
use App\Modules\DataImport\Http\Controllers\RecordCleanupController;
use App\Modules\Hrm\Http\Controllers\AttendanceController;
use App\Modules\Hrm\Http\Controllers\ContractTemplateController;
use App\Modules\Hrm\Http\Controllers\CostCenterController;
use App\Modules\Hrm\Http\Controllers\DepartmentController;
use App\Modules\Hrm\Http\Controllers\DisciplinaryCaseController;
use App\Modules\Hrm\Http\Controllers\EmployeeController;
use App\Modules\Hrm\Http\Controllers\EmployeeExportController;
use App\Modules\Hrm\Http\Controllers\GradeController;
use App\Modules\Hrm\Http\Controllers\IclockController;
use App\Modules\Hrm\Http\Controllers\JobDescriptionController;
use App\Modules\Hrm\Http\Controllers\LeaveBalanceController;
use App\Modules\Hrm\Http\Controllers\LeaveCalendarController;
use App\Modules\Hrm\Http\Controllers\LeaveRequestController;
use App\Modules\Hrm\Http\Controllers\LeaveTypeController;
use App\Modules\Hrm\Http\Controllers\PayrollController;
use App\Modules\Hrm\Http\Controllers\PositionController;
use App\Modules\Hrm\Http\Controllers\PublicHolidayController;
use App\Modules\Hrm\Http\Controllers\SelfServiceController;
use App\Modules\Hrm\Http\Controllers\TimesheetController as HrmTimesheetController;
use App\Modules\Hrm\Http\Controllers\WageController;
use App\Modules\Inventory\Http\Controllers\InventoryProductController;
use App\Modules\Inventory\Http\Controllers\InventoryProductImportExportController;
use App\Modules\Inventory\Http\Controllers\InventorySetupController;
use App\Modules\Inventory\Http\Controllers\StockMovementController;
use App\Modules\Inventory\Http\Controllers\StockReportExportController;
use App\Modules\Inventory\Http\Controllers\StockValuationController;
use App\Modules\Invoicing\Http\Controllers\BillingController;
use App\Modules\Invoicing\Http\Controllers\CreditNoteController;
use App\Modules\Invoicing\Http\Controllers\CustomerController;
use App\Modules\Invoicing\Http\Controllers\CustomerStatementController;
use App\Modules\Invoicing\Http\Controllers\InvoicingController;
use App\Modules\Invoicing\Http\Controllers\PaymentTermController;
use App\Modules\Invoicing\Http\Controllers\RecurringInvoiceController;
use App\Modules\Purchase\Http\Controllers\PurchaseController;
use App\Modules\Purchase\Http\Controllers\PurchaseOrderDocumentController;
use App\Modules\Purchase\Http\Controllers\VendorController;
use App\Modules\Requisitions\Http\Controllers\RequisitionController;
use App\Modules\Requisitions\Http\Controllers\RequisitionReportExportController;
use App\Modules\Requisitions\Http\Controllers\RequisitionTypeController;
use App\Modules\Sales\Http\Controllers\LeadController;
use App\Modules\Sales\Http\Controllers\OpportunityController;
use App\Modules\Sales\Http\Controllers\QuotationController;
use App\Modules\Sales\Http\Controllers\SalesController;
use App\Modules\Sales\Http\Controllers\SalesOrderController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth', 'verified'])->get('start', StartController::class)->name('start');

Route::middleware(['auth', 'verified'])->prefix('erp')->name('erp.')->group(function () {
    Route::get('companies', [App\Modules\Core\Http\Controllers\CompanyController::class, 'index'])
        ->name('companies.index');
    Route::post('companies', [App\Modules\Core\Http\Controllers\CompanyController::class, 'store'])
        ->middleware('permission:erp.company.create')
        ->name('companies.store');
    Route::post('companies/{company}/switch', [App\Modules\Core\Http\Controllers\CompanyController::class, 'switch'])
        ->name('companies.switch');

    Route::middleware('erp.company')->group(function () {
        Route::get('companies/members', [CompanyMemberController::class, 'index'])
            ->middleware('erp.permission:erp.members.manage')
            ->name('companies.members.index');
        Route::post('companies/members', [CompanyMemberController::class, 'store'])
            ->middleware('erp.permission:erp.members.manage')
            ->name('companies.members.store');
        Route::patch('companies/members/{user}/role', [CompanyMemberController::class, 'updateRole'])
            ->middleware('erp.permission:erp.members.manage')
            ->name('companies.members.role.update');
        Route::post('companies/members/{user}/employee', [CompanyMemberController::class, 'makeEmployee'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('companies.members.employee');
        Route::delete('companies/members/{user}', [CompanyMemberController::class, 'deactivate'])
            ->middleware('erp.permission:erp.members.manage')
            ->name('companies.members.deactivate');
        Route::get('settings/requisition-types', [RequisitionTypeController::class, 'index'])
            ->middleware('erp.permission:erp.requisitions.manage')
            ->name('settings.requisition-types.index');
        Route::post('settings/requisition-types', [RequisitionTypeController::class, 'store'])
            ->middleware('erp.permission:erp.requisitions.manage')
            ->name('settings.requisition-types.store');
        Route::put('settings/requisition-types/{type}', [RequisitionTypeController::class, 'update'])
            ->middleware('erp.permission:erp.requisitions.manage')
            ->name('settings.requisition-types.update');
        Route::delete('settings/requisition-types/{type}', [RequisitionTypeController::class, 'destroy'])
            ->middleware('erp.permission:erp.requisitions.manage')
            ->name('settings.requisition-types.destroy');
        Route::get('settings/roles', [CompanyErpRoleController::class, 'index'])
            ->middleware('erp.permission:erp.roles.manage')
            ->name('settings.roles.index');
        Route::post('settings/roles', [CompanyErpRoleController::class, 'store'])
            ->middleware('erp.permission:erp.roles.manage')
            ->name('settings.roles.store');
        Route::patch('settings/roles/{role}', [CompanyErpRoleController::class, 'update'])
            ->middleware('erp.permission:erp.roles.manage')
            ->name('settings.roles.update');

        Route::get('requisitions', [RequisitionController::class, 'index'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.index');
        Route::get('requisitions/export/{format}', [RequisitionController::class, 'export'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.export');
        Route::get('requisitions/create', [RequisitionController::class, 'create'])
            ->middleware('erp.permission:erp.requisitions.create')
            ->name('requisitions.create');
        Route::post('requisitions', [RequisitionController::class, 'store'])
            ->middleware('erp.permission:erp.requisitions.create')
            ->name('requisitions.store');
        // Edit, update and attachments are also open to approvers in the chain; the requisition checks who may.
        Route::get('requisitions/{requisition}/edit', [RequisitionController::class, 'edit'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.edit');
        Route::put('requisitions/{requisition}', [RequisitionController::class, 'update'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.update');
        Route::delete('requisitions/{requisition}', [RequisitionController::class, 'destroy'])
            ->middleware('erp.permission:erp.requisitions.create')
            ->name('requisitions.destroy');
        Route::post('requisitions/{requisition}/submit', [RequisitionController::class, 'submit'])
            ->middleware('erp.permission:erp.requisitions.create')
            ->name('requisitions.submit');
        Route::post('requisitions/{requisition}/cancel', [RequisitionController::class, 'cancel'])
            ->middleware('erp.permission:erp.requisitions.create')
            ->name('requisitions.cancel');
        Route::post('requisitions/{requisition}/attachments', [RequisitionController::class, 'upload'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.attachments.store');
        Route::get('requisitions/{requisition}/attachments/{attachment}', [RequisitionController::class, 'download'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.attachments.download');
        Route::get('requisitions/{requisition}/pdf', [RequisitionController::class, 'downloadPdf'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.pdf');
        Route::get('requisitions/{requisition}', [RequisitionController::class, 'show'])
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.show');
        Route::get('requisitions/reports/{report}/{format}', RequisitionReportExportController::class)
            ->middleware('erp.permission:erp.requisitions.view')
            ->name('requisitions.reports.export');

        Route::get('inventory/setup', [InventorySetupController::class, 'index'])
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.setup');
        Route::post('inventory/units', [InventorySetupController::class, 'storeUnit'])
            ->middleware('erp.permission:erp.inventory.manage')
            ->name('inventory.units.store');
        Route::post('inventory/categories', [InventorySetupController::class, 'storeCategory'])
            ->middleware('erp.permission:erp.inventory.manage')
            ->name('inventory.categories.store');
        Route::get('inventory/products', [InventoryProductController::class, 'index'])
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.products.index');
        Route::get('inventory/products/create', [InventoryProductController::class, 'create'])
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.create');
        Route::get('inventory/products/pdf', [InventoryProductController::class, 'pdf'])
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.products.pdf');
        Route::post('inventory/products', [InventoryProductController::class, 'store'])
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.store');
        Route::get('inventory/products/{product}', [InventoryProductController::class, 'show'])
            ->whereNumber('product')
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.products.show');
        Route::get('inventory/products/{product}/edit', [InventoryProductController::class, 'edit'])
            ->whereNumber('product')
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.edit');
        Route::put('inventory/products/{product}', [InventoryProductController::class, 'update'])
            ->whereNumber('product')
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.update');
        Route::delete('inventory/products/{product}', [InventoryProductController::class, 'destroy'])
            ->whereNumber('product')
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.destroy');
        Route::post('inventory/warehouses', [InventorySetupController::class, 'storeWarehouse'])
            ->middleware('erp.permission:erp.inventory.manage')
            ->name('inventory.warehouses.store');
        Route::post('inventory/locations', [InventorySetupController::class, 'storeLocation'])
            ->middleware('erp.permission:erp.inventory.manage')
            ->name('inventory.locations.store');
        foreach (['units' => ['unit', 'Unit'], 'categories' => ['category', 'Category'], 'warehouses' => ['warehouse', 'Warehouse'], 'locations' => ['location', 'Location']] as $path => [$parameter, $model]) {
            Route::put("inventory/{$path}/{{$parameter}}", [InventorySetupController::class, "update{$model}"])
                ->whereNumber($parameter)
                ->middleware('erp.permission:erp.inventory.manage')
                ->name("inventory.{$path}.update");
            Route::delete("inventory/{$path}/{{$parameter}}", [InventorySetupController::class, "destroy{$model}"])
                ->whereNumber($parameter)
                ->middleware('erp.permission:erp.inventory.manage')
                ->name("inventory.{$path}.destroy");
        }
        Route::get('inventory/stock', [StockMovementController::class, 'index'])
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.stock.index');
        Route::get('inventory/stock/reports/{report}/{format}', StockReportExportController::class)
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.stock.reports.export');
        Route::post('inventory/stock/movements', [StockMovementController::class, 'store'])
            ->middleware('erp.permission:erp.stock.manage')
            ->name('inventory.stock.movements.store');
        Route::get('inventory/valuation', [StockValuationController::class, 'index'])
            ->middleware('erp.permission:erp.inventory.view|erp.accounting.view')
            ->name('inventory.valuation');
        Route::post('inventory/valuation/post', [StockValuationController::class, 'postPending'])
            ->middleware('erp.permission:erp.stock.manage')
            ->name('inventory.valuation.post');

        Route::get('data-import/cleanup', [RecordCleanupController::class, 'index'])
            ->name('data-import.cleanup');
        Route::post('data-import/cleanup/merge', [RecordCleanupController::class, 'merge'])
            ->middleware('throttle:30,1')
            ->name('data-import.cleanup.merge');
        Route::get('data-import', [DataImportController::class, 'index'])
            ->name('data-import.index');
        Route::post('data-import', [DataImportController::class, 'store'])
            ->name('data-import.store');
        Route::get('data-import/{import}', [DataImportController::class, 'show'])
            ->name('data-import.show');
        Route::post('data-import/{import}/preview', [DataImportController::class, 'preview'])
            ->name('data-import.preview');
        Route::post('data-import/{import}/commit', [DataImportController::class, 'commit'])
            ->name('data-import.commit');
        Route::post('data-import/{import}/undo', [DataImportController::class, 'undo'])
            ->name('data-import.undo');
        Route::get('data-import/{import}/download', [DataImportController::class, 'download'])
            ->name('data-import.download');

        // Banking spans the group: each account is checked against the user's banking access in its own company.
        Route::prefix('banking')->name('banking.')->group(function () {
            $banking = BankingController::class;
            $imports = StatementImportController::class;

            // Fund requests reach across companies: each request is checked in
            // its own paying and receiving companies, not the active one.
            $funds = FundRequestController::class;
            Route::get('dashboard', BankingDashboardController::class)->name('dashboard');

            // SMS alerts: who gets a text when money moves, and the texts sent.
            Route::middleware('erp.permission:erp.banking.alerts')->controller(BankingSmsController::class)->group(function () {
                Route::get('sms-alerts', 'index')->name('sms.index');
                Route::post('sms-alerts', 'store')->name('sms.store');
                Route::put('sms-alerts/settings', 'settings')->name('sms.settings');
                Route::put('sms-alerts/{recipient}', 'update')->name('sms.update');
                Route::delete('sms-alerts/{recipient}', 'destroy')->name('sms.destroy');
                Route::post('sms-alerts/{recipient}/test', 'test')->name('sms.test');
            });
            Route::get('fund-requests', [$funds, 'index'])->name('fund-requests.index');
            Route::get('fund-requests/register.pdf', [$funds, 'registerPdf'])->name('fund-requests.register');
            Route::post('fund-requests', [$funds, 'store'])->name('fund-requests.store');
            Route::get('fund-requests/{fundRequest}', [$funds, 'show'])->name('fund-requests.show');
            Route::get('fund-requests/{fundRequest}/pdf', [$funds, 'pdf'])->name('fund-requests.pdf');
            Route::post('fund-requests/{fundRequest}/approve', [$funds, 'approve'])->name('fund-requests.approve');
            Route::post('fund-requests/{fundRequest}/reject', [$funds, 'reject'])->name('fund-requests.reject');
            Route::post('fund-requests/{fundRequest}/cancel', [$funds, 'cancel'])->name('fund-requests.cancel');
            Route::post('fund-requests/{fundRequest}/transfer', [$funds, 'execute'])->name('fund-requests.transfer');

            Route::middleware('erp.permission:erp.banking.view')->group(function () use ($banking) {
                Route::get('/', [$banking, 'index'])->name('index');
                Route::get('accounts/{account}', [$banking, 'show'])->name('accounts.show');
                Route::get('accounts/{account}/statement/{format}', StatementExportController::class)
                    ->whereIn('format', ['pdf', 'xlsx'])
                    ->name('accounts.statement');
            });

            // Day-to-day: record lines, move funds, bring statements into existing accounts.
            Route::middleware('erp.permission:erp.banking.manage')->group(function () use ($banking, $imports) {
                Route::post('accounts/{account}/transactions', [$banking, 'storeTransaction'])->name('transactions.store');
                Route::post('transfers', [$banking, 'storeTransfer'])->name('transfers.store');

                Route::get('imports', [$imports, 'index'])->name('imports.index');
                Route::post('imports', [$imports, 'store'])->name('imports.store');
                Route::get('imports/{import}', [$imports, 'show'])->name('imports.show');
                Route::post('imports/{import}/commit', [$imports, 'commit'])->name('imports.commit');
            });

            // Opening, changing and deleting the accounts themselves.
            Route::middleware('erp.permission:erp.banking.accounts')->group(function () use ($banking) {
                Route::post('accounts', [$banking, 'storeAccount'])->name('accounts.store');
                Route::put('accounts/{account}', [$banking, 'updateAccount'])->name('accounts.update');
                Route::delete('accounts/{account}', [$banking, 'destroyAccount'])->name('accounts.destroy');
            });

            // Changing what is already on a statement.
            Route::middleware('erp.permission:erp.banking.correct')->group(function () use ($banking, $imports) {
                Route::put('transactions/{transaction}', [$banking, 'updateTransaction'])->name('transactions.update');
                Route::delete('transactions/{transaction}', [$banking, 'destroyTransaction'])->name('transactions.destroy');
                Route::put('transfers/{transfer}', [$banking, 'updateTransfer'])->name('transfers.update');
                Route::delete('transfers/{transfer}', [$banking, 'destroyTransfer'])->name('transfers.destroy');
                Route::post('imports/{import}/undo', [$imports, 'undo'])->name('imports.undo');
            });
        });

        Route::get('inventory/products/export', [InventoryProductImportExportController::class, 'export'])
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.products.export');
        Route::get('inventory/products/template', [InventoryProductImportExportController::class, 'downloadTemplate'])
            ->middleware('erp.permission:erp.inventory.view')
            ->name('inventory.products.template');
        Route::post('inventory/products/import', [InventoryProductImportExportController::class, 'import'])
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.import');
        Route::post('inventory/products/import/preview', [InventoryProductImportExportController::class, 'previewImport'])
            ->middleware('erp.permission:erp.inventory.products.manage')
            ->name('inventory.products.import.preview');

        Route::get('purchase', [PurchaseController::class, 'index'])
            ->middleware('erp.permission:erp.purchase.view')
            ->name('purchase.index');
        Route::get('purchase/vendors', [VendorController::class, 'index'])
            ->middleware('erp.permission:erp.purchase.view')
            ->name('purchase.vendors.index');
        Route::get('purchase/vendors/export.pdf', [VendorController::class, 'pdf'])
            ->middleware('erp.permission:erp.purchase.view')
            ->name('purchase.vendors.pdf');
        Route::get('purchase/vendors/export.xlsx', [VendorController::class, 'excel'])
            ->middleware('erp.permission:erp.purchase.view')
            ->name('purchase.vendors.excel');
        Route::post('purchase/vendors', [VendorController::class, 'store'])
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.vendors.store');
        Route::get('purchase/vendors/{vendor}', [VendorController::class, 'show'])
            ->whereNumber('vendor')
            ->middleware('erp.permission:erp.purchase.view')
            ->name('purchase.vendors.show');
        Route::put('purchase/vendors/{vendor}', [VendorController::class, 'update'])
            ->whereNumber('vendor')
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.vendors.update');
        Route::post('purchase/vendors/{vendor}/toggle', [VendorController::class, 'toggle'])
            ->whereNumber('vendor')
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.vendors.toggle');
        Route::delete('purchase/vendors/{vendor}', [VendorController::class, 'destroy'])
            ->whereNumber('vendor')
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.vendors.destroy');
        Route::post('purchase/rfqs', [PurchaseController::class, 'storeRfq'])
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.rfqs.store');
        Route::post('purchase/requisitions/{requisition}/rfq', [PurchaseController::class, 'convertRequisitionToRfq'])
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.requisitions.rfqs.store');
        Route::post('purchase/requisitions/{requisition}/issue-stock', [PurchaseController::class, 'issueStoreRequisition'])
            ->middleware('erp.permission:erp.stock.manage')
            ->name('purchase.requisitions.issue-stock');
        Route::post('purchase/rfqs/{rfq}/quotations', [PurchaseController::class, 'storeQuotation'])
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.rfqs.quotations.store');
        Route::post('purchase/quotations/{quotation}/orders', [PurchaseController::class, 'createOrder'])
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.quotations.orders.store');
        Route::get('purchase/orders/{order}/pdf', [PurchaseOrderDocumentController::class, 'pdf'])
            ->middleware('erp.permission:erp.purchase.view')
            ->name('purchase.orders.pdf');
        Route::post('purchase/orders/{order}/send', [PurchaseOrderDocumentController::class, 'send'])
            ->middleware(['erp.permission:erp.purchase.manage', 'throttle:20,1'])
            ->name('purchase.orders.send');
        Route::post('purchase/orders/{order}/lines/{line}/receipts', [PurchaseController::class, 'receive'])
            ->middleware('erp.permission:erp.purchase.manage')
            ->name('purchase.orders.receive');
        Route::get('purchase/orders/{order}/receipts/{receipt}/bill', [PurchaseController::class, 'createBill'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.orders.bills.create');
        Route::post('purchase/orders/{order}/receipts/{receipt}/bill', [PurchaseController::class, 'storeBill'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.orders.bills.store');
        Route::post('purchase/bills/{bill}/submit', [PurchaseController::class, 'submitBill'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.bills.submit');
        Route::post('purchase/bills/{bill}/post', [PurchaseController::class, 'postBill'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.bills.post');
        Route::post('purchase/blanket-orders', [PurchaseController::class, 'storeBlanketOrder'])
            ->middleware('erp.permission:erp.purchase.manage')->name('purchase.blanket-orders.store');
        Route::post('purchase/blanket-orders/{blanketOrder}/orders', [PurchaseController::class, 'createOrderFromBlanket'])
            ->middleware('erp.permission:erp.purchase.manage')->name('purchase.blanket-orders.orders.store');
        Route::post('purchase/landed-costs', [PurchaseController::class, 'storeLandedCost'])
            ->middleware('erp.permission:erp.purchase.manage')->name('purchase.landed-costs.store');
        Route::post('purchase/returns', [PurchaseController::class, 'storeReturn'])
            ->middleware('erp.permission:erp.purchase.manage')->name('purchase.returns.store');
        Route::post('purchase/vendors/evaluations/refresh', [PurchaseController::class, 'refreshVendorEvaluation'])
            ->middleware('erp.permission:erp.purchase.manage')->name('purchase.vendors.evaluations.refresh');
        Route::post('purchase/vendors/price-lists', [PurchaseController::class, 'storeVendorPriceList'])
            ->middleware('erp.permission:erp.purchase.manage')->name('purchase.vendors.price-lists.store');
        Route::get('purchase/payments/create', [PurchaseController::class, 'createPayment'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.payments.create');
        Route::post('purchase/payments', [PurchaseController::class, 'storePayment'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.payments.store');
        Route::post('purchase/payments/{payment}/post', [PurchaseController::class, 'postPayment'])
            ->middleware('erp.permission:erp.purchase.bills')
            ->name('purchase.payments.post');

        // Creditors: everyone the company owes, with payments and instalment plans.
        // Viewing needs accounting view; changes need accounting manage (checked in the controller).
        Route::prefix('accounting/creditors')->name('accounting.creditors.')->middleware('erp.permission:erp.accounting.view')->group(function () {
            Route::get('/', [CreditorController::class, 'index'])->name('index');
            Route::get('export/{format}', [CreditorController::class, 'export'])->whereIn('format', ['pdf', 'xlsx'])->name('export');
            Route::post('/', [CreditorController::class, 'store'])->name('store');
            Route::get('import', [CreditorController::class, 'import'])->name('import');
            Route::post('import', [CreditorController::class, 'upload'])->name('import.upload');
            Route::post('import/confirm', [CreditorController::class, 'confirm'])->name('import.confirm');
            Route::delete('import', [CreditorController::class, 'cancel'])->name('import.cancel');
            Route::put('entries/{entry}', [CreditorController::class, 'updateEntry'])->name('entries.update');
            Route::delete('entries/{entry}', [CreditorController::class, 'destroyEntry'])->name('entries.destroy');
            Route::get('{creditor}', [CreditorController::class, 'show'])->whereNumber('creditor')->name('show');
            Route::put('{creditor}', [CreditorController::class, 'update'])->whereNumber('creditor')->name('update');
            Route::delete('{creditor}', [CreditorController::class, 'destroy'])->whereNumber('creditor')->name('destroy');
            Route::get('{creditor}/statement/{format}', [CreditorController::class, 'statementExport'])->whereNumber('creditor')->whereIn('format', ['pdf', 'xlsx'])->name('statement');
            Route::post('{creditor}/entries', [CreditorController::class, 'storeEntry'])->whereNumber('creditor')->name('entries.store');
            Route::put('{creditor}/plan', [CreditorController::class, 'savePlan'])->whereNumber('creditor')->name('plan');
        });

        Route::get('accounting', [AccountingController::class, 'index'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.index');
        Route::get('accounting/financial-reports', [FinancialReportController::class, 'index'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.financial-reports.index');
        Route::get('accounting/financial-reports/{report}/{format}', [FinancialReportController::class, 'export'])
            ->middleware('erp.permission:erp.accounting.view')
            ->whereIn('report', ['balance-sheet', 'cash-flow', 'aged-receivables', 'aged-payables'])
            ->whereIn('format', ['csv', 'pdf'])
            ->name('accounting.financial-reports.export');
        Route::get('accounting/projects', [ProjectFinanceController::class, 'index'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.projects.index');
        Route::get('accounting/projects/{project}', [ProjectFinanceController::class, 'show'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.projects.show');
        Route::put('accounting/projects/{project}/budget', [ProjectFinanceController::class, 'saveBudget'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.projects.budget');
        Route::post('accounting/projects/{project}/bill', [ProjectFinanceController::class, 'bill'])
            ->middleware('erp.permission:erp.invoicing.manage')
            ->name('accounting.projects.bill');
        Route::get('accounting/assets', [FixedAssetController::class, 'index'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.assets.index');
        Route::post('accounting/assets', [FixedAssetController::class, 'store'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.assets.store');
        Route::get('accounting/assets/export', [FixedAssetController::class, 'export'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.assets.export');
        Route::get('accounting/assets/{asset}', [FixedAssetController::class, 'show'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.assets.show');
        Route::put('accounting/assets/{asset}', [FixedAssetController::class, 'update'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.assets.update');
        Route::post('accounting/assets/{asset}/dispose', [FixedAssetController::class, 'dispose'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.assets.dispose');
        Route::get('accounting/asset-categories', [FixedAssetController::class, 'categories'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.asset-categories.index');
        Route::post('accounting/asset-categories', [FixedAssetController::class, 'storeCategory'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.asset-categories.store');
        Route::put('accounting/asset-categories/{category}', [FixedAssetController::class, 'updateCategory'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.asset-categories.update');
        Route::get('accounting/depreciation', [FixedAssetController::class, 'depreciation'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.depreciation.index');
        Route::post('accounting/depreciation', [FixedAssetController::class, 'runDepreciation'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.depreciation.run');
        Route::delete('accounting/depreciation/{run}', [FixedAssetController::class, 'undoDepreciation'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.depreciation.undo');
        Route::get('accounting/reports/{report}/{format}', AccountingReportExportController::class)
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.reports.export');
        Route::get('accounting/entries', [JournalEntryController::class, 'index'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.entries.index');
        Route::get('accounting/entries/export/{format}', [JournalEntryController::class, 'export'])
            ->whereIn('format', ['pdf', 'xlsx'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.entries.export');
        Route::get('accounting/entries/create', [JournalEntryController::class, 'create'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.entries.create');
        Route::get('accounting/entries/{entry}', [JournalEntryController::class, 'show'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.entries.show');
        Route::get('accounting/accounts', [AccountController::class, 'index'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.accounts.index');
        Route::get('accounting/accounts/export/{format}', [AccountController::class, 'export'])
            ->whereIn('format', ['pdf', 'xlsx'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.accounts.export');
        Route::get('accounting/accounts/create', [AccountController::class, 'create'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.accounts.create');
        Route::get('accounting/accounts/{account}', [AccountController::class, 'show'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.accounts.show');
        Route::get('accounting/accounts/{account}/edit', [AccountController::class, 'edit'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.accounts.edit');
        Route::put('accounting/accounts/{account}', [AccountController::class, 'update'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.accounts.update');
        Route::post('accounting/accounts/{account}/toggle', [AccountController::class, 'toggle'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.accounts.toggle');
        Route::post('accounting/accounts', [AccountController::class, 'store'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.accounts.store');
        Route::get('accounting/journals', [AccountingController::class, 'journals'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.journals.index');
        Route::post('accounting/journals/{journal}/toggle', [AccountingController::class, 'toggleJournal'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.journals.toggle');
        Route::get('accounting/fiscal-years', [AccountingController::class, 'fiscalYears'])
            ->middleware('erp.permission:erp.accounting.view')
            ->name('accounting.fiscal-years.index');
        Route::post('accounting/journals', [AccountingController::class, 'storeJournal'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.journals.store');
        Route::post('accounting/fiscal-years', [AccountingController::class, 'storeFiscalYear'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.fiscal-years.store');
        Route::post('accounting/periods/{period}/lock', [AccountingController::class, 'lockPeriod'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.periods.lock');
        Route::post('accounting/entries', [AccountingController::class, 'postJournalEntry'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.entries.store');
        Route::post('accounting/entries/{entry}/reverse', [AccountingController::class, 'reverseJournalEntry'])
            ->middleware('erp.permission:erp.accounting.manage')
            ->name('accounting.entries.reverse');

        // Sales Routes
        Route::prefix('sales')->name('sales.')->middleware('erp.permission:erp.sales.view')->group(function () {
            Route::get('/', [SalesController::class, 'index'])->name('index');
            Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
            Route::post('leads', [LeadController::class, 'store'])->middleware('erp.permission:erp.sales.manage')->name('leads.store');
            Route::put('leads/{lead}', [LeadController::class, 'update'])->middleware('erp.permission:erp.sales.manage')->name('leads.update');
            Route::post('leads/{lead}/status', [LeadController::class, 'status'])->middleware('erp.permission:erp.sales.manage')->name('leads.status');
            Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->middleware('erp.permission:erp.sales.manage')->name('leads.convert');
            Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->middleware('erp.permission:erp.sales.manage')->name('leads.destroy');
            Route::get('opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
            Route::post('opportunities', [OpportunityController::class, 'store'])->middleware('erp.permission:erp.sales.manage')->name('opportunities.store');
            Route::put('opportunities/{opportunity}', [OpportunityController::class, 'update'])->middleware('erp.permission:erp.sales.manage')->name('opportunities.update');
            Route::post('opportunities/{opportunity}/status', [OpportunityController::class, 'status'])->middleware('erp.permission:erp.sales.manage')->name('opportunities.status');
            Route::delete('opportunities/{opportunity}', [OpportunityController::class, 'destroy'])->middleware('erp.permission:erp.sales.manage')->name('opportunities.destroy');
            Route::get('quotations', [QuotationController::class, 'index'])->name('quotations.index');
            Route::get('quotations/create', [QuotationController::class, 'create'])->middleware('erp.permission:erp.sales.manage')->name('quotations.create');
            Route::post('quotations', [QuotationController::class, 'store'])->middleware('erp.permission:erp.sales.manage')->name('quotations.store');
            Route::get('quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
            Route::get('quotations/{quotation}/edit', [QuotationController::class, 'edit'])->middleware('erp.permission:erp.sales.manage')->name('quotations.edit');
            Route::put('quotations/{quotation}', [QuotationController::class, 'update'])->middleware('erp.permission:erp.sales.manage')->name('quotations.update');
            Route::delete('quotations/{quotation}', [QuotationController::class, 'destroy'])->middleware('erp.permission:erp.sales.manage')->name('quotations.destroy');
            Route::post('quotations/{quotation}/cancel', [QuotationController::class, 'cancel'])->middleware('erp.permission:erp.sales.manage')->name('quotations.cancel');
            Route::post('quotations/{quotation}/duplicate', [QuotationController::class, 'duplicate'])->middleware('erp.permission:erp.sales.manage')->name('quotations.duplicate');
            Route::get('quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
            Route::post('quotations/{quotation}/send', [QuotationController::class, 'send'])->middleware(['erp.permission:erp.sales.manage', 'throttle:20,1'])->name('quotations.send');
            Route::post('quotations/{quotation}/submit', [SalesController::class, 'submitQuotation'])->middleware('erp.permission:erp.sales.manage')->name('quotations.submit');
            Route::post('quotations/{quotation}/orders', [SalesController::class, 'convertQuotation'])->middleware('erp.permission:erp.sales.manage')->name('quotations.orders.store');
            Route::post('orders/{salesOrder}/submit', [SalesController::class, 'submitSalesOrder'])->middleware('erp.permission:erp.sales.manage')->name('orders.submit');
            Route::post('orders/{salesOrder}/confirm', [SalesController::class, 'confirmSalesOrder'])->middleware('erp.permission:erp.sales.manage')->name('orders.confirm');
            Route::get('orders', [SalesOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{salesOrder}', [SalesOrderController::class, 'show'])->name('orders.show');
            Route::post('orders/{salesOrder}/deliveries', [SalesOrderController::class, 'deliver'])->middleware('erp.permission:erp.sales.manage')->name('orders.deliver');
            Route::post('orders/{salesOrder}/returns', [SalesOrderController::class, 'returnGoods'])->middleware('erp.permission:erp.sales.manage')->name('orders.returns.store');
            Route::get('orders/{salesOrder}/deliveries/{delivery}/pdf', [SalesOrderController::class, 'deliveryPdf'])->name('orders.deliveries.pdf');
            Route::post('orders/{salesOrder}/invoice', [SalesOrderController::class, 'invoice'])->middleware('erp.permission:erp.sales.manage')->name('orders.invoice');
            Route::post('orders/{salesOrder}/cancel', [SalesOrderController::class, 'cancel'])->middleware('erp.permission:erp.sales.manage')->name('orders.cancel');
            Route::delete('orders/{salesOrder}', [SalesOrderController::class, 'destroy'])->middleware('erp.permission:erp.sales.manage')->name('orders.destroy');
            Route::post('teams', [SalesController::class, 'storeTeam'])->middleware('erp.permission:erp.sales.manage')->name('teams.store');
        });

        // Invoicing Routes
        Route::prefix('invoicing')->name('invoicing.')->group(function () {
            // Invoices
            Route::get('/', [InvoicingController::class, 'index'])
                ->middleware('erp.permission:erp.invoicing.view')
                ->name('index');
            Route::get('export/{format}', [InvoicingController::class, 'export'])
                ->whereIn('format', ['pdf', 'xlsx'])
                ->middleware('erp.permission:erp.invoicing.view')
                ->name('export');
            Route::get('create', [InvoicingController::class, 'create'])
                ->middleware('erp.permission:erp.invoicing.manage')
                ->name('create');
            Route::post('/', [InvoicingController::class, 'store'])
                ->middleware('erp.permission:erp.invoicing.manage')
                ->name('store');

            // Overview of quotes, invoices and receipts, and the receipts themselves
            Route::get('overview', [BillingController::class, 'overview'])
                ->middleware('erp.permission:erp.invoicing.view')
                ->name('overview');
            Route::get('receipts', [BillingController::class, 'receipts'])
                ->middleware('erp.permission:erp.invoicing.view')
                ->name('receipts.index');
            Route::get('receipts/{payment}/pdf', [BillingController::class, 'receiptPdf'])
                ->whereNumber('payment')
                ->middleware('erp.permission:erp.invoicing.view')
                ->name('receipts.pdf');

            // {invoice} is numeric only, so it cannot swallow sibling pages
            // such as credit-notes, recurring, customers, payment-terms, statements.
            Route::where(['invoice' => '[0-9]+'])->group(function () {
                Route::get('{invoice}', [InvoicingController::class, 'show'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('show');
                Route::get('{invoice}/edit', [InvoicingController::class, 'edit'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('edit');
                Route::put('{invoice}', [InvoicingController::class, 'update'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('update');
                Route::post('{invoice}/send', [InvoicingController::class, 'send'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('send');
                Route::post('{invoice}/post', [InvoicingController::class, 'post'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('post');
                Route::post('{invoice}/cancel', [InvoicingController::class, 'cancel'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('cancel');
                Route::post('{invoice}/payments', [InvoicingController::class, 'recordPayment'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('payments.store');
                Route::get('{invoice}/pdf', [InvoicingController::class, 'downloadPdf'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('pdf');
            });

            // Credit Notes
            Route::prefix('credit-notes')->name('credit-notes.')->group(function () {
                Route::get('/', [CreditNoteController::class, 'index'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('index');
                Route::get('create', [CreditNoteController::class, 'create'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('create');
                Route::post('/', [CreditNoteController::class, 'store'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('store');
                Route::get('{creditNote}', [CreditNoteController::class, 'show'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('show');
                Route::post('{creditNote}/issue', [CreditNoteController::class, 'issue'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('issue');
                Route::post('{creditNote}/cancel', [CreditNoteController::class, 'cancel'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('cancel');
                Route::post('{creditNote}/apply', [CreditNoteController::class, 'apply'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('apply');
                Route::get('{creditNote}/pdf', [CreditNoteController::class, 'downloadPdf'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('pdf');
            });

            // Recurring Invoices
            Route::prefix('recurring')->name('recurring.')->group(function () {
                Route::get('/', [RecurringInvoiceController::class, 'index'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('index');
                Route::get('create', [RecurringInvoiceController::class, 'create'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('create');
                Route::post('/', [RecurringInvoiceController::class, 'store'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('store');
                Route::get('{recurring}', [RecurringInvoiceController::class, 'show'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('show');
                Route::post('{recurring}/pause', [RecurringInvoiceController::class, 'pause'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('pause');
                Route::post('{recurring}/resume', [RecurringInvoiceController::class, 'resume'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('resume');
                Route::post('{recurring}/generate', [RecurringInvoiceController::class, 'generateNow'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('generate');
                Route::delete('{recurring}', [RecurringInvoiceController::class, 'destroy'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('destroy');
            });

            // Customers
            Route::prefix('customers')->name('customers.')->group(function () {
                Route::get('/', [CustomerController::class, 'index'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('index');
                Route::get('export/{format}', [CustomerController::class, 'export'])
                    ->whereIn('format', ['pdf', 'xlsx'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('export');
                Route::post('{customer}/toggle', [CustomerController::class, 'toggle'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('toggle');
                Route::get('create', [CustomerController::class, 'create'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('create');
                Route::post('/', [CustomerController::class, 'store'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('store');
                Route::get('{customer}', [CustomerController::class, 'show'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('show');
                Route::get('{customer}/edit', [CustomerController::class, 'edit'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('edit');
                Route::put('{customer}', [CustomerController::class, 'update'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('update');
                Route::delete('{customer}', [CustomerController::class, 'destroy'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('destroy');
            });

            // Customer Statements
            Route::prefix('statements')->name('statements.')->group(function () {
                Route::get('/', [CustomerStatementController::class, 'index'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('index');
                Route::get('{customer}', [CustomerStatementController::class, 'show'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('show');
                Route::get('{customer}/pdf', [CustomerStatementController::class, 'downloadPdf'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('pdf');
            });

            // Payment Terms
            Route::prefix('payment-terms')->name('payment-terms.')->group(function () {
                Route::get('/', [PaymentTermController::class, 'index'])
                    ->middleware('erp.permission:erp.invoicing.view')
                    ->name('index');
                Route::post('/', [PaymentTermController::class, 'store'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('store');
                Route::put('{paymentTerm}', [PaymentTermController::class, 'update'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('update');
                Route::delete('{paymentTerm}', [PaymentTermController::class, 'destroy'])
                    ->middleware('erp.permission:erp.invoicing.manage')
                    ->name('destroy');
            });
        });

        Route::get('settings/branding', [CompanyBrandingController::class, 'edit'])
            ->middleware('erp.permission:erp.settings.view')
            ->name('settings.branding.edit');
        Route::patch('settings/branding', [CompanyBrandingController::class, 'update'])
            ->middleware('erp.permission:erp.settings.manage')
            ->name('settings.branding.update');
        Route::get('settings/exchange-rates', [ExchangeRateController::class, 'index'])
            ->middleware('erp.permission:erp.settings.view')
            ->name('settings.exchange-rates.index');
        Route::post('settings/exchange-rates', [ExchangeRateController::class, 'store'])
            ->middleware('erp.permission:erp.settings.manage')
            ->name('settings.exchange-rates.store');
        Route::get('settings/signatories', [CompanySignatoryController::class, 'index'])
            ->middleware('erp.permission:erp.settings.view')
            ->name('settings.signatories.index');
        Route::post('settings/signatories', [CompanySignatoryController::class, 'store'])
            ->middleware('erp.permission:erp.settings.manage')
            ->name('settings.signatories.store');
        Route::patch('settings/signatories/{signatoryId}', [CompanySignatoryController::class, 'update'])
            ->middleware('erp.permission:erp.settings.manage')
            ->name('settings.signatories.update');
        Route::delete('settings/signatories/{signatoryId}', [CompanySignatoryController::class, 'destroy'])
            ->middleware('erp.permission:erp.settings.manage')
            ->name('settings.signatories.destroy');

        Route::get('approvals/workflows', [ApprovalWorkflowController::class, 'index'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.workflows.index');
        Route::post('approvals/workflows', [ApprovalWorkflowController::class, 'store'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.workflows.store');
        Route::patch('approvals/workflows/{workflow}', [ApprovalWorkflowController::class, 'update'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.workflows.update');
        Route::post('approvals/maps', [ApprovalWorkflowController::class, 'saveMap'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.maps.store');
        Route::put('approvals/maps/{workflow}', [ApprovalWorkflowController::class, 'saveMap'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.maps.update');
        Route::post('approvals/maps/{workflow}/share', [ApprovalWorkflowController::class, 'share'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.maps.share');
        Route::delete('approvals/workflows/{workflow}', [ApprovalWorkflowController::class, 'destroy'])
            ->middleware('erp.permission:erp.approvals.manage')
            ->name('approvals.workflows.destroy');

        // The CEO / Director decision desk: everything waiting on them, across their companies.
        Route::get('decisions', [DecisionDeskController::class, 'index'])->name('decisions.index');
        Route::post('decisions/{approval}', [DecisionDeskController::class, 'decide'])->whereNumber('approval')->name('decisions.decide');
        Route::get('approvals', [ApprovalController::class, 'index'])
            ->middleware('erp.permission:erp.approvals.view')
            ->name('approvals.index');
        Route::get('approvals/{approvalRequest}', [ApprovalController::class, 'show'])
            ->middleware('erp.permission:erp.approvals.view')
            ->name('approvals.show');
        Route::post('approvals/{approvalRequest}/actions', [ApprovalController::class, 'act'])
            ->middleware('erp.permission:erp.approvals.act')
            ->name('approvals.act');
        Route::post('approvals/{approvalRequest}/route', [ApprovalController::class, 'route'])
            ->middleware('erp.permission:erp.approvals.act')
            ->name('approvals.route');
        Route::post('approvals/{approvalRequest}/delegate', [ApprovalController::class, 'delegate'])
            ->middleware('erp.permission:erp.approvals.act')
            ->name('approvals.delegate');
    });

    // HRM Routes
    Route::prefix('hrm')->name('hrm.')->middleware('erp.company')->group(function () {
        // Employees
        Route::get('employees', [EmployeeController::class, 'index'])
            ->middleware('erp.permission:erp.hrm.employee.view')
            ->name('employees.index');
        Route::get('employees/export/{format}', EmployeeExportController::class)
            ->whereIn('format', ['xlsx', 'csv', 'pdf'])
            ->middleware('erp.permission:erp.hrm.employee.view')
            ->name('employees.export');
        Route::get('employees/create', [EmployeeController::class, 'create'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.create');
        Route::post('employees', [EmployeeController::class, 'store'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.store');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])
            ->middleware('erp.permission:erp.hrm.employee.view')
            ->name('employees.show');
        Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.edit');
        Route::put('employees/{employee}', [EmployeeController::class, 'update'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.update');
        Route::delete('employees/{employee}', [EmployeeController::class, 'destroy'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.destroy');
        Route::post('employees/{employee}/terminate', [EmployeeController::class, 'terminate'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.terminate');
        Route::post('employees/{employee}/rehire', [EmployeeController::class, 'rehire'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.rehire');
        Route::post('employees/{employee}/documents', [EmployeeController::class, 'storeDocument'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.documents.store');
        Route::delete('employees/{employee}/documents/{document}', [EmployeeController::class, 'destroyDocument'])
            ->middleware('erp.permission:erp.hrm.employee.manage')
            ->name('employees.documents.destroy');

        // Time & Attendance: clock-in / clock-out from biometric terminals
        Route::prefix('attendance')->name('attendance.')->middleware('erp.permission:erp.hrm.timesheet.view')->group(function () {
            Route::get('/', [AttendanceController::class, 'board'])->name('board');
            Route::get('report', [AttendanceController::class, 'report'])->name('report');
            Route::get('my', [AttendanceController::class, 'mine'])->name('mine');
            Route::get('people/{employee}', [AttendanceController::class, 'show'])->name('show');
            Route::post('people/{employee}/punches', [AttendanceController::class, 'storePunch'])->name('punches.store');
            Route::post('punches/{punch}/void', [AttendanceController::class, 'voidPunch'])->name('punches.void');
            Route::middleware('erp.permission:erp.hrm.timesheet.manage')->prefix('setup')->group(function () {
                Route::get('/', [AttendanceController::class, 'setup'])->name('setup');
                Route::post('devices', [AttendanceController::class, 'storeDevice'])->name('devices.store');
                Route::put('devices/{device}', [AttendanceController::class, 'updateDevice'])->name('devices.update');
                Route::delete('devices/{device}', [AttendanceController::class, 'destroyDevice'])->name('devices.destroy');
                Route::post('devices/{device}/push-staff', [AttendanceController::class, 'pushStaff'])->name('devices.push-staff');
                Route::post('shifts', [AttendanceController::class, 'storeSchedule'])->name('shifts.store');
                Route::put('shifts/{schedule}', [AttendanceController::class, 'updateSchedule'])->name('shifts.update');
                Route::delete('shifts/{schedule}', [AttendanceController::class, 'destroySchedule'])->name('shifts.destroy');
                Route::post('staff/clock-ids', [AttendanceController::class, 'assignClockIds'])->name('staff.clock-ids');
                Route::put('staff/{employee}', [AttendanceController::class, 'updateStaff'])->name('staff.update');
            });
        });

        // Salaries owed: what each person is due, less payments made as money comes in.
        // Permission checks (payroll view / manage / finance) are in the controller.
        // Route names keep "wages"; the address was /wages before it became /salaries.
        Route::redirect('wages', '/erp/hrm/salaries')->name('wages.old-address');
        Route::prefix('salaries')->name('wages.')->group(function () {
            Route::get('/', [WageController::class, 'index'])->name('index');
            Route::get('export/{format}', [WageController::class, 'export'])->whereIn('format', ['pdf', 'xlsx'])->name('export');
            Route::get('statement', [WageController::class, 'statement'])->name('statement');
            Route::get('statement/export/{format}', [WageController::class, 'statementExport'])->whereIn('format', ['pdf', 'xlsx'])->name('statement.export');
            Route::post('entries', [WageController::class, 'storeEntry'])->name('entries.store');
            Route::post('employees', [WageController::class, 'addEmployees'])->name('employees.store');
            Route::put('entries/{entry}', [WageController::class, 'updateEntry'])->name('entries.update');
            Route::delete('entries/{entry}', [WageController::class, 'destroyEntry'])->name('entries.destroy');
            Route::post('pay', [WageController::class, 'pay'])->name('pay');
            Route::post('terminate', [WageController::class, 'terminate'])->name('terminate');
            Route::post('reinstate', [WageController::class, 'reinstate'])->name('reinstate');
            Route::get('import', [WageController::class, 'import'])->name('import');
            Route::post('import', [WageController::class, 'upload'])->name('import.upload');
            Route::post('import/commit', [WageController::class, 'commit'])->name('import.commit');
            Route::post('import/cancel', [WageController::class, 'cancel'])->name('import.cancel');
        });

        // Payroll: setup, staff pay, monthly pay runs and payslips
        Route::prefix('payroll')->name('payroll.')->group(function () {
            Route::get('my', [PayrollController::class, 'mine'])->name('mine');
            Route::get('payslips/{payslip}/pdf', [PayrollController::class, 'pdf'])->name('payslips.pdf');
            Route::get('setup', [PayrollController::class, 'setup'])->name('setup');
            Route::middleware('erp.permission:erp.hrm.payroll.manage')->group(function () {
                Route::put('settings', [PayrollController::class, 'updateSettings'])->name('settings.update');
                Route::post('components', [PayrollController::class, 'storeComponent'])->name('components.store');
                Route::put('components/{component}', [PayrollController::class, 'updateComponent'])->name('components.update');
                Route::delete('components/{component}', [PayrollController::class, 'destroyComponent'])->name('components.destroy');
                Route::get('staff', [PayrollController::class, 'staff'])->name('staff');
                Route::put('staff/{employee}', [PayrollController::class, 'updateStaff'])->name('staff.update');
                Route::get('pay-rates', [PayrollController::class, 'rates'])->name('pay-rates');
                Route::post('pay-rates/upload', [PayrollController::class, 'uploadRates'])->name('pay-rates.upload');
                Route::post('pay-rates/confirm', [PayrollController::class, 'confirmRates'])->name('pay-rates.confirm');
                Route::delete('pay-rates/upload', [PayrollController::class, 'cancelRates'])->name('pay-rates.cancel');
                Route::post('runs', [PayrollController::class, 'store'])->name('runs.store');
                Route::post('runs/{run}/recalculate', [PayrollController::class, 'recalculate'])->name('runs.recalculate');
                Route::post('runs/{run}/submit', [PayrollController::class, 'submit'])->name('runs.submit');
                Route::delete('runs/{run}', [PayrollController::class, 'destroy'])->name('runs.destroy');
                Route::put('payslips/{payslip}', [PayrollController::class, 'adjust'])->name('payslips.adjust');
            });
            Route::middleware('erp.permission:erp.hrm.payroll.finance')->group(function () {
                Route::put('accounts', [PayrollController::class, 'updateAccounts'])->name('accounts.update');
                Route::post('tax-tables', [PayrollController::class, 'storeTaxTable'])->name('tax-tables.store');
                Route::delete('tax-tables', [PayrollController::class, 'destroyTaxTable'])->name('tax-tables.destroy');
                Route::post('rates', [PayrollController::class, 'storeRate'])->name('rates.store');
                Route::delete('rates/{rate}', [PayrollController::class, 'destroyRate'])->name('rates.destroy');
                Route::post('runs/{run}/post', [PayrollController::class, 'post'])->name('runs.post');
            });
            Route::middleware('erp.permission:erp.hrm.payroll.view|erp.hrm.payroll.manage|erp.hrm.payroll.finance')->group(function () {
                Route::get('runs', [PayrollController::class, 'index'])->name('runs.index');
                Route::get('runs/{run}', [PayrollController::class, 'show'])->name('runs.show');
            });
        });

        // Older project timesheets (read only; replaced by attendance)
        Route::prefix('timesheets')->name('timesheets.')->middleware('erp.permission:erp.hrm.timesheet.view')->group(function () {
            Route::get('/', [HrmTimesheetController::class, 'index'])->name('index');
            Route::get('my', [HrmTimesheetController::class, 'mine'])->name('mine');
            Route::put('my', [HrmTimesheetController::class, 'saveMine'])->middleware('erp.permission:erp.hrm.timesheet.submit')->name('save');
            Route::get('report', [HrmTimesheetController::class, 'report'])->name('report');
            Route::get('{timesheet}', [HrmTimesheetController::class, 'show'])->name('show');
            Route::post('{timesheet}/approve', [HrmTimesheetController::class, 'approve'])->name('approve');
            Route::post('{timesheet}/reject', [HrmTimesheetController::class, 'reject'])->name('reject');
            Route::post('{timesheet}/reopen', [HrmTimesheetController::class, 'reopen'])->name('reopen');
        });

        // Leave Management
        Route::prefix('leave')->name('leave.')->group(function () {
            Route::get('types', [LeaveTypeController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('types.index');
            Route::post('types', [LeaveTypeController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('types.store');
            Route::put('types/{leaveType}', [LeaveTypeController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('types.update');
            Route::delete('types/{leaveType}', [LeaveTypeController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('types.destroy');

            Route::get('balances', [LeaveBalanceController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('balances.index');
            Route::post('balances', [LeaveBalanceController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('balances.store');
            Route::put('balances/{balance}', [LeaveBalanceController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('balances.update');
            Route::post('balances/{balance}/adjust', [LeaveBalanceController::class, 'adjust'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('balances.adjust');

            Route::get('requests', [LeaveRequestController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('requests.index');
            Route::get('requests/create', [LeaveRequestController::class, 'create'])
                ->middleware('erp.permission:erp.hrm.leave.request')
                ->name('requests.create');
            Route::post('requests', [LeaveRequestController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.leave.request')
                ->name('requests.store');
            Route::get('requests/{leaveRequest}', [LeaveRequestController::class, 'show'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('requests.show');
            Route::post('requests/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])
                ->middleware('erp.permission:erp.hrm.leave.approve')
                ->name('requests.approve');
            Route::post('requests/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])
                ->middleware('erp.permission:erp.hrm.leave.approve')
                ->name('requests.reject');
            Route::post('requests/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])
                ->middleware('erp.permission:erp.hrm.leave.request')
                ->name('requests.cancel');

            Route::get('calendar', [LeaveCalendarController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('calendar');
            Route::get('calendar/pdf', [LeaveCalendarController::class, 'pdf'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('calendar.pdf');

            Route::get('holidays', [PublicHolidayController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.leave.view')
                ->name('holidays.index');
            Route::post('holidays', [PublicHolidayController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('holidays.store');
            Route::put('holidays/{holiday}', [PublicHolidayController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('holidays.update');
            Route::delete('holidays/{holiday}', [PublicHolidayController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.leave.manage')
                ->name('holidays.destroy');
        });

        // Contracts
        Route::prefix('contracts')->name('contracts.')->group(function () {
            Route::get('templates', [ContractTemplateController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.contract.view')
                ->name('templates.index');
            Route::post('templates', [ContractTemplateController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('templates.store');
            Route::put('templates/{template}', [ContractTemplateController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('templates.update');
            Route::delete('templates/{template}', [ContractTemplateController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('templates.destroy');

            Route::get('/', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.contract.view')
                ->name('index');
            Route::get('create', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'create'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('create');
            Route::post('/', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('store');
            Route::get('{contract}', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'show'])
                // Access is decided by ContractPolicy::view so employees can open their own contract to sign it.
                ->name('show');
            Route::put('{contract}', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('update');
            Route::post('{contract}/sign/employee', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'signByEmployee'])
                ->middleware('erp.permission:erp.hrm.contract.sign')
                ->name('sign.employee');
            Route::post('{contract}/sign/employer', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'signByEmployer'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('sign.employer');
            Route::post('{contract}/renew', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'renew'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('renew');
            Route::post('{contract}/terminate', [App\Modules\Hrm\Http\Controllers\ContractController::class, 'terminate'])
                ->middleware('erp.permission:erp.hrm.contract.manage')
                ->name('terminate');
        });

        // Disciplinary
        Route::prefix('disciplinary')->name('disciplinary.')->group(function () {
            Route::get('/', [DisciplinaryCaseController::class, 'index'])
                // Without disciplinary.view people see only their own cases.
                ->name('index');
            Route::get('create', [DisciplinaryCaseController::class, 'create'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('create');
            Route::post('/', [DisciplinaryCaseController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('store');
            Route::get('{case}', [DisciplinaryCaseController::class, 'show'])
                // DisciplinaryCasePolicy::view lets the employee open their own case.
                ->name('show');
            Route::put('{case}', [DisciplinaryCaseController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('update');
            Route::post('{case}/investigate', [DisciplinaryCaseController::class, 'startInvestigation'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('investigate');
            Route::post('{case}/investigation/complete', [DisciplinaryCaseController::class, 'completeInvestigation'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('investigation.complete');
            Route::post('{case}/hearing', [DisciplinaryCaseController::class, 'scheduleHearing'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('hearing.schedule');
            Route::post('{case}/hearing/complete', [DisciplinaryCaseController::class, 'completeHearing'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('hearing.complete');
            Route::post('{case}/outcome', [DisciplinaryCaseController::class, 'recordOutcome'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('outcome.record');
            Route::post('{case}/appeal', [DisciplinaryCaseController::class, 'submitAppeal'])
                ->middleware('erp.permission:erp.hrm.disciplinary.appeal')
                ->name('appeal.submit');
            Route::post('{case}/appeal/decide', [DisciplinaryCaseController::class, 'decideAppeal'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('appeal.decide');
            Route::post('{case}/close', [DisciplinaryCaseController::class, 'close'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('close');
            Route::post('{case}/documents', [DisciplinaryCaseController::class, 'storeDocument'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('documents.store');
            Route::delete('{case}/documents/{document}', [DisciplinaryCaseController::class, 'destroyDocument'])
                ->middleware('erp.permission:erp.hrm.disciplinary.manage')
                ->name('documents.destroy');
            Route::get('{case}/documents/{document}', [DisciplinaryCaseController::class, 'downloadDocument'])
                ->name('documents.download');
        });

        // Organization
        Route::prefix('organization')->name('organization.')->group(function () {
            Route::get('departments', [DepartmentController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.department.view')
                ->name('departments.index');
            Route::post('departments', [DepartmentController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.department.manage')
                ->name('departments.store');
            Route::put('departments/{department}', [DepartmentController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.department.manage')
                ->name('departments.update');
            Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.department.manage')
                ->name('departments.destroy');
            Route::post('departments/{department}/move', [DepartmentController::class, 'move'])
                ->middleware('erp.permission:erp.hrm.department.manage')
                ->name('departments.move');

            Route::get('positions', [PositionController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.position.view')
                ->name('positions.index');
            Route::post('positions', [PositionController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('positions.store');
            Route::put('positions/{position}', [PositionController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('positions.update');
            Route::delete('positions/{position}', [PositionController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('positions.destroy');
            Route::post('positions/{position}/assign', [PositionController::class, 'assignEmployee'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('positions.assign');
            Route::delete('positions/{position}/remove/{employee}', [PositionController::class, 'removeEmployee'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('positions.remove');

            Route::get('job-descriptions', [JobDescriptionController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.position.view')
                ->name('job-descriptions.index');
            Route::get('job-descriptions/{jobDescription}/pdf', [JobDescriptionController::class, 'pdf'])
                ->middleware('erp.permission:erp.hrm.position.view')
                ->name('job-descriptions.pdf');
            Route::post('job-descriptions', [JobDescriptionController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('job-descriptions.store');
            Route::put('job-descriptions/{jobDescription}', [JobDescriptionController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('job-descriptions.update');
            Route::delete('job-descriptions/{jobDescription}', [JobDescriptionController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('job-descriptions.destroy');
            Route::post('job-descriptions/{jobDescription}/publish', [JobDescriptionController::class, 'publish'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('job-descriptions.publish');
            Route::post('job-descriptions/{jobDescription}/revise', [JobDescriptionController::class, 'revise'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('job-descriptions.revise');
            Route::post('job-descriptions/{jobDescription}/archive', [JobDescriptionController::class, 'archive'])
                ->middleware('erp.permission:erp.hrm.position.manage')
                ->name('job-descriptions.archive');

            Route::get('grades', [GradeController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.grade.view')
                ->name('grades.index');
            Route::post('grades', [GradeController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.grade.manage')
                ->name('grades.store');
            Route::put('grades/{grade}', [GradeController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.grade.manage')
                ->name('grades.update');
            Route::delete('grades/{grade}', [GradeController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.grade.manage')
                ->name('grades.destroy');

            Route::get('cost-centers', [CostCenterController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.cost_center.view')
                ->name('cost-centers.index');
            Route::post('cost-centers', [CostCenterController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.cost_center.manage')
                ->name('cost-centers.store');
            Route::put('cost-centers/{costCenter}', [CostCenterController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.cost_center.manage')
                ->name('cost-centers.update');
            Route::delete('cost-centers/{costCenter}', [CostCenterController::class, 'destroy'])
                ->middleware('erp.permission:erp.hrm.cost_center.manage')
                ->name('cost-centers.destroy');
        });

        // Self service: everyone sees their own requests; self_service.manage sees and handles all.
        Route::prefix('self-service')->name('self-service.')->group(function () {
            Route::get('/', [SelfServiceController::class, 'index'])
                ->middleware('erp.permission:erp.hrm.self_service.view')
                ->name('index');
            Route::get('create', [SelfServiceController::class, 'create'])
                ->middleware('erp.permission:erp.hrm.self_service.request')
                ->name('create');
            Route::post('/', [SelfServiceController::class, 'store'])
                ->middleware('erp.permission:erp.hrm.self_service.request')
                ->name('store');
            Route::get('job-description', [SelfServiceController::class, 'jobDescription'])
                ->middleware('erp.permission:erp.hrm.self_service.view')
                ->name('job-description');
            Route::get('job-description/pdf', [SelfServiceController::class, 'jobDescriptionPdf'])
                ->middleware('erp.permission:erp.hrm.self_service.view')
                ->name('job-description.pdf');
            Route::post('job-description/{jobDescription}/acknowledge', [SelfServiceController::class, 'acknowledgeJobDescription'])
                ->middleware('erp.permission:erp.hrm.self_service.view')
                ->name('job-description.acknowledge');
            Route::get('{selfServiceRequest}', [SelfServiceController::class, 'show'])
                ->name('show');
            Route::put('{selfServiceRequest}', [SelfServiceController::class, 'update'])
                ->middleware('erp.permission:erp.hrm.self_service.request')
                ->name('update');
            Route::post('{selfServiceRequest}/assign', [SelfServiceController::class, 'assign'])
                ->middleware('erp.permission:erp.hrm.self_service.manage')
                ->name('assign');
            Route::post('{selfServiceRequest}/review', [SelfServiceController::class, 'review'])
                ->middleware('erp.permission:erp.hrm.self_service.manage')
                ->name('review');
            Route::post('{selfServiceRequest}/cancel', [SelfServiceController::class, 'cancel'])
                ->middleware('erp.permission:erp.hrm.self_service.request')
                ->name('cancel');
            Route::post('{selfServiceRequest}/documents', [SelfServiceController::class, 'storeDocument'])
                ->name('documents.store');
            Route::get('{selfServiceRequest}/documents/{index}', [SelfServiceController::class, 'downloadDocument'])
                ->whereNumber('index')
                ->name('documents.download');
        });
    });

    Route::middleware(['erp.company', 'erp.permission:erp.dashboard.view'])->get('/', [ErpDashboardController::class, 'index'])
        ->name('dashboard');
    Route::middleware(['erp.company', 'erp.permission:erp.settings.view'])->get('sample-document', [App\Modules\Core\Http\Controllers\CompanyController::class, 'sampleDocument'])
        ->name('documents.sample');
});

// Critical payment callback routes (must be first, no middleware)
Route::withoutMiddleware(['web', VerifyCsrfToken::class])
    ->group(function () {
        // Easebuzz payment callback routes
        Route::match(['GET', 'POST'], 'payments/easebuzz/invoice-success', [EasebuzzPaymentController::class, 'invoiceSuccess'])->name('easebuzz.invoice.success');

        // Iyzipay invoice payment routes
        Route::match(['GET', 'POST'], 'iyzipay/invoice/success', [IyzipayPaymentController::class, 'invoiceSuccess'])->name('iyzipay.invoice.success');
        Route::match(['GET', 'POST'], 'iyzipay/invoice/callback', [IyzipayPaymentController::class, 'invoiceCallback'])->name('iyzipay.invoice.callback');
        Route::match(['GET', 'POST'], 'iyzipay/invoice/success/{token}', [IyzipayPaymentController::class, 'invoiceSuccessFromLink'])->name('iyzipay.invoice.success.link');
    });

// Workspace invitations: public, but with the normal web session so accepting signs the
// person in and any problem is shown on the page.
Route::get('invitations/{token}', [WorkspaceInvitationController::class, 'show'])
    ->name('invitations.show');
Route::post('invitations/{token}/accept', [WorkspaceInvitationController::class, 'accept'])
    ->middleware('throttle:20,1')
    ->name('invitations.accept');

// Language layout direction update (public route)
Route::post('update-layout-direction', [LanguageController::class, 'updateLayoutDirection'])->name('update-layout-direction');
Route::post('user/update-layout-direction', [UserController::class, 'updateLayoutDirection'])->name('user.update-layout-direction');
Route::post('user/update-language', [UserController::class, 'updateLanguage'])->name('user.update-language');
Route::post('languages/change', [LanguageController::class, 'changeLanguage'])->name('languages.change');

Route::get('/', [LandingPageController::class, 'show'])->name('home');

// Template download route (temporary - outside middleware for testing)
Route::get('/getTemplate/{type}', [ExportImportController::class, 'getTemplate'])
    ->name('getTemplate.test');

// Public project view routes
Route::get('project/{encryptedId}', [ProjectController::class, 'publicView'])
    ->name('projects.public-view');
Route::post('project/{encryptedId}', [ProjectController::class, 'publicView'])
    ->name('projects.public-view.password');

// Public invoice payment routes
Route::get('invoices/payment/{token}', [InvoicePaymentController::class, 'show'])
    ->name('invoices.payment');
Route::get('invoices/payment/{token}/preview', [InvoicePaymentController::class, 'preview'])
    ->name('invoices.payment.preview');
Route::post('invoices/payment/{token}', [InvoicePaymentController::class, 'processPayment'])
    ->name('invoices.payment.process');

// AuthorizeNet payment processing route (public, no middleware)
Route::withoutMiddleware(['web', VerifyCsrfToken::class])->group(function () {
    Route::post('authorizenet/process-invoice-payment-link', [AuthorizeNetPaymentController::class, 'processInvoicePaymentFromLink'])
        ->name('authorizenet.process-invoice-payment-link');
});

// Public form submission routes

// Route::post('/api/public/verify-password', [PublicVCardController::class, 'verifyPassword'])->name('public.vcard.verify-password');

// Omniflex SMS delivery reports (public, signed with the webhook secret)
Route::post('webhooks/omniflex', OmniflexWebhookController::class)->name('webhooks.omniflex');

// Biometric clock terminals (ZKTeco push protocol; known by serial number)
Route::match(['GET', 'POST'], 'iclock/{path}', IclockController::class)->where('path', '.*')->name('iclock');

// Cashfree webhook (public route)
Route::post('cashfree/webhook', [CashfreeController::class, 'webhook'])->name('cashfree.webhook');

// Benefit webhook (public route)
Route::post('benefit/webhook', [BenefitPaymentController::class, 'webhook'])->name('benefit.webhook');
Route::get('payments/benefit/success', [BenefitPaymentController::class, 'success'])->name('benefit.success');
Route::post('payments/benefit/callback', [BenefitPaymentController::class, 'callback'])->name('benefit.callback');
Route::get('payments/benefit/invoice-success', [BenefitPaymentController::class, 'invoiceSuccess'])->name('benefit.invoice.success');
Route::post('payments/benefit/invoice-callback', [BenefitPaymentController::class, 'invoiceCallback'])->name('benefit.invoice.callback');
Route::post('benefit/process-invoice-payment', [BenefitPaymentController::class, 'processInvoicePayment'])->name('benefit.process-invoice-payment');
Route::post('benefit/invoice-payment/{token}', [BenefitPaymentController::class, 'processInvoicePaymentFromLink'])->name('benefit.invoice.payment.link');
Route::match(['GET', 'POST'], 'benefit/invoice/success/{token}', [BenefitPaymentController::class, 'invoiceSuccessFromLink'])->name('benefit.invoice.success.link');

// Payment gateway invoice routes (public - no CSRF)
// Aamarpay route moved to CSRF-excluded section below
Route::post('mollie/create-invoice-payment', [MolliePaymentController::class, 'createInvoicePayment'])
    ->name('mollie.create-invoice-payment');

Route::post('tap/create-invoice-payment', [TapPaymentController::class, 'createInvoicePayment'])
    ->name('tap.create-invoice-payment');
Route::post('payhere/create-invoice-payment', [PayHerePaymentController::class, 'createInvoicePayment'])
    ->name('payhere.create-invoice-payment');
Route::post('cinetpay/create-invoice-payment', [CinetPayPaymentController::class, 'createInvoicePayment'])
    ->name('cinetpay.create-invoice-payment');
Route::post('fedapay/create-invoice-payment', [FedaPayPaymentController::class, 'createInvoicePayment'])
    ->name('fedapay.create-invoice-payment');
Route::post('fedapay/create-invoice-payment-link', [FedaPayPaymentController::class, 'createInvoicePaymentFromLink'])
    ->name('fedapay.create-invoice-payment-link');
Route::post('paytabs/create-invoice-payment', [PayTabsPaymentController::class, 'createInvoicePayment'])
    ->name('paytabs.create-invoice-payment');
Route::post('khalti/create-invoice-payment', [KhaltiPaymentController::class, 'createInvoicePayment'])
    ->name('khalti.create-invoice-payment');
Route::post('khalti/process-invoice-payment', [KhaltiPaymentController::class, 'processInvoicePayment'])
    ->name('khalti.process-invoice-payment');
Route::post('easebuzz/create-invoice-payment', [EasebuzzPaymentController::class, 'createInvoicePayment'])
    ->name('easebuzz.create-invoice-payment');
Route::post('ozow/create-invoice-payment', [OzowPaymentController::class, 'createInvoicePayment'])
    ->name('ozow.create-invoice-payment');
Route::post('cashfree/create-invoice-payment', [CashfreeController::class, 'createInvoicePayment'])
    ->name('cashfree.create-invoice-payment');
Route::post('cashfree/verify-invoice-payment', [CashfreeController::class, 'verifyInvoicePayment'])
    ->name('cashfree.verify-invoice-payment');
Route::post('paytabs/create-invoice-payment', [PayTabsPaymentController::class, 'createInvoicePayment'])
    ->name('paytabs.create-invoice-payment');
Route::post('toyyibpay/create-invoice-payment', [ToyyibPayPaymentController::class, 'createInvoicePayment'])
    ->name('toyyibpay.create-invoice-payment');
Route::post('stripe/invoice-payment', [StripePaymentController::class, 'processInvoicePayment'])
    ->name('stripe.invoice.payment');
Route::post('stripe/invoice-payment/{token}', [StripePaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('stripe.invoice.payment.link');
Route::post('bank/invoice-payment', [BankPaymentController::class, 'processInvoicePayment'])
    ->name('bank.invoice.payment');
Route::post('bank/invoice-payment/{token}', [BankPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('bank.invoice.payment.link');
Route::post('paypal/invoice-payment', [PayPalPaymentController::class, 'processInvoicePayment'])
    ->name('paypal.invoice.payment');
Route::post('paypal/invoice-payment/{token}', [PayPalPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('paypal.invoice.payment.link');
Route::post('xendit/invoice-payment', [XenditPaymentController::class, 'processInvoicePayment'])
    ->name('xendit.invoice.payment');
Route::post('paytr/invoice-payment', [PayTRPaymentController::class, 'processInvoicePayment'])
    ->name('paytr.invoice.payment');
Route::post('mollie/invoice-payment', [MolliePaymentController::class, 'processInvoicePayment'])
    ->name('mollie.invoice.payment');
Route::post('toyyibpay/invoice-payment', [ToyyibPayPaymentController::class, 'processInvoicePayment'])
    ->name('toyyibpay.invoice.payment');
Route::post('midtrans/invoice-payment', [MidtransPaymentController::class, 'processInvoicePayment'])
    ->name('midtrans.invoice.payment');
Route::post('paystack/invoice-payment/{token}', [PaystackPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('paystack.invoice.payment.link');
Route::post('flutterwave/invoice-payment/{token}', [FlutterwavePaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('flutterwave.invoice.payment.link');
Route::post('tap/invoice-payment/{token}', [TapPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('tap.invoice.payment.link');
Route::match(['GET', 'POST'], 'tap/invoice/success/{token}', [TapPaymentController::class, 'invoiceSuccessFromLink'])
    ->name('tap.invoice.success.link');
Route::post('xendit/invoice-payment/{token}', [XenditPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('xendit.invoice.payment.link');
Route::match(['GET', 'POST'], 'xendit/invoice/success/{token}', [XenditPaymentController::class, 'invoiceSuccessFromLink'])
    ->name('xendit.invoice.success.link');
Route::post('paytr/invoice-payment/{token}', [PayTRPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('paytr.invoice.payment.link');
Route::match(['GET', 'POST'], 'paytr/invoice/success/{token}', [PayTRPaymentController::class, 'invoiceSuccessFromLink'])
    ->name('paytr.invoice.success.link');
Route::post('mollie/invoice-payment/{token}', [MolliePaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('mollie.invoice.payment.link');
Route::match(['GET', 'POST'], 'mollie/invoice/success/{token}', [MolliePaymentController::class, 'invoiceSuccessFromLink'])
    ->name('mollie.invoice.success.link');
Route::post('toyyibpay/invoice-payment/{token}', [ToyyibPayPaymentController::class, 'processInvoicePaymentFromLink'])
    ->name('toyyibpay.invoice.payment.link');
Route::match(['GET', 'POST'], 'toyyibpay/invoice/success/{token}', [ToyyibPayPaymentController::class, 'invoiceSuccessFromLink'])
    ->name('toyyibpay.invoice.success.link');

Route::withoutMiddleware([VerifyCsrfToken::class])
    ->group(function () {
        // Aamarpay invoice payment routes
        Route::post('aamarpay/create-invoice-payment', [AamarpayPaymentController::class, 'createInvoicePayment'])->name('aamarpay.create-invoice-payment');
        Route::post('aamarpay/invoice-payment', [AamarpayPaymentController::class, 'processInvoicePayment'])->name('aamarpay.invoice.payment');
        Route::match(['GET', 'POST'], 'aamarpay/invoice/success', [AamarpayPaymentController::class, 'invoiceSuccess'])->name('aamarpay.invoice.success');
        Route::match(['GET', 'POST'], 'aamarpay/invoice/callback', [AamarpayPaymentController::class, 'invoiceCallback'])->name('aamarpay.invoice.callback');

        Route::post('skrill/invoice-payment', [SkrillPaymentController::class, 'processInvoicePayment'])->name('skrill.invoice.payment');
        Route::match(['GET', 'POST'], '/skrill/invoice/success', [SkrillPaymentController::class, 'invoiceSuccess'])->name('skrill.invoice.success');
        Route::match(['GET', 'POST'], '/skrill/invoice/callback', [SkrillPaymentController::class, 'invoiceCallback'])->name('skrill.invoice.callback');
        Route::match(['GET', 'POST'], '/payfast/invoice/success', [PayfastPaymentController::class, 'invoiceSuccess'])->name('payfast.invoice.success');
        Route::match(['GET', 'POST'], '/payfast/invoice/callback', [PayfastPaymentController::class, 'invoiceCallback'])->name('payfast.invoice.callback');
        Route::post('payfast/invoice-payment', [PayfastPaymentController::class, 'processInvoicePayment'])->name('payfast.invoice.payment');
        Route::post('payfast/invoice-payment/{token}', [PayfastPaymentController::class, 'createInvoicePaymentFromLink'])->name('payfast.create-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'payfast/invoice/success/{token}', [PayfastPaymentController::class, 'invoiceSuccessFromLink'])->name('payfast.invoice.success.from-link');

        // Iyzipay invoice payment processing
        Route::post('iyzipay/create-invoice-payment', [IyzipayPaymentController::class, 'createInvoicePayment'])->name('iyzipay.create-invoice-payment');
        Route::post('iyzipay/invoice-payment', [IyzipayPaymentController::class, 'processInvoicePayment'])->name('iyzipay.invoice.payment');
        Route::post('iyzipay/invoice-payment/{token}', [IyzipayPaymentController::class, 'processInvoicePaymentFromLink'])->name('iyzipay.invoice.payment.link');

        Route::post('aamarpay/invoice-payment/{token}', [AamarpayPaymentController::class, 'processInvoicePaymentFromLink'])->name('aamarpay.invoice.payment.link');
        Route::match(['GET', 'POST'], 'aamarpay/invoice/success/{token}', [AamarpayPaymentController::class, 'invoiceSuccessFromLink'])->name('aamarpay.invoice.success.link');
        Route::post('midtrans/invoice-payment/{token}', [MidtransPaymentController::class, 'processInvoicePaymentFromLink'])->name('midtrans.invoice.payment.link');
        Route::match(['GET', 'POST'], 'midtrans/invoice/success/{token}', [MidtransPaymentController::class, 'invoiceSuccessFromLink'])->name('midtrans.invoice.success.link');
        Route::post('yookassa/invoice-payment/{token}', [YooKassaPaymentController::class, 'processInvoicePaymentFromLink'])->name('yookassa.invoice.payment.link');
        Route::match(['GET', 'POST'], 'yookassa/invoice/success/{token}', [YooKassaPaymentController::class, 'invoiceSuccessFromLink'])->name('yookassa.invoice.success.link');
        Route::post('paiement/invoice-payment/{token}', [PaiementPaymentController::class, 'processInvoicePaymentFromLink'])->name('paiement.invoice.payment.link');
        Route::match(['GET', 'POST'], 'paiement/invoice/success/{token}', [PaiementPaymentController::class, 'invoiceSuccessFromLink'])->name('paiement.invoice.success.link');
        Route::match(['GET', 'POST'], 'paiement/invoice/callback-link', [PaiementPaymentController::class, 'invoiceCallback'])->name('paiement.invoice.callback.link');
        Route::post('cinetpay/invoice-payment/{token}', [CinetPayPaymentController::class, 'processInvoicePaymentFromLink'])->name('cinetpay.invoice.payment.link');
        Route::match(['GET', 'POST'], 'cinetpay/invoice/success/{token}', [CinetPayPaymentController::class, 'invoiceSuccessFromLink'])->name('cinetpay.invoice.success.link');
        Route::match(['GET', 'POST'], 'cinetpay/invoice/callback-link', [CinetPayPaymentController::class, 'invoiceCallback'])->name('cinetpay.invoice.callback.link');
        Route::post('payhere/invoice-payment/{token}', [PayHerePaymentController::class, 'processInvoicePaymentFromLink'])->name('payhere.invoice.payment.link');
        Route::match(['GET', 'POST'], 'payhere/invoice/success/{token}', [PayHerePaymentController::class, 'invoiceSuccessFromLink'])->name('payhere.invoice.success.link');
        Route::match(['GET', 'POST'], 'payhere/invoice/callback-link', [PayHerePaymentController::class, 'invoiceCallback'])->name('payhere.invoice.callback.link');
        Route::post('xendit/create-invoice-payment', [XenditPaymentController::class, 'createInvoicePayment'])->name('xendit.create-invoice-payment');
        Route::post('paytr/create-invoice-payment', [PayTRPaymentController::class, 'createInvoicePayment'])->name('paytr.create-invoice-payment');
        Route::post('midtrans/create-invoice-payment', [MidtransPaymentController::class, 'createInvoicePayment'])->name('midtrans.create-invoice-payment');
        Route::match(['GET', 'POST'], '/midtrans/invoice/success', [MidtransPaymentController::class, 'invoiceSuccess'])->name('midtrans.invoice.success');
        Route::match(['GET', 'POST'], '/midtrans/invoice/callback', [MidtransPaymentController::class, 'invoiceCallback'])->name('midtrans.invoice.callback');
        Route::post('khalti/invoice-payment/{token}', [KhaltiPaymentController::class, 'processInvoicePaymentFromLink'])->name('khalti.process-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'khalti/invoice/success/{token}', [KhaltiPaymentController::class, 'invoiceSuccessFromLink'])->name('khalti.invoice-success-from-link');
        Route::post('easebuzz/invoice-payment/{token}', [EasebuzzPaymentController::class, 'createInvoicePaymentFromLink'])->name('easebuzz.create-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'easebuzz/invoice/success/{token}', [EasebuzzPaymentController::class, 'invoiceSuccessFromLink'])->name('easebuzz.invoice.success.from-link');
        Route::post('ozow/invoice-payment/{token}', [OzowPaymentController::class, 'createInvoicePaymentFromLink'])->name('ozow.create-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'ozow/invoice/success/{token}', [OzowPaymentController::class, 'invoiceSuccessFromLink'])->name('ozow.invoice.success.from-link');
        Route::post('cashfree/invoice-payment/{token}', [CashfreeController::class, 'createInvoicePaymentFromLink'])->name('cashfree.create-invoice-payment-from-link');
        Route::post('cashfree/verify-invoice-payment-from-link/{token}', [CashfreeController::class, 'verifyInvoicePaymentFromLink'])->name('cashfree.verify-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'cashfree/invoice/success/{token}', [CashfreeController::class, 'invoiceSuccessFromLink'])->name('cashfree.invoice.success.from-link');
        Route::post('cashfree/invoice/callback-from-link', [CashfreeController::class, 'invoiceCallbackFromLink'])->name('cashfree.invoice.callback.from-link');
        Route::post('paytabs/invoice-payment/{token}', [PayTabsPaymentController::class, 'createInvoicePaymentFromLink'])->name('paytabs.create-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'paytabs/invoice/success/{token}', [PayTabsPaymentController::class, 'invoiceSuccessFromLink'])->name('paytabs.invoice.success.from-link');
        Route::post('paytabs/invoice/callback-from-link', [PayTabsPaymentController::class, 'invoiceCallbackFromLink'])->name('paytabs.invoice.callback.from-link');
        Route::post('skrill/invoice-payment/{token}', [SkrillPaymentController::class, 'createInvoicePaymentFromLink'])->name('skrill.create-invoice-payment-from-link');
        Route::match(['GET', 'POST'], 'skrill/invoice/success/{token}', [SkrillPaymentController::class, 'invoiceSuccessFromLink'])->name('skrill.invoice.success.from-link');
        Route::post('skrill/invoice/callback-from-link', [SkrillPaymentController::class, 'invoiceCallbackFromLink'])->name('skrill.invoice.callback.from-link');
        Route::post('coingate/invoice-payment', [CoinGatePaymentController::class, 'createInvoicePaymentFromLink'])->name('coingate.invoice.callback.from-link');
        Route::post('paiement/create-invoice-payment', [PaiementPaymentController::class, 'createInvoicePayment'])->name('paiement.create-invoice-payment');
        Route::post('paiement/invoice-payment', [PaiementPaymentController::class, 'processInvoicePayment'])->name('paiement.invoice.payment');
        Route::post('authorizenet/create-invoice-payment', [AuthorizeNetPaymentController::class, 'createInvoicePayment'])->name('authorizenet.create-invoice-payment');
        Route::post('authorizenet/process-invoice-payment', [AuthorizeNetPaymentController::class, 'processInvoicePayment'])->name('authorizenet.process-invoice-payment');

        Route::get('payments/authorizenet/invoice-success', [AuthorizeNetPaymentController::class, 'invoiceSuccess'])->name('authorizenet.invoice.success');
        Route::post('easebuzz/process-invoice-payment', [EasebuzzPaymentController::class, 'processInvoicePayment'])->name('easebuzz.process-invoice-payment');
        Route::post('ozow/process-invoice-payment', [OzowPaymentController::class, 'processInvoicePayment'])->name('ozow.process-invoice-payment');
        Route::match(['GET', 'POST'], 'payments/ozow/invoice-success', [OzowPaymentController::class, 'invoiceSuccess'])->name('ozow.invoice.success');
    });

// FedaPay callback (public route)
Route::match(['GET', 'POST'], 'payments/fedapay/callback', [FedaPayPaymentController::class, 'callback'])->name('fedapay.callback');
Route::match(['GET', 'POST'], 'payments/fedapay/invoice-callback', [FedaPayPaymentController::class, 'invoiceCallback'])->name('fedapay.invoice.callback');
Route::match(['GET', 'POST'], 'payments/fedapay/invoice-link-callback', [FedaPayPaymentController::class, 'invoiceLinkCallback'])->name('fedapay.invoice.link.callback');

// YooKassa success/callback (public routes)
Route::get('payments/yookassa/success', [YooKassaPaymentController::class, 'success'])->name('yookassa.success');
Route::post('payments/yookassa/callback', [YooKassaPaymentController::class, 'callback'])->name('yookassa.callback');
Route::get('payments/yookassa/invoice-success', [YooKassaPaymentController::class, 'invoiceSuccess'])->name('yookassa.invoice.success');
Route::post('payments/yookassa/invoice-callback', [YooKassaPaymentController::class, 'invoiceCallback'])->name('yookassa.invoice.callback');

// Nepalste success/callback (public routes)
Route::get('payments/nepalste/success', [NepalstePaymentController::class, 'success'])->name('nepalste.success');
Route::post('payments/nepalste/callback', [NepalstePaymentController::class, 'callback'])->name('nepalste.callback');

// PayTR callback (public route)
Route::post('payments/paytr/callback', [PayTRPaymentController::class, 'callback'])->name('paytr.callback');
Route::get('payments/paytr/invoice-success', [PayTRPaymentController::class, 'invoiceSuccess'])->name('paytr.invoice.success');
Route::get('payments/mollie/invoice-success', [MolliePaymentController::class, 'invoiceSuccess'])->name('mollie.invoice.success');
Route::post('payments/mollie/invoice-callback', [MolliePaymentController::class, 'invoiceCallback'])->name('mollie.invoice.callback');
Route::get('payments/toyyibpay/invoice-success', [ToyyibPayPaymentController::class, 'invoiceSuccess'])->name('toyyibpay.invoice.success');
Route::post('payments/toyyibpay/invoice-callback', [ToyyibPayPaymentController::class, 'invoiceCallback'])->name('toyyibpay.invoice.callback');

// PayTabs callback (public route)
Route::match(['GET', 'POST'], 'payments/paytabs/callback', [PayTabsPaymentController::class, 'callback'])->name('paytabs.callback');
Route::get('payments/paytabs/success', [PayTabsPaymentController::class, 'success'])->name('paytabs.success');
Route::get('payments/paytabs/invoice-success', [PayTabsPaymentController::class, 'invoiceSuccess'])->name('paytabs.invoice.success');
Route::post('payments/paytabs/invoice-callback', [PayTabsPaymentController::class, 'invoiceCallback'])->name('paytabs.invoice.callback');

// Tap payment routes (public routes)
Route::get('payments/tap/success', [TapPaymentController::class, 'success'])->name('tap.success');
Route::post('payments/tap/callback', [TapPaymentController::class, 'callback'])->name('tap.callback');
Route::get('payments/tap/invoice-success', [TapPaymentController::class, 'invoiceSuccess'])->name('tap.invoice.success');
Route::post('payments/tap/invoice-callback', [TapPaymentController::class, 'invoiceCallback'])->name('tap.invoice.callback');

// Aamarpay payment routes (public routes)
Route::match(['GET', 'POST'], 'payments/aamarpay/success', [AamarpayPaymentController::class, 'success'])->name('aamarpay.success');
Route::post('payments/aamarpay/callback', [AamarpayPaymentController::class, 'callback'])->name('aamarpay.callback');

// PayFast payment routes (public routes)
Route::get('payments/payfast/success', [PayfastPaymentController::class, 'success'])->name('payfast.success');
Route::post('payments/payfast/callback', [PayfastPaymentController::class, 'callback'])->name('payfast.callback');

// CoinGate callback (public route)
Route::match(['GET', 'POST'], 'payments/coingate/callback', [CoinGatePaymentController::class, 'callback'])->name('coingate.callback');

// CinetPay invoice payment routes (public routes)
Route::get('payments/cinetpay/invoice-success', [CinetPayPaymentController::class, 'invoiceSuccess'])->name('cinetpay.invoice.success');
Route::post('payments/cinetpay/invoice-callback', [CinetPayPaymentController::class, 'invoiceCallback'])->name('cinetpay.invoice.callback');

// PayHere invoice payment routes (public routes)
Route::get('payments/payhere/invoice-success', [PayHerePaymentController::class, 'invoiceSuccess'])->name('payhere.invoice.success');
Route::post('payments/payhere/invoice-callback', [PayHerePaymentController::class, 'invoiceCallback'])->name('payhere.invoice.callback');

// Xendit payment routes (public routes)
Route::get('payments/xendit/success', [XenditPaymentController::class, 'success'])->name('xendit.success');
Route::post('payments/xendit/callback', [XenditPaymentController::class, 'callback'])->name('xendit.callback');
Route::get('payments/xendit/invoice-success', [XenditPaymentController::class, 'invoiceSuccess'])->name('xendit.invoice.success');

Route::post('/landing-page/subscribe', [LandingPageController::class, 'subscribe'])->name('landing-page.subscribe');
Route::post('/landing-page/contact', [LandingPageController::class, 'submitContact'])->name('landing-page.contact');
Route::get('/page/{slug}', [CustomPageController::class, 'show'])->name('custom-page.show');

Route::get('/translations/{locale}', [TranslationController::class, 'getTranslations'])->name('translations');
Route::get('/initial-locale', [TranslationController::class, 'getInitialLocale'])->name('initial-locale');

// Invoice preview route (public, no auth required)
Route::get('invoice-preview', [InvoicePreviewController::class, 'preview'])->name('invoice.preview');

Route::middleware(['auth', 'verified'])->group(function () {
    // Home: the ERP home for ERP staff, the project dashboard for everyone else.
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Mzitshwa AI assistant: every signed-in user; what it can see follows their roles.
    Route::prefix('mzitshwa')->name('mzitshwa.')->controller(MzitshwaController::class)->group(function () {
        Route::get('status', 'status')->name('status');
        Route::post('chat', 'chat')->middleware('throttle:20,1')->name('chat');
        Route::post('action', 'action')->middleware('throttle:20,1')->name('action');
        Route::get('conversations', 'conversations')->name('conversations');
        Route::get('conversations/{conversation}', 'show')->name('conversations.show');
        Route::delete('conversations/{conversation}', 'destroy')->name('conversations.destroy');
    });

    // API route for getting invoice payment methods (accessible to authenticated users)
    Route::get('api/invoices/{invoice}/payment-methods', [InvoicePaymentController::class, 'getPaymentMethods'])->name('api.invoices.payment-methods');
    Route::post('benefit/create-invoice-payment', [BenefitPaymentController::class, 'createInvoicePayment'])->name('benefit.create-invoice-payment');
    Route::get('/landing-page', [LandingPageController::class, 'settings'])->middleware('permission:landing_page_manage')->name('landing-page');

    // Email Templates routes
    Route::get('email-templates', [EmailTemplateController::class, 'index'])->middleware('permission:email_template_view_any')->name('email-templates.index');
    Route::get('email-templates/{emailTemplate}', [EmailTemplateController::class, 'show'])->middleware('permission:email_template_view')->name('email-templates.show');
    Route::put('email-templates/{emailTemplate}/settings', [EmailTemplateController::class, 'updateSettings'])->middleware('permission:email_template_update')->name('email-templates.update-settings');
    Route::put('email-templates/{emailTemplate}/content', [EmailTemplateController::class, 'updateContent'])->middleware('permission:email_template_update')->name('email-templates.update-content');

    // Notification Templates routes
    Route::get('notification-templates', [NotificationTemplateController::class, 'index'])->middleware('permission:notification_template_view_any')->name('notification-templates.index');
    Route::get('notification-templates/{notificationTemplate}', [NotificationTemplateController::class, 'show'])->middleware('permission:notification_template_view')->name('notification-templates.show');
    Route::put('notification-templates/{notificationTemplate}/settings', [NotificationTemplateController::class, 'updateSettings'])->middleware('permission:notification_template_update')->name('notification-templates.update-settings');
    Route::put('notification-templates/{notificationTemplate}/content', [NotificationTemplateController::class, 'updateContent'])->middleware('permission:notification_template_update')->name('notification-templates.update-content');

    // SaaS-only routes
    Route::middleware('saas.only')->group(function () {
        // Plans routes - accessible without plan check
        Route::get('plans', [PlanController::class, 'index'])->middleware('permission:plan_view_any')->name('plans.index');
        Route::post('plans/request', [PlanController::class, 'requestPlan'])->middleware('permission:plan_request')->name('plans.request');
        Route::post('plans/cancel-request', [PlanController::class, 'cancelRequest'])->middleware('permission:plan_request')->name('plans.cancel-request');
        Route::post('plans/trial', [PlanController::class, 'startTrial'])->middleware('permission:plan_trial')->name('plans.trial');
        Route::post('plans/subscribe', [PlanController::class, 'subscribe'])->middleware('permission:plan_subscribe')->name('plans.subscribe');
        Route::post('plans/coupons/validate', [CouponController::class, 'validate'])->name('coupons.validate');

        // My Plan routes - for company users to view their own data
        Route::get('my-plan-requests', [PlanRequestController::class, 'myRequests'])->name('my-plan-requests.index');
        Route::delete('my-plan-requests/{planRequest}', [PlanRequestController::class, 'cancelMyRequest'])->name('my-plan-requests.cancel');
        Route::get('my-plan-orders', [PlanOrderController::class, 'myOrders'])->name('my-plan-orders.index');

        // Payment routes - accessible without plan check
        Route::post('payments/stripe', [StripePaymentController::class, 'processPayment'])->name('stripe.payment');
        Route::post('payments/paypal', [PayPalPaymentController::class, 'processPayment'])->name('paypal.payment');
        Route::post('payments/bank', [BankPaymentController::class, 'processPayment'])->name('bank.payment');
        Route::post('payments/paystack', [PaystackPaymentController::class, 'processPayment'])->name('paystack.payment');
        Route::post('payments/flutterwave', [FlutterwavePaymentController::class, 'processPayment'])->name('flutterwave.payment');
        Route::post('payments/paytabs', [PayTabsPaymentController::class, 'processPayment'])->name('paytabs.payment');
        Route::post('payments/skrill', [SkrillPaymentController::class, 'processPayment'])->name('skrill.payment');
        Route::post('payments/coingate', [CoinGatePaymentController::class, 'processPayment'])->name('coingate.payment');
        Route::post('payments/payfast', [PayfastPaymentController::class, 'processPayment'])->name('payfast.payment');
        Route::post('payments/mollie', [MolliePaymentController::class, 'processPayment'])->name('mollie.payment');
        Route::post('payments/toyyibpay', [ToyyibPayPaymentController::class, 'processPayment'])->name('toyyibpay.payment');
        Route::post('payments/iyzipay', [IyzipayPaymentController::class, 'processPayment'])->name('iyzipay.payment');
        Route::post('payments/benefit', [BenefitPaymentController::class, 'processPayment'])->name('benefit.payment');
        Route::post('payments/ozow', [OzowPaymentController::class, 'processPayment'])->name('ozow.payment');
        Route::post('payments/easebuzz', [EasebuzzPaymentController::class, 'processPayment'])->name('easebuzz.payment');
        Route::post('payments/khalti', [KhaltiPaymentController::class, 'processPayment'])->name('khalti.payment');
        Route::post('payments/authorizenet', [AuthorizeNetPaymentController::class, 'processPayment'])->name('authorizenet.payment');
        Route::post('payments/fedapay', [FedaPayPaymentController::class, 'processPayment'])->name('fedapay.payment');
        Route::post('payments/payhere', [PayHerePaymentController::class, 'processPayment'])->name('payhere.payment');
        Route::post('payments/cinetpay', [CinetPayPaymentController::class, 'processPayment'])->name('cinetpay.payment');
        Route::post('payments/paiement', [PaiementPaymentController::class, 'processPayment'])->name('paiement.payment');
        Route::post('payments/nepalste', [NepalstePaymentController::class, 'processPayment'])->name('nepalste.payment');
        Route::post('payments/yookassa', [YooKassaPaymentController::class, 'processPayment'])->name('yookassa.payment');
        Route::post('payments/aamarpay', [AamarpayPaymentController::class, 'processPayment'])->name('aamarpay.payment');
        Route::post('payments/midtrans', [MidtransPaymentController::class, 'processPayment'])->name('midtrans.payment');

        // Other payment creation routes
        Route::post('tap/create-payment', [TapPaymentController::class, 'createPayment'])->name('tap.create-payment');
        Route::post('xendit/create-payment', [XenditPaymentController::class, 'createPayment'])->name('xendit.create-payment');
        Route::post('payments/paytr/create-token', [PayTRPaymentController::class, 'createPaymentToken'])->name('paytr.create-token');

        Route::post('iyzipay/create-form', [IyzipayPaymentController::class, 'createPaymentForm'])->name('iyzipay.create-form');
        Route::post('benefit/create-session', [BenefitPaymentController::class, 'createPaymentSession'])->name('benefit.create-session');
        Route::post('ozow/create-payment', [OzowPaymentController::class, 'createPayment'])->name('ozow.create-payment');
        Route::post('easebuzz/create-payment', [EasebuzzPaymentController::class, 'createPayment'])->name('easebuzz.create-payment');
        Route::post('khalti/create-payment', [KhaltiPaymentController::class, 'createPayment'])->name('khalti.create-payment');
        Route::post('authorizenet/create-form', [AuthorizeNetPaymentController::class, 'createPaymentForm'])->name('authorizenet.create-form');
        Route::post('fedapay/create-payment', [FedaPayPaymentController::class, 'createPayment'])->name('fedapay.create-payment');
        Route::post('payhere/create-payment', [PayHerePaymentController::class, 'createPayment'])->name('payhere.create-payment');
        Route::post('cinetpay/create-payment', [CinetPayPaymentController::class, 'createPayment'])->name('cinetpay.create-payment');
        Route::post('paiement/create-payment', [PaiementPaymentController::class, 'createPayment'])->name('paiement.create-payment');
        Route::post('nepalste/create-payment', [NepalstePaymentController::class, 'createPayment'])->name('nepalste.create-payment');
        Route::post('yookassa/create-payment', [YooKassaPaymentController::class, 'createPayment'])->name('yookassa.create-payment');
        Route::post('yookassa/create-invoice-payment', [YooKassaPaymentController::class, 'createInvoicePayment'])->name('yookassa.create-invoice-payment');
        Route::post('aamarpay/create-payment', [AamarpayPaymentController::class, 'createPayment'])->name('aamarpay.create-payment');
        Route::post('midtrans/create-payment', [MidtransPaymentController::class, 'createPayment'])->name('midtrans.create-payment');

        // Route moved to CSRF-excluded section above

        // Payment success/callback routes
        Route::post('payments/skrill/callback', [SkrillPaymentController::class, 'callback'])->name('skrill.callback');
        Route::post('skrill/create-invoice-payment', [SkrillPaymentController::class, 'processInvoicePayment'])->name('skrill.create-invoice-payment');
        Route::post('coingate/create-invoice-payment', [CoinGatePaymentController::class, 'processInvoicePayment'])->name('coingate.create-invoice-payment');
        Route::post('payfast/create-invoice-payment', [PayfastPaymentController::class, 'processInvoicePayment'])->name('payfast.create-invoice-payment');
        Route::get('payments/paytr/success', [PayTRPaymentController::class, 'success'])->name('paytr.success');
        Route::get('payments/paytr/failure', [PayTRPaymentController::class, 'failure'])->name('paytr.failure');
        Route::get('payments/mollie/success', [MolliePaymentController::class, 'success'])->name('mollie.success');
        Route::post('payments/mollie/callback', [MolliePaymentController::class, 'callback'])->name('mollie.callback');
        Route::match(['GET', 'POST'], 'payments/toyyibpay/success', [ToyyibPayPaymentController::class, 'success'])->name('toyyibpay.success');
        Route::post('payments/toyyibpay/callback', [ToyyibPayPaymentController::class, 'callback'])->name('toyyibpay.callback');
        Route::get('payments/ozow/success', [OzowPaymentController::class, 'success'])->name('ozow.success');
        Route::post('payments/ozow/callback', [OzowPaymentController::class, 'callback'])->name('ozow.callback');
        Route::get('payments/payhere/success', [PayHerePaymentController::class, 'success'])->name('payhere.success');
        Route::post('payments/payhere/callback', [PayHerePaymentController::class, 'callback'])->name('payhere.callback');
        Route::get('payments/cinetpay/success', [CinetPayPaymentController::class, 'success'])->name('cinetpay.success');
        Route::post('payments/cinetpay/callback', [CinetPayPaymentController::class, 'callback'])->name('cinetpay.callback');
        Route::get('payments/paiement/success', [PaiementPaymentController::class, 'success'])->name('paiement.success');
        Route::post('payments/paiement/callback', [PaiementPaymentController::class, 'callback'])->name('paiement.callback');
        Route::get('payments/paiement/invoice-success', [PaiementPaymentController::class, 'invoiceSuccess'])->name('paiement.invoice.success');
        Route::post('payments/paiement/invoice-callback', [PaiementPaymentController::class, 'invoiceCallback'])->name('paiement.invoice.callback');
        Route::post('payments/midtrans/callback', [MidtransPaymentController::class, 'callback'])->name('midtrans.callback');
        Route::get('mercadopago/success', [MercadoPagoController::class, 'success'])->name('mercadopago.success');
        Route::get('mercadopago/failure', [MercadoPagoController::class, 'failure'])->name('mercadopago.failure');
        Route::get('mercadopago/pending', [MercadoPagoController::class, 'pending'])->name('mercadopago.pending');
        Route::post('mercadopago/webhook', [MercadoPagoController::class, 'webhook'])->name('mercadopago.webhook');
        Route::post('authorizenet/test-connection', [AuthorizeNetPaymentController::class, 'testConnection'])->name('authorizenet.test-connection');
    }); // End SaaS-only routes

    // All other routes require plan access check and plan limits monitoring
    Route::middleware(['plan.access', 'plan.limits', 'erp.module'])->group(function () {
        // Workspace routes
        Route::get('workspaces', [WorkspaceController::class, 'index'])->middleware('permission:workspace_view_any')->name('workspaces.index');
        Route::get('workspaces/create', [WorkspaceController::class, 'create'])->middleware('permission:workspace_create')->name('workspaces.create');
        Route::post('workspaces', [WorkspaceController::class, 'store'])->middleware('permission:workspace_create')->name('workspaces.store');
        Route::get('workspaces/{workspace}', [WorkspaceController::class, 'show'])->whereNumber('workspace')->middleware('permission:workspace_view')->name('workspaces.show');
        Route::get('workspaces/{workspace}/edit', [WorkspaceController::class, 'edit'])->middleware('permission:workspace_update')->name('workspaces.edit');
        Route::put('workspaces/{workspace}', [WorkspaceController::class, 'update'])->middleware('permission:workspace_update')->name('workspaces.update');
        Route::patch('workspaces/{workspace}', [WorkspaceController::class, 'update'])->middleware('permission:workspace_update');
        Route::delete('workspaces/{workspace}', [WorkspaceController::class, 'destroy'])->middleware('permission:workspace_delete')->name('workspaces.destroy');

        Route::get('workspaces/check-limits', [WorkspaceController::class, 'checkLimits'])->middleware('permission:workspace_view_any')->name('workspaces.check-limits');
        Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->middleware('permission:workspace_switch')->name('workspaces.switch');
        Route::post('workspaces/{workspace}/invitations', [WorkspaceInvitationController::class, 'store'])->middleware('permission:workspace_invite_members')->name('workspace.invitations.store');
        Route::delete('workspaces/{workspace}/members/{user}', [WorkspaceController::class, 'removeMember'])->middleware('permission:workspace_manage_members')->name('workspace.remove-member');
        Route::post('workspaces/{workspace}/leave', [WorkspaceController::class, 'leaveWorkspace'])->middleware('permission:workspace_leave')->name('workspaces.leave');
        Route::get('workspaces/user-workspace-count', [WorkspaceController::class, 'getUserWorkspaceCount'])->name('workspaces.user-workspace-count');
        Route::post('invitations/{invitation}/resend', [WorkspaceInvitationController::class, 'resend'])->middleware('permission:workspace_invite_members')->name('invitations.resend');
        Route::delete('invitations/{invitation}', [WorkspaceInvitationController::class, 'destroy'])->middleware('permission:workspace_invite_members')->name('invitations.destroy');
        Route::get('project-dashboard', [DashboardController::class, 'projects'])->name('projects.dashboard');
        Route::get('dashboard/redirect', [DashboardController::class, 'redirectToFirstAvailablePage'])->name('dashboard.redirect');

        Route::get('media-library', function () {
            return Inertia::render('media-library');
        })->name('media-library');

        Route::get('chatgpt', function () {
            return Inertia::render('examples/chatgpt-demo');
        })->name('chatgpt');

        // Workload / capacity view
        Route::get('workload', [WorkloadController::class, 'index'])->name('workload.index');

        // In-app notifications (non-API routes)
        Route::get('notifications', [InAppNotificationController::class, 'index'])->name('notifications.index');

        // Roles routes
        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:role_view_any')->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:role_create')->name('roles.store');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:role_update')->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:role_delete')->name('roles.destroy');

        // Permissions routes with granular permissions
        Route::get('permissions', [PermissionController::class, 'index'])->middleware('permission:permission_view_any')->name('permissions.index');
        Route::post('permissions/assign', [PermissionController::class, 'assign'])->middleware('permission:permission_assign')->name('permissions.assign');
        Route::post('permissions/manage', [PermissionController::class, 'manage'])->middleware('permission:permission_manage')->name('permissions.manage');

        // Roles routes
        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:role_view_any')->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:role_create')->name('roles.store');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:role_update')->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:role_delete')->name('roles.destroy');

        // Permissions routes with granular permissions
        Route::get('permissions', [PermissionController::class, 'index'])->middleware('permission:permission_view_any')->name('permissions.index');
        Route::post('permissions/assign', [PermissionController::class, 'assign'])->middleware('permission:permission_assign')->name('permissions.assign');
        Route::post('permissions/manage', [PermissionController::class, 'manage'])->middleware('permission:permission_manage')->name('permissions.manage');

        // SaaS-only admin routes
        Route::middleware('saas.only')->group(function () {
            // Plans management routes (admin only)
            Route::get('plans/create', [PlanController::class, 'create'])->middleware('permission:plan_create')->name('plans.create');
            Route::post('plans', [PlanController::class, 'store'])->middleware('permission:plan_create')->name('plans.store');
            Route::get('plans/{plan}/edit', [PlanController::class, 'edit'])->middleware('permission:plan_update')->name('plans.edit');
            Route::put('plans/{plan}', [PlanController::class, 'update'])->middleware('permission:plan_update')->name('plans.update');
            Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->middleware('permission:plan_delete')->name('plans.destroy');
            Route::post('plans/{plan}/toggle-status', [PlanController::class, 'toggleStatus'])->middleware('permission:plan_update')->name('plans.toggle-status');

            // Plan Orders routes
            Route::get('plan-orders', [PlanOrderController::class, 'index'])->middleware('permission:plan_manage_orders')->name('plan-orders.index');
            Route::post('plan-orders/{planOrder}/approve', [PlanOrderController::class, 'approve'])->middleware('permission:plan_approve_orders')->name('plan-orders.approve');
            Route::post('plan-orders/{planOrder}/reject', [PlanOrderController::class, 'reject'])->middleware('permission:plan_reject_orders')->name('plan-orders.reject');

            // Plan Requests routes
            Route::get('plan-requests', [PlanRequestController::class, 'index'])->middleware('permission:plan_manage_requests')->name('plan-requests.index');
            Route::post('plan-requests/{planRequest}/approve', [PlanRequestController::class, 'approve'])->middleware('permission:plan_manage_requests')->name('plan-requests.approve');
            Route::post('plan-requests/{planRequest}/reject', [PlanRequestController::class, 'reject'])->middleware('permission:plan_manage_requests')->name('plan-requests.reject');
            Route::delete('plan-requests/{planRequest}', [PlanRequestController::class, 'destroy'])->middleware('permission:plan_manage_requests')->name('plan-requests.destroy');

            // Coupons routes
            Route::get('coupons', [CouponController::class, 'index'])->middleware('permission:coupon_view_any')->name('coupons.index');
            Route::get('coupons/{coupon}', [CouponController::class, 'show'])->middleware('permission:coupon_view')->name('coupons.show');
            Route::post('coupons', [CouponController::class, 'store'])->middleware('permission:coupon_create')->name('coupons.store');
            Route::put('coupons/{coupon}', [CouponController::class, 'update'])->middleware('permission:coupon_update')->name('coupons.update');
            Route::put('coupons/{coupon}/toggle-status', [CouponController::class, 'toggleStatus'])->middleware('permission:coupon_toggle_status')->name('coupons.toggle-status');
            Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])->middleware('permission:coupon_delete')->name('coupons.destroy');

            // Companies routes
            Route::get('companies', [CompanyController::class, 'index'])->middleware('permission:company_view_any')->name('companies.index');
            Route::post('companies', [CompanyController::class, 'store'])->middleware('permission:company_create')->name('companies.store');
            Route::put('companies/{company}', [CompanyController::class, 'update'])->middleware('permission:company_update')->name('companies.update');
            Route::delete('companies/{company}', [CompanyController::class, 'destroy'])->middleware('permission:company_delete')->name('companies.destroy');
            Route::put('companies/{company}/reset-password', [CompanyController::class, 'resetPassword'])->middleware('permission:company_reset_password')->name('companies.reset-password');
            Route::put('companies/{company}/toggle-status', [CompanyController::class, 'toggleStatus'])->middleware('permission:company_toggle_status')->name('companies.toggle-status');
            Route::get('companies/{company}/plans', [CompanyController::class, 'getPlans'])->middleware('permission:company_manage_plans')->name('companies.plans');
            Route::put('companies/{company}/upgrade-plan', [CompanyController::class, 'upgradePlan'])->middleware('permission:company_upgrade_plan')->name('companies.upgrade-plan');

            // Companies import/export routes
            Route::get('/companies/export', [ExportImportController::class, 'export'])
                ->name('companies.export')
                ->middleware('permission:company_view_any');
            Route::post('/companies/import', [ExportImportController::class, 'import'])
                ->name('companies.import')
                ->middleware('permission:company_create');
            Route::get('/companies/template', [ExportImportController::class, 'getTemplate'])
                ->name('companies.template')
                ->middleware('permission:company_view_any');
            Route::post('/companies/import/data', [ExportImportController::class, 'importData'])
                ->name('companies.import.data')
                ->middleware('permission:company_create');
        });

        // Projects export/import routes
        Route::get('/projects/export', [ExportImportController::class, 'export'])
            ->name('projects.export')
            ->middleware('permission:project_view_any');
        Route::post('/projects/import', [ExportImportController::class, 'import'])
            ->name('projects.import')
            ->middleware('permission:project_create');
        Route::get('/projects/template', [ExportImportController::class, 'getTemplate'])
            ->name('projects.template')
            ->middleware('permission:project_view_any');
        Route::post('/projects/import/data', [ExportImportController::class, 'importData'])
            ->name('projects.import.data')
            ->middleware('permission:project_create');

        // Invoices export/import routes
        Route::get('/invoices/export', [ExportImportController::class, 'export'])
            ->name('invoices.export')
            ->middleware('permission:invoice_view_any');
        Route::post('/invoices/import', [ExportImportController::class, 'import'])
            ->name('invoices.import')
            ->middleware('permission:invoice_create');
        Route::get('/invoices/template', [ExportImportController::class, 'getTemplate'])
            ->name('invoices.template')
            ->middleware('permission:invoice_view_any');
        Route::post('/invoices/import/data', [ExportImportController::class, 'importData'])
            ->name('invoices.import.data')
            ->middleware('permission:invoice_create');

        // Two-step import routes (for React frontend)
        Route::post('/csv/import', [ExportImportController::class, 'fileImport'])
            ->name('csv.import');
        Route::get('/import/csv/modal/', [ExportImportController::class, 'fileImportModal'])
            ->name('csv.import.modal');

        // Newsletter routes
        Route::get('newsletters', [NewsletterController::class, 'index'])->middleware('permission:newsletter_view_any')->name('newsletters.index');
        Route::post('newsletters', [NewsletterController::class, 'store'])->middleware('permission:newsletter_create')->name('newsletters.store');
        Route::put('newsletters/{newsletter}', [NewsletterController::class, 'update'])->middleware('permission:newsletter_update')->name('newsletters.update');
        Route::delete('newsletters/{newsletter}', [NewsletterController::class, 'destroy'])->whereNumber('newsletter')->middleware('permission:newsletter_delete')->name('newsletters.destroy');
        Route::put('newsletters/{newsletter}/toggle-status', [NewsletterController::class, 'toggleStatus'])->middleware('permission:newsletter_toggle_status')->name('newsletters.toggle-status');
        Route::delete('newsletters/bulk-delete', [NewsletterController::class, 'bulkDelete'])->middleware('permission:newsletter_bulk_operations')->name('newsletters.bulk-delete');
        Route::get('newsletters/export', [NewsletterController::class, 'export'])->middleware('permission:newsletter_export')->name('newsletters.export');

        // Contact routes
        Route::get('contacts', [ContactController::class, 'index'])->middleware('permission:contact_view_any')->name('contacts.index');
        Route::post('contacts', [ContactController::class, 'store'])->middleware('permission:contact_create')->name('contacts.store');
        Route::put('contacts/{contact}', [ContactController::class, 'update'])->middleware('permission:contact_update')->name('contacts.update');
        Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->middleware('permission:contact_delete')->name('contacts.destroy');
        Route::delete('contacts/bulk-delete', [ContactController::class, 'bulkDelete'])->middleware('permission:contact_bulk_operations')->name('contacts.bulk-delete');
        Route::get('contacts/export', [ContactController::class, 'export'])->middleware('permission:contact_export')->name('contacts.export');

        // Referral routes
        Route::middleware('permission:referral_view_any')->group(function () {
            Route::get('referral', [ReferralController::class, 'index'])->middleware('permission:referral_view_any')->name('referral.index');
            Route::get('referral/referred-users', [ReferralController::class, 'getReferredUsers'])->middleware('permission:referral_view_any')->name('referral.referred-users');
            Route::post('referral/settings', [ReferralController::class, 'updateSettings'])->middleware('permission:referral_manage')->name('referral.settings.update');
            Route::post('referral/payout-request', [ReferralController::class, 'createPayoutRequest'])->middleware('permission:referral_payout')->name('referral.payout-request.create');
            Route::post('referral/payout-request/{payoutRequest}/approve', [ReferralController::class, 'approvePayoutRequest'])->middleware('permission:referral_approve_payout')->name('referral.payout-request.approve');
            Route::post('referral/payout-request/{payoutRequest}/reject', [ReferralController::class, 'rejectPayoutRequest'])->middleware('permission:referral_reject_payout')->name('referral.payout-request.reject');
        });

        // Currencies routes
        Route::get('currencies', [CurrencyController::class, 'index'])->middleware('permission:currency_view_any')->name('currencies.index');
        Route::post('currencies', [CurrencyController::class, 'store'])->middleware('permission:currency_create')->name('currencies.store');
        Route::put('currencies/{currency}', [CurrencyController::class, 'update'])->middleware('permission:currency_update')->name('currencies.update');
        Route::delete('currencies/{currency}', [CurrencyController::class, 'destroy'])->middleware('permission:currency_delete')->name('currencies.destroy');

        // ChatGPT routes
        Route::post('api/chatgpt/generate', [ChatGptController::class, 'generate'])->name('chatgpt.generate');

        // Language management
        Route::get('manage-language/{lang?}', [LanguageController::class, 'managePage'])->middleware('permission:language_manage')->name('manage-language');
        Route::get('language/load', [LanguageController::class, 'load'])->middleware('permission:language_view')->name('language.load');
        Route::match(['POST', 'PATCH'], 'language/save', [LanguageController::class, 'save'])->middleware('permission:language_update')->name('language.save');
        Route::post('/languages/create', [LanguageController::class, 'createLanguage'])->middleware('permission:language_create')->name('languages.create');
        Route::delete('/languages/{languageCode}', [LanguageController::class, 'deleteLanguage'])->middleware('permission:language_delete')->name('languages.delete');
        Route::patch('/languages/{languageCode}/toggle', [LanguageController::class, 'toggleLanguageStatus'])->middleware('permission:language_update')->name('languages.toggle');
        Route::post('user/update-layout-direction', [UserController::class, 'updateLayoutDirection'])->name('user.update-layout-direction.auth');
        Route::post('user/update-language', [UserController::class, 'updateLanguage'])->name('user.update-language.auth');

        // User logs
        Route::get('companies/all-logs', [UserController::class, 'allUserLogs'])->name('users.all-logs');
        Route::get('login-histories/{loginHistory}', [UserController::class, 'showLoginHistory'])->name('login-histories.show');
        Route::delete('users/login-histories/{id}', [UserController::class, 'destroyLoginHistory'])->name('users.destroyLoginHistory');

        // Landing Page content management
        Route::get('landing-page/settings', [LandingPageController::class, 'settings'])->middleware('permission:landing_page_manage')->name('landing-page.settings');
        Route::post('landing-page/settings', [LandingPageController::class, 'updateSettings'])->middleware('permission:landing_page_update')->name('landing-page.settings.update');

        Route::get('custom-pages', [CustomPageController::class, 'index'])->middleware('permission:custom_page_view_any')->name('landing-page.custom-pages.index');
        Route::get('custom-pages/create', [CustomPageController::class, 'create'])->middleware('permission:custom_page_create')->name('landing-page.custom-pages.create');
        Route::post('landing-page/custom-pages', [CustomPageController::class, 'store'])->middleware('permission:custom_page_create')->name('landing-page.custom-pages.store');
        Route::get('custom-pages/{customPage}/edit', [CustomPageController::class, 'edit'])->middleware('permission:custom_page_update')->name('landing-page.custom-pages.edit');
        Route::put('landing-page/custom-pages/{customPage}', [CustomPageController::class, 'update'])->middleware('permission:custom_page_update')->name('landing-page.custom-pages.update');
        Route::delete('landing-page/custom-pages/{customPage}', [CustomPageController::class, 'destroy'])->middleware('permission:custom_page_delete')->name('landing-page.custom-pages.destroy');

        // Project routes
        Route::get('projects', [ProjectController::class, 'index'])->middleware('permission:project_view_any')->name('projects.index');
        Route::get('projects/create', [ProjectController::class, 'create'])->middleware('permission:project_create')->name('projects.create');
        Route::post('projects', [ProjectController::class, 'store'])->middleware('permission:project_create')->name('projects.store');
        Route::get('projects/{project}', [ProjectController::class, 'show'])->middleware('permission:project_view')->name('projects.show');
        Route::get('projects/{project}/edit', [ProjectController::class, 'edit'])->middleware('permission:project_update')->name('projects.edit');
        Route::put('projects/{project}', [ProjectController::class, 'update'])->middleware('permission:project_update')->name('projects.update');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->middleware('permission:project_update');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->middleware('permission:project_delete')->name('projects.destroy');

        Route::post('projects/{project}/members', [ProjectController::class, 'assignMember'])->middleware('permission:project_assign_members')->name('projects.assign-member');
        Route::delete('projects/{project}/members/{user}', [ProjectController::class, 'removeMember'])->middleware('permission:project_assign_members')->name('projects.remove-member');
        Route::post('projects/{project}/clients', [ProjectController::class, 'assignClient'])->middleware('permission:project_assign_clients')->name('projects.assign-client');
        Route::post('projects/{project}/assign-clients', [ProjectController::class, 'assignClients'])->middleware('permission:project_assign_clients')->name('projects.assign-clients');
        Route::delete('projects/{project}/clients/{user}', [ProjectController::class, 'removeClient'])->middleware('permission:project_assign_clients')->name('projects.remove-client');
        Route::post('projects/{project}/assign-members', [ProjectController::class, 'assignMembers'])->middleware('permission:project_assign_members')->name('projects.assign-members');
        Route::post('projects/{project}/assign-managers', [ProjectController::class, 'assignManagers'])->middleware('permission:project_assign_members')->name('projects.assign-managers');
        Route::put('projects/{project}/progress', [ProjectController::class, 'updateProgress'])->middleware('permission:project_track_progress')->name('projects.update-progress');
        Route::post('projects/{project}/recalculate-progress', [ProjectController::class, 'recalculateProgress'])->middleware('permission:project_track_progress')->name('projects.recalculate-progress');
        Route::post('projects/{project}/budget', [ProjectController::class, 'createBudget'])->middleware('permission:project_manage_budget')->name('projects.create-budget');
        Route::put('projects/{project}/shared-settings', [ProjectController::class, 'updateSharedSettings'])->middleware('permission:project_manage_shared_settings')->name('projects.update-shared-settings');
        Route::post('projects/{project}/generate-share-link', [ProjectController::class, 'generateShareLink'])->middleware('permission:project_manage_shared_settings')->name('projects.generate-share-link');

        // Gantt Chart Routes
        Route::get('projects/{project}/gantt/{duration?}', [ProjectController::class, 'gantt'])
            ->name('projects.gantt')
            ->where('duration', 'Quarter Day|Half Day|Day|Week|Month');
        Route::post('projects/{project}/gantt/update', [ProjectController::class, 'ganttUpdate'])
            ->name('projects.gantt.update');

        // Project milestones
        Route::post('projects/{project}/milestones', [ProjectMilestoneController::class, 'store'])->middleware('permission:project_manage_milestones')->name('project-milestones.store');
        Route::put('projects/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'update'])->middleware('permission:project_manage_milestones')->name('project-milestones.update');
        Route::delete('projects/{project}/milestones/{milestone}', [ProjectMilestoneController::class, 'destroy'])->middleware('permission:project_manage_milestones')->name('project-milestones.destroy');
        Route::put('projects/{project}/milestones/{milestone}/status', [ProjectMilestoneController::class, 'updateStatus'])->middleware('permission:project_manage_milestones')->name('project-milestones.update-status');
        Route::post('projects/{project}/milestones/reorder', [ProjectMilestoneController::class, 'reorder'])->middleware('permission:project_manage_milestones')->name('project-milestones.reorder');

        // Project notes
        Route::post('projects/{project}/notes', [ProjectNoteController::class, 'store'])->middleware('permission:project_manage_notes')->name('project-notes.store');
        Route::put('projects/{project}/notes/{note}', [ProjectNoteController::class, 'update'])->middleware('permission:project_manage_notes')->name('project-notes.update');
        Route::delete('projects/{project}/notes/{note}', [ProjectNoteController::class, 'destroy'])->middleware('permission:project_manage_notes')->name('project-notes.destroy');
        Route::put('projects/{project}/notes/{note}/pin', [ProjectNoteController::class, 'togglePin'])->middleware('permission:project_manage_notes')->name('project-notes.toggle-pin');

        // Project invitations
        Route::post('projects/{project}/invite-client', [ProjectInvitationController::class, 'inviteClient'])->middleware('permission:project_assign_clients')->name('projects.invite-client');
        Route::post('projects/{project}/invite-member', [ProjectInvitationController::class, 'inviteMember'])->middleware('permission:project_assign_members')->name('projects.invite-member');

        // Project attachments
        Route::post('projects/{project}/attachments', [ProjectAttachmentController::class, 'store'])->middleware('permission:project_manage_attachments')->name('project-attachments.store');
        Route::delete('project-attachments/{projectAttachment}', [ProjectAttachmentController::class, 'destroy'])->middleware('permission:project_manage_attachments')->name('project-attachments.destroy');
        Route::get('project-attachments/{projectAttachment}/download', [ProjectAttachmentController::class, 'download'])->middleware('permission:project_manage_attachments')->name('project-attachments.download');

        // Task routes
        Route::get('tasks', [TaskController::class, 'index'])->middleware('permission:task_view_any')->name('tasks.index');
        Route::get('tasks/create', [TaskController::class, 'create'])->middleware('permission:task_create')->name('tasks.create');
        Route::post('tasks', [TaskController::class, 'store'])->middleware('permission:task_create')->name('tasks.store');
        Route::get('tasks/{task}', [TaskController::class, 'show'])->middleware('permission:task_view')->name('tasks.show');
        Route::get('tasks/{task}/edit', [TaskController::class, 'edit'])->middleware('permission:task_update')->name('tasks.edit');
        Route::put('tasks/{task}', [TaskController::class, 'update'])->middleware('permission:task_update')->name('tasks.update');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->middleware('permission:task_update');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->middleware('permission:task_delete')->name('tasks.destroy');

        Route::post('tasks/{task}/duplicate', [TaskController::class, 'duplicate'])->middleware('permission:task_duplicate')->name('tasks.duplicate');
        Route::put('tasks/{task}/stage', [TaskController::class, 'changeStage'])->middleware('permission:task_change_status')->name('tasks.change-stage');

        // Task stages
        Route::get('task-stages', [TaskStageController::class, 'index'])->middleware('permission:task_manage_stages')->name('task-stages.index');
        Route::post('task-stages', [TaskStageController::class, 'store'])->middleware('permission:task_manage_stages')->name('task-stages.store');
        Route::put('task-stages/reorder', [TaskStageController::class, 'reorder'])->middleware('permission:task_manage_stages')->name('task-stages.reorder');
        Route::put('task-stages/{taskStage}', [TaskStageController::class, 'update'])->middleware('permission:task_manage_stages')->name('task-stages.update');
        Route::patch('task-stages/{taskStage}', [TaskStageController::class, 'update'])->middleware('permission:task_manage_stages');
        Route::delete('task-stages/{taskStage}', [TaskStageController::class, 'destroy'])->middleware('permission:task_manage_stages')->name('task-stages.destroy');
        Route::put('task-stages/{taskStage}/set-default', [TaskStageController::class, 'setDefault'])->middleware('permission:task_manage_stages')->name('task-stages.set-default');

        // Task comments
        Route::post('tasks/{task}/comments', [TaskCommentController::class, 'store'])->middleware('permission:task_add_comments')->name('task-comments.store');
        Route::put('task-comments/{taskComment}', [TaskCommentController::class, 'update'])->middleware('permission:task_add_comments')->name('task-comments.update');
        Route::delete('task-comments/{taskComment}', [TaskCommentController::class, 'destroy'])->middleware('permission:task_add_comments')->name('task-comments.destroy');

        // Task checklists
        Route::post('tasks/{task}/checklists', [TaskChecklistController::class, 'store'])->middleware('permission:task_manage_checklists')->name('task-checklists.store');
        Route::put('task-checklists/{taskChecklist}', [TaskChecklistController::class, 'update'])->middleware('permission:task_manage_checklists')->name('task-checklists.update');
        Route::delete('task-checklists/{taskChecklist}', [TaskChecklistController::class, 'destroy'])->middleware('permission:task_manage_checklists')->name('task-checklists.destroy');
        Route::post('task-checklists/{taskChecklist}/toggle', [TaskChecklistController::class, 'toggle'])->middleware('permission:task_manage_checklists')->name('task-checklists.toggle');

        // Task attachments
        Route::post('tasks/{task}/attachments', [TaskAttachmentController::class, 'store'])->middleware('permission:task_add_attachments')->name('task-attachments.store');
        Route::delete('task-attachments/{taskAttachment}', [TaskAttachmentController::class, 'destroy'])->middleware('permission:task_add_attachments')->name('task-attachments.destroy');
        Route::get('task-attachments/{taskAttachment}/download', [TaskAttachmentController::class, 'download'])->middleware('permission:task_add_attachments')->name('task-attachments.download');

        // ICT Ticketing System routes
        Route::get('ict-tickets', [IctTicketController::class, 'index'])->name('ict-tickets.index');
        Route::post('ict-tickets', [IctTicketController::class, 'store'])->name('ict-tickets.store');
        Route::get('ict-tickets/{ictTicket}', [IctTicketController::class, 'show'])->name('ict-tickets.show');
        Route::put('ict-tickets/{ictTicket}', [IctTicketController::class, 'update'])->name('ict-tickets.update');
        Route::delete('ict-tickets/{ictTicket}', [IctTicketController::class, 'destroy'])->name('ict-tickets.destroy');
        Route::put('ict-tickets/{ictTicket}/status', [IctTicketController::class, 'changeStatus'])->name('ict-tickets.change-status');
        Route::put('ict-tickets/{ictTicket}/assign', [IctTicketController::class, 'assign'])->name('ict-tickets.assign');
        Route::post('ict-tickets/{ictTicket}/comments', [IctTicketController::class, 'storeComment'])->name('ict-ticket-comments.store');
        Route::delete('ict-ticket-comments/{comment}', [IctTicketController::class, 'destroyComment'])->name('ict-ticket-comments.destroy');
        Route::post('ict-tickets/{ictTicket}/attachments', [IctTicketController::class, 'storeAttachment'])->name('ict-ticket-attachments.store');
        Route::get('ict-ticket-attachments/{attachment}/download', [IctTicketController::class, 'downloadAttachment'])->name('ict-ticket-attachments.download');
        Route::delete('ict-ticket-attachments/{attachment}', [IctTicketController::class, 'destroyAttachment'])->name('ict-ticket-attachments.destroy');

        // Bug routes (kept for data integrity â€” hidden from UI)
        Route::get('bugs', [BugController::class, 'index'])->middleware('permission:bug_view_any')->name('bugs.index');
        Route::get('bugs/create', [BugController::class, 'create'])->middleware('permission:bug_create')->name('bugs.create');
        Route::post('bugs', [BugController::class, 'store'])->middleware('permission:bug_create')->name('bugs.store');
        Route::get('bugs/{bug}', [BugController::class, 'show'])->middleware('permission:bug_view')->name('bugs.show');
        Route::get('bugs/{bug}/edit', [BugController::class, 'edit'])->middleware('permission:bug_update')->name('bugs.edit');
        Route::put('bugs/{bug}', [BugController::class, 'update'])->middleware('permission:bug_update')->name('bugs.update');
        Route::patch('bugs/{bug}', [BugController::class, 'update'])->middleware('permission:bug_update');
        Route::delete('bugs/{bug}', [BugController::class, 'destroy'])->middleware('permission:bug_delete')->name('bugs.destroy');

        Route::put('bugs/{bug}/status', [BugController::class, 'changeStatus'])->middleware('permission:bug_change_status')->name('bugs.change-status');

        // Bug statuses
        Route::get('bug-statuses', [BugStatusController::class, 'index'])->middleware('permission:bug_manage_statuses')->name('bug-statuses.index');
        Route::post('bug-statuses', [BugStatusController::class, 'store'])->middleware('permission:bug_manage_statuses')->name('bug-statuses.store');
        Route::put('bug-statuses/{bugStatus}', [BugStatusController::class, 'update'])->whereNumber('bugStatus')->middleware('permission:bug_manage_statuses')->name('bug-statuses.update');
        Route::patch('bug-statuses/{bugStatus}', [BugStatusController::class, 'update'])->middleware('permission:bug_manage_statuses');
        Route::delete('bug-statuses/{bugStatus}', [BugStatusController::class, 'destroy'])->middleware('permission:bug_manage_statuses')->name('bug-statuses.destroy');
        Route::put('bug-statuses/reorder', [BugStatusController::class, 'reorder'])->middleware('permission:bug_manage_statuses')->name('bug-statuses.reorder');
        Route::put('bug-statuses/{bugStatus}/set-default', [BugStatusController::class, 'setDefault'])->middleware('permission:bug_manage_statuses')->name('bug-statuses.set-default');

        // Bug comments
        Route::post('bugs/{bug}/comments', [BugCommentController::class, 'store'])->middleware('permission:bug_add_comments')->name('bug-comments.store');
        Route::put('bug-comments/{bugComment}', [BugCommentController::class, 'update'])->middleware('permission:bug_add_comments')->name('bug-comments.update');
        Route::delete('bug-comments/{bugComment}', [BugCommentController::class, 'destroy'])->middleware('permission:bug_add_comments')->name('bug-comments.destroy');

        // Bug attachments
        Route::post('bugs/{bug}/attachments', [BugAttachmentController::class, 'store'])->middleware('permission:bug_add_attachments')->name('bug-attachments.store');
        Route::delete('bug-attachments/{bugAttachment}', [BugAttachmentController::class, 'destroy'])->middleware('permission:bug_add_attachments')->name('bug-attachments.destroy');
        Route::get('bug-attachments/{bugAttachment}/download', [BugAttachmentController::class, 'download'])->middleware('permission:bug_add_attachments')->name('bug-attachments.download');

        // Timesheet routes
        Route::get('timesheets-daily-view', [TimesheetController::class, 'dailyView'])->middleware('permission:timesheet_view_any')->name('timesheets.daily-view');
        Route::get('timesheets-weekly-view', [TimesheetController::class, 'weeklyView'])->middleware('permission:timesheet_view_any')->name('timesheets.weekly-view');
        Route::get('timesheets-monthly-view', [TimesheetController::class, 'monthlyView'])->middleware('permission:timesheet_view_any')->name('timesheets.monthly-view');
        Route::get('timesheets-calendar-view', [TimesheetController::class, 'calendarView'])->middleware('permission:timesheet_view_any')->name('timesheets.calendar-view');
        Route::get('timesheets-approvals', [TimesheetController::class, 'approvals'])->middleware('permission:timesheet_approve')->name('timesheets.approvals');
        Route::get('timesheets-reports', [TimesheetController::class, 'reports'])->middleware('permission:report_timesheet')->name('timesheets.reports');

        Route::get('timesheets', [TimesheetController::class, 'index'])->middleware('permission:timesheet_view_any')->name('timesheets.index');
        Route::get('timesheets/create', [TimesheetController::class, 'create'])->middleware('permission:timesheet_create')->name('timesheets.create');
        Route::post('timesheets', [TimesheetController::class, 'store'])->middleware('permission:timesheet_create')->name('timesheets.store');
        Route::get('timesheets/{timesheet}', [TimesheetController::class, 'show'])->middleware('permission:timesheet_view')->name('timesheets.show');
        Route::get('timesheets/{timesheet}/edit', [TimesheetController::class, 'edit'])->middleware('permission:timesheet_update')->name('timesheets.edit');
        Route::put('timesheets/{timesheet}', [TimesheetController::class, 'update'])->middleware('permission:timesheet_update')->name('timesheets.update');
        Route::patch('timesheets/{timesheet}', [TimesheetController::class, 'update'])->middleware('permission:timesheet_update');
        Route::delete('timesheets/{timesheet}', [TimesheetController::class, 'destroy'])->middleware('permission:timesheet_delete')->name('timesheets.destroy');

        Route::put('timesheets/{timesheet}/submit', [TimesheetController::class, 'submit'])->middleware('permission:timesheet_submit')->name('timesheets.submit');
        Route::post('timesheets/{timesheet}/approve', [TimesheetController::class, 'approve'])->middleware('permission:timesheet_approve')->name('timesheets.approve');
        Route::post('timesheets/{timesheet}/reject', [TimesheetController::class, 'reject'])->middleware('permission:timesheet_approve')->name('timesheets.reject');

        // Timesheet entries
        Route::get('timesheet-entries', [TimesheetEntryController::class, 'index'])->middleware('permission:timesheet_view_any')->name('timesheet-entries.index');
        Route::post('timesheet-entries', [TimesheetEntryController::class, 'store'])->middleware('permission:timesheet_create')->name('timesheet-entries.store');
        Route::put('timesheet-entries/{timesheetEntry}', [TimesheetEntryController::class, 'update'])->middleware('permission:timesheet_update')->name('timesheet-entries.update');
        Route::patch('timesheet-entries/{timesheetEntry}', [TimesheetEntryController::class, 'update'])->middleware('permission:timesheet_update');
        Route::delete('timesheet-entries/{timesheetEntry}', [TimesheetEntryController::class, 'destroy'])->whereNumber('timesheetEntry')->middleware('permission:timesheet_delete')->name('timesheet-entries.destroy');
        Route::post('timesheet-entries/bulk-update', [TimesheetEntryController::class, 'bulkUpdate'])->middleware('permission:timesheet_bulk_operations')->name('timesheet-entries.bulk-update');
        Route::delete('timesheet-entries/bulk-delete', [TimesheetEntryController::class, 'bulkDelete'])->middleware('permission:timesheet_bulk_operations')->name('timesheet-entries.bulk-delete');

        // Timer functionality
        Route::post('timer/start', [TimerController::class, 'start'])->middleware('permission:timesheet_use_timer')->name('timer.start');
        Route::post('timer/stop', [TimerController::class, 'stop'])->middleware('permission:timesheet_use_timer')->name('timer.stop');
        Route::post('timer/pause', [TimerController::class, 'pause'])->middleware('permission:timesheet_use_timer')->name('timer.pause');
        Route::post('timer/resume', [TimerController::class, 'resume'])->middleware('permission:timesheet_use_timer')->name('timer.resume');
        Route::get('timer/status', [TimerController::class, 'status'])->middleware('permission:timesheet_use_timer')->name('timer.status');

        // Timesheet approvals
        Route::get('timesheet-approvals', [TimesheetApprovalController::class, 'index'])->middleware('permission:timesheet_approve')->name('timesheet-approvals.index');
        Route::get('timesheet-approvals/{approval}', [TimesheetApprovalController::class, 'show'])->middleware('permission:timesheet_approve')->name('timesheet-approvals.show');
        Route::post('timesheet-approvals/{approval}/approve', [TimesheetApprovalController::class, 'approve'])->middleware('permission:timesheet_approve')->name('timesheet-approvals.approve');
        Route::post('timesheet-approvals/{approval}/reject', [TimesheetApprovalController::class, 'reject'])->middleware('permission:timesheet_approve')->name('timesheet-approvals.reject');
        Route::post('timesheet-approvals/bulk-approve', [TimesheetApprovalController::class, 'bulkApprove'])->middleware('permission:timesheet_approve')->name('timesheet-approvals.bulk-approve');
        Route::post('timesheet-approvals/bulk-reject', [TimesheetApprovalController::class, 'bulkReject'])->middleware('permission:timesheet_approve')->name('timesheet-approvals.bulk-reject');

        // Timesheet reports
        Route::get('timesheet-reports', [TimesheetReportController::class, 'index'])->middleware('permission:report_timesheet')->name('timesheet-reports.index');
        Route::post('timesheet-reports/generate', [TimesheetReportController::class, 'generate'])->middleware('permission:report_timesheet')->name('timesheet-reports.generate');
        Route::get('timesheet-reports/dashboard-widgets', [TimesheetReportController::class, 'dashboardWidgets'])->middleware('permission:report_dashboard_widgets')->name('timesheet-reports.dashboard-widgets');

        // Customer reports
        Route::get('customer-reports', [CustomerReportController::class, 'index'])->middleware('permission:report_customer')->name('customer-reports.index');
        Route::post('customer-reports/generate', [CustomerReportController::class, 'generate'])->middleware('permission:report_customer')->name('customer-reports.generate');

        // Budget & Expense routes
        Route::get('budgets-dashboard', [BudgetDashboardController::class, 'index'])->middleware('permission:budget_dashboard_view')->name('budgets.dashboard');
        Route::get('budgets', [ProjectBudgetController::class, 'index'])->middleware('permission:budget_view_any')->name('budgets.index');
        Route::get('budgets/create', [ProjectBudgetController::class, 'create'])->middleware('permission:budget_create')->name('budgets.create');
        Route::post('budgets', [ProjectBudgetController::class, 'store'])->middleware('permission:budget_create')->name('budgets.store');
        Route::get('budgets/{budget}/edit', [ProjectBudgetController::class, 'edit'])->middleware('permission:budget_update')->name('budgets.edit');
        Route::get('budgets/{budget}', [ProjectBudgetController::class, 'show'])->whereNumber('budget')->middleware('permission:budget_view')->name('budgets.show');
        Route::put('budgets/{budget}', [ProjectBudgetController::class, 'update'])->middleware('permission:budget_update')->name('budgets.update');
        Route::patch('budgets/{budget}', [ProjectBudgetController::class, 'update'])->middleware('permission:budget_update');
        Route::delete('budgets/{budget}', [ProjectBudgetController::class, 'destroy'])->middleware('permission:budget_delete')->name('budgets.destroy');
        Route::get('budgets/default-categories', [ProjectBudgetController::class, 'getDefaultCategories'])->middleware('permission:budget_manage_categories')->name('budgets.default-categories');

        // Budget categories
        Route::get('budgets/{budget}/categories', [BudgetCategoryController::class, 'index'])->middleware('permission:budget_manage_categories')->name('budget-categories.index');
        Route::post('budgets/{budget}/categories', [BudgetCategoryController::class, 'store'])->middleware('permission:budget_manage_categories')->name('budget-categories.store');
        Route::put('budget-categories/{category}', [BudgetCategoryController::class, 'update'])->middleware('permission:budget_manage_categories')->name('budget-categories.update');
        Route::delete('budget-categories/{category}', [BudgetCategoryController::class, 'destroy'])->middleware('permission:budget_manage_categories')->name('budget-categories.destroy');
        Route::post('budgets/{budget}/categories/reorder', [BudgetCategoryController::class, 'reorder'])->middleware('permission:budget_manage_categories')->name('budget-categories.reorder');

        // Budget revisions
        Route::post('budgets/{budget}/revisions', [BudgetRevisionController::class, 'store'])->middleware('permission:budget_manage_workflows')->name('budget-revisions.store');
        Route::post('budget-revisions/{revision}/approve', [BudgetRevisionController::class, 'approve'])->middleware('permission:budget_approve')->name('budget-revisions.approve');
        Route::post('budget-revisions/{revision}/reject', [BudgetRevisionController::class, 'reject'])->middleware('permission:budget_approve')->name('budget-revisions.reject');

        // Expense routes
        Route::get('expenses', [ProjectExpenseController::class, 'index'])->middleware('permission:expense_view_any')->name('expenses.index');
        Route::get('expenses/create', [ProjectExpenseController::class, 'create'])->middleware('permission:expense_create')->name('expenses.create');
        Route::post('expenses', [ProjectExpenseController::class, 'store'])->middleware('permission:expense_create')->name('expenses.store');
        Route::get('expenses/{expense}', [ProjectExpenseController::class, 'show'])->whereNumber('expense')->middleware('permission:expense_view')->name('expenses.show');
        Route::get('expenses/{expense}/edit', [ProjectExpenseController::class, 'edit'])->middleware('permission:expense_update')->name('expenses.edit');
        Route::put('expenses/{expense}', [ProjectExpenseController::class, 'update'])->middleware('permission:expense_update')->name('expenses.update');
        Route::patch('expenses/{expense}', [ProjectExpenseController::class, 'update'])->middleware('permission:expense_update');
        Route::delete('expenses/{expense}', [ProjectExpenseController::class, 'destroy'])->middleware('permission:expense_delete')->name('expenses.destroy');

        Route::post('expenses/{expense}/duplicate', [ProjectExpenseController::class, 'duplicate'])->middleware('permission:expense_create')->name('expenses.duplicate');

        // Expense approvals
        Route::get('expense-approvals', [ExpenseApprovalController::class, 'index'])->middleware('permission:expense_approval_view_any')->name('expense-approvals.index');
        // Route::match(['GET', 'POST'], 'payments/toyyibpay/success', [ToyyibPayPaymentController::class, 'success'])->name('toyyibpay.success');
        Route::match(['PUT', 'POST'], 'expenses/{expense}/approve', [ExpenseApprovalController::class, 'approve'])->middleware('permission:expense_approval_approve')->name('expense-approvals.approve');
        // Route::post('expenses/{expense}/approve', [\App\Http\Controllers\ExpenseApprovalController::class, 'approve'])->middleware('permission:expense_approval_approve')->name('expense-approvals.approve');
        Route::match(['PUT', 'POST'], 'expenses/{expense}/reject', [ExpenseApprovalController::class, 'reject'])->middleware('permission:expense_approval_reject')->name('expense-approvals.reject');
        // Route::post('expenses/{expense}/reject', [\App\Http\Controllers\ExpenseApprovalController::class, 'reject'])->middleware('permission:expense_approval_reject')->name('expense-approvals.reject');
        Route::match(['PUT', 'POST'], 'expenses/{expense}/request-info', [ExpenseApprovalController::class, 'requestInfo'])->middleware('permission:expense_approval_request_info')->name('expense-approvals.request-info');
        // Route::post('expenses/{expense}/request-info', [\App\Http\Controllers\ExpenseApprovalController::class, 'requestInfo'])->middleware('permission:expense_approval_request_info')->name('expense-approvals.request-info');
        Route::post('expenses/bulk-approve', [ExpenseApprovalController::class, 'bulkApprove'])->middleware('permission:expense_approval_bulk_approve')->name('expense-approvals.bulk-approve');
        Route::get('expenses/pending-approvals', [ExpenseApprovalController::class, 'pendingApprovals'])->middleware('permission:expense_approval_view_any')->name('expense-approvals.pending');
        Route::get('expense-approvals/stats', [ExpenseApprovalController::class, 'getApprovalStats'])->middleware('permission:expense_approval_view_stats')->name('expense-approvals.stats');
        Route::get('expense-approvals/budget-summary', [ExpenseApprovalController::class, 'getBudgetSummary'])->middleware('permission:expense_approval_budget_summary')->name('expense-approvals.budget-summary');

        // Enhanced expense management
        Route::get('expenses/management', [ExpenseManagementController::class, 'submittedExpenses'])->middleware('permission:expense_manage_workflows')->name('expenses.management');
        Route::post('expenses/{expense}/process-approval', [ExpenseManagementController::class, 'processApproval'])->middleware('permission:expense_manage_workflows')->name('expenses.process-approval');
        Route::post('expenses/bulk-process', [ExpenseManagementController::class, 'bulkProcess'])->middleware('permission:expense_manage_workflows')->name('expenses.bulk-process');
        Route::get('expenses/export', [ExpenseManagementController::class, 'export'])->middleware('permission:expense_generate_reports')->name('expenses.export');

        // Expense workflows
        Route::post('expense-workflows/{workflow}/process', [ExpenseWorkflowController::class, 'processStep'])->middleware('permission:expense_manage_workflows')->name('expense-workflows.process');
        Route::post('expense-workflows/bulk-process', [ExpenseWorkflowController::class, 'bulkProcess'])->middleware('permission:expense_manage_workflows')->name('expense-workflows.bulk-process');
        Route::get('my-approvals', function () {
            return Inertia::render('expenses/MyApprovals');
        })->middleware('permission:expense_approval_view_any')->name('expense-workflows.my-approvals');

        // Receipt management
        Route::post('expenses/{expense}/receipts', [ExpenseReceiptController::class, 'upload'])->middleware('permission:expense_add_attachments')->name('expense-receipts.upload');
        Route::delete('expense-attachments/{attachment}', [ExpenseReceiptController::class, 'destroy'])->middleware('permission:expense_add_attachments')->name('expense-receipts.destroy');
        Route::get('expense-attachments/{attachment}/download', [ExpenseReceiptController::class, 'download'])->middleware('permission:expense_add_attachments')->name('expense-receipts.download');

        // Budget Reports & Dashboard
        Route::get('reports/budget-vs-actual', [ExpenseReportController::class, 'budgetVsActual'])->middleware('permission:report_budget_vs_actual')->name('reports.budget-vs-actual');
        Route::get('reports/category-report', [ExpenseReportController::class, 'categoryReport'])->middleware('permission:report_category')->name('reports.category');
        Route::get('reports/team-report', [ExpenseReportController::class, 'teamReport'])->middleware('permission:report_team')->name('reports.team');
        Route::post('reports/export', [ExpenseReportController::class, 'export'])->middleware('permission:report_export')->name('reports.export');

        Route::get('api/budget-dashboard/overview', [BudgetDashboardController::class, 'overview'])->middleware('permission:budget_generate_reports')->name('budget-dashboard.overview');
        Route::get('budget-dashboard/alerts', [BudgetDashboardController::class, 'alerts'])->middleware('permission:budget_manage_alerts')->name('budget-dashboard.alerts');
        Route::get('budget-dashboard/trends', [BudgetDashboardController::class, 'trends'])->middleware('permission:budget_generate_reports')->name('budget-dashboard.trends');

        // Invoice routes
        Route::get('invoices', [InvoiceController::class, 'index'])->middleware('permission:invoice_view_any')->name('invoices.index');
        Route::get('invoices/create', [InvoiceController::class, 'create'])->middleware('permission:invoice_create')->name('invoices.create');
        Route::post('invoices', [InvoiceController::class, 'store'])->middleware('permission:invoice_create')->name('invoices.store');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:invoice_view')->name('invoices.show');
        Route::get('invoices/{invoice}/preview', [InvoiceController::class, 'preview'])->middleware('permission:invoice_view')->name('invoices.preview');
        Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->middleware('permission:invoice_update')->name('invoices.edit');
        Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->middleware('permission:invoice_update')->name('invoices.update');
        Route::patch('invoices/{invoice}', [InvoiceController::class, 'update'])->middleware('permission:invoice_update');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->middleware('permission:invoice_delete')->name('invoices.destroy');

        Route::post('invoices/{invoice}/mark-paid', [InvoiceController::class, 'markAsPaid'])->middleware('permission:invoice_manage_payments')->name('invoices.mark-paid');
        Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->middleware('permission:invoice_send')->name('invoices.send');
        Route::post('invoices/{invoice}/payments/{payment}/approve', [InvoiceController::class, 'approvePayment'])->middleware('permission:invoice_manage_payments')->name('invoices.payments.approve');
        Route::post('invoices/{invoice}/payments/{payment}/reject', [InvoiceController::class, 'rejectPayment'])->middleware('permission:invoice_manage_payments')->name('invoices.payments.reject');

        // Payment gateway specific routes
        Route::post('razorpay/create-order', [RazorpayController::class, 'createOrder'])->name('razorpay.create-order');
        Route::post('razorpay/verify-payment', [RazorpayController::class, 'verifyPayment'])->name('razorpay.verify-payment');
        Route::post('razorpay/create-invoice-order', [RazorpayController::class, 'createInvoiceOrder'])->name('razorpay.create-invoice-order');
        Route::post('razorpay/invoice-payment/{token}', [RazorpayController::class, 'processInvoicePaymentFromLink'])->name('razorpay.invoice.payment.link');
        Route::post('cashfree/create-session', [CashfreeController::class, 'createPaymentSession'])->name('cashfree.create-session');
        Route::post('cashfree/verify-payment', [CashfreeController::class, 'verifyPayment'])->name('cashfree.verify-payment');
        Route::post('mercadopago/create-preference', [MercadoPagoController::class, 'createPreference'])->name('mercadopago.create-preference');
        Route::post('mercadopago/process-payment', [MercadoPagoController::class, 'processPayment'])->name('mercadopago.process-payment');
        Route::post('mercadopago/invoice-payment/{token}', [MercadoPagoController::class, 'processInvoicePaymentFromLink'])->name('mercadopago.invoice.payment.link');

        // Invoice payment routes
        // Route::post('invoices/{invoice}/process-payment', [\App\Http\Controllers\InvoiceController::class, 'processPayment'])->middleware('permission:invoice_manage_payments')->name('invoices.process-payment');

        // Invoice payment routes moved to public section for SaaS/non-SaaS compatibility

        Route::middleware('auth')->group(function () {
            Route::get('impersonate/{userId}', [ImpersonateController::class, 'start'])->name('impersonate.start');
        });

        // Zoom Meeting routes
        Route::get('zoom-meetings', [ZoomMeetingController::class, 'index'])->middleware('permission:zoom_meeting_view_any')->name('zoom-meetings.index');
        Route::post('zoom-meetings', [ZoomMeetingController::class, 'store'])->middleware('permission:zoom_meeting_create')->name('zoom-meetings.store');
        Route::get('zoom-meetings/{zoomMeeting}', [ZoomMeetingController::class, 'show'])->middleware('permission:zoom_meeting_view')->name('zoom-meetings.show');
        Route::put('zoom-meetings/{zoomMeeting}', [ZoomMeetingController::class, 'update'])->middleware('permission:zoom_meeting_update')->name('zoom-meetings.update');
        Route::patch('zoom-meetings/{zoomMeeting}', [ZoomMeetingController::class, 'update'])->middleware('permission:zoom_meeting_update');
        Route::delete('zoom-meetings/{zoomMeeting}', [ZoomMeetingController::class, 'destroy'])->middleware('permission:zoom_meeting_delete')->name('zoom-meetings.destroy');

        Route::post('zoom-meetings/{zoomMeeting}/join', [ZoomMeetingController::class, 'join'])->name('zoom-meetings.join');
        Route::post('zoom-meetings/{zoomMeeting}/start', [ZoomMeetingController::class, 'start'])->name('zoom-meetings.start');

        // Zoom Settings routes
        Route::post('zoom/settings', [ZoomSettingsController::class, 'update'])->middleware('permission:settings_manage')->name('zoom.settings.update');
        Route::post('zoom/test-connection', [ZoomSettingsController::class, 'testConnection'])->middleware('permission:settings_manage')->name('zoom.test-connection');

        // Google Meeting routes
        Route::get('google-meetings', [GoogleMeetingController::class, 'index'])->middleware('permission:google_meeting_view_any')->name('google-meetings.index');
        Route::get('google-meetings/create', [GoogleMeetingController::class, 'create'])->name('google-meetings.create');
        Route::post('google-meetings', [GoogleMeetingController::class, 'store'])->name('google-meetings.store');
        Route::get('google-meetings/{googleMeeting}', [GoogleMeetingController::class, 'show'])->middleware('permission:google_meeting_view')->name('google-meetings.show');
        Route::put('google-meetings/{googleMeeting}', [GoogleMeetingController::class, 'update'])->middleware('permission:google_meeting_update')->name('google-meetings.update');
        Route::patch('google-meetings/{googleMeeting}', [GoogleMeetingController::class, 'update'])->middleware('permission:google_meeting_update');
        Route::delete('google-meetings/{googleMeeting}', [GoogleMeetingController::class, 'destroy'])->middleware('permission:google_meeting_delete')->name('google-meetings.destroy');

        Route::post('google-meetings/{googleMeeting}/join', [GoogleMeetingController::class, 'join'])->name('google-meetings.join');

        // Google Meet Settings routes
        Route::post('google-meet/settings', [GoogleMeetSettingsController::class, 'update'])->middleware('permission:settings_manage')->name('google-meet.settings.update');
        Route::post('google-meet/test-connection', [GoogleMeetSettingsController::class, 'testConnection'])->middleware('permission:settings_manage')->name('google-meet.test-connection');

        // Tax routes
        Route::get('taxes', [TaxController::class, 'index'])->middleware('permission:tax_view_any')->name('taxes.index');
        Route::post('taxes', [TaxController::class, 'store'])->middleware('permission:tax_create')->name('taxes.store');
        Route::put('taxes/{tax}', [TaxController::class, 'update'])->middleware('permission:tax_update')->name('taxes.update');
        Route::delete('taxes/{tax}', [TaxController::class, 'destroy'])->middleware('permission:tax_delete')->name('taxes.destroy');

        // Notes routes
        Route::get('notes', [NoteController::class, 'index'])->middleware('permission:note_view_any')->name('notes.index');
        Route::post('notes', [NoteController::class, 'store'])->middleware('permission:note_create')->name('notes.store');
        Route::put('notes/{note}', [NoteController::class, 'update'])->middleware('permission:note_update')->name('notes.update');
        Route::delete('notes/{note}', [NoteController::class, 'destroy'])->middleware('permission:note_delete')->name('notes.destroy');

        // Calendar routes
        // The shared calendar is open to everyone in the workspace; only an event's owner (or a super admin) can change or delete it.
        Route::get('task-calendar', [CalendarController::class, 'index'])->name('task-calendar.index');
        Route::get('task-calendar/print', [CalendarController::class, 'print'])->name('task-calendar.print');
        Route::post('task-calendar/events', [CalendarController::class, 'storeEvent'])->name('task-calendar.events.store');
        Route::put('task-calendar/events/{event}', [CalendarController::class, 'updateEvent'])->name('task-calendar.events.update');
        Route::delete('task-calendar/events/{event}', [CalendarController::class, 'destroyEvent'])->name('task-calendar.events.destroy');
        Route::post('task-calendar/events/{event}/received', [CalendarController::class, 'recordReceived'])->name('task-calendar.events.received');
        Route::get('task-calendar/events/{event}/suggestions', [CalendarController::class, 'incomeSuggestions'])->name('task-calendar.events.suggestions');
        Route::post('task-calendar/events/{event}/paid', [CalendarController::class, 'markPaid'])->name('task-calendar.events.paid');

        // Contract Types routes
        Route::get('contract-types', [ContractTypeController::class, 'index'])->middleware('permission:contract_type_view_any')->name('contract-types.index');
        Route::post('contract-types', [ContractTypeController::class, 'store'])->middleware('permission:contract_type_create')->name('contract-types.store');
        Route::put('contract-types/{contractType}', [ContractTypeController::class, 'update'])->middleware('permission:contract_type_update')->name('contract-types.update');
        Route::delete('contract-types/{contractType}', [ContractTypeController::class, 'destroy'])->middleware('permission:contract_type_delete')->name('contract-types.destroy');
        Route::post('contract-types/reorder', [ContractTypeController::class, 'reorder'])->middleware('permission:contract_type_update')->name('contract-types.reorder');
        Route::put('contract-types/{contractType}/toggle-status', [ContractTypeController::class, 'toggleStatus'])->middleware('permission:contract_type_update')->name('contract-types.toggle-status');

        // Contracts routes
        Route::get('contracts', [ContractController::class, 'index'])->middleware('permission:contract_view_any')->name('contracts.index');
        Route::get('contracts/create', [ContractController::class, 'create'])->middleware('permission:contract_create')->name('contracts.create');
        Route::post('contracts', [ContractController::class, 'store'])->middleware('permission:contract_create')->name('contracts.store');
        Route::get('contracts/{contract}', [ContractController::class, 'show'])->middleware('permission:contract_view')->name('contracts.show');
        Route::get('contracts/{contract}/edit', [ContractController::class, 'edit'])->middleware('permission:contract_update')->name('contracts.edit');
        Route::put('contracts/{contract}', [ContractController::class, 'update'])->middleware('permission:contract_update')->name('contracts.update');
        Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->middleware('permission:contract_delete')->name('contracts.destroy');
        Route::post('contracts/{contract}/duplicate', [ContractController::class, 'duplicate'])->middleware('permission:contract_create')->name('contracts.duplicate');
        Route::put('contracts/{contract}/status', [ContractController::class, 'changeStatus'])->middleware('permission:contract_change_status')->name('contracts.change-status');
        Route::get('contracts/{contract}/download', [ContractController::class, 'download'])->middleware('permission:contract_download')->name('contracts.download');
        Route::get('contracts/{contract}/preview', [ContractController::class, 'preview'])->middleware('permission:contract_preview')->name('contracts.preview');

        // Contract Notes routes
        Route::post('contracts/{contract}/notes', [ContractController::class, 'noteStore'])->middleware('permission:contract_note_create')->name('contract-notes.store');
        Route::put('contracts/{contract}/notes/{note}', [ContractController::class, 'noteUpdate'])->middleware('permission:contract_note_update')->name('contract-notes.update');
        Route::delete('contracts/{contract}/notes/{note}', [ContractController::class, 'noteDestroy'])->middleware('permission:contract_note_delete')->name('contract-notes.destroy');

        // Contract Comments routes
        Route::post('contracts/{contract}/comments', [ContractController::class, 'commentStore'])->middleware('permission:contract_comment_create')->name('contract-comments.store');
        Route::put('contract-comments/{comment}', [ContractController::class, 'commentUpdate'])->middleware('permission:contract_comment_update')->name('contract-comments.update');
        Route::delete('contract-comments/{comment}', [ContractController::class, 'commentDestroy'])->middleware('permission:contract_comment_delete')->name('contract-comments.destroy');

        // Contract Attachments routes
        Route::post('contracts/{contract}/attachments', [ContractController::class, 'fileUpload'])->middleware('permission:contract_attachment_create')->name('contract-attachments.store');
        Route::delete('contract-attachments/{attachment}', [ContractController::class, 'fileDelete'])->middleware('permission:contract_attachment_delete')->name('contract-attachments.destroy');
        Route::get('contract-attachments/{attachment}/download', [ContractController::class, 'fileDownload'])->middleware('permission:contract_attachment_download')->name('contract-attachments.download');

        // Contract Signature routes
        Route::post('contracts/{contract}/signature', [ContractController::class, 'signatureStore'])->middleware('permission:contract_signature')->name('contracts.signature.store');
        Route::post('google-calendar/sync', [GoogleCalendarController::class, 'syncEvents'])->name('google-calendar.sync');

        // Project Report routes
        Route::get('project-reports', [ProjectReportController::class, 'index'])->middleware('permission:project_report_view_any')->name('project-reports.index');
        Route::get('project-reports/milestone-report', [ProjectReportController::class, 'milestoneReport'])->middleware('permission:project_report_view_any')->name('project-reports.milestone');
        Route::get('project-reports/milestone/{milestone}/stats', [ProjectReportController::class, 'milestoneStats'])->middleware('permission:project_report_view_any')->name('project-reports.milestone.stats');
        Route::match(['get', 'post'], 'project-reports/milestone/{milestone}/briefing', [ProjectReportController::class, 'milestoneBriefing'])->middleware('permission:project_report_view_any')->name('project-reports.milestone.briefing');
        Route::get('project-reports/milestone/{milestone}/export', [ProjectReportController::class, 'exportMilestone'])->middleware('permission:project_report_export')->name('project-reports.milestone.export');
        Route::get('project-reports/{project}', [ProjectReportController::class, 'show'])->middleware('permission:project_report_view')->name('project-reports.show');
        Route::post('project-reports/{project}/tasks', [ProjectReportController::class, 'getTasksData'])->middleware('permission:project_report_view')->name('project-reports.tasks');
        Route::get('project-reports/{project}/export', [ProjectReportController::class, 'export'])->middleware('permission:project_report_export')->name('project-reports.export');

        // ToDo routes
        Route::get('todos', [TodoController::class, 'index'])->middleware('permission:todo_view_any')->name('todos.index');
        Route::post('todos', [TodoController::class, 'store'])->middleware('permission:todo_create')->name('todos.store');
        Route::get('todos/{todo}', [TodoController::class, 'show'])->middleware('permission:todo_view')->name('todos.show');
        Route::get('todos/{todo}/edit', [TodoController::class, 'edit'])->middleware('permission:todo_update')->name('todos.edit');
        Route::put('todos/{todo}', [TodoController::class, 'update'])->middleware('permission:todo_update')->name('todos.update');
        Route::delete('todos/{todo}', [TodoController::class, 'destroy'])->middleware('permission:todo_delete')->name('todos.destroy');
        Route::patch('todos/{todo}/status', [TodoController::class, 'updateStatus'])->middleware('permission:todo_status_update')->name('todos.update-status');
        Route::post('todos/{todo}/members', [TodoController::class, 'updateMembers'])->middleware('permission:todo_manage_members')->name('todos.update-members');

        // ToDo Comments routes
        Route::post('todos/{todo}/comments', [TodoCommentController::class, 'store'])->middleware('permission:todo_comment_create')->name('todo-comments.store');
        Route::put('todo-comments/{todoComment}', [TodoCommentController::class, 'update'])->middleware('permission:todo_comment_update')->name('todo-comments.update');
        Route::delete('todo-comments/{todoComment}', [TodoCommentController::class, 'destroy'])->middleware('permission:todo_comment_delete')->name('todo-comments.destroy');

        // Todo Attachments
        Route::post('todos/{todo}/attachments', [TodoAttachmentController::class, 'store'])->middleware('permission:todo_attachment_create')->name('todo-attachments.store');
        Route::delete('todo-attachments/{todoAttachment}', [TodoAttachmentController::class, 'destroy'])->middleware('permission:todo_attachment_delete')->name('todo-attachments.destroy');
        Route::get('todo-attachments/{todoAttachment}/download', [TodoAttachmentController::class, 'download'])->middleware('permission:todo_attachment_download')->name('todo-attachments.download');
    }); // End plan.access middleware group
    Route::post('impersonate/leave', [ImpersonateController::class, 'leave'])->name('impersonate.leave');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

Route::match(['GET', 'POST'], 'payments/easebuzz/success', [EasebuzzPaymentController::class, 'success'])->name('easebuzz.success');
Route::post('payments/easebuzz/callback', [EasebuzzPaymentController::class, 'callback'])->name('easebuzz.callback');

// Cookie consent routes
Route::post('/cookie-consent/store', [CookieConsentController::class, 'store'])->name('cookie.consent.store');
Route::get('/cookie-consent/download', [CookieConsentController::class, 'download'])->name('cookie.consent.download');

// Invoice preview route

/*
 * Retire the old workspace project invoicing (invoicing now lives in Finance → Receivables).
 * The invoices stay viewable; anything that creates, edits, sends, deletes or imports them
 * is refused, and so is every online payment-gateway route for them. Settling payments
 * already received (approve, reject, mark as paid) still works so old invoices can be closed.
 */
foreach (Route::getRoutes()->getRoutes() as $route) {
    $action = $route->getActionName();
    if (! str_starts_with($action, 'App\\Http\\Controllers\\')) {
        continue;
    }
    [$controller, $method] = array_pad(explode('@', $action), 2, '');
    $controller = class_basename($controller);
    $name = (string) $route->getName();

    if (in_array($name, ['invoices.create', 'invoices.store', 'invoices.edit', 'invoices.update', 'invoices.destroy', 'invoices.send', 'invoices.import', 'invoices.import.data'], true)
        || ($controller === 'InvoiceController' && $method === 'update')) {
        $route->middleware(RetireLegacyInvoicing::class.':readonly');
    } elseif ($controller === 'InvoicePaymentController'
        || ((str_ends_with($controller, 'PaymentController') || in_array($controller, ['CashfreeController', 'MercadoPagoController', 'RazorpayController'], true))
            && stripos($method, 'invoice') !== false)) {
        $route->middleware(RetireLegacyInvoicing::class.':payments');
    }
}
