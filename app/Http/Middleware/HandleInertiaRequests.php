<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Inertia\Middleware;

/**
 * Inertia middleware for the P01 POC (address page only).
 *
 * Shared props: NONE beyond the vendor default (`errors`). The address page
 * needs no user identity props (no id, no name) — the page allowlist lives in
 * AddressPocController::edit(). Never serialize the full User/Applicant model
 * (no NIK, KK, email, phone).
 */
class HandleInertiaRequests extends Middleware
{
    /** @var string */
    protected $rootView = 'app-inertia';
}
