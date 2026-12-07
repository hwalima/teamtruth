<?php

namespace App\Modules\Sales\Listeners;

use App\Modules\Core\Services\AuditLogService;
use App\Modules\Invoicing\Events\CreditNoteIssued;
use App\Modules\Invoicing\Models\CreditNoteLine;
use App\Modules\Invoicing\Models\InvoiceLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * When a credit note is issued against an invoice raised from a sales order,
 * take the credited quantities off the order lines' invoiced quantity.
 *
 * Only a credit for quantity counts: the credit line must carry the invoice
 * line's unit price (a price allowance changes nothing). Goods are released
 * only as far as they came back (invoiced above delivered), so goods that
 * stay with the customer can never be invoiced twice. Services are released
 * in full, up to what was invoiced.
 */
class ReleaseCreditedQuantities
{
    public function handle(CreditNoteIssued $event): void
    {
        $creditNote = $event->creditNote;
        $invoiceId = $creditNote->original_invoice_id;
        if ($invoiceId === null) {
            return;
        }
        $orderIds = DB::table('sal_sales_order_invoices')->where('invoice_id', $invoiceId)->pluck('sales_order_id');
        if ($orderIds->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($event, $creditNote, $invoiceId, $orderIds): void {
            $orderLines = SalesOrderLine::query()->withoutGlobalScopes()
                ->where('company_id', $creditNote->company_id)
                ->whereIn('sales_order_id', $orderIds)
                ->with('product')
                ->lockForUpdate()->get();
            $invoiceLines = InvoiceLine::query()->withoutGlobalScopes()->where('invoice_id', $invoiceId)->get();
            $released = [];

            foreach (CreditNoteLine::query()->withoutGlobalScopes()->where('credit_note_id', $creditNote->id)->get() as $creditLine) {
                $invoiceLine = $this->invoiceLineFor($creditLine, $invoiceLines);
                if (! $invoiceLine || bccomp((string) $creditLine->unit_price, (string) $invoiceLine->unit_price, 4) !== 0) {
                    continue;
                }
                $orderLine = $this->orderLineFor($invoiceLine, $orderLines);
                if (! $orderLine) {
                    continue;
                }
                $invoiced = (string) $orderLine->invoiced_quantity;
                $room = $orderLine->needsDelivery() ? bcsub($invoiced, (string) $orderLine->delivered_quantity, 4) : $invoiced;
                $quantity = self::min((string) $creditLine->quantity, $room);
                if (bccomp($quantity, '0', 4) <= 0) {
                    continue;
                }
                $orderLine->invoiced_quantity = bcsub($invoiced, $quantity, 4);
                $orderLine->save();
                $released[] = ['line_id' => $orderLine->id, 'quantity' => $quantity];
            }

            if ($released === []) {
                return;
            }
            foreach (SalesOrder::query()->withoutGlobalScopes()->whereIn('id', $orderIds)->get() as $order) {
                $lines = array_values(array_filter($released, fn (array $row): bool => $orderLines->firstWhere('id', $row['line_id'])?->sales_order_id === $order->id));
                if ($lines === []) {
                    continue;
                }
                app(AuditLogService::class)->record($order->company, 'sales.order.invoice_credited', $order, changes: [
                    'invoice_id' => $invoiceId,
                    'credit_note_id' => $creditNote->id,
                    'lines' => $lines,
                ], actor: $event->actor);
            }
        });
    }

    /** The invoice line a credit line reverses: recorded on it, or matched by product and name, then by product alone. */
    private function invoiceLineFor(CreditNoteLine $creditLine, Collection $invoiceLines): ?InvoiceLine
    {
        if ($creditLine->invoice_line_id !== null) {
            return $invoiceLines->firstWhere('id', (int) $creditLine->invoice_line_id);
        }

        $sameProduct = fn (InvoiceLine $line): bool => (int) $line->product_id === (int) $creditLine->product_id;

        return $invoiceLines->first(fn (InvoiceLine $line): bool => $sameProduct($line) && trim((string) $line->name) === trim((string) $creditLine->name))
            ?? ($creditLine->product_id !== null ? $invoiceLines->first($sameProduct) : null);
    }

    /** The order line an invoice line billed: recorded on the line, or for older invoices matched by product and description. */
    private function orderLineFor(InvoiceLine $invoiceLine, Collection $orderLines): ?SalesOrderLine
    {
        $id = $invoiceLine->metadata['sales_order_line_id'] ?? null;
        if ($id !== null) {
            return $orderLines->firstWhere('id', (int) $id);
        }

        return $orderLines->first(fn (SalesOrderLine $line): bool => (int) $line->product_id === (int) $invoiceLine->product_id
            && $line->description === $invoiceLine->name);
    }

    private static function min(string $a, string $b): string
    {
        return bccomp($a, $b, 4) <= 0 ? $a : $b;
    }
}
