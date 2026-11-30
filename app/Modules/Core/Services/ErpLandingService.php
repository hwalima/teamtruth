<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where an ERP member's home is: the ERP home of the company they last worked
 * in, or the company picker when they belong to several and have not chosen.
 * Null for people outside every ERP company (and for the platform super
 * admin), who keep the project dashboard as their home.
 */
class ErpLandingService
{
    public function target(Request $request): ?RedirectResponse
    {
        $user = $request->user();
        if ($user === null || in_array($user->type, ['superadmin', 'super admin'], true)) {
            return null;
        }

        $companies = Company::query()
            ->where('status', 'active')
            ->whereHas('users', fn ($query) => $query
                ->whereKey($user->getKey())
                ->where('company_user.is_active', true))
            ->orderBy('name')
            ->get();

        if ($companies->isEmpty()) {
            return null;
        }

        $company = $companies->firstWhere('id', (int) $request->session()->get('active_erp_company_id'))
            ?? $companies->firstWhere('id', (int) $user->last_erp_company_id)
            ?? ($companies->count() === 1 ? $companies->first() : null);

        if (! $company) {
            return redirect()->route('erp.companies.index');
        }

        $request->session()->put('active_erp_company_id', $company->id);
        app(CompanyContext::class)->setActiveCompany($company);

        return app(ErpRoleService::class)->allows($company, $user, 'erp.dashboard.view')
            ? redirect()->route('erp.dashboard')
            : null;
    }
}
