@php
    use Carbon\Carbon;

    $fmt = function ($date) {
        if (! $date) return '—';
        $d = Carbon::parse($date);
        return $d->year === now()->year ? $d->format('j M') : $d->format('j M Y');
    };
    $dueOf = fn ($task) => $task->end_date ?? $task->due_date;
    $isDone = fn ($task) => in_array($task->task_stage_id, $doneStageIds, true);
    $isOverdue = fn ($task) => ! $isDone($task) && $dueOf($task) && Carbon::parse($dueOf($task))->lt($today);
    $stageById = collect($stages)->keyBy('id');
    $openTasks = $tasks->reject($isDone)->values();
    $doneTasks = $tasks->filter($isDone)->values();
    $milestoneDue = $milestone->due_date ? Carbon::parse($milestone->due_date) : null;
    $daysLeft = $milestoneDue ? (int) $today->diffInDays($milestoneDue, false) : null;
    $tint = function (string $hex, float $alpha) {
        $h = ltrim($hex, '#');
        return 'rgba('.hexdec(substr($h, 0, 2)).','.hexdec(substr($h, 2, 2)).','.hexdec(substr($h, 4, 2)).','.$alpha.')';
    };
    $periodText = ($dateFrom || $dateTo)
        ? ($dateFrom ? $fmt($dateFrom) : 'start').' – '.($dateTo ? $fmt($dateTo) : 'now')
        : null;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Milestone report – {{ $milestone->title }}</title>
    <style>
        @page { margin: 16mm 15mm 18mm 15mm; }
        body, h1, h2, div, table, td, th { margin: 0; }
        table, td, th { padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.45; }

        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; height: 6mm; font-size: 8px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 5px; }
        .footer table { width: 100%; border-collapse: collapse; }
        .pagenum:after { content: "Page " counter(page); }

        table { border-collapse: collapse; }
        .header { width: 100%; border-bottom: 2px solid {{ $primaryColor }}; padding-bottom: 8px; margin-bottom: 14px; }
        .logo { height: 34px; }
        .brand { font-size: 13px; font-weight: bold; color: #0f172a; }
        .muted { color: #64748b; }
        .faint { color: #94a3b8; }

        h1 { font-size: 18px; color: #0f172a; margin-bottom: 3px; }
        h2 { font-size: 11px; color: #0f172a; text-transform: uppercase; letter-spacing: 0.6px; margin: 18px 0 7px; }

        .kpis { width: 100%; margin-top: 12px; }
        .kpis td { width: 25%; padding-right: 8px; vertical-align: top; }
        .kpis td:last-child { padding-right: 0; }
        .kpi { border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; }
        .kpi .num { font-size: 18px; font-weight: bold; color: #0f172a; }
        .kpi .lbl { font-size: 8.5px; color: #64748b; text-transform: uppercase; letter-spacing: 0.4px; }
        .kpi.alert { border-color: #fecaca; background: #fef2f2; }
        .kpi.alert .num { color: #b91c1c; }

        .bar { width: 100%; height: 10px; margin-top: 4px; }
        .bar td { height: 10px; padding: 0; }
        .legend { margin-top: 6px; }
        .legend span.item { margin-right: 14px; white-space: nowrap; }
        .dot { display: inline-block; width: 7px; height: 7px; border-radius: 2px; margin-right: 3px; }

        .tasks { width: 100%; }
        .tasks th { text-align: left; font-size: 8px; color: #64748b; text-transform: uppercase; letter-spacing: 0.4px; padding: 5px 6px; border-bottom: 1px solid #cbd5e1; }
        .tasks td { padding: 6px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .tasks tr { page-break-inside: avoid; }
        .tasks .title { font-weight: bold; color: #0f172a; }
        .tasks .desc { color: #64748b; font-size: 9px; margin-top: 1px; }
        .num-col, .tasks th.num-col { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        .chip { display: inline-block; padding: 1px 6px; border-radius: 3px; font-size: 8.5px; font-weight: bold; white-space: nowrap; }
        .late { color: #b91c1c; font-weight: bold; }
        .late-tag { display: block; font-size: 8px; color: #b91c1c; }
        .prio-high, .prio-critical { color: #b45309; font-weight: bold; }

        .note { border-left: 3px solid #e2e8f0; padding: 4px 0 4px 10px; color: #334155; }
        .empty { color: #94a3b8; padding: 10px 0; }
    </style>
</head>
<body>

<div class="footer">
    <table><tr>
        <td>{{ $companyName }} · {{ $milestone->title }} · produced {{ now()->format('j M Y, H:i') }}</td>
        <td style="text-align:right;" class="pagenum"></td>
    </tr></table>
</div>

{{-- Header --}}
<table class="header"><tr>
    <td style="vertical-align:middle;">
        @if($companyLogo)
            <img src="{{ $companyLogo }}" class="logo" alt="">
        @else
            <span class="brand">{{ $companyName }}</span>
        @endif
    </td>
    <td style="text-align:right;vertical-align:middle;" class="muted">
        Milestone report<br>
        <span class="faint">{{ now()->format('j M Y') }}</span>
    </td>
</tr></table>

{{-- Title --}}
<h1>{{ $milestone->title }}</h1>
<div class="muted">
    {{ $project->title ?? $project->name }}
    @if($milestoneDue)
        &nbsp;·&nbsp; Due {{ $fmt($milestoneDue) }}
        @if($stats['done'] < $stats['total'] || $stats['total'] === 0)
            @if($daysLeft < 0)
                <span class="late">({{ abs($daysLeft) }} {{ abs($daysLeft) === 1 ? 'day' : 'days' }} late)</span>
            @elseif($daysLeft === 0)
                <span class="late">(today)</span>
            @else
                ({{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }} left)
            @endif
        @endif
    @endif
    @if($periodText)
        &nbsp;·&nbsp; Tasks dated {{ $periodText }}
    @endif
</div>

{{-- Key figures --}}
<table class="kpis"><tr>
    <td><div class="kpi">
        <div class="num">{{ $stats['percent'] }}%</div>
        <div class="lbl">Complete</div>
    </div></td>
    <td><div class="kpi">
        <div class="num">{{ $stats['done'] }} <span class="faint" style="font-size:11px;font-weight:normal;">of {{ $stats['total'] }}</span></div>
        <div class="lbl">Tasks done</div>
    </div></td>
    <td><div class="kpi {{ $stats['overdue'] > 0 ? 'alert' : '' }}">
        <div class="num">{{ $stats['overdue'] }}</div>
        <div class="lbl">Overdue</div>
    </div></td>
    <td><div class="kpi">
        <div class="num">{{ rtrim(rtrim(number_format($stats['hours'], 1), '0'), '.') }}h</div>
        <div class="lbl">Hours logged</div>
    </div></td>
</tr></table>

{{-- Where the work is --}}
@if($stats['total'] > 0)
    <h2>Where the work is</h2>
    @php $shown = collect($stages)->where('count', '>', 0)->values(); @endphp
    <table class="bar"><tr>
        @foreach($shown as $i => $stage)
            <td style="width:{{ round($stage['count'] / $stats['total'] * 100, 2) }}%;background:{{ $stage['color'] }};{{ $i > 0 ? 'border-left:2px solid #fff;' : '' }}"></td>
        @endforeach
    </tr></table>
    <div class="legend">
        @foreach($stages as $stage)
            <span class="item"><span class="dot" style="background:{{ $stage['color'] }};"></span>{{ $stage['name'] }} <strong>{{ $stage['count'] }}</strong></span>
        @endforeach
    </div>
@endif

{{-- Open tasks --}}
<h2>Open tasks ({{ $openTasks->count() }})</h2>
@if($openTasks->isEmpty())
    <div class="empty">
        {{ $stats['total'] === 0 ? 'No tasks'.($periodText ? ' in this period' : '').'.' : 'Everything here is done.' }}
    </div>
@else
    @include('pdf.partials.milestone-task-table', ['rows' => $openTasks, 'showStage' => true])
@endif

{{-- Done --}}
@if($doneTasks->isNotEmpty())
    <h2>Done ({{ $doneTasks->count() }})</h2>
    @include('pdf.partials.milestone-task-table', ['rows' => $doneTasks, 'showStage' => false])
@endif

{{-- People --}}
@if(count($team) > 1)
    <h2>People</h2>
    <table class="tasks">
        <thead><tr>
            <th>Person</th>
            <th class="num-col">Tasks</th>
            <th class="num-col">Done</th>
            <th class="num-col">Overdue</th>
            <th class="num-col">Hours</th>
        </tr></thead>
        <tbody>
        @foreach($team as $person)
            <tr>
                <td class="title">{{ $person['name'] }}</td>
                <td class="num-col">{{ $person['assigned'] }}</td>
                <td class="num-col">{{ $person['done'] }}</td>
                <td class="num-col {{ $person['overdue'] > 0 ? 'late' : '' }}">{{ $person['overdue'] }}</td>
                <td class="num-col">{{ rtrim(rtrim(number_format($person['hours'], 1), '0'), '.') }}h</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

{{-- Description --}}
@if($milestone->description)
    <h2>About this milestone</h2>
    <div class="note">{!! nl2br(e(strip_tags($milestone->description))) !!}</div>
@endif

</body>
</html>
