<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AcquireLeaseRequest;
use App\Http\Requests\Admin\ForceReleaseLeaseRequest;
use App\Http\Requests\Admin\ReviewLeaseRequest;
use App\Models\Registration;
use App\Models\RegistrationReviewLease;
use App\Services\Registration\RegistrationReviewLeaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class RegistrationReviewLeaseController
{
    public function __construct(private readonly RegistrationReviewLeaseService $leases) {}

    public function acquire(AcquireLeaseRequest $request, Registration $registration): RedirectResponse|JsonResponse
    {
        try {
            $lease = $this->leases->acquire($registration, $request->user());
        } catch (HttpExceptionInterface $e) {
            return $this->error($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json($this->leasePayload($lease));
        }

        return back()->with('success', 'Sesi tinjauan dimulai. Lease aktif sampai '.$lease->expires_at->format('H:i').'.');
    }

    public function heartbeat(ReviewLeaseRequest $request, Registration $registration): JsonResponse|RedirectResponse
    {
        try {
            $lease = $this->leases->heartbeat($registration, $request->user(), (int) $request->validated('review_generation'));
        } catch (HttpExceptionInterface $e) {
            return $this->error($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json($this->leasePayload($lease));
        }

        return back()->with('success', 'Lease diperpanjang.');
    }

    public function release(ReviewLeaseRequest $request, Registration $registration): RedirectResponse|JsonResponse
    {
        try {
            $this->leases->release($registration, $request->user(), (int) $request->validated('review_generation'));
        } catch (HttpExceptionInterface $e) {
            return $this->error($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json(['released' => true]);
        }

        return back()->with('success', 'Sesi tinjauan diselesaikan.');
    }

    public function forceRelease(ForceReleaseLeaseRequest $request, Registration $registration): RedirectResponse|JsonResponse
    {
        try {
            $this->leases->forceRelease($registration, $request->user(), (string) $request->validated('reason'));
        } catch (HttpExceptionInterface $e) {
            return $this->error($request, $e);
        }

        if ($request->expectsJson()) {
            return response()->json(['force_released' => true]);
        }

        return back()->with('success', 'Lease petugas lain dilepas. Alasan tercatat pada audit.');
    }

    private function leasePayload(RegistrationReviewLease $lease): array
    {
        return ['generation' => $lease->generation, 'expires_at' => $lease->expires_at?->toISOString()];
    }

    private function error($request, HttpExceptionInterface $e): RedirectResponse|JsonResponse
    {
        if ($e->getStatusCode() === 403 || $e->getStatusCode() === 404) {
            throw $e;
        }
        $message = $e->getMessage() !== '' ? $e->getMessage() : 'Permintaan lease ditolak.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $e->getStatusCode());
        }

        return back()->with('error', $message);
    }
}
