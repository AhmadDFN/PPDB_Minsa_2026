<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * P01 POC gate: when the Inertia POC flag is OFF (default), the v2 route
 * redirects to the existing Blade address page. Blade stays the default.
 */
class EnsureInertiaPocEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('ppdb.features.inertia_poc_address', false)) {
            return redirect()->route('applicant.address.edit');
        }

        return $next($request);
    }
}
