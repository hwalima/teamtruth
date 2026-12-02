<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\Company;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Group approval maps. A map drawn in one company can be used in others: each
 * company gets its own linked copy (so its history, versions and documents in
 * progress stay its own), and a later change is sent to the linked copies the
 * same way. Offices set to a role or a head of department work everywhere;
 * an office naming people only works where those people are members.
 */
class ApprovalMapShareService
{
    public function __construct(
        private ErpRoleService $roles,
        private ApprovalMapService $maps,
        private CompanyContext $context,
    ) {}

    /**
     * Other companies where the user manages approvals, and whether each
     * already uses a copy of this map.
     *
     * @return list<array{id: int, name: string, linked: bool}>
     */
    public function targets(User $user, Company $source, ?ApprovalWorkflow $workflow = null): array
    {
        $linked = $workflow?->group_key ? $this->linkedCompanyIds($workflow) : [];

        return $this->managedCompanies($user)
            ->reject(fn (Company $company): bool => (int) $company->id === (int) $source->id)
            ->map(fn (Company $company): array => [
                'id' => (int) $company->id,
                'name' => $company->name,
                'linked' => in_array((int) $company->id, $linked, true),
            ])->values()->all();
    }

    /** @return list<int> Companies, other than the map's own, using an active copy of it. */
    public function linkedCompanyIds(ApprovalWorkflow $workflow): array
    {
        if (! $workflow->group_key) {
            return [];
        }

        return ApprovalWorkflow::query()->withoutGlobalScopes()
            ->where('group_key', $workflow->group_key)
            ->where('company_id', '!=', $workflow->company_id)
            ->where('is_active', true)
            ->distinct()
            ->pluck('company_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Copy the saved map into each chosen company, or update that company's
     * linked copy. A company that cannot take it is skipped with the reason.
     *
     * @param  list<int>  $companyIds
     * @return list<array{company: string, status: string, reason: ?string}>
     */
    public function share(Company $source, ApprovalWorkflow $workflow, array $companyIds, User $actor): array
    {
        if (! $workflow->is_map || (int) $workflow->company_id !== (int) $source->id) {
            throw ValidationException::withMessages(['workflow' => __('Only a map from this company can be used in other companies.')]);
        }
        $this->roles->authorize($source, $actor, 'erp.approvals.manage');

        if (! $workflow->group_key) {
            $workflow->forceFill(['group_key' => (string) Str::uuid()])->save();
        }
        $workflow->loadMissing(['steps', 'links']);
        // Plain arrays: the graph's conditions are objects for the screen.
        $graph = json_decode(json_encode($this->maps->toGraph($workflow)), true);
        $input = [
            'name' => $workflow->name,
            'approvable_type' => $workflow->approvable_type,
            'applies_to' => $workflow->applies_to,
            'currency_code' => $workflow->currency_code,
            'is_active' => true,
            'nodes' => $graph['nodes'],
            'links' => $graph['links'],
        ];

        $allowed = $this->managedCompanies($actor)->keyBy('id');
        $previous = $this->context->activeCompany();
        $results = [];
        try {
            foreach (array_unique(array_map('intval', $companyIds)) as $companyId) {
                if ($companyId === (int) $source->id) {
                    continue;
                }
                $target = $allowed->get($companyId);
                if (! $target) {
                    $name = Company::query()->find($companyId)?->name ?? __('Company #:id', ['id' => $companyId]);
                    $results[] = ['company' => $name, 'status' => 'skipped', 'reason' => __('You do not manage approvals there.')];

                    continue;
                }
                $results[] = $this->shareInto($target, $workflow, $input, $actor);
            }
        } finally {
            $this->context->setActiveCompany($previous);
        }

        app(AuditLogService::class)->record(
            $source,
            'approval.workflow.shared',
            $workflow,
            ['group_key' => $workflow->group_key, 'results' => $results],
            actor: $actor,
        );

        return $results;
    }

    /** @return array{company: string, status: string, reason: ?string} */
    private function shareInto(Company $target, ApprovalWorkflow $workflow, array $input, User $actor): array
    {
        $this->context->setActiveCompany($target);
        $copies = ApprovalWorkflow::query()->where('group_key', $workflow->group_key)->orderByDesc('id')->get();
        $existing = $copies->firstWhere('is_active', true) ?? $copies->first();
        $replaced = ApprovalWorkflow::query()
            ->where('approvable_type', $workflow->approvable_type)
            ->where(fn ($q) => $workflow->applies_to === null ? $q->whereNull('applies_to') : $q->where('applies_to', $workflow->applies_to))
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('group_key')->orWhere('group_key', '!=', $workflow->group_key))
            ->pluck('name');

        try {
            $saved = $this->maps->save($target, $existing, $input, $actor);
        } catch (ValidationException $e) {
            return [
                'company' => $target->name,
                'status' => 'skipped',
                'reason' => collect($e->errors())->flatten()->first() ?? __('The map does not fit this company.'),
            ];
        }
        $saved->forceFill(['group_key' => $workflow->group_key])->save();

        return [
            'company' => $target->name,
            'status' => $existing ? 'updated' : 'created',
            'reason' => $replaced->isNotEmpty() ? __('Switched off: :names', ['names' => $replaced->implode(', ')]) : null,
        ];
    }

    /** @return Collection<int, Company> */
    private function managedCompanies(User $user): Collection
    {
        return $user->companies()
            ->wherePivot('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (Company $company): bool => $this->roles->allows($company, $user, 'erp.approvals.manage'))
            ->values();
    }
}
