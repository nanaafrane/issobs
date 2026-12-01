<?php

namespace App\Http\Middleware;

use App\Support\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new company's install (COMPANY_REQUIRE_SETUP=true) cannot create employees,
 * invoices or receipts until its document prefixes are saved on Company setup ›
 * Settings, so no document is ever numbered with another company's prefix.
 * Which pages: config('company.gated_routes').
 */
class RequireCompanySetup
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Company::ready() || ! $request->routeIs(...(array) config('company.gated_routes', []))) {
            return $next($request);
        }

        $message = 'Set the company\'s document prefixes first (Company setup › Settings). Employee, invoice and receipt numbers use them.';
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['code' => 'COMPANY_SETUP_REQUIRED', 'message' => $message, 'settings_url' => route('company.settings')], 409);
        }

        return redirect()->route('company.settings')->with('warning', $message);
    }
}
