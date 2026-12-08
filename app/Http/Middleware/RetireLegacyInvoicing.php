<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The old workspace project invoices are kept to look at, but invoicing has moved to
 * Finance → Receivables. This guard sits on the old routes that create or change an
 * invoice ("readonly") and on every online-payment route for those invoices ("payments").
 */
class RetireLegacyInvoicing
{
    public function handle(Request $request, Closure $next, string $mode = 'readonly'): Response
    {
        $message = $mode === 'payments'
            ? __('Online payment of project invoices has been switched off. Please contact us to arrange payment.')
            : __('Project invoices are now read-only. Raise new invoices in Finance → Receivables.');

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'error' => $message], 410);
        }

        if ($mode === 'readonly') {
            return $request->isMethod('GET')
                ? redirect()->route('invoices.index')->with('error', $message)
                : back()->with('error', $message);
        }

        abort(410, $message);
    }
}
