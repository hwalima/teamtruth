<?php

namespace App\Modules\DataImport\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use App\Modules\DataImport\Services\RecordCleanupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Clean up records: merge duplicate vendors and customers, and review odd ones. */
class RecordCleanupController extends Controller
{
    public function __construct(private readonly RecordCleanupService $cleanup) {}

    public function index(Request $request): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $types = $this->allowedTypes($company, $request);
        abort_if($types === [], 403, 'You do not have permission to manage vendors or customers.');

        $type = in_array($request->query('type'), $types, true) ? $request->query('type') : $types[0];
        $view = $request->query('view') === 'odd' ? 'odd' : 'duplicates';
        $groups = $this->cleanup->duplicateGroups($company, $type);
        $odd = $this->cleanup->oddRecords($company, $type);

        return Inertia::render('Erp/DataImport/Cleanup', [
            'company' => $company->only(['id', 'code', 'name']),
            'types' => array_map(fn (string $t) => ['value' => $t, 'label' => RecordCleanupService::TYPES[$t]['label']], $types),
            'type' => $type,
            'view' => $view,
            'groups' => $view === 'duplicates' ? $groups : [],
            'odd' => $view === 'odd' ? $odd : [],
            'counts' => ['duplicates' => count($groups), 'odd' => count($odd)],
            'showRoute' => $type === 'vendor' ? 'erp.purchase.vendors.show' : 'erp.invoicing.customers.show',
        ]);
    }

    public function merge(Request $request): RedirectResponse
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $validated = $request->validate([
            'type' => ['required', Rule::in($this->allowedTypes($company, $request))],
            'keep_id' => ['required', 'integer'],
            'merge_ids' => ['required', 'array', 'min:1', 'max:50'],
            'merge_ids.*' => ['integer'],
        ], ['type.in' => 'You do not have permission to merge these records.']);

        $result = $this->cleanup->merge($company, $validated['type'], (int) $validated['keep_id'], $validated['merge_ids'], $request->user());
        $what = $validated['type'] === 'vendor' ? 'vendor' : 'customer';

        return back()->with('success', sprintf(
            'Merged %d %s into the one kept; %d linked %s moved across.',
            $result['merged'], $what.($result['merged'] === 1 ? '' : 's'), $result['moved'], $result['moved'] === 1 ? 'document' : 'documents',
        ));
    }

    /** @return list<string> */
    private function allowedTypes(Company $company, Request $request): array
    {
        $permissions = app(ErpRoleService::class)->permissionsFor($company, $request->user());

        return array_values(array_filter(array_keys(RecordCleanupService::TYPES), fn (string $type) => in_array('*', $permissions, true)
            || in_array(RecordCleanupService::TYPES[$type]['permission'], $permissions, true)));
    }
}
