<?php

namespace App\Notifications;

use App\Modules\Invoicing\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A first, second or final payment reminder for an overdue invoice, emailed
 * to the customer. Sent straight away (the server has no queue worker yet).
 */
class InvoicePaymentReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Invoice $invoice,
        public int $reminderLevel = 1,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = $this->invoice->loadMissing(['company', 'customer']);
        $company = $invoice->company;
        $label = match ($this->reminderLevel) {
            1 => 'First reminder',
            2 => 'Second reminder',
            default => 'Final reminder',
        };
        $due = CarbonImmutable::parse($invoice->due_date);
        $days = (int) $due->startOfDay()->diffInDays(CarbonImmutable::today(), false);

        $mail = (new MailMessage)
            ->subject("{$label}: invoice {$invoice->document_number} from {$company?->name}")
            ->greeting('Dear '.($invoice->customer?->name ?? 'customer').',')
            ->line('This is a '.strtolower($label)." for invoice {$invoice->document_number} dated "
                .CarbonImmutable::parse($invoice->invoice_date)->format('j F Y').", which was due on {$due->format('j F Y')} ({$days} days ago).")
            ->line('Amount outstanding: '.$invoice->currency_code.' '.number_format((float) $invoice->balance_due, 2));

        if ($this->reminderLevel >= 3) {
            $mail->line('Please settle this invoice now, or contact us to agree a payment date.');
        }

        return $mail->line('If you have already paid, please ignore this message, and thank you.')
            ->salutation('Regards,'.PHP_EOL.($company?->name ?? config('app.name')));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'invoice_id' => $this->invoice->id,
            'document_number' => $this->invoice->document_number,
            'reminder_level' => $this->reminderLevel,
        ];
    }
}
