<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * P01 POC response hardening: no-store on every pilot response (HTML + X-Inertia JSON + redirects),
 * so partial Inertia JSON and the initial HTML are never cached by the browser.
 */
class AddInertiaPocHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }
}
