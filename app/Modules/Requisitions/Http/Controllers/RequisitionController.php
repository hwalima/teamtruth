<?php

namespace App\Modules\Requisitions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\DocumentRenderer;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\Requisitions\Enums\RequisitionStatus;
use App\Modules\Requisitions\Models\ErpBudget\ErpBudget;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Requisitions\Models\RequisitionAttachment;
use App\Modules\Requisitions\Services\RequisitionPrintService;
use App\Modules\Requisitions\Services\RequisitionService;
use App\Modules\Requisitions\Services\RequisitionTypeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RequisitionController extends Controller
{
    public function index(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->assertActiveMember($request->user(), $company);
        $canViewAll = $this->canManage($request->user(), $company);
        $filters = $this->listFilters($request);
        $query = $this->listQuery($request->user(), $canViewAll, $filters);
        $totals = (clone $query)->reorder()
            ->whereNotIn('status', [RequisitionStatus::Cancelled->value, RequisitionStatus::Rejected->value])
            ->selectRaw('currency_code, COUNT(*) as count, SUM(estimated_total) as total')
            ->groupBy('currency_code')
            ->orderBy('currency_code')
            ->get()
            ->map(fn ($row): array => ['currency_code' => $row->currency_code, 'count' => (int) $row->count, 'total' => number_format((float) $row->total, 2, '.', '')]);
        $requisitions = $query
            ->with(['requester:id,name', 'project:id,title', 'budget:id,name,code'])
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Requisition $requisition): array => [
                'id' => $requisition->id,
                'document_number' => $requisition->document_number,
                'requisition_type' => $requisition->requisition_type,
                'type_label' => $requisition->typeLabel(),
                'status' => $requisition->status->value,
                'requester' => $requisition->requester->name,
                'department' => $requisition->department,
                'currency_code' => $requisition->currency_code,
                'estimated_total' => $requisition->estimated_total,
                'created_at' => $requisition->created_at,
                'project' => $requisition->project ? ['id' => $requisition->project->id, 'title' => $requisition->project->title] : null,
                'budget' => $requisition->budget ? ['id' => $requisition->budget->id, 'name' => $requisition->budget->name, 'code' => $requisition->budget->code] : null,
            ]);

        return Inertia::render('Erp/Requisitions/Index', [
            'requisitions' => $requisitions,
            'canCreate' => true,
            'canViewAll' => $canViewAll,
            'types' => app(RequisitionTypeService::class)->labels($company),
            'filters' => $filters,
            'totals' => $totals,
            'statuses' => collect(RequisitionStatus::cases())->mapWithKeys(fn (RequisitionStatus $s): array => [$s->value => ucwords(str_replace('_', ' ', $s->value))]),
        ]);
    }

    /** The list as filtered on screen, as a PDF or CSV with totals per currency. */
    public function export(Request $request, string $format, DocumentRenderer $renderer): SymfonyResponse
    {
        abort_unless(in_array($format, ['pdf', 'csv'], true), 404);
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->assertActiveMember($request->user(), $company);
        $canViewAll = $this->canManage($request->user(), $company);
        $filters = $this->listFilters($request);
        $rows = $this->listQuery($request->user(), $canViewAll, $filters)
            ->with('requester:id,name')
            ->limit(5000)
            ->get();
        $types = app(RequisitionTypeService::class)->labels($company);
        $columns = ['Reference', 'Date', 'Type', 'Requester', 'Department', 'Status', 'Currency', 'Estimate'];
        $lines = $rows->map(fn (Requisition $r): array => [
            $r->document_number,
            $r->created_at?->format('Y-m-d'),
            $types[$r->requisition_type] ?? $r->typeLabel(),
            $r->requester?->name,
            $r->department ?: '—',
            ucwords(str_replace('_', ' ', $r->status->value)),
            $r->currency_code,
            number_format((float) $r->estimated_total, 2, '.', ''),
        ])->all();
        // Totals leave out cancelled and rejected requests: they will not be spent.
        $totals = $rows->reject(fn (Requisition $r): bool => in_array($r->status, [RequisitionStatus::Cancelled, RequisitionStatus::Rejected], true))
            ->groupBy('currency_code')
            ->map(fn ($group, $currency): array => ['currency_code' => $currency, 'count' => $group->count(), 'total' => number_format((float) $group->sum('estimated_total'), 2, '.', '')])
            ->sortKeys()->values()->all();
        $describe = $this->describeFilters($filters, $types, $canViewAll);
        $filename = Str::slug('requisitions-'.$company->code.'-'.now()->format('Y-m-d')).'.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($columns, $lines, $totals): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $columns, ',', '"', '');
                foreach ($lines as $line) {
                    fputcsv($out, $line, ',', '"', '');
                }
                foreach ($totals as $total) {
                    fputcsv($out, ['Total ('.$total['count'].' requests)', '', '', '', '', '', $total['currency_code'], $total['total']], ',', '"', '');
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $pdf = $renderer->renderForCompany($company, 'pdf.documents.requisition-register', [
            'documentTitle' => 'Requisitions',
            'filtersText' => $describe,
            'columns' => $columns,
            'rows' => $lines,
            'totals' => $totals,
            'printedBy' => $request->user()->name,
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** @return array{q: string, from: string, to: string, status: string, type: string} */
    private function listFilters(Request $request): array
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in(array_map(fn (RequisitionStatus $s) => $s->value, RequisitionStatus::cases()))],
            'type' => ['nullable', 'string', 'max:40'],
        ]);

        return [
            'q' => trim((string) ($data['q'] ?? '')),
            'from' => (string) ($data['from'] ?? ''),
            'to' => (string) ($data['to'] ?? ''),
            'status' => (string) ($data['status'] ?? ''),
            'type' => (string) ($data['type'] ?? ''),
        ];
    }

    /**
     * Who sees what: people who manage requisitions see the whole company;
     * everyone else sees what they raised and what they have acted on as an approver.
     */
    private function listQuery(User $user, bool $canViewAll, array $filters): Builder
    {
        return Requisition::query()
            ->when(! $canViewAll, fn ($query) => $query->where(fn ($q) => $q
                ->where('requested_by', $user->id)
                ->orWhereHas('approvalRequests.actions', fn ($a) => $a->where('actor_id', $user->id))))
            ->when($filters['from'] !== '', fn ($query) => $query->where('created_at', '>=', $filters['from'].' 00:00:00'))
            ->when($filters['to'] !== '', fn ($query) => $query->where('created_at', '<=', $filters['to'].' 23:59:59'))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['type'] !== '', fn ($query) => $query->where('requisition_type', $filters['type']))
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn ($q) => $q
                    ->where('document_number', 'like', $term)
                    ->orWhere('department', 'like', $term)
                    ->orWhere('justification', 'like', $term)
                    ->orWhereHas('requester', fn ($r) => $r->where('name', 'like', $term))
                    ->orWhereHas('lines', fn ($l) => $l->where('item', 'like', $term)));
            })
            ->latest()
            ->orderByDesc('id');
    }

    private function describeFilters(array $filters, array $types, bool $canViewAll): string
    {
        $parts = [$canViewAll ? 'All requisitions' : 'Requisitions you raised or acted on'];
        if ($filters['from'] !== '' || $filters['to'] !== '') {
            $parts[] = 'dated '.($filters['from'] ?: 'start').' to '.($filters['to'] ?: 'today');
        }
        if ($filters['type'] !== '') {
            $parts[] = 'type: '.($types[$filters['type']] ?? $filters['type']);
        }
        if ($filters['status'] !== '') {
            $parts[] = 'status: '.str_replace('_', ' ', $filters['status']);
        }
        if ($filters['q'] !== '') {
            $parts[] = 'matching "'.$filters['q'].'"';
        }

        return implode(' · ', $parts);
    }

    public function create(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->assertActiveMember($request->user(), $company);

        return Inertia::render('Erp/Requisitions/Form', [
            'requisition' => null,
            'currency' => $company->default_currency ?: 'USD',
            'types' => app(RequisitionTypeService::class)->options($company),
            'projects' => Project::query()
                ->where('workspace_id', $company->workspace_id ?? 0)
                ->whereNotIn('status', ['completed', 'cancelled', 'archived'])
                ->orderBy('title')
                ->get(['id', 'title']),
            'budgets' => ErpBudget::query()
                ->where('company_id', $company->id)
                ->where('status', 'active')
                ->where('start_date', '<=', now())
                ->where('end_date', '>=', now())
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request, RequisitionService $service): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->assertActiveMember($request->user(), $company);
        $validated = $this->validateRequisition($request, $company);
        $attributes = $this->attributes($validated);
        // Requisitions are raised in the company's own currency.
        $attributes['currency_code'] = $company->default_currency ?: 'USD';
        $attributes['project_id'] = $validated['project_id'] ?? null;
        $attributes['budget_id'] = $validated['budget_id'] ?? null;
        $requisition = $service->createDraft(
            $request->user(),
            $attributes,
            $validated['lines'],
        );

        return redirect()->route('erp.requisitions.show', $requisition)
            ->with('success', __('Requisition draft created.'));
    }

    public function show(Request $request, Requisition $requisition): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeView($request->user(), $company, $requisition);
        $requisition->load(['requester:id,name,email', 'lines', 'attachments.uploader:id,name', 'project:id,title', 'budget:id,name,code']);
        $approval = $requisition->approvalRequests()->latest()->first();

        return Inertia::render('Erp/Requisitions/Show', [
            'requisition' => [
                ...$requisition->only([
                    'id', 'document_number', 'requisition_type', 'status', 'department', 'cost_center',
                    'required_by', 'priority', 'justification', 'currency_code', 'estimated_total',
                    'submitted_at', 'created_at', 'project_id', 'budget_id',
                ]),
                'required_by' => $requisition->required_by?->format('Y-m-d'),
                'type_label' => $requisition->typeLabel(),
                'requester' => $requisition->requester->only(['id', 'name', 'email']),
                'project' => $requisition->project ? ['id' => $requisition->project->id, 'title' => $requisition->project->title] : null,
                'budget' => $requisition->budget ? ['id' => $requisition->budget->id, 'name' => $requisition->budget->name, 'code' => $requisition->budget->code] : null,
                'lines' => $requisition->lines->map(fn ($line): array => $line->only([
                    'id', 'item', 'description', 'quantity', 'unit', 'estimated_unit_price',
                    'estimated_total', 'gl_account', 'budget_line',
                ])),
                'attachments' => $requisition->attachments->map(fn ($attachment): array => [
                    'id' => $attachment->id,
                    'original_name' => $attachment->original_name,
                    'size' => $attachment->size,
                    'uploader' => $attachment->uploader->name,
                    'download_url' => route('erp.requisitions.attachments.download', [$requisition, $attachment]),
                ]),
                'approval' => $approval ? [
                    'status' => $approval->status->value,
                    'url' => route('erp.approvals.show', $approval),
                ] : null,
            ],
            'canEdit' => $requisition->canBeEditedBy($request->user()),
            'canDelete' => $requisition->canBeDeletedBy($request->user()),
            'canSubmit' => $requisition->isEditableBy($request->user()),
            'canCancel' => (int) $requisition->requested_by === (int) $request->user()->id
                && in_array($requisition->status, [RequisitionStatus::Draft, RequisitionStatus::Returned], true),
        ]);
    }

    public function edit(Request $request, Requisition $requisition): Response
    {
        abort_unless($requisition->canBeEditedBy($request->user()), 403);
        $requisition->load('lines');

        return Inertia::render('Erp/Requisitions/Form', [
            'requisition' => [
                ...$requisition->only([
                    'id', 'document_number', 'requisition_type', 'department',
                    'required_by', 'priority', 'justification', 'currency_code',
                    'project_id', 'budget_id',
                ]),
                'required_by' => $requisition->required_by?->format('Y-m-d'),
                'lines' => $requisition->lines->map(fn ($line): array => $line->only([
                    'item', 'description', 'quantity', 'unit', 'estimated_unit_price', 'gl_account', 'budget_line',
                ])),
            ],
            'currency' => $requisition->currency_code,
            'types' => app(RequisitionTypeService::class)->options($requisition->company, $requisition->requisition_type),
            'projects' => Project::query()
                ->where('workspace_id', $requisition->company->workspace_id ?? 0)
                ->whereNotIn('status', ['completed', 'cancelled', 'archived'])
                ->orderBy('title')
                ->get(['id', 'title']),
            'budgets' => ErpBudget::query()
                ->where('company_id', $requisition->company_id)
                ->where('status', 'active')
                ->where('start_date', '<=', now())
                ->where('end_date', '>=', now())
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
        ]);
    }

    public function update(Request $request, Requisition $requisition, RequisitionService $service): RedirectResponse
    {
        $validated = $this->validateRequisition($request, $requisition->company, $requisition->requisition_type);
        $attributes = $this->attributes($validated);
        $attributes['project_id'] = $validated['project_id'] ?? null;
        $attributes['budget_id'] = $validated['budget_id'] ?? null;
        $service->updateDraft(
            $requisition,
            $request->user(),
            $attributes,
            $validated['lines'],
        );

        return redirect()->route('erp.requisitions.show', $requisition)
            ->with('success', __('Requisition saved.'));
    }

    public function submit(Request $request, Requisition $requisition, RequisitionService $service): RedirectResponse
    {
        $service->submit($requisition, $request->user());

        return back()->with('success', __('Requisition submitted for approval.'));
    }

    public function destroy(Request $request, Requisition $requisition, RequisitionService $service): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        abort_unless((int) $requisition->company_id === (int) $company->id, 404);
        abort_unless($requisition->canBeDeletedBy($request->user()), 403);
        $number = $requisition->document_number;
        $service->delete($requisition, $request->user());

        return redirect()->route('erp.requisitions.index')
            ->with('success', __('Requisition :number deleted.', ['number' => $number]));
    }

    public function cancel(Request $request, Requisition $requisition): RedirectResponse
    {
        abort_unless(
            (int) $requisition->requested_by === (int) $request->user()->id
            && in_array($requisition->status, [RequisitionStatus::Draft, RequisitionStatus::Returned], true),
            403
        );

        $oldStatus = $requisition->status->value;
        $requisition->status = RequisitionStatus::Cancelled;
        $requisition->save();
        app(AuditLogService::class)->record(
            app(CompanyContext::class)->requireActiveCompany(),
            'requisition.cancelled',
            $requisition,
            ['status' => ['old' => $oldStatus, 'new' => RequisitionStatus::Cancelled->value]],
            actor: $request->user(),
        );

        return redirect()->route('erp.requisitions.index')->with('success', __('Requisition cancelled.'));
    }

    public function upload(Request $request, Requisition $requisition, RequisitionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'attachments' => ['required', 'array', 'min:1', 'max:10'],
            'attachments.*' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,doc,docx,xls,xlsx'],
        ]);
        $service->attachFiles($requisition, $request->user(), $validated['attachments']);

        return back()->with('success', __('Attachments added.'));
    }

    public function download(
        Request $request,
        Requisition $requisition,
        RequisitionAttachment $attachment,
    ): StreamedResponse {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeView($request->user(), $company, $requisition);
        abort_unless((int) $attachment->requisition_id === (int) $requisition->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function downloadPdf(Request $request, Requisition $requisition, DocumentRenderer $renderer): SymfonyResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $this->authorizeView($request->user(), $company, $requisition);
        $requisition->load(['requester:id,name,email,signature_path', 'lines', 'project:id,title', 'budget:id,name,code']);
        // Printable at any stage: the approval record shows what has been decided so far.
        $pdf = $renderer->render(
            $requisition,
            'pdf.documents.requisition',
            [
                'documentType' => $requisition->typeLabel(),
                'approvalTrail' => app(RequisitionPrintService::class)->trail($requisition),
            ],
        );

        $filename = Str::slug(str_replace(['/', '\\'], '-', $requisition->document_number)).'.pdf';

        // ?print=1 opens it in the browser to print; otherwise it downloads.
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('print') ? 'inline' : 'attachment').'; filename="'.$filename.'"',
        ]);
    }

    private function validateRequisition(Request $request, Company $company, ?string $keepType = null): array
    {
        return $request->validate([
            'requisition_type' => ['required', Rule::in(array_keys(app(RequisitionTypeService::class)->options($company, $keepType)))],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            // An optional note for the approvers; the items usually say enough.
            'justification' => ['nullable', 'string', 'max:10000'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
            'budget_id' => ['nullable', 'integer', Rule::exists('erp_budgets', 'id')],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item' => ['required', 'string', 'max:255'],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
            'lines.*.quantity' => ['required', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,4})?$/', 'gt:0', 'max:999999.9999'],
            'lines.*.unit' => ['required', 'string', 'max:40'],
            'lines.*.estimated_unit_price' => ['required', 'numeric', 'regex:/^\d{1,6}(?:\.\d{1,4})?$/', 'min:0', 'max:999999.9999'],
            'lines.*.gl_account' => ['nullable', 'string', 'max:120'],
            'lines.*.budget_line' => ['nullable', 'string', 'max:120'],
        ]);
    }

    private function attributes(array $validated): array
    {
        // Department and required-by date are no longer asked for. Older
        // requisitions keep the values they were saved with.
        return [
            ...collect($validated)->only(['requisition_type', 'priority'])->all(),
            'justification' => trim((string) ($validated['justification'] ?? '')),
        ];
    }

    private function assertActiveMember(User $user, Company $company): void
    {
        abort_unless($company->activeUsers()->whereKey($user->id)->exists(), 403);
    }

    private function authorizeView(User $user, Company $company, Requisition $requisition): void
    {
        abort_unless((int) $requisition->company_id === (int) $company->id, 404);
        if ($this->canManage($user, $company) || (int) $requisition->requested_by === (int) $user->id) {
            return;
        }

        $approval = $requisition->approvalRequests()->latest()->first();
        $canAct = $approval && app(ApprovalWorkflowService::class)->canAct($approval, $user);
        $hasActed = $approval?->actions()->where('actor_id', $user->id)->exists();
        abort_unless($canAct || $hasActed, 403);
    }

    private function canManage(User $user, Company $company): bool
    {
        return app(ErpRoleService::class)->allows($company, $user, 'erp.requisitions.manage');
    }
}
