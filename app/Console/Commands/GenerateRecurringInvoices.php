<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Services\InvoicingService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs every morning from the scheduler: raises the invoices that recurring
 * templates are due for, in every active company. They are saved as drafts,
 * so finance checks and sends each one; nothing goes to a customer by itself.
 */
class GenerateRecurringInvoices extends Command
{
    protected $signature = 'invoicing:generate-recurring';

    protected $description = 'Raise draft invoices from recurring invoice templates that are due';

    public function handle(CompanyContext $context, InvoicingService $invoicing): int
    {
        $total = 0;
        $active = $context->activeCompany();

        try {
            foreach (Company::query()->where('status', 'active')->orderBy('name')->get() as $company) {
                $context->setActiveCompany($company);
                try {
                    $total += $invoicing->generateRecurringInvoices();
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        } finally {
            $context->setActiveCompany($active);
        }

        $this->line("Recurring invoices raised as drafts: {$total}");

        return self::SUCCESS;
    }
}
