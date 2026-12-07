@php
    $money = fn ($amount) => (str_starts_with((string) $amount, '-') ? '(' : '').number_format(abs((float) $amount), 2).(str_starts_with((string) $amount, '-') ? ')' : '');
@endphp
<x-report-layout
    :company="$company"
    :report-title="$reportTitle"
    :report-subtitle="$asOfText.' · amounts in '.$currency"
    :stats="[
        'Cash at the start' => $money($data['openingCash']),
        'Net change' => $money($data['netChange']),
        'Cash at the end' => $money($data['closingCash']),
    ]"
>
    <style>
        .section td { font-weight: bold; font-size: 9.5px; padding-top: 12px; border-bottom: 2px solid #d1d5db; }
        .subtotal td { font-weight: bold; border-top: 1px solid #9ca3af; }
        .grand td { font-weight: bold; font-size: 10px; border-top: 2px solid #111827; border-bottom: 3px double #111827; }
        .code { color: #6b7280; width: 14%; }
        .note { margin-top: 12px; color: #6b7280; font-size: 8.5px; }
        .warn { margin-top: 12px; padding: 8px 10px; border-radius: 6px; background: #fef3c7; color: #92400e; }
    </style>

    <table class="data">
        <thead>
            <tr><th>Code</th><th>Cash in (out) against</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($data['sections'] as $section)
                <tr class="section"><td colspan="3">{{ $section['label'] }}</td></tr>
                @forelse ($section['lines'] as $line)
                    <tr class="{{ $loop->even ? 'zebra' : '' }}">
                        <td class="code">{{ $line['code'] }}</td>
                        <td>{{ $line['name'] }}</td>
                        <td class="num">{{ $money($line['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td></td><td class="code">No cash movement</td><td></td></tr>
                @endforelse
                <tr class="subtotal"><td></td><td>Net cash from {{ strtolower($section['label']) }}</td><td class="num">{{ $money($section['total']) }}</td></tr>
            @endforeach
            <tr class="subtotal"><td></td><td>Net change in cash</td><td class="num">{{ $money($data['netChange']) }}</td></tr>
            <tr><td></td><td>Cash at the start of the period</td><td class="num">{{ $money($data['openingCash']) }}</td></tr>
            <tr class="grand"><td></td><td>Cash at the end of the period</td><td class="num">{{ $money($data['closingCash']) }}</td></tr>
        </tbody>
    </table>

    @if ((float) $data['difference'] != 0)
        <div class="warn">Cash at the start plus the movement differs from cash at the end by {{ $money($data['difference']) }}. Check for unbalanced journal entries.</div>
    @endif
    <div class="note">
        Cash and bank accounts counted:
        {{ collect($data['cashAccounts'])->map(fn ($a) => trim($a['code'].' '.$a['name']))->join(', ') ?: 'none found (name an asset account with "cash" or "bank")' }}.
        Each line is the cash that moved against that account in posted journal entries; transfers between cash accounts cancel out.
    </div>
</x-report-layout>
