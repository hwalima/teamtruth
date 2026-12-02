<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Models\Company;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Support\CompanyCurrency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveActiveCompany
{
    public function __construct(private CompanyContext $companyContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $companies = Company::query()
            ->where('status', 'active')
            ->whereHas('users', fn ($query) => $query
                ->whereKey($user->getKey())
                ->where('company_user.is_active', true))
            ->orderBy('name')
            ->get();

        $selectedId = $request->session()->get('active_erp_company_id');

        if ($selectedId === null) {
            // A fresh sign-in that opens an ERP link directly (a bookmark, a link in
            // an email) carries on in the company they last worked in, as /start does.
            $company = $companies->firstWhere('id', (int) $user->last_erp_company_id)
                ?? ($companies->count() === 1 ? $companies->first() : null);
            if ($company) {
                $request->session()->put('active_erp_company_id', $company->id);
            }
        } else {
            $company = $companies->firstWhere('id', (int) $selectedId);
        }

        if (! $company) {
            $request->session()->forget('active_erp_company_id');
            if ($request->isMethod('GET') && ! $request->expectsJson() && $companies->isNotEmpty()) {
                $request->session()->put('url.intended', $request->fullUrl());

                return redirect()->route('erp.companies.index')->with('error', 'Choose the company to work in first.');
            }
            abort(403, 'Select an active company you belong to before accessing ERP records.');
        }

        $this->companyContext->setActiveCompany($company);
        CompanyCurrency::apply($request, $company);
        if ((int) $user->last_erp_company_id !== (int) $company->id) {
            $user->forceFill(['last_erp_company_id' => $company->id])->saveQuietly();
        }

        return $next($request);
    }
}
