<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\ErpRoleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireErpPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $company = app(CompanyContext::class)->requireActiveCompany();
        $roles = app(ErpRoleService::class);

        // "a|b" lets in anyone holding either permission (e.g. stock valuation
        // serves both the stores and finance).
        $any = explode('|', $permission);
        $allowed = collect($any)->first(fn (string $one) => $roles->allows($company, $request->user(), $one));
        $roles->authorize($company, $request->user(), $allowed ?? $any[0]);

        return $next($request);
    }
}
