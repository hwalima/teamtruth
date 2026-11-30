<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\ErpLandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where a person lands after signing in: the ERP home of the company they last
 * worked in, the company picker when they belong to several and have not chosen
 * one yet, or the project dashboard when they are not in any ERP company.
 */
class StartController extends Controller
{
    public function __invoke(Request $request, ErpLandingService $landing): RedirectResponse
    {
        return $landing->target($request) ?? redirect()->route('projects.dashboard');
    }
}
