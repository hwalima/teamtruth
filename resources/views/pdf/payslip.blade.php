@php
    $s = $payslip->snapshot ?? [];
    $cur = $run->currency_code;
    $fmt = fn ($v) => number_format((float) $v, 2);
    $earnings = $payslip->lines->where('kind', 'earning');
    $deductions = $payslip->lines->where('kind', 'deduction');
    $employer = $payslip->lines->where('kind', 'employer');
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $run->periodLabel() }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1f2b; }
        .head { border-bottom: 3px solid #E3B448; padding-bottom: 10px; margin-bottom: 14px; }
        .company { font-size: 18px; font-weight: bold; color: #001a4d; }
        .title { font-size: 13px; color: #555; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 3px 6px 3px 0; vertical-align: top; }
        .label { color: #666; width: 22%; }
        h3 { font-size: 12px; color: #001a4d; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: .5px; }
        .lines th { text-align: left; background: #001a4d; color: #fff; padding: 5px 8px; font-size: 10px; }
        .lines td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; }
        .num { text-align: right; }
        .total td { font-weight: bold; border-top: 2px solid #001a4d; border-bottom: none; }
        .net { margin-top: 16px; background: #001a4d; color: #fff; padding: 10px 12px; font-size: 14px; }
        .net span { color: #E3B448; float: right; font-weight: bold; }
        .muted { color: #777; font-size: 9px; margin-top: 18px; }
    </style>
</head>
<body>
<div class="head">
    <div class="company">{{ $company->name }}</div>
    <div class="title">Payslip for {{ $run->periodLabel() }} &middot; {{ $run->number }}</div>
</div>

<table class="info">
    <tr>
        <td class="label">Name</td><td>{{ $s['name'] ?? '' }}</td>
        <td class="label">Employee number</td><td>{{ $s['employee_number'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="label">Department</td><td>{{ $s['department'] ?? '—' }}</td>
        <td class="label">Position</td><td>{{ $s['position'] ?? '—' }}</td>
    </tr>
    <tr>
        <td class="label">Tax number</td><td>{{ $s['tax_number'] ?? '—' }}</td>
        <td class="label">NSSA number</td><td>{{ $s['nssa_number'] ?? '—' }}</td>
    </tr>
    <tr>
        <td class="label">Paid to</td><td>{{ trim(($s['bank_name'] ?? '').' '.($s['bank_account_number'] ?? '')) ?: '—' }}</td>
        <td class="label">Pay basis</td><td>{{ $payslip->pay_basis === 'attendance' ? 'Paid by attendance' : 'Fixed salary' }}</td>
    </tr>
</table>

<h3>Earnings</h3>
<table class="lines">
    <tr><th>Description</th><th class="num">{{ $cur }}</th></tr>
    @foreach ($earnings as $line)
        <tr><td>{{ $line->label }}</td><td class="num">{{ $fmt($line->amount) }}</td></tr>
    @endforeach
    <tr class="total"><td>Gross pay</td><td class="num">{{ $fmt($payslip->gross) }}</td></tr>
</table>

<h3>Deductions</h3>
<table class="lines">
    <tr><th>Description</th><th class="num">{{ $cur }}</th></tr>
    @forelse ($deductions as $line)
        <tr><td>{{ $line->label }}</td><td class="num">{{ $fmt($line->amount) }}</td></tr>
    @empty
        <tr><td colspan="2">None</td></tr>
    @endforelse
    <tr class="total"><td>Total deductions</td><td class="num">{{ $fmt($payslip->total_deductions) }}</td></tr>
</table>

<div class="net">Net pay <span>{{ $cur }} {{ $fmt($payslip->net) }}</span></div>

@if ($employer->isNotEmpty())
    <h3>Paid by the company on your behalf</h3>
    <table class="lines">
        @foreach ($employer as $line)
            <tr><td>{{ $line->label }}</td><td class="num">{{ $fmt($line->amount) }}</td></tr>
        @endforeach
    </table>
@endif

<p class="muted">Taxable pay after NSSA and pre-tax deductions: {{ $cur }} {{ $fmt($payslip->taxable) }}.
    @if ($payslip->adjustment_note) Adjustment: {{ $payslip->adjustment_note }}. @endif
    Generated {{ now()->format('j M Y') }}.</p>
</body>
</html>
