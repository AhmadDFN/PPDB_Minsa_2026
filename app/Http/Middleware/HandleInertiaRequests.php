<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Inertia middleware for the P01 POC (address page only).
 *
 * Shared props allowlist: ONLY id + name of the authenticated user.
 * Never serialize the full User/Applicant model (no NIK, KK, email, phone).
 */
class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app-inertia';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                // ponytail: allowlist is intentionally tiny; widen only with Owner approval.
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                ] : null,
            ],
        ];
    }
}
