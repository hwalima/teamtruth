@php
    $position = $jobDescription->position;
    $sections = array_filter([
        'Qualifications' => $jobDescription->qualifications,
        'Experience required' => $jobDescription->experience_required,
        'Skills required' => $jobDescription->skills_required,
    ], fn ($text) => filled($text));
@endphp
<x-report-layout
    :company="$company"
    :report-title="'Job description · '.$position->name"
    :report-subtitle="'Version '.$jobDescription->version.' · '.$statusLabel.($jobDescription->published_at ? ' '.$jobDescription->published_at->format('j M Y') : '')"
    :landscape="false"
    :stats="[
        'Position' => $position->code ? $position->name.' ('.$position->code.')' : $position->name,
        'Department' => $position->department?->name ?? '—',
        'Grade' => $position->grade?->name ?? '—',
        'Reports to' => $jobDescription->reporting_line ?: ($position->reportsTo?->name ?? '—'),
    ]"
>
    <style>
        .jd-section { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 12px; margin-bottom: 10px; page-break-inside: avoid; }
        .jd-label { color: #6b7280; text-transform: uppercase; font-size: 7.5px; letter-spacing: 0.6px; margin-bottom: 4px; }
        .jd-text { font-size: 9.5px; line-height: 1.55; margin: 0; }
        .jd-list { margin: 0; padding-left: 14px; font-size: 9.5px; line-height: 1.55; }
        .jd-list li { margin-bottom: 2px; }
        .jd-signs { width: 100%; border-collapse: separate; border-spacing: 10px 0; margin: 18px -10px 0; }
        .jd-sign { border: 1px solid #e5e7eb; border-radius: 6px; padding: 26px 12px 8px; width: 50%; vertical-align: bottom; }
        .jd-sign-line { border-top: 1px solid #64748b; padding-top: 5px; font-size: 9px; color: #374151; }
    </style>

    <div class="jd-section">
        <div class="jd-label">Purpose of the job</div>
        <p class="jd-text">{!! nl2br(e($jobDescription->purpose)) !!}</p>
    </div>

    @if (! empty($jobDescription->key_duties))
        <div class="jd-section">
            <div class="jd-label">Key duties</div>
            <ol class="jd-list">
                @foreach ($jobDescription->key_duties as $duty)
                    <li>{{ $duty }}</li>
                @endforeach
            </ol>
        </div>
    @endif

    @if (! empty($jobDescription->kpis))
        <div class="jd-section">
            <div class="jd-label">How performance is measured</div>
            <ul class="jd-list">
                @foreach ($jobDescription->kpis as $kpi)
                    <li>{{ $kpi }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @foreach ($sections as $label => $text)
        <div class="jd-section">
            <div class="jd-label">{{ $label }}</div>
            <p class="jd-text">{!! nl2br(e($text)) !!}</p>
        </div>
    @endforeach

    <table class="jd-signs">
        <tr>
            <td class="jd-sign"><div class="jd-sign-line">Employee: name, signature and date</div></td>
            <td class="jd-sign"><div class="jd-sign-line">Line manager: name, signature and date</div></td>
        </tr>
    </table>
</x-report-layout>
