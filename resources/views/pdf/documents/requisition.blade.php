<x-document-layout
    :company="$company"
    document-title="Requisition"
    :document-type="$documentType ?? null"
    :approval-signatories="isset($approvalTrail) ? [] : ($approvalSignatories ?? [])"
>
    @php
        $primaryColor = $company->branding?->primary_color ?: '#1e293b';
        $accentColor = $company->branding?->accent_color ?: '#2563eb';
        $requisitionType = \App\Modules\Requisitions\Models\Requisition::TYPES[$document->requisition_type] ?? $document->requisition_type;
    @endphp
    <style>
        .requisition-heading { border-collapse: collapse; margin-bottom: 16px; width: 100%; }
        .requisition-heading td { vertical-align: top; }
        .requisition-kicker { color: {{ $accentColor }}; font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
        .requisition-title { color: {{ $primaryColor }}; font-size: 22px; font-weight: bold; margin: 4px 0 0; }
        .requisition-reference { background: #f8fafc; border-left: 3px solid {{ $accentColor }}; padding: 8px 10px; text-align: right; }
        .requisition-reference strong { color: {{ $primaryColor }}; font-size: 11px; }
        .requisition-reference span { color: #64748b; display: block; font-size: 9px; margin-top: 4px; text-transform: uppercase; }
        .requisition-details { border-collapse: collapse; margin-bottom: 14px; width: 100%; }
        .requisition-details td { border: 1px solid #e2e8f0; padding: 8px 10px; vertical-align: top; width: 33.33%; }
        .requisition-label { color: #64748b; display: block; font-size: 8px; font-weight: bold; letter-spacing: .5px; margin-bottom: 4px; text-transform: uppercase; }
        .requisition-value { color: #111827; font-size: 10px; font-weight: bold; }
        .requisition-justification { border-left: 3px solid {{ $accentColor }}; margin: 0 0 18px; padding: 8px 10px; }
        .requisition-justification p { line-height: 1.5; margin: 4px 0 0; }
        .requisition-section-title { color: {{ $primaryColor }}; font-size: 12px; margin: 18px 0 8px; }
        .requisition-lines { border-collapse: collapse; width: 100%; }
        .requisition-lines thead { background: {{ $primaryColor }}; color: #fff; }
        .requisition-lines th { border-bottom: 3px solid {{ $accentColor }}; font-size: 8px; letter-spacing: .3px; padding: 9px 7px; text-align: left; text-transform: uppercase; }
        .requisition-lines td { border-bottom: 1px solid #e2e8f0; padding: 8px 7px; vertical-align: top; }
        .requisition-lines tbody tr:nth-child(even) { background: #f8fafc; }
        .requisition-lines .number { text-align: right; white-space: nowrap; }
        .requisition-total { border-collapse: collapse; margin-top: 10px; width: 100%; }
        .requisition-total td { border-top: 2px solid {{ $accentColor }}; color: {{ $primaryColor }}; font-size: 12px; font-weight: bold; padding: 10px 7px; }
        .requisition-total .amount { font-size: 15px; text-align: right; }
        .approval-record { border-collapse: collapse; margin-top: 6px; width: 100%; page-break-inside: avoid; }
        .approval-record th { background: #f1f5f9; color: #475569; font-size: 8px; padding: 6px; text-align: left; text-transform: uppercase; }
        .approval-record td { border-bottom: 1px solid #e2e8f0; font-size: 9px; padding: 6px; vertical-align: middle; }
        .approval-record .sign { height: 40px; width: 140px; }
        .approval-record .sign img { max-height: 36px; max-width: 130px; }
        .approval-ok { color: #15803d; font-weight: bold; }
        .approval-stop { color: #b91c1c; font-weight: bold; }
        .approval-waiting { background: #fffbeb; border-left: 3px solid #d97706; color: #92400e; font-size: 9px; margin-top: 8px; padding: 6px 8px; }
    </style>

    <table class="requisition-heading">
        <tr>
            <td>
                <div class="requisition-kicker">Request for goods or services</div>
                <h1 class="requisition-title">REQUISITION</h1>
            </td>
            <td style="width: 42%;">
                <div class="requisition-reference">
                    <strong>{{ $document->document_number }}</strong>
                    <span>{{ str_replace('_', ' ', $document->status->value) }}</span>
                </div>
            </td>
        </tr>
    </table>

    <table class="requisition-details">
        <tr>
            <td><span class="requisition-label">Requester</span><span class="requisition-value">{{ $document->requester->name }}</span></td>
            <td><span class="requisition-label">Request type</span><span class="requisition-value">{{ $requisitionType }}</span></td>
            <td><span class="requisition-label">Project</span><span class="requisition-value">{{ $document->project->title ?? '—' }}</span></td>
        </tr>
        <tr>
            <td><span class="requisition-label">Priority</span><span class="requisition-value">{{ ucfirst($document->priority) }}</span></td>
            <td><span class="requisition-label">Currency</span><span class="requisition-value">{{ $document->currency_code }}</span></td>
            <td><span class="requisition-label">Budget</span><span class="requisition-value">{{ $document->budget->name ?? ($document->budget->code ?? '—') }}</span></td>
        </tr>
        @if ($document->department || $document->required_by)
            <tr>
                <td><span class="requisition-label">Department</span><span class="requisition-value">{{ $document->department ?: '—' }}</span></td>
                <td><span class="requisition-label">Required by</span><span class="requisition-value">{{ $document->required_by?->format('d F Y') ?: '—' }}</span></td>
                <td></td>
            </tr>
        @endif
    </table>

    @if (trim((string) $document->justification) !== '')
        <div class="requisition-justification">
            <span class="requisition-label">Note from the requester</span>
            <p>{{ $document->justification }}</p>
        </div>
    @endif

    <h2 class="requisition-section-title">Requested items</h2>
    <table class="requisition-lines">
        <thead>
            <tr>
                <th>Item / description</th>
                <th class="number">Quantity</th>
                <th class="number">Unit price</th>
                <th class="number">Estimated total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($document->lines as $line)
                <tr>
                    <td>
                        <strong>{{ $line->item }}</strong>
                        @if($line->description)<br><small style="color: #64748b;">{{ $line->description }}</small>@endif
                        @if($line->gl_account || $line->budget_line)
                            <br><small style="color: #64748b;">{{ $line->gl_account ? 'GL '.$line->gl_account : '' }}{{ $line->gl_account && $line->budget_line ? ' · ' : '' }}{{ $line->budget_line ? 'Budget '.$line->budget_line : '' }}</small>
                        @endif
                    </td>
                    <td class="number">{{ rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ','), '0'), '.') }} {{ $line->unit }}</td>
                    <td class="number">{{ $document->currency_code }} {{ number_format((float) $line->estimated_unit_price, 2) }}</td>
                    <td class="number">{{ $document->currency_code }} {{ number_format((float) $line->estimated_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="requisition-total">
        <tr>
            <td style="text-align: right;">ESTIMATED TOTAL</td>
            <td class="amount" style="width: 35%;">{{ $document->currency_code }} {{ number_format((float) $document->estimated_total, 2) }}</td>
        </tr>
    </table>
    @isset($approvalTrail)
        <h2 class="requisition-section-title">Approval record</h2>
        <table class="approval-record">
            <thead>
                <tr>
                    <th>Office</th>
                    <th>Decision</th>
                    <th>By</th>
                    <th>Date</th>
                    <th>Signature</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Requester</td>
                    <td>Raised</td>
                    <td>{{ $approvalTrail['raised']['name'] }}</td>
                    <td>{{ $approvalTrail['raised']['date']?->format('d M Y H:i') }}</td>
                    <td class="sign">@if ($approvalTrail['raised']['signature'])<img src="{{ $approvalTrail['raised']['signature'] }}" alt="">@endif</td>
                </tr>
                @foreach ($approvalTrail['decisions'] as $decision)
                    <tr>
                        <td>{{ $decision['office'] }}</td>
                        <td>
                            <span class="{{ $decision['approved'] ? 'approval-ok' : 'approval-stop' }}">{{ $decision['decision'] }}</span>
                            @if ($decision['comment'])<br><small style="color: #64748b;">“{{ $decision['comment'] }}”</small>@endif
                        </td>
                        <td>{{ $decision['name'] }}@if ($decision['title'])<br><small style="color: #64748b;">{{ $decision['title'] }}</small>@endif</td>
                        <td>{{ $decision['date']?->format('d M Y H:i') }}</td>
                        <td class="sign">@if ($decision['signature'])<img src="{{ $decision['signature'] }}" alt="">@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($approvalTrail['waiting'])
            <div class="approval-waiting">Waiting for a decision from {{ $approvalTrail['waiting'] }}. Printed {{ now()->format('d M Y H:i') }}; this copy is not final.</div>
        @elseif (empty($approvalTrail['decisions']))
            <div class="approval-waiting">{{ $approvalTrail['status'] }}. Printed {{ now()->format('d M Y H:i') }}.</div>
        @endif
    @endisset
</x-document-layout>
