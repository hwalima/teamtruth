<table class="tasks">
    <thead><tr>
        <th>Task</th>
        <th style="width:22%;">Who</th>
        <th style="width:13%;">Due</th>
        @if($showStage)<th style="width:14%;">Stage</th>@endif
        <th class="num-col" style="width:7%;">Hours</th>
    </tr></thead>
    <tbody>
    @foreach($rows as $task)
        @php
            $people = collect([$task->assignedUser])->merge($task->members?->pluck('user') ?? [])->filter()->unique('id');
            $stage = $stageById[$task->task_stage_id] ?? null;
            $late = $isOverdue($task);
            $priority = strtolower($task->priority ?? 'medium');
            $taskHours = $hours[$task->id] ?? 0;
        @endphp
        <tr>
            <td>
                <div class="title">{{ $task->title }}</div>
                @if(in_array($priority, ['high', 'critical'], true))
                    <div class="prio-{{ $priority }}" style="font-size:8.5px;">{{ ucfirst($priority) }} priority</div>
                @endif
                @if($showStage && $task->description)
                    <div class="desc">{{ \Illuminate\Support\Str::limit(trim(strip_tags($task->description)), 140) }}</div>
                @endif
            </td>
            <td>{{ $people->pluck('name')->join(', ') ?: '—' }}</td>
            <td class="nowrap {{ $late ? 'late' : '' }}">
                {{ $fmt($dueOf($task)) }}
                @if($late)
                    @php $lateDays = (int) \Carbon\Carbon::parse($dueOf($task))->startOfDay()->diffInDays($today); @endphp
                    <span class="late-tag">{{ $lateDays }} {{ $lateDays === 1 ? 'day' : 'days' }} late</span>
                @endif
            </td>
            @if($showStage)
                <td>
                    @if($stage)
                        <span class="chip" style="background:{{ $tint($stage['color'], 0.14) }};color:#0f172a;border-left:3px solid {{ $stage['color'] }};">{{ $stage['name'] }}</span>
                    @else
                        —
                    @endif
                </td>
            @endif
            <td class="num-col">{{ $taskHours > 0 ? rtrim(rtrim(number_format($taskHours, 1), '0'), '.').'h' : '—' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
