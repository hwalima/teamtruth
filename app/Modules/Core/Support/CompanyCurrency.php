<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Company;
use Illuminate\Http\Request;

/**
 * Every company works in the currency set in its company settings. Forms no
 * longer offer a currency picker, and the server fills in the company's
 * currency on these saves whatever the browser sends.
 *
 * Documents that follow another document (a vendor bill from its purchase
 * order, a credit note from its invoice, a payment against bills) keep that
 * document's currency and are not listed here.
 */
class CompanyCurrency
{
    public const ROUTES = [
        'erp.accounting.entries.store',
        'erp.hrm.contracts.store',
        'erp.hrm.contracts.update',
        'erp.invoicing.store',
        'erp.invoicing.update',
        'erp.invoicing.customers.store',
        'erp.invoicing.customers.update',
        'erp.invoicing.recurring.store',
        'erp.purchase.blanket-orders.store',
        'erp.purchase.landed-costs.store',
        'erp.purchase.rfqs.store',
        'erp.purchase.vendors.store',
        'erp.purchase.vendors.update',
        'erp.purchase.vendors.price-lists.store',
        'erp.requisitions.store',
        'erp.sales.quotations.store',
        'erp.sales.quotations.update',
    ];

    public static function of(Company $company): string
    {
        return $company->default_currency ?: 'USD';
    }

    public static function apply(Request $request, Company $company): void
    {
        if ($request->isMethodSafe() || ! in_array($request->route()?->getName(), self::ROUTES, true)) {
            return;
        }

        $request->merge(['currency_code' => self::of($company)]);
    }
}
