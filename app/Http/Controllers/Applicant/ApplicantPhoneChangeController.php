<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Authentication\OtpDeliveryService;
use App\Services\Authentication\OtpService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ApplicantPhoneChangeController extends Controller
{
    public function __construct(
        protected OtpService $otpService,
        protected OtpDeliveryService $deliveryService,
    ) {}

    /**
     * AUTH-08: Show phone change form.
     */
    public function showForm(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $maskedPhone = $this->maskPhone((string) $user->phone);
        $transaction = $request->session()->get('phone_change_txn');

        return view('applicant.phone-change', [
            'user' => $user,
            'maskedPhone' => $maskedPhone,
            'stage' => $transaction['stage'] ?? 'initiate',
        ]);
    }

    /**
     * AUTH-08: Initiate phone change.
     * Verifies current password, validates new phone, sends OTP to old number.
     */
    public function initiate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_phone' => ['required', 'string', 'regex:/^(\+62|62|0)8[0-9]{8,12}$/'],
        ]);

        // Verify current password (reauthentication)
        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
        }

        // New phone cannot be same as old
        $newPhone = PhoneNumber::canonical($validated['new_phone']);
        if (PhoneNumber::same($newPhone, $user->phone)) {
            return back()->withErrors(['new_phone' => 'Nomor baru tidak boleh sama dengan nomor saat ini.']);
        }

        // Rate limiting: 1 initiation per 5 minutes
        $throttleKey = 'phone-change-init:'.$user->id;
        if (RateLimiter::tooManyAttempts($throttleKey, 1)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors(['new_phone' => "Mohon tunggu {$seconds} detik sebelum mencoba lagi."]);
        }
        RateLimiter::hit($throttleKey, 300);

        // Send OTP to old number
        try {
            $this->otpService->generateAndSend($user, OtpPurpose::PHONE_CHANGE_OLD);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['new_phone' => $e->getMessage()]);
        }

        // Store transaction state in session
        $request->session()->put('phone_change_txn', [
            'user_id' => $user->id,
            'old_phone' => $user->phone,
            'new_phone' => $newPhone,
            'stage' => 'old_sent',
            'old_otp_verified' => false,
        ]);

        return redirect()->route('applicant.phone_change.form')
            ->with('success', 'Kode OTP telah dikirim ke nomor WhatsApp Anda saat ini. Verifikasi untuk melanjutkan.');
    }

    /**
     * AUTH-08: Verify old number OTP, then send OTP to new number.
     */
    public function verifyOldOtp(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $txn = $request->session()->get('phone_change_txn');

        if (! $txn || $txn['user_id'] !== $user->id || $txn['stage'] !== 'old_sent') {
            return redirect()->route('applicant.phone_change.form')
                ->with('error', 'Sesi perubahan nomor tidak valid. Silakan mulai kembali.');
        }

        $validated = $request->validate([
            'old_otp' => ['required', 'string', 'size:6'],
        ]);

        // The old OTP is single-use. Once verified, a failed send to the new
        // number is retried without asking for the consumed code again.
        if (! $txn['old_otp_verified']) {
            $result = $this->otpService->verify($user, OtpPurpose::PHONE_CHANGE_OLD, $validated['old_otp']);

            if (! $result['success']) {
                return back()->withErrors(['old_otp' => $result['message']]);
            }

            $txn['old_otp_verified'] = true;
            $request->session()->put('phone_change_txn', $txn);
        }

        // Send OTP to new number (create a temporary user-like object for delivery)
        $newPhone = $txn['new_phone'];

        // Generate OTP for new number
        try {
            $this->otpService->generateAndSend(
                $this->createTempUserForOtp($user->id, $newPhone),
                OtpPurpose::PHONE_CHANGE_NEW
            );
        } catch (\RuntimeException) {
            return back()->withErrors(['old_otp' => 'Nomor lama sudah terverifikasi, tetapi kode OTP ke nomor baru belum dapat dikirim. Tunggu sebentar, lalu tekan tombol verifikasi lagi dengan kode yang sama.']);
        }

        // Advance transaction
        $txn['stage'] = 'new_sent';
        $request->session()->put('phone_change_txn', $txn);

        return redirect()->route('applicant.phone_change.form')
            ->with('success', 'Nomor lama terverifikasi. Kode OTP telah dikirim ke nomor baru Anda.');
    }

    /**
     * AUTH-08: Verify new number OTP and atomically update phone.
     */
    public function verifyNewOtp(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $txn = $request->session()->get('phone_change_txn');

        if (! $txn || $txn['user_id'] !== $user->id || $txn['stage'] !== 'new_sent') {
            return redirect()->route('applicant.phone_change.form')
                ->with('error', 'Sesi perubahan nomor tidak valid. Silakan mulai kembali.');
        }

        $validated = $request->validate([
            'new_otp' => ['required', 'string', 'size:6'],
        ]);

        // Verify new OTP
        $tempUser = $this->createTempUserForOtp($user->id, $txn['new_phone']);
        $result = $this->otpService->verify($tempUser, OtpPurpose::PHONE_CHANGE_NEW, $validated['new_otp']);

        if (! $result['success']) {
            return back()->withErrors(['new_otp' => $result['message']]);
        }

        // Atomically update phone + invalidate old tokens
        DB::transaction(function () use ($user, $txn) {
            $user->update([
                'phone' => $txn['new_phone'],
            ]);

            // Invalidate old OTP and recovery tokens
            $this->otpService->invalidatePrevious($user, OtpPurpose::ACTIVATION->value);
            $this->otpService->invalidatePrevious($user, OtpPurpose::PASSWORD_RESET->value);
            $this->otpService->invalidatePrevious($user, OtpPurpose::PHONE_CHANGE_OLD->value);
            $this->otpService->invalidatePrevious($user, OtpPurpose::PHONE_CHANGE_NEW->value);

            // Invalidate remember tokens
            $user->setRememberToken(Str::random(60));
            $user->save();
        });

        // Clear transaction
        $request->session()->forget('phone_change_txn');

        // Clear rate limiter
        RateLimiter::clear('phone-change-init:'.$user->id);

        return redirect()->route('applicant.dashboard')
            ->with('success', 'Nomor telepon berhasil diubah menjadi '.$this->maskPhone($txn['new_phone']).'.');
    }

    /**
     * Create a temporary User instance for OTP operations on the new phone number.
     * The user doesn't have the new phone yet, so we need a transient object.
     */
    private function createTempUserForOtp(int $userId, string $phone): User
    {
        $temp = new User;
        $temp->id = $userId;
        $temp->phone = $phone;
        $temp->exists = true;

        return $temp;
    }

    /**
     * Mask phone number for UI display.
     */
    private function maskPhone(string $phone): string
    {
        $clean = preg_replace('/\D/', '', $phone) ?? '';
        $len = strlen($clean);

        if ($len <= 4) {
            return '****';
        }

        return substr($clean, 0, 4).str_repeat('*', max(1, $len - 7)).substr($clean, -3);
    }
}
