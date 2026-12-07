<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Invoicing\Models\Invoice;
use App\Notifications\InvoicePaymentReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Runs every weekday morning from the scheduler. An unpaid, sent invoice gets
 * a first reminder 7 days after its due date, a second at 14 and a final one
 * at 30, each emailed once to the customer.
 *
 * A reminder only goes in the few days after the invoice crosses its mark, so
 * invoices that were already long overdue (for example ones imported from an
 * old system) never set off a burst of emails on the first run.
 */
class SendInvoicePaymentReminders extends Command
{
    protected $signature = 'invoicing:send-payment-reminders
                            {--company= : Only this company (its code or id)}
                            {--dry-run : List what would be sent without sending}';

    protected $description = 'Email customers a first, second and final reminder for overdue invoices';

    /** Days past the due date => reminder level. */
    public const LEVELS = [7 => 1, 14 => 2, 30 => 3];

    /** How many days after crossing a mark a missed reminder may still go. */
    public const CATCH_UP_DAYS = 3;

    public function handle(CompanyContext $context): int
    {
        $only = $this->option('company');
        $dryRun = (bool) $this->option('dry-run');
        $companies = Company::query()->where('status', 'active')
            ->when($only, fn ($q) => $q->where(fn ($q) => $q->where('code', $only)->orWhere('id', $only)))
            ->orderBy('name')->get();

        $sent = 0;
        $active = $context->activeCompany();
        try {
            foreach ($companies as $company) {
                $context->setActiveCompany($company);
                $sent += $this->remind($company, $dryRun);
            }
        } finally {
            $context->setActiveCompany($active);
        }

        $this->line(($dryRun ? 'Reminders that would be sent: ' : 'Payment reminders sent: ').$sent);

        return self::SUCCESS;
    }

    private function remind(Company $company, bool $dryRun): int
    {
        $today = CarbonImmutable::today();
        $sent = 0;
        $invoices = Invoice::query()
            ->where('company_id', $company->id)
            ->whereIn('status', ['sent', 'partial_paid', 'overdue'])
            ->where('balance_due', '>', 0)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $today->subDays(min(array_keys(self::LEVELS)))->toDateString())
            ->where('reminder_level', '<', max(self::LEVELS))
            ->with('customer')
            ->get();

        foreach ($invoices as $invoice) {
            $level = self::levelDue($invoice->due_date->toImmutable(), (int) $invoice->reminder_level, $today);
            $email = trim((string) $invoice->customer?->email);
            if ($level === null || $email === '') {
                continue;
            }
            if ($dryRun) {
                $this->line("  {$company->code} {$invoice->document_number}: reminder {$level}");
                $sent++;

                continue;
            }
            try {
                Notification::route('mail', $email)->notify(new InvoicePaymentReminderNotification($invoice, $level));
                $invoice->forceFill(['reminder_level' => $level, 'reminded_at' => now()])->saveQuietly();
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }

    /** The reminder to send today, or null: the latest mark crossed in the last few days that is above the one already sent. */
    public static function levelDue(CarbonImmutable $dueDate, int $alreadySent, CarbonImmutable $today): ?int
    {
        $overdue = (int) $dueDate->startOfDay()->diffInDays($today->startOfDay(), false);
        $due = null;
        foreach (self::LEVELS as $days => $level) {
            if ($level > $alreadySent && $overdue >= $days && $overdue < $days + self::CATCH_UP_DAYS) {
                $due = $level;
            }
        }

        return $due;
    }
}
