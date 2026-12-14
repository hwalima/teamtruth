<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Calendar {{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #1f2937; margin: 0; padding: 32px; font-size: 13px; }
        h1 { font-size: 22px; margin: 0 0 4px; color: #001a4d; }
        h2 { font-size: 15px; margin: 28px 0 8px; color: #001a4d; border-bottom: 2px solid #001a4d; padding-bottom: 4px; }
        .muted { color: #6b7280; }
        .toolbar { display: flex; gap: 8px; margin-bottom: 20px; }
        .toolbar button, .toolbar a { font: inherit; padding: 6px 14px; border-radius: 8px; border: 1px solid #d1d5db; background: #fff; color: #111827; cursor: pointer; text-decoration: none; }
        .toolbar button { background: #001a4d; color: #fff; border-color: #001a4d; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tfoot td { font-weight: 700; border-top: 2px solid #1f2937; }
        tfoot tr.sub td { font-weight: 600; color: #4b5563; border-top: 1px solid #e5e7eb; }
        tfoot tr.sub + tr.sub td { border-top: 0; }
        tfoot tr:not(.sub) td { border-top-width: 1px; }
        tfoot tr:first-child td { border-top: 2px solid #1f2937; }
        .neg { color: #b91c1c; }
        .swatch { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; vertical-align: middle; }
        .tag { display: inline-block; font-size: 10px; padding: 1px 6px; border-radius: 999px; border: 1px solid #d1d5db; color: #374151; margin-left: 4px; }
        .tag.paid { border-color: #10b981; color: #047857; }
        .tag.due { border-color: #f59e0b; color: #b45309; }
        .day { margin-top: 14px; font-weight: 700; color: #001a4d; }
        .summary { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 12px; }
        .card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 14px; min-width: 180px; }
        .card .big { font-size: 18px; font-weight: 700; font-variant-numeric: tabular-nums; }
        @media print {
            body { padding: 0; }
            .toolbar { display: none; }
            h2 { break-after: avoid; }
            tr { break-inside: avoid; }
            .swatch { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
        <a href="{{ route('task-calendar.index') }}">Back to calendar</a>
    </div>

    <h1>{{ $workspace->name }} · Calendar</h1>
    <div class="muted">{{ $from->format('l j F Y') }} to {{ $to->format('l j F Y') }} · printed {{ now(\App\Models\CalendarEvent::TIMEZONE)->format('j M Y H:i') }} by {{ $printedBy }}</div>

    @if ($net->isNotEmpty())
        <h2>Totals for this period</h2>
        <table>
            <thead>
                <tr><th>Currency</th><th class="num">Income received</th><th class="num">Payments</th><th class="num">Difference</th></tr>
            </thead>
            <tbody>
                @foreach ($net as $currency => $row)
                    @php($diff = $row['in'] - $row['out'])
                    <tr>
                        <td>{{ $currency !== '' ? $currency : '—' }}</td>
                        <td class="num">{{ trim($currency.' '.number_format($row['in'], 2)) }}</td>
                        <td class="num">{{ trim($currency.' '.number_format($row['out'], 2)) }}</td>
                        <td class="num {{ $diff < 0 ? 'neg' : '' }}">{{ ($diff < 0 ? '− ' : '').trim($currency.' '.number_format(abs($diff), 2)) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Amounts due in this period</h2>
    @if ($totals->isEmpty())
        <p class="muted">No payment reminders in this period.</p>
    @else
        <div class="summary">
            @foreach ($totals as $currency => $total)
                <div class="card">
                    <div class="muted">Still due{{ $currency !== '' ? ' ('.$currency.')' : '' }}</div>
                    <div class="big">{{ trim($currency.' '.number_format($total['due'], 2)) }}</div>
                    <div class="muted">{{ $total['count'] }} payment(s) · {{ trim($currency.' '.number_format($total['paid'], 2)) }} already paid</div>
                </div>
            @endforeach
        </div>

        <table style="margin-top: 14px">
            <thead>
                <tr><th>Due</th><th>Payment</th><th>Added by</th><th>Status</th><th class="num">Amount</th></tr>
            </thead>
            <tbody>
                @foreach ($payments as $payment)
                    <tr>
                        <td>{{ $payment->start_at->format('D j M Y') }}</td>
                        <td><span class="swatch" style="background: {{ $payment->displayColour() }}"></span>{{ $payment->title }}
                            @if ($payment->description)<div class="muted">{{ \Illuminate\Support\Str::limit(strip_tags($payment->description), 160) }}</div>@endif
                        </td>
                        <td>{{ $payment->creator?->name }}</td>
                        <td><span class="tag {{ $payment->is_paid ? 'paid' : 'due' }}">{{ $payment->is_paid ? 'Paid' : 'Due' }}</span></td>
                        <td class="num">{{ trim(($payment->currency ?? '').' '.number_format((float) $payment->amount, 2)) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @foreach ($totals as $currency => $total)
                    @php($in = $currency !== '' ? ' ('.$currency.')' : '')
                    <tr class="sub"><td colspan="4">Total paid{{ $in }}</td><td class="num">{{ trim($currency.' '.number_format($total['paid'], 2)) }}</td></tr>
                    <tr class="sub"><td colspan="4">Total still due{{ $in }}</td><td class="num">{{ trim($currency.' '.number_format($total['due'], 2)) }}</td></tr>
                    <tr><td colspan="4">Total payments{{ $in }} · {{ $total['count'] }}</td><td class="num">{{ trim($currency.' '.number_format($total['total'], 2)) }}</td></tr>
                @endforeach
            </tfoot>
        </table>
    @endif

    @if ($income->isNotEmpty())
        <h2>Income in this period</h2>
        <table>
            <thead>
                <tr><th>Date</th><th>Income</th><th class="num">Expected</th><th class="num">Received</th></tr>
            </thead>
            <tbody>
                @foreach ($income as $entry)
                    @php($received = $entry->receivedOn($entry->start_at))
                    <tr>
                        <td>{{ $entry->start_at->format('D j M Y') }}</td>
                        <td><span class="swatch" style="background: {{ $entry->displayColour() }}"></span>{{ $entry->title }}</td>
                        <td class="num muted">{{ $entry->amount !== null ? trim(($entry->currency ?? '').' '.number_format((float) $entry->amount, 2)) : '' }}</td>
                        <td class="num">{{ $received !== null ? trim(($entry->currency ?? '').' '.number_format($received, 2)) : 'Not recorded' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @foreach ($incomeTotals as $currency => $total)
                    <tr><td colspan="2">Total{{ $currency !== '' ? ' ('.$currency.')' : '' }} · {{ $total['recorded'] }} of {{ $total['count'] }} recorded</td><td class="num">{{ $total['expected'] > 0 ? trim($currency.' '.number_format($total['expected'], 2)) : '' }}</td><td class="num">{{ trim($currency.' '.number_format($total['received'], 2)) }}</td></tr>
                @endforeach
            </tfoot>
        </table>
    @endif

    <h2>Everything on the calendar</h2>
    @forelse ($days as $date => $dayEvents)
        <div class="day">{{ \Illuminate\Support\Carbon::parse($date)->format('l j F Y') }}</div>
        <table>
            <tbody>
                @foreach ($dayEvents as $event)
                    <tr>
                        <td style="width: 110px" class="muted">{{ $event->start_at->format('H:i') }}@if ($event->end_at && $event->end_at->ne($event->start_at)) – {{ $event->end_at->isSameDay($event->start_at) ? $event->end_at->format('H:i') : $event->end_at->format('j M H:i') }}@endif</td>
                        <td><span class="swatch" style="background: {{ $event->displayColour() }}"></span>{{ $event->title }}
                            @if ($event->isPayment())<span class="tag {{ $event->is_paid ? 'paid' : 'due' }}">{{ $event->is_paid ? 'Paid' : 'Payment due' }}</span>@endif
                            @if ($event->isIncome())<span class="tag paid">Income</span>@endif
                            @if ($event->repeatLabel())<span class="muted"> · {{ $event->repeatLabel() }}</span>@endif
                            @if ($event->description)<div class="muted">{{ \Illuminate\Support\Str::limit(strip_tags($event->description), 200) }}</div>@endif
                        </td>
                        <td style="width: 160px" class="muted">{{ $event->creator?->name }}</td>
                        <td class="num" style="width: 130px">{{ $event->isPayment() ? trim(($event->currency ?? '').' '.number_format((float) $event->amount, 2)) : ($event->isIncome() && $event->receivedOn($event->start_at) !== null ? '+ '.trim(($event->currency ?? '').' '.number_format($event->receivedOn($event->start_at), 2)) : '') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="muted">Nothing on the calendar in this period.</p>
    @endforelse
</body>
</html>
