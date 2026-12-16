@php($numeric = $numericColumns ?? [])
<x-report-layout
    :company="$company"
    :report-title="$reportTitle"
    :report-subtitle="$reportSubtitle ?? null"
    :stats="$stats ?? []"
    :landscape="$landscape ?? false"
>
    <table class="data">
        <thead>
            <tr>
                @foreach ($columns as $index => $column)
                    <th class="{{ in_array($index, $numeric, true) ? 'num' : '' }}">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr class="{{ $loop->even ? 'zebra' : '' }}">
                    @foreach (array_values($row) as $index => $cell)
                        <td class="{{ in_array($index, $numeric, true) ? 'num' : '' }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="empty">{{ $emptyMessage ?? 'Nothing to report.' }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if (! empty($signOff))
        <table class="sign-off" style="width:100%; margin-top:36px; border-collapse:separate; border-spacing:14px 0; page-break-inside:avoid;">
            <tr>
                @foreach ($signOff as $box)
                    <td style="width:{{ floor(100 / count($signOff)) }}%; vertical-align:bottom; padding:0;">
                        <div style="font-size:9px; text-transform:uppercase; letter-spacing:1px; color:#64748b; margin-bottom:6px;">{{ $box['role'] }}</div>
                        <div style="height:52px; border-bottom:1px solid #1e293b; position:relative;">
                            @if (! empty($box['signature']))
                                <img src="{{ $box['signature'] }}" alt="" style="max-height:48px; max-width:100%;">
                            @endif
                        </div>
                        <div style="font-size:8px; color:#94a3b8; margin-top:2px;">Signature</div>
                        <div style="font-size:10px; margin-top:6px;">
                            <strong>Name:</strong>
                            @if (! empty($box['name']))
                                {{ $box['name'] }}
                            @else
                                <span style="display:inline-block; width:70%; border-bottom:1px dotted #94a3b8;">&nbsp;</span>
                            @endif
                        </div>
                        @if (! empty($box['title']))
                            <div style="font-size:9px; color:#64748b;">{{ $box['title'] }}</div>
                        @endif
                        <div style="font-size:10px; margin-top:6px;">
                            <strong>Date:</strong>
                            @if (! empty($box['date']))
                                {{ $box['date'] }}
                            @else
                                <span style="display:inline-block; width:50%; border-bottom:1px dotted #94a3b8;">&nbsp;</span>
                            @endif
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif
</x-report-layout>
