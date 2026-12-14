<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $digest ? 'Errors in the last 24 hours' : 'New error' }}</title>
</head>
<body style="margin:0;padding:24px;background:#f3f4f6;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;font-size:14px;">
    <div style="max-width:680px;margin:0 auto;background:#ffffff;border-radius:12px;padding:24px;border:1px solid #e5e7eb;">
        <h1 style="margin:0 0 4px;font-size:18px;color:#001a4d;">
            {{ $digest ? 'Errors in the last 24 hours' : ($reports->first()?->occurrences > 1 ? 'An error marked fixed is back' : 'A new error happened') }}
        </h1>
        <p style="margin:0 0 20px;color:#6b7280;">{{ $appName }} · {{ $appUrl }}</p>

        @if ($digest)
            <p style="margin:0 0 16px;">{{ $reports->count() }} different error(s) happened since yesterday morning, {{ $reports->sum('occurrences') }} time(s) in all (counts are since each was first seen). Most frequent first.</p>
        @endif

        @foreach ($reports as $report)
            <div style="border:1px solid #e5e7eb;border-left:4px solid #dc2626;border-radius:8px;padding:12px 14px;margin-bottom:12px;">
                <div style="font-weight:700;color:#991b1b;">{{ $report->shortClass() }}@if ($report->exists) <span style="font-weight:400;color:#6b7280;"> · #{{ $report->id }}</span>@endif</div>
                <div style="margin:6px 0;white-space:pre-wrap;word-break:break-word;">{{ \Illuminate\Support\Str::limit($report->message, $digest ? 300 : 1200) }}</div>
                <table style="font-size:12px;color:#4b5563;border-collapse:collapse;">
                    <tr><td style="padding:1px 10px 1px 0;color:#6b7280;">Where</td><td>{{ $report->where ?: '–' }}</td></tr>
                    <tr><td style="padding:1px 10px 1px 0;color:#6b7280;">Code</td><td>{{ $report->place() ?: '–' }}</td></tr>
                    <tr><td style="padding:1px 10px 1px 0;color:#6b7280;">Seen</td><td>{{ $report->occurrences }} time(s), first {{ $report->first_seen_at?->timezone('Africa/Harare')->format('j M Y H:i') }}, last {{ $report->last_seen_at?->timezone('Africa/Harare')->format('j M Y H:i') }}</td></tr>
                    @if ($report->user)
                        <tr><td style="padding:1px 10px 1px 0;color:#6b7280;">User</td><td>{{ $report->user->name }}</td></tr>
                    @endif
                </table>
                @if (! $digest && $report->trace)
                    <pre style="margin:10px 0 0;padding:10px;background:#f9fafb;border-radius:6px;font-size:11px;line-height:1.45;white-space:pre-wrap;word-break:break-all;color:#374151;">{{ \Illuminate\Support\Str::limit($report->trace, 3000) }}</pre>
                @endif
            </div>
        @endforeach

        <p style="margin:20px 0 0;color:#6b7280;font-size:12px;">
            On the server: <code>php artisan errors:list</code> shows open errors, <code>php artisan errors:list --show=ID</code> shows one in full,
            and <code>php artisan errors:list --resolve=ID</code> marks it fixed (you are emailed again if it comes back).
            @unless ($digest) Further errors this hour may wait for the morning digest. @endunless
        </p>
    </div>
</body>
</html>
