<?php

declare(strict_types=1);

// P06A: private Prestasi invitation management routes. GPT includes this file
// inside the admin route group at integration:
//   Route::middleware(['auth','active','admin','auth.session'])
//       ->prefix('admin')->name('admin.')->group(...)
// Only the role gate lives here (superadmin-only management).
// This file must NOT be required from routes/web.php by Hermes.

use App\Http\Controllers\Admin\PrestasiInvitationController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:superadmin')->prefix('prestasi-invitations')->name('prestasi-invitations.')->group(function (): void {
    Route::get('/', [PrestasiInvitationController::class, 'index'])->name('index');
    Route::post('/', [PrestasiInvitationController::class, 'store'])->name('store');
    Route::post('/tokens/{invitation}/reveal', [PrestasiInvitationController::class, 'reveal'])
        ->name('reveal')->middleware('throttle:30,1');
    Route::post('/tokens/{invitation}/revoke', [PrestasiInvitationController::class, 'revoke'])->name('revoke');
    Route::post('/batches/{batch}/pdf', [PrestasiInvitationController::class, 'pdf'])
        ->name('pdf')->middleware('throttle:10,1');
});
