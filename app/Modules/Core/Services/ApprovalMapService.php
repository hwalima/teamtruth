<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Enums\ApprovalStatus;
use App\Modules\Core\Models\ApprovalAction;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Models\ApprovalWorkflowLink;
use App\Modules\Core\Models\Company;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Requisitions\Services\RequisitionTypeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves an approval map drawn on the builder: offices (nodes) and the lines
 * between them. A map already used by requests is never changed under them:
 * saving makes a new version and switches the old one off. Documents still
 * waiting on an older version move to the new one when the office they sit
 * at is still on it (same name), so changes to who approves reach them.
 */
class ApprovalMapService
{
    /** How many waiting documents the last save() moved onto the saved version. */
    public int $movedRequests = 0;

    public const APPROVER_TYPES = ['user', 'users', 'role', 'department_head'];

    /** Keys of the fixed nodes on every map. */
    public const START = 'start';

    public const DONE = 'done';

    public const REQUESTER = 'requester';

    /** Condition keys a line or office may test, besides amounts. */
    public const CONDITION_KEYS = ['requisition_type', 'department', 'document_type'];

    public function save(Company $company, ?ApprovalWorkflow $workflow, array $input, User $actor): ApprovalWorkflow
    {
        $data = $this->validate($company, $input);

        $this->movedRequests = 0;
        $previous = $workflow;

        return DB::transaction(function () use ($company, $workflow, $previous, $data, $actor): ApprovalWorkflow {
            $version = 1;
            // A new version stays linked to the same group map as the one it replaces.
            $groupKey = $workflow?->group_key;
            if ($workflow && ApprovalRequest::query()->where('workflow_id', $workflow->id)->exists()) {
                // Requests already follow this map: keep it for them and start a new version.
                $version = (int) $workflow->version + 1;
                $workflow->forceFill(['is_active' => false])->save();
                $workflow = null;
            } elseif ($workflow) {
                $version = (int) $workflow->version;
            }

            if ($data['is_active']) {
                ApprovalWorkflow::query()
                    ->where('approvable_type', $data['approvable_type'])
                    ->where(fn ($q) => $data['applies_to'] === null ? $q->whereNull('applies_to') : $q->where('applies_to', $data['applies_to']))
                    ->where('is_active', true)
                    ->when($workflow, fn ($q) => $q->whereKeyNot($workflow->id))
                    ->update(['is_active' => false]);
            }

            $attributes = [
                'name' => $data['name'],
                'approvable_type' => $data['approvable_type'],
                'applies_to' => $data['applies_to'],
                'currency_code' => $data['currency_code'],
                'is_active' => $data['is_active'],
                'is_map' => true,
                'version' => $version,
            ];
            if ($workflow) {
                $workflow->fill($attributes)->save();
                $workflow->links()->delete();
                $workflow->steps()->delete();
            } else {
                $workflow = ApprovalWorkflow::create([...$attributes, 'company_id' => $company->id, 'group_key' => $groupKey]);
            }

            $ids = [];
            foreach ($data['nodes'] as $index => $node) {
                $ids[$node['key']] = $workflow->steps()->create([
                    'step_order' => $index + 1,
                    'name' => $node['name'],
                    'approver_type' => $node['approver_type'],
                    'approver_id' => $node['approver_id'],
                    'min_amount' => $node['min_amount'],
                    'max_amount' => $node['max_amount'],
                    'condition_json' => $node['condition'],
                    'require_all' => $node['require_all'],
                    'sla_hours' => $node['sla_hours'],
                    'pos_x' => $node['x'],
                    'pos_y' => $node['y'],
                ])->id;
            }

            foreach ($data['links'] as $index => $link) {
                $workflow->links()->create([
                    'company_id' => $company->id,
                    'from_step_id' => $link['from'] === self::START ? null : $ids[$link['from']],
                    'to_step_id' => isset($ids[$link['to']]) ? $ids[$link['to']] : null,
                    'target' => isset($ids[$link['to']]) ? 'step' : $link['to'],
                    'kind' => $link['kind'],
                    'label' => $link['label'],
                    'condition_json' => $link['condition'] ?: null,
                    'sort' => $index,
                ]);
            }

            app(AuditLogService::class)->record(
                $company,
                'approval.workflow.map_saved',
                $workflow,
                ['after' => ['name' => $workflow->name, 'version' => $version, 'offices' => count($data['nodes']), 'lines' => count($data['links'])]],
                actor: $actor,
            );

            if ($workflow->is_active) {
                $this->movedRequests = $this->moveWaitingRequests($company, $workflow, $previous, $actor);
            }

            return $workflow->fresh(['steps', 'links']);
        });
    }

    /**
     * Moves documents still waiting on older versions of this map (the one just
     * replaced, and earlier ones of the same name and kind) onto it, keeping
     * their place: only when the office they sit at has the same name here.
     * Approvals already given at that office this round move with them;
     * everything earlier stays recorded against the old version.
     */
    private function moveWaitingRequests(Company $company, ApprovalWorkflow $workflow, ?ApprovalWorkflow $previous, User $actor): int
    {
        $olderIds = ApprovalWorkflow::query()
            ->where('company_id', $company->id)
            ->where('approvable_type', $workflow->approvable_type)
            ->where('is_map', true)
            ->where('is_active', false)
            ->whereKeyNot($workflow->id)
            ->where(fn ($q) => $workflow->applies_to === null ? $q->whereNull('applies_to') : $q->where('applies_to', $workflow->applies_to))
            ->where(fn ($q) => $q->where('name', $workflow->name)->when($previous, fn ($q) => $q->orWhere('id', $previous->id)))
            ->pluck('id');
        if ($olderIds->isEmpty()) {
            return 0;
        }

        $newSteps = $workflow->steps()->get()->keyBy('step_order');
        $sameName = fn (?string $a, ?string $b): bool => mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));
        $moved = 0;

        ApprovalRequest::query()
            ->whereIn('workflow_id', $olderIds)
            ->where('status', ApprovalStatus::Pending->value)
            ->with('workflow.steps')
            ->get()
            ->each(function (ApprovalRequest $request) use ($company, $workflow, $newSteps, $sameName, $actor, &$moved): void {
                $oldStep = $request->workflow->steps->firstWhere('step_order', $request->current_step);
                $newStep = $newSteps->get($request->current_step);
                if (! $oldStep || ! $newStep || ! $sameName($oldStep->name, $newStep->name)) {
                    return;
                }

                $fromVersion = $request->workflow->version;
                ApprovalAction::query()
                    ->where('request_id', $request->id)
                    ->where('round', $request->round)
                    ->where('step_id', $oldStep->id)
                    ->update(['step_id' => $newStep->id]);
                $request->forceFill(['workflow_id' => $workflow->id])->save();
                app(AuditLogService::class)->record(
                    $company,
                    'approval.request.moved_to_new_version',
                    $request,
                    metadata: ['from_version' => $fromVersion, 'to_version' => $workflow->version, 'office' => $newStep->name],
                    actor: $actor,
                );
                $moved++;
            });

        return $moved;
    }

    /** The map as the builder draws it: offices with client keys, and lines between keys. */
    public function toGraph(ApprovalWorkflow $workflow): array
    {
        $keys = $workflow->steps->mapWithKeys(fn ($step) => [$step->id => 's'.$step->id]);

        return [
            'nodes' => $workflow->steps->map(fn ($step): array => [
                'key' => $keys[$step->id],
                'name' => $step->name ?? '',
                'approver_type' => $step->approver_type,
                'approver_ids' => in_array($step->approver_type, ['user', 'users'], true) ? ApprovalWorkflowService::idList($step->approver_id) : [],
                'role' => $step->approver_type === 'role' ? $step->approver_id : null,
                'require_all' => (bool) $step->require_all,
                'sla_hours' => $step->sla_hours,
                'min_amount' => $step->min_amount,
                'max_amount' => $step->max_amount,
                'condition' => (object) ($step->condition_json ?? []),
                'x' => $step->pos_x,
                'y' => $step->pos_y,
            ])->values()->all(),
            'links' => $workflow->links->map(fn (ApprovalWorkflowLink $link): array => [
                'from' => $link->from_step_id ? $keys[$link->from_step_id] : self::START,
                'to' => $link->target === 'step' ? $keys[$link->to_step_id] : $link->target,
                'kind' => $link->kind,
                'label' => $link->label,
                'condition' => (object) ($link->condition_json ?? []),
            ])->values()->all(),
        ];
    }

    private function validate(Company $company, array $input): array
    {
        $v = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'approvable_type' => ['required', 'string', 'max:255'],
            'applies_to' => ['nullable', 'string', 'max:40'],
            'currency_code' => ['nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'is_active' => ['required', 'boolean'],
            'nodes' => ['required', 'array', 'min:1', 'max:30'],
            'nodes.*.key' => ['required', 'string', 'max:40', 'distinct', Rule::notIn([self::START, self::DONE, self::REQUESTER])],
            'nodes.*.name' => ['required', 'string', 'max:80'],
            'nodes.*.approver_type' => ['required', Rule::in(self::APPROVER_TYPES)],
            'nodes.*.approver_ids' => ['nullable', 'array', 'max:15'],
            'nodes.*.approver_ids.*' => ['integer'],
            'nodes.*.role' => ['nullable', 'string', 'max:100'],
            'nodes.*.require_all' => ['boolean'],
            'nodes.*.sla_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'nodes.*.min_amount' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
            'nodes.*.max_amount' => ['nullable', 'numeric', 'min:0', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/'],
            'nodes.*.condition' => ['nullable', 'array'],
            'nodes.*.x' => ['nullable', 'numeric'],
            'nodes.*.y' => ['nullable', 'numeric'],
            'links' => ['required', 'array', 'min:1', 'max:120'],
            'links.*.from' => ['required', 'string', 'max:40'],
            'links.*.to' => ['required', 'string', 'max:40'],
            'links.*.kind' => ['required', Rule::in(ApprovalWorkflowLink::KINDS)],
            'links.*.label' => ['nullable', 'string', 'max:80'],
            'links.*.condition' => ['nullable', 'array'],
        ]);
        $data = $v->validate();

        $members = $company->activeUsers()->pluck('users.id')->map(fn ($id): int => (int) $id);
        $roles = $company->erpRoles()->pluck('slug')->merge($company->activeUsers()->pluck('company_user.role'))->unique();
        $errors = [];
        $nodes = [];
        foreach (array_values($data['nodes']) as $i => $node) {
            $label = $node['name'];
            $type = $node['approver_type'];
            $approverId = null;
            if (in_array($type, ['user', 'users'], true)) {
                $people = collect($node['approver_ids'] ?? [])->map(fn ($id): int => (int) $id)->unique()->values();
                if ($people->isEmpty() || $people->diff($members)->isNotEmpty()) {
                    $errors["nodes.$i"] = "Choose people from this company for \"{$label}\".";
                }
                $type = $people->count() === 1 ? 'user' : 'users';
                $approverId = $type === 'user' ? (string) $people->first() : ','.$people->implode(',').',';
                if (strlen($approverId) > 100) {
                    $errors["nodes.$i"] = "Too many people on \"{$label}\": use a role instead.";
                }
            } elseif ($type === 'role') {
                if (! $roles->contains($node['role'] ?? null)) {
                    $errors["nodes.$i"] = "Choose a role for \"{$label}\".";
                }
                $approverId = (string) ($node['role'] ?? '');
            }
            $min = $node['min_amount'] ?? null;
            $max = $node['max_amount'] ?? null;
            if ($min !== null && $max !== null && bccomp((string) $min, (string) $max, 4) > 0) {
                $errors["nodes.$i"] = "The lowest amount for \"{$label}\" is above its highest.";
            }
            $nodes[] = [
                'key' => $node['key'],
                'name' => trim($label),
                'approver_type' => $type,
                'approver_id' => $approverId,
                'require_all' => (bool) ($node['require_all'] ?? false),
                'sla_hours' => $node['sla_hours'] ?? null,
                'min_amount' => $min,
                'max_amount' => $max,
                'condition' => $this->cleanCondition($node['condition'] ?? [], false) ?: null,
                'x' => isset($node['x']) ? (int) round((float) $node['x']) : null,
                'y' => isset($node['y']) ? (int) round((float) $node['y']) : null,
            ];
        }

        $keys = collect($nodes)->pluck('key');
        $links = [];
        $hasThreshold = collect($nodes)->contains(fn ($n) => $n['min_amount'] !== null || $n['max_amount'] !== null);
        foreach (array_values($data['links']) as $i => $link) {
            $fromOk = $link['from'] === self::START || $keys->contains($link['from']);
            $toOk = $keys->contains($link['to']) || in_array($link['to'], [self::DONE, self::REQUESTER], true);
            if (! $fromOk || ! $toOk || $link['from'] === $link['to']) {
                $errors["links.$i"] = 'A line must join two different boxes on the map.';

                continue;
            }
            if ($link['from'] === self::START && $link['kind'] !== 'approve') {
                $errors["links.$i"] = 'Lines out of "Raised" are always the normal route.';
            }
            if ($link['kind'] !== 'approve' && $link['to'] === self::DONE) {
                $errors["links.$i"] = 'Only an approve line can finish the approval.';
            }
            $condition = $this->cleanCondition($link['condition'] ?? [], true);
            $hasThreshold = $hasThreshold || isset($condition['min_amount']) || isset($condition['max_amount']);
            $links[] = [...$link, 'label' => $link['label'] ?? null, 'condition' => $condition];
        }
        if (! collect($links)->contains(fn ($l) => $l['from'] === self::START)) {
            $errors['links'] = 'Draw a line from "Raised" to the first office.';
        }
        if ($hasThreshold && empty($data['currency_code'])) {
            $errors['currency_code'] = 'Choose the currency the amounts on this map are in.';
        }

        $appliesTo = filled($data['applies_to'] ?? null) ? (string) $data['applies_to'] : null;
        if ($appliesTo !== null && ($data['approvable_type'] !== Requisition::class
            || ! array_key_exists($appliesTo, app(RequisitionTypeService::class)->labels($company)))) {
            $errors['applies_to'] = 'Choose one of this company\'s requisition types.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $data['name'],
            'approvable_type' => $data['approvable_type'],
            'applies_to' => $appliesTo,
            'currency_code' => empty($data['currency_code']) ? null : strtoupper($data['currency_code']),
            'is_active' => (bool) $data['is_active'],
            'nodes' => $nodes,
            'links' => $links,
        ];
    }

    private function cleanCondition(array $condition, bool $amounts): array
    {
        $allowed = $amounts ? [...self::CONDITION_KEYS, 'min_amount', 'max_amount'] : self::CONDITION_KEYS;
        $clean = [];
        foreach ($condition as $key => $value) {
            if (! in_array($key, $allowed, true) || $value === null || $value === '' || ! is_scalar($value)) {
                continue;
            }
            if (in_array($key, ['min_amount', 'max_amount'], true) && ! preg_match('/^\d{1,16}(?:\.\d{1,4})?$/', (string) $value)) {
                continue;
            }
            $clean[$key] = mb_substr((string) $value, 0, 100);
        }

        return $clean;
    }
}
