<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\RegistrationReviewLeaseController;
use Illuminate\Support\Facades\Route;

// P07A Hermes route fragment — integrated by GPT inside the existing admin group:
// Route::middleware(['web','auth','active','auth.session'])->prefix('admin')->name('admin.')
//     ->group(function (): void { require routes/registration-review-leases.php; });
// Until integration this file is mounted only by tests. Backend enforcement is direct (service),
// never relying on route names alone.
Route::middleware('can:verify_documents')->prefix('document-verification')->name('document-verification.')->group(function (): void {
    Route::post('/{registration}/lease/acquire', [RegistrationReviewLeaseController::class, 'acquire'])->name('lease.acquire');
    Route::post('/{registration}/lease/heartbeat', [RegistrationReviewLeaseController::class, 'heartbeat'])->name('lease.heartbeat');
    Route::post('/{registration}/lease/release', [RegistrationReviewLeaseController::class, 'release'])->name('lease.release');
    Route::post('/{registration}/lease/force-release', [RegistrationReviewLeaseController::class, 'forceRelease'])->name('lease.force-release');
});
