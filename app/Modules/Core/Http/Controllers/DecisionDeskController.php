<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Banking\Models\FundRequest;
use App\Modules\Banking\Services\FundRequestService;
use App\Modules\Core\Enums\ApprovalActionType;
use App\Modules\Core\Models\ApprovalAction;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalWorkflowLink;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\ApprovalWorkflowService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One simple page for a CEO or director: everything waiting for their
 * signature in every company they belong to, with one-tap decisions.
 */
class DecisionDeskController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $context = app(CompanyContext::class);
        $active = $context->activeCompany();
        $items = collect();

        try {
            foreach ($this->companies($user) as $company) {
                $context->setActiveCompany($company);
                if (! app(ErpRoleService::class)->allows($company, $user, 'erp.approvals.act')) {
                    continue;
                }
                $service = app(ApprovalWorkflowService::class);
                foreach ($service->pendingFor($company, $user) as $approval) {
                    $items->push($this->card($approval, $company, $service->routesFor($approval, $user)));
                }
            }
        } finally {
            $context->setActiveCompany($active);
        }

        return Inertia::render('Erp/Approvals/Desk', [
            'items' => $items->sortBy('submitted_at')->values(),
            'fundRequests' => $this->fundRequests($user),
        ]);
    }

    public function decide(Request $request, int $approval): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['approve', 'return', 'reject', 'route'])],
            'comment' => ['nullable', 'string', 'max:5000', Rule::requiredIf(in_array($request->input('action'), ['return', 'reject'], true))],
            'link_id' => ['nullable', 'integer', Rule::requiredIf($request->input('action') === 'route')],
        ]);
        $user = $request->user();
        $found = ApprovalRequest::query()->withoutGlobalScopes()->findOrFail($approval);
        $company = $this->companies($user)->firstWhere('id', $found->company_id);
        abort_unless($company, 404);

        $context = app(CompanyContext::class);
        $active = $context->activeCompany();
        $context->setActiveCompany($company);
        try {
            app(ErpRoleService::class)->authorize($company, $user, 'erp.approvals.act');
            $service = app(ApprovalWorkflowService::class);
            $approvalRequest = ApprovalRequest::query()->findOrFail($approval);
            if ($validated['action'] === 'route') {
                $link = ApprovalWorkflowLink::query()->where('workflow_id', $approvalRequest->workflow_id)->findOrFail($validated['link_id']);
                $service->route($approvalRequest, $user, $link, $validated['comment'] ?? null);
            } else {
                $service->act($approvalRequest, $user, ApprovalActionType::from($validated['action']), $validated['comment'] ?? null);
            }
        } finally {
            $context->setActiveCompany($active);
        }

        return back()->with('success', match ($validated['action']) {
            'approve' => __('Approved.'),
            'reject' => __('Rejected.'),
            default => __('Sent back.'),
        });
    }

    /** @return Collection<int, Company> */
    private function companies(User $user): Collection
    {
        return Company::query()
            ->whereHas('users', fn ($q) => $q->whereKey($user->id)->where('company_user.is_active', true))
            ->orderBy('name')
            ->get();
    }

    private function card(ApprovalRequest $approval, Company $company, Collection $routes): array
    {
        $approval->loadMissing(['approvable', 'requester:id,name', 'actions.actor:id,name', 'actions.step:id,name,step_order']);
        $doc = $approval->approvable;
        $step = $approval->workflow->steps->firstWhere('step_order', $approval->current_step);

        return [
            'id' => $approval->id,
            'company' => $company->name,
            'type' => $this->typeLabel($doc),
            'reference' => $doc?->getAttribute('document_number') ?? $doc?->getAttribute('number') ?? $doc?->getAttribute('reference'),
            'summary' => $this->summary($doc),
            'lines' => $this->lines($doc),
            'amount' => $approval->amount,
            'currency' => $approval->currency_code,
            'requester' => $approval->requester?->name,
            'office' => $step?->name,
            'submitted_at' => $approval->submitted_at?->toIso8601String(),
            'history' => $approval->actions
                ->where('action', '!=', ApprovalActionType::Delegate)
                ->map(fn (ApprovalAction $a): array => [
                    'who' => $a->actor?->name,
                    'office' => $a->step?->name,
                    'action' => $a->action->value,
                    'comment' => $a->comment,
                    'at' => $a->acted_at?->toIso8601String(),
                ])->values(),
            'routes' => $routes->map(fn (ApprovalWorkflowLink $l): array => [
                'id' => $l->id,
                'kind' => $l->kind,
                'label' => $l->label ?: ($l->target === 'requester' ? __('Back to the requester') : ($l->kind === 'forward' ? __('Forward to :o', ['o' => $l->toStep?->name]) : __('Back to :o', ['o' => $l->toStep?->name]))),
            ])->values(),
            'open_url' => route('erp.approvals.show', $approval->id),
        ];
    }

    private function typeLabel(?Model $doc): string
    {
        if (! $doc) {
            return __('Document');
        }
        $type = $doc->getAttribute('requisition_type');
        if ($type && defined($doc::class.'::TYPES')) {
            return ($doc::TYPES[$type] ?? $type).' '.__('requisition');
        }

        return ucfirst(strtolower(trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename($doc)))));
    }

    private function summary(?Model $doc): ?string
    {
        foreach (['justification', 'purpose', 'title', 'description', 'notes'] as $field) {
            if (filled($doc?->getAttribute($field))) {
                return mb_substr((string) $doc->getAttribute($field), 0, 400);
            }
        }

        return null;
    }

    /** Up to six lines of the document, so the director sees what is being bought. */
    private function lines(?Model $doc): array
    {
        if (! $doc || ! method_exists($doc, 'lines')) {
            return [];
        }

        return $doc->lines()->limit(6)->get()->map(fn ($line): array => [
            'text' => (string) ($line->description ?: $line->item ?? $line->name ?? ''),
            'qty' => $line->quantity !== null ? rtrim(rtrim((string) $line->quantity, '0'), '.') : null,
            'total' => $line->estimated_total ?? $line->total ?? $line->line_total ?? null,
        ])->all();
    }

    private function fundRequests(User $user): array
    {
        $service = app(FundRequestService::class);

        return FundRequest::query()
            ->withoutGlobalScopes()
            ->with(['fromCompany:id,name', 'toCompany:id,name'])
            ->where('status', FundRequest::PENDING)
            ->whereIn('from_company_id', $this->companies($user)->pluck('id'))
            ->oldest('requested_at')
            ->get()
            ->filter(fn (FundRequest $f): bool => $service->canDecide($user, $f))
            ->map(fn (FundRequest $f): array => [
                'id' => $f->id,
                'reference' => $f->reference,
                'from' => $f->fromCompany?->name,
                'to' => $f->toCompany?->name,
                'amount' => $f->amount,
                'currency' => $f->currency,
                'purpose' => $f->purpose,
                'requester' => $f->requester_name,
                'requested_at' => $f->requested_at?->toIso8601String(),
                'open_url' => route('erp.banking.fund-requests.show', $f->id),
            ])->values()->all();
    }
}
