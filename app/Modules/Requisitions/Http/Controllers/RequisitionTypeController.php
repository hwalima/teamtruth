<?php

namespace App\Modules\Requisitions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\ApprovalWorkflow;
use App\Modules\Core\Services\AuditLogService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Requisitions\Models\Requisition;
use App\Modules\Requisitions\Models\RequisitionType;
use App\Modules\Requisitions\Services\RequisitionTypeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Each company's own list of requisition types. A type's key is fixed when it
 * is created, so renaming or hiding it never breaks old requisitions or the
 * approval workflows made for it.
 */
class RequisitionTypeController extends Controller
{
    public function index(): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $types = app(RequisitionTypeService::class)->all($company);
        $used = Requisition::query()->selectRaw('requisition_type, count(*) as n')->groupBy('requisition_type')->pluck('n', 'requisition_type');
        $workflows = ApprovalWorkflow::query()->whereNotNull('applies_to')->get(['name', 'applies_to', 'is_active'])->groupBy('applies_to');

        return Inertia::render('Erp/Settings/RequisitionTypes', [
            'types' => $types->map(fn (RequisitionType $t): array => [
                'id' => $t->id,
                'key' => $t->key,
                'name' => $t->name,
                'is_active' => $t->is_active,
                'requisitions' => (int) ($used[$t->key] ?? 0),
                'workflow' => optional(($workflows[$t->key] ?? collect())->firstWhere('is_active', true))->name,
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $service = app(RequisitionTypeService::class);
        $existing = $service->all($company);
        if ($existing->contains(fn (RequisitionType $t): bool => strcasecmp($t->name, trim($data['name'])) === 0)) {
            throw ValidationException::withMessages(['name' => __('There is already a type with that name.')]);
        }
        $base = Str::limit(Str::slug($data['name'], '_'), 34, '') ?: 'type';
        $key = $base;
        for ($n = 2; $existing->contains('key', $key); $n++) {
            $key = $base.'_'.$n;
        }
        $type = RequisitionType::create([
            'key' => $key,
            'name' => trim($data['name']),
            'is_active' => true,
            'sort' => (int) $existing->max('sort') + 1,
        ]);
        $service->forget($company);
        app(AuditLogService::class)->record($company, 'requisition.type.created', $type, ['after' => $type->only(['key', 'name'])], actor: $request->user());

        return back()->with('success', __('Requisition type added.'));
    }

    public function update(Request $request, RequisitionType $type): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        abort_unless((int) $type->company_id === (int) $company->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('requisition_types', 'name')->where('company_id', $company->id)->ignore($type->id)],
            'is_active' => ['required', 'boolean'],
            'move' => ['nullable', Rule::in(['up', 'down'])],
        ]);
        $before = $type->only(['name', 'is_active']);
        $type->fill(['name' => trim($data['name']), 'is_active' => $data['is_active']])->save();

        if (! empty($data['move'])) {
            $list = app(RequisitionTypeService::class)->all($company)->values();
            $index = $list->search(fn (RequisitionType $t): bool => $t->id === $type->id);
            $swap = $data['move'] === 'up' ? $index - 1 : $index + 1;
            if ($index !== false && isset($list[$swap])) {
                $ordered = $list->all();
                [$ordered[$index], $ordered[$swap]] = [$ordered[$swap], $ordered[$index]];
                foreach ($ordered as $sort => $t) {
                    RequisitionType::query()->whereKey($t->id)->update(['sort' => $sort]);
                }
            }
        }
        app(RequisitionTypeService::class)->forget($company);
        app(AuditLogService::class)->record($company, 'requisition.type.updated', $type, ['before' => $before, 'after' => $type->only(['name', 'is_active'])], actor: $request->user());

        return back()->with('success', __('Requisition type saved.'));
    }

    public function destroy(Request $request, RequisitionType $type): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        abort_unless((int) $type->company_id === (int) $company->id, 404);
        if (Requisition::query()->where('requisition_type', $type->key)->exists()
            || ApprovalWorkflow::query()->where('applies_to', $type->key)->exists()) {
            throw ValidationException::withMessages(['type' => __('":name" is already used. Hide it instead, so old requisitions keep their type.', ['name' => $type->name])]);
        }
        app(AuditLogService::class)->record($company, 'requisition.type.deleted', $type, ['before' => $type->only(['key', 'name'])], actor: $request->user());
        $type->delete();
        app(RequisitionTypeService::class)->forget($company);

        return back()->with('success', __('Requisition type removed.'));
    }
}
