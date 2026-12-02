<x-document-layout
    :company="$company"
    :document-title="$documentTitle"
    document-type="Requisition register"
    :approval-signatories="[]"
>
    @php
        $primaryColor = $company->branding?->primary_color ?: '#1e293b';
        $accentColor = $company->branding?->accent_color ?: '#2563eb';
    @endphp
    <style>
        .register-title { color: {{ $primaryColor }}; font-size: 18px; margin: 0 0 4px; }
        .register-meta { color: #64748b; font-size: 9px; margin: 0 0 14px; }
        .register { border-collapse: collapse; width: 100%; font-size: 8px; }
        .register thead { background: {{ $primaryColor }}; color: #fff; }
        .register th { border-bottom: 3px solid {{ $accentColor }}; padding: 7px 5px; text-align: left; text-transform: uppercase; letter-spacing: .3px; }
        .register td { border-bottom: 1px solid #e2e8f0; padding: 6px 5px; vertical-align: top; }
        .register tbody tr:nth-child(even) { background: #f8fafc; }
        .register .number { text-align: right; white-space: nowrap; }
        .register tfoot td { border-top: 2px solid {{ $accentColor }}; color: {{ $primaryColor }}; font-weight: bold; padding: 7px 5px; }
    </style>

    <h1 class="register-title">Requisitions</h1>
    <p class="register-meta">
        {{ $filtersText }} · {{ count($rows) }} {{ count($rows) === 1 ? 'request' : 'requests' }}<br>
        Printed {{ now()->format('d F Y H:i') }} by {{ $printedBy }}
    </p>

    <table class="register">
        <thead>
            <tr>
                @foreach ($columns as $i => $column)
                    <th @class(['number' => $i === count($columns) - 1])>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $i => $cell)
                        <td @class(['number' => $i === count($row) - 1])>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}">No requisitions match these filters.</td>
                </tr>
            @endforelse
        </tbody>
        @if (count($totals) > 0)
            <tfoot>
                @foreach ($totals as $total)
                    <tr>
                        <td colspan="{{ count($columns) - 2 }}">Total, {{ $total['count'] }} {{ $total['count'] === 1 ? 'request' : 'requests' }} (excludes cancelled and rejected)</td>
                        <td>{{ $total['currency_code'] }}</td>
                        <td class="number">{{ $total['total'] }}</td>
                    </tr>
                @endforeach
            </tfoot>
        @endif
    </table>
</x-document-layout>
