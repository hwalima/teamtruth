<?php

namespace App\Jobs;

use App\Modules\Core\Services\DocumentRenderer;
use App\Modules\Invoicing\Models\Invoice;
use App\Notifications\InvoiceCreatedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the invoice PDF and emails it to the customer, in the background.
 * Runs inside the company that queued it (App\Support\Queue\CompanyAwareQueue).
 */
class SendInvoiceEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        public int $invoiceId,
        public ?string $customMessage = null,
    ) {}

    public function handle(DocumentRenderer $renderer): void
    {
        $invoice = Invoice::query()->with(['customer', 'company.branding', 'company.signatories'])->find($this->invoiceId);

        if (! $invoice) {
            Log::warning('Invoice email skipped: the invoice no longer exists', ['invoice_id' => $this->invoiceId]);

            return;
        }
        if (! $invoice->customer?->email) {
            Log::warning('Invoice email skipped: the customer has no email address', ['invoice_id' => $invoice->id]);

            return;
        }

        $pdfPath = 'temp/invoice-'.$invoice->id.'-'.uniqid().'.pdf';
        Storage::disk('local')->put($pdfPath, $renderer->render($invoice, 'pdf.documents.invoice', ['company' => $invoice->company]));

        try {
            // Sent now, inside this job: queuing it again would remove the PDF before it is attached.
            Notification::route('mail', [$invoice->customer->email => $invoice->customer->name])->notifyNow(new InvoiceCreatedNotification($invoice, $this->customMessage, $pdfPath));
        } finally {
            Storage::disk('local')->delete($pdfPath);
        }
    }

    public function tags(): array
    {
        return ['invoice-email', 'invoice-'.$this->invoiceId];
    }
}
