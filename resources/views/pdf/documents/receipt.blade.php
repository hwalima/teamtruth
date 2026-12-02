<x-document-layout
    :company="$company"
    :document-title="'Receipt '.$payment->receipt_number"
    document-type="receipt"
    :approval-signatories="$receivedBy ?? []"
>
    @php
        $color = fn (?string $value, string $fallback) => $value && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;
        $primaryColor = $color($company->branding?->primary_color, '#1e293b');
        $accentColor = $color($company->branding?->accent_color, '#2563eb');
        $money = fn ($currency, $amount) => $currency.' '.number_format((float) $amount, 2);
        $customer = $invoice->customer;
    @endphp
    @include('pdf.documents.partials.sales-document-styles')
    <style>
        .rc-amount { border: 2px solid {{ $accentColor }}; margin: 6px 0 16px; padding: 14px 16px; }
        .rc-amount .sd-label { margin-bottom: 6px; }
        .rc-amount strong { color: {{ $primaryColor }}; font-size: 24px; }
    </style>

    <table class="sd-heading">
        <tr>
            <td>
                <div class="sd-kicker">Payment received</div>
                <h1 class="sd-title">RECEIPT</h1>
            </td>
            <td style="width: 42%;">
                <div class="sd-reference">
                    <strong>{{ $payment->receipt_number }}</strong>
                    <span class="sd-status">{{ $payment->payment_date?->format('d M Y') }}</span>
                </div>
            </td>
        </tr>
    </table>

    <table class="sd-details">
        <tr>
            <td rowspan="2" style="width: 46%;">
                <span class="sd-label">Received from</span>
                <span class="sd-value">{{ $customer->name }}</span>
                <div class="sd-muted">
                    @if ($customer->billing_address) {!! nl2br(e($customer->billing_address)) !!}<br> @endif
                    @if ($customer->phone) {{ $customer->phone }} @endif
                    @if ($customer->email) @if ($customer->phone) · @endif {{ $customer->email }} @endif
                </div>
            </td>
            <td><span class="sd-label">For invoice</span><span class="sd-value">{{ $invoice->document_number }}</span></td>
            <td><span class="sd-label">Payment method</span><span class="sd-value">{{ $payment->payment_method ? ucwords(str_replace('_', ' ', $payment->payment_method)) : '—' }}</span></td>
        </tr>
        <tr>
            <td><span class="sd-label">Invoice date</span><span class="sd-value">{{ $invoice->invoice_date?->format('d M Y') }}</span></td>
            <td><span class="sd-label">Reference</span><span class="sd-value">{{ $payment->reference ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="rc-amount">
        <span class="sd-label">Amount received</span>
        <strong>{{ $money($payment->currency_code, $payment->amount) }}</strong>
    </div>

    <table class="sd-totals">
        <tr><td>Invoice total</td><td class="sd-number">{{ $money($invoice->currency_code, $invoice->total_amount) }}</td></tr>
        <tr><td>This payment</td><td class="sd-number">{{ $money($payment->currency_code, $payment->amount) }}</td></tr>
        @if ($balanceAfter !== null)
            <tr class="sd-grand"><td>{{ $balanceAfter > 0 ? 'Balance still due' : 'Invoice settled' }}</td><td class="sd-number">{{ $money($invoice->currency_code, $balanceAfter) }}</td></tr>
        @endif
    </table>

    @if ($payment->notes)
        <div class="sd-note"><span class="sd-label">Notes</span><p>{{ $payment->notes }}</p></div>
    @endif
    <div class="sd-note"><p>Thank you for your payment.</p></div>
</x-document-layout>
