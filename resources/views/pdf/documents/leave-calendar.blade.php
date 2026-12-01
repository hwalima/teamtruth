@php
    $statusLabel = fn (string $status) => $status === 'approved' ? 'Approved' : 'Waiting for approval';
    $onDay = fn (string $date) => $entries->filter(fn ($e) => $e['start'] <= $date && $e['end'] >= $date)->values();
    $approved = $entries->where('status', 'approved');
    $limit = $view === 'week' ? 14 : 5;
@endphp
<x-report-layout
    :company="$company"
    :report-title="$title"
    :report-subtitle="$who.' · approved and pending leave'"
    :landscape="true"
    :stats="[
        'People on leave' => (string) $entries->pluck('employee')->unique()->count(),
        'Approved requests' => (string) $approved->count(),
        'Waiting for approval' => (string) ($entries->count() - $approved->count()),
        'Public holidays' => (string) $holidays->count(),
    ]"
>
    <style>
        .lc-grid { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 14px; }
        .lc-grid th { background: #f3f4f6; color: #4b5563; font-size: 8px; text-transform: uppercase; letter-spacing: 0.5px; padding: 4px; border: 1px solid #e5e7eb; text-align: left; }
        .lc-grid td { border: 1px solid #e5e7eb; vertical-align: top; padding: 3px 4px; height: {{ $view === 'week' ? '260px' : '74px' }}; }
        .lc-grid td.lc-out { background: #f9fafb; color: #9ca3af; }
        .lc-grid td.lc-holiday { background: #fffbeb; }
        .lc-day { font-size: 8.5px; font-weight: bold; margin-bottom: 2px; }
        .lc-hol { font-size: 7px; color: #b45309; font-weight: bold; margin-bottom: 2px; }
        .lc-chip { font-size: 7.5px; line-height: 1.25; padding: 1px 3px; margin-bottom: 1.5px; background: #f3f4f6; white-space: nowrap; overflow: hidden; }
        .lc-pending { background: #ffffff; border-top: 1px dashed #9ca3af; border-right: 1px dashed #9ca3af; border-bottom: 1px dashed #9ca3af; font-style: italic; color: #6b7280; }
        .lc-more { font-size: 7px; color: #6b7280; }
        .lc-list { width: 100%; border-collapse: collapse; font-size: 8.5px; page-break-inside: auto; }
        .lc-list th { text-align: left; background: #f3f4f6; color: #4b5563; font-size: 7.5px; text-transform: uppercase; letter-spacing: 0.5px; padding: 4px 6px; }
        .lc-list td { padding: 4px 6px; border-bottom: 1px solid #f3f4f6; }
        .lc-list tr { page-break-inside: avoid; }
        .lc-swatch { display: inline-block; width: 7px; height: 7px; margin-right: 4px; }
        .lc-legend { font-size: 8px; color: #4b5563; margin: 0 0 6px; }
        .lc-section { font-size: 10px; font-weight: bold; margin: 4px 0 6px; }
    </style>

    <p class="lc-legend">
        Each name is coloured by leave type. Pending leave has a dashed outline and is in italics. Shaded days are public holidays.
    </p>

    <table class="lc-grid">
        <thead>
            <tr>
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name)
                    <th>{{ $name }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($weeks as $week)
                <tr>
                    @foreach ($week as $day)
                        @php
                            $date = $day->toDateString();
                            $holiday = $holidays->get($date);
                            $people = $onDay($date);
                            $outside = $view === 'month' && $day->month !== $month;
                        @endphp
                        <td class="{{ $outside ? 'lc-out' : '' }} {{ $holiday ? 'lc-holiday' : '' }}">
                            <div class="lc-day">{{ $view === 'week' ? $day->format('j M') : $day->day }}</div>
                            @if ($holiday)
                                <div class="lc-hol">{{ $holiday['name'] }}</div>
                            @endif
                            @foreach ($people->take($limit) as $entry)
                                <div class="lc-chip {{ $entry['status'] !== 'approved' ? 'lc-pending' : '' }}" style="border-left: 3px solid {{ $entry['color'] }};">{{ $entry['employee'] }}</div>
                            @endforeach
                            @if ($people->count() > $limit)
                                <div class="lc-more">+{{ $people->count() - $limit }} more</div>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- The grid fills the first page; the list starts on its own page so its header is never stranded. --}}
    <div class="lc-section" style="{{ $entries->isNotEmpty() ? 'page-break-before: always;' : '' }}">Leave in this period</div>
    @if ($entries->isEmpty())
        <p class="lc-legend">Nobody has leave in this period.</p>
    @else
        <table class="lc-list">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Department</th>
                    <th>Leave</th>
                    <th>From</th>
                    <th>To</th>
                    <th style="text-align: right;">Days</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td>{{ $entry['employee'] }}</td>
                        <td>{{ $entry['department'] ?? '—' }}</td>
                        <td><span class="lc-swatch" style="background: {{ $entry['color'] }};"></span>{{ $entry['type'] }}</td>
                        <td>{{ \Carbon\CarbonImmutable::parse($entry['start'])->format('D j M Y') }}</td>
                        <td>{{ \Carbon\CarbonImmutable::parse($entry['end'])->format('D j M Y') }}</td>
                        <td style="text-align: right;">{{ rtrim(rtrim(number_format($entry['days'], 1), '0'), '.') }}</td>
                        <td>{{ $statusLabel($entry['status']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-report-layout>
