<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\AdminPasswordController;
use App\Http\Controllers\Auth\ApplicantActivationController;
use App\Http\Controllers\Auth\ApplicantLoginController;
use App\Http\Controllers\Auth\ApplicantPasswordResetController;
use App\Http\Controllers\Auth\ApplicantRegisterController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PtspActivationController;
use Illuminate\Support\Facades\Route;

// === Public & Guest Applicant Routes ===
Route::middleware('guest')->group(function () {
    // Pendaftaran Awal
    Route::get('/daftar', [ApplicantRegisterController::class, 'create'])->name('register');
    Route::post('/daftar', [ApplicantRegisterController::class, 'store'])->name('register.store');

    // Jalur Undangan: hanya dibuka dari kode QR undangan, tidak ditautkan di halaman publik
    Route::get('/undangan', [ApplicantRegisterController::class, 'createInvitation'])->name('invitation.register');
    Route::post('/undangan', [ApplicantRegisterController::class, 'storeInvitation'])->name('invitation.register.store');
    Route::post('/undangan/periksa', [ApplicantRegisterController::class, 'checkInvitation'])->middleware('throttle:60,1')->name('invitation.check');

    // Aktivasi Akun & Password Sementara
    Route::get('/aktivasi', [ApplicantActivationController::class, 'showOtpForm'])->name('activation.form');
    Route::post('/aktivasi/verifikasi', [ApplicantActivationController::class, 'verifyOtp'])->name('activation.verify');
    Route::post('/aktivasi/kirim-ulang', [ApplicantActivationController::class, 'resendOtp'])->name('activation.resend');
    Route::post('/aktivasi/kirim-ulang-password', [ApplicantActivationController::class, 'resendTemporaryPassword'])->name('activation.resend_password');
    Route::get('/aktivasi/password-ditampilkan', [ApplicantActivationController::class, 'showPasswordDisplay'])->name('activation.password_display');
    Route::post('/aktivasi/password-ditampilkan', [ApplicantActivationController::class, 'acknowledgePassword'])->name('activation.password_acknowledge');
    Route::get('/aktivasi/buat-password', [ApplicantActivationController::class, 'showPasswordForm'])->name('activation.password.form');
    Route::post('/aktivasi/buat-password', [ApplicantActivationController::class, 'savePassword'])->name('activation.password.store');
    Route::get('/aktivasi-ptsp', [PtspActivationController::class, 'show'])
        ->name('ptsp.activation.form');
    Route::post('/aktivasi-ptsp', [PtspActivationController::class, 'store'])
        ->name('ptsp.activation.redeem');

    // Masuk / Login Calon Siswa (NIK + Password)
    Route::get('/login', [ApplicantLoginController::class, 'create'])->name('login');
    Route::post('/login', [ApplicantLoginController::class, 'store'])->name('login.store');

    // Pemulihan Kata Sandi (Lupa Password)
    Route::get('/lupa-password', [ApplicantPasswordResetController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/lupa-password', [ApplicantPasswordResetController::class, 'sendResetOtp'])->name('password.send');
    Route::get('/lupa-password/verifikasi', [ApplicantPasswordResetController::class, 'showVerifyOtpForm'])->name('password.reset.verify.form');
    Route::post('/lupa-password/verifikasi', [ApplicantPasswordResetController::class, 'verifyResetOtp'])->name('password.reset.verify');
    Route::post('/lupa-password/kirim-ulang', [ApplicantPasswordResetController::class, 'resendResetOtp'])->name('password.reset.resend');
    Route::get('/lupa-password/reset', [ApplicantPasswordResetController::class, 'showResetPasswordForm'])->name('password.reset.form');
    Route::post('/lupa-password/reset', [ApplicantPasswordResetController::class, 'resetPassword'])->name('password.reset.store');

    // Masuk / Login Administrator PPDB (Email + Password)
    Route::get('/admin/login', [AdminLoginController::class, 'create'])->name('admin.login');
    Route::post('/admin/login', [AdminLoginController::class, 'store'])->name('admin.login.store');
    Route::get('/admin/password/reset/{token}', [AdminPasswordController::class, 'show'])->name('admin.password.reset');
    Route::post('/admin/password/reset', [AdminPasswordController::class, 'reset'])->name('admin.password.reset.store');
});

// === Authenticated Logout Routes ===
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LogoutController::class, 'logout'])->name('logout');
    Route::post('/admin/logout', [LogoutController::class, 'adminLogout'])->name('admin.logout');
});
