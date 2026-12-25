<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Authentication\VerifyOtpAction;
use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Models\OtpWaitlistEntry;
use App\Models\User;
use App\Services\Authentication\OtpDeliveryService;
use App\Services\Authentication\OtpService;
use App\Services\Authentication\PrestasiInvitationService;
use App\Support\NikManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use RuntimeException;

class ApplicantActivationController extends Controller
{
    public function __construct(
        protected OtpDeliveryService $deliveryService
    ) {}

    /**
     * Show OTP verification screen for account activation.
     */
    public function showOtpForm(): View|RedirectResponse
    {
        $userId = session('activation_user_id');

        if (! $userId) {
            return redirect()->route('register')
                ->with('error', 'Sesi aktivasi tidak ditemukan atau telah kedaluwarsa. Silakan lakukan pendaftaran terlebih dahulu.');
        }

        $user = User::find($userId);

        if (! $user) {
            session()->forget('activation_user_id');

            return redirect()->route('register')
                ->with('error', 'Data pengguna tidak ditemukan. Silakan mendaftar kembali.');
        }

        if ($user->account_status === AccountStatus::ACTIVE) {
            session()->forget('activation_user_id');

            return redirect()->route('login')
                ->with('info', 'Akun pendaftaran Anda sudah aktif. Silakan masuk menggunakan NIK dan kata sandi.');
        }

        $maskedPhone = $this->maskPhone((string) $user->phone);
        $registrationNumber = $user->applicant?->registrations()->latest()->first()?->registration_number ?? '—';
        $applicantName = $user->applicant?->full_name ?? $user->name;

        return view('auth.applicant-verify-otp', [
            'user' => $user,
            'maskedPhone' => $maskedPhone,
            'registrationNumber' => $registrationNumber,
            'applicantName' => $applicantName,
        ]);
    }

    /**
     * Verify submitted OTP code, activate account, and dispatch auto-generated temporary password via WhatsApp.
     */
    public function verifyOtp(
        VerifyOtpRequest $request,
        VerifyOtpAction $action
    ): RedirectResponse {
        $userId = session('activation_user_id');

        if (! $userId) {
            return redirect()->route('register')
                ->with('error', 'Sesi aktivasi telah berakhir. Silakan ulangi pendaftaran.');
        }

        $user = User::findOrFail($userId);

        $throttleKey = 'otp-verify:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'otp' => "Terlalu banyak percobaan verifikasi. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        RateLimiter::hit($throttleKey, 300);

        try {
            $activation = DB::transaction(function () use ($user, $action, $request): array {
                $invitations = app(PrestasiInvitationService::class);
                $period = $invitations->lockPrivatePeriodForUser($user->id);
                $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                if ($locked->account_status !== AccountStatus::PENDING_ACTIVATION || ! $locked->isApplicant()) {
                    return ['success' => false, 'message' => 'Akun tidak menunggu aktivasi.'];
                }
                $result = $action->execute($locked, OtpPurpose::ACTIVATION, $request->validated('otp'));
                if (! $result['success']) {
                    return $result; // Failed OTP attempts must commit.
                }
                $invitations->consumeForActivation($locked, $period);
                $plain = NikManager::generateInitialPassword($locked->getDecryptedNik(), $locked->applicant?->birth_date?->format('Y-m-d'));
                $locked->update([
                    'account_status' => AccountStatus::ACTIVE,
                    'phone_verified_at' => now(),
                    'password' => Hash::make($plain),
                    'must_change_password' => false,
                    'password_is_initial' => true,
                    'password_changed_at' => null,
                ]);

                return ['success' => true, 'user' => $locked, 'plain' => $plain];
            });
        } catch (RuntimeException) {
            session()->forget('activation_user_id');

            return redirect()->route('register')->with('error', PrestasiInvitationService::GENERIC_REJECTION);
        }
        if (! $activation['success']) {
            return back()->withErrors(['otp' => $activation['message']]);
        }
        RateLimiter::clear($throttleKey);
        $user = $activation['user'];
        $plainTempPassword = $activation['plain'];

        $registration = $user->applicant?->registrations()->latest()->first();
        $regNumber = $registration?->registration_number ?? '—';

        // 3. Dispatch temporary password via WhatsApp Fonnte (separate message)
        $pwDispatched = false;
        try {
            $pwDispatched = $this->deliveryService->sendTemporaryPassword(
                phone: (string) $user->phone,
                temporaryPassword: $plainTempPassword,
                user: $user,
                registrationNumber: $regNumber,
                isResend: false
            );
        } catch (\Throwable) {
            $pwDispatched = false;
        }

        // Clean up OTP activation session
        session()->forget('activation_user_id');
        session([
            'activated_user_id' => $user->id,
            'password_dispatched' => $pwDispatched,
            'otp_password_display' => Crypt::encryptString($plainTempPassword),
        ]);

        // AUTH-06: Show password one-time on dedicated page, not redirect to login
        return redirect()->route('activation.password_display');
    }

    /**
     * AUTH-06: One-time password display page.
     * Password is stored encrypted in session, decrypted once, then immediately cleared.
     * Refresh = no password shown. Cache-Control: no-store prevents browser caching.
     */
    public function showPasswordDisplay(Request $request): View|RedirectResponse|Response
    {
        $encryptedPassword = $request->session()->pull('otp_password_display');

        if (! $encryptedPassword) {
            // Password already consumed or session expired
            return redirect()->route('login')
                ->with('info', 'Tampilan kata sandi sudah tidak tersedia. Jika Anda belum mencatat kata sandi, silakan gunakan fitur Lupa Kata Sandi.');
        }

        $userId = $request->session()->get('activated_user_id');
        $user = $userId ? User::find($userId) : null;

        if (! $user || ! $user->isApplicant() || $user->account_status !== AccountStatus::ACTIVE) {
            $request->session()->forget(['activated_user_id', 'password_dispatched']);

            return redirect()->route('login')
                ->with('error', 'Sesi tidak valid. Silakan gunakan fitur Lupa Kata Sandi jika diperlukan.');
        }

        // F02: Reject display if user already has non-initial password
        if (! $user->password_is_initial) {
            $request->session()->forget(['activated_user_id', 'password_dispatched']);

            return redirect()->route('login')
                ->with('info', 'Akun Anda sudah memiliki kata sandi permanen.');
        }

        $plainPassword = Crypt::decryptString($encryptedPassword);
        if (! Hash::check($plainPassword, $user->password)) {
            $request->session()->forget(['activated_user_id', 'password_dispatched']);

            return redirect()->route('login')->with('info', 'Kata sandi telah berubah. Gunakan kata sandi terbaru.');
        }
        $passwordDispatched = (bool) $request->session()->get('password_dispatched', false);
        $registration = $user->applicant?->registrations()->latest()->first();
        $regNumber = $registration?->registration_number ?? '—';

        return response()->view('auth.password-display', [
            'password' => $plainPassword,
            'user' => $user,
            'registrationNumber' => $regNumber,
            'passwordDispatched' => $passwordDispatched,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * AUTH-06: User acknowledges they've noted the password. Clear session and go to login.
     */
    public function acknowledgePassword(Request $request): RedirectResponse
    {
        $request->session()->forget(['activated_user_id', 'password_dispatched', 'otp_password_display']);

        return redirect()->route('login')
            ->with('success', 'Akun Anda telah aktif. Silakan masuk menggunakan NIK dan kata sandi yang telah ditampilkan.');
    }

    /**
     * Resend a fresh OTP token.
     */
    public function resendOtp(
        Request $request,
        OtpService $otpService
    ): RedirectResponse {
        $userId = session('activation_user_id');

        if (! $userId) {
            return redirect()->route('register')
                ->with('error', 'Sesi aktivasi tidak ditemukan.');
        }

        $user = User::findOrFail($userId);

        $throttleKey = 'resend-otp:'.$user->id.'|'.$request->ip();
        if ($otpService->isSendRateLimited($throttleKey, 3, 300)) {
            $seconds = $otpService->sendRateLimitAvailableIn($throttleKey);

            return back()->with('error', "Mohon tunggu {$seconds} detik sebelum meminta pengiriman ulang kode OTP.");
        }

        try {
            $result = $otpService->sendActivationOrWait($user);
            $otpService->hitSendRateLimiter($throttleKey, 300);

            if ($result['wait_minutes'] !== null) {
                return back()->with('warning', OtpWaitlistEntry::notice($result['wait_minutes']));
            }

            if ($result['delivery_uncertain']) {
                return back()->with('warning', 'Pengiriman kode OTP belum dapat dipastikan. Jika pesan masuk, gunakan kode tersebut. Jika belum, tunggu sebentar sebelum meminta kode baru.');
            }

            return back()->with('success', 'Kode verifikasi OTP baru telah berhasil dikirimkan.');
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * F03: Resend temporary password — session-based only, no NIK lookup.
     * After one-time display ends, password loss = recovery with new OTP (AUTH-06).
     */
    public function resendTemporaryPassword(Request $request): RedirectResponse
    {
        // Keep old links safe: initial credentials are never rotated after activation.
        return redirect()->route('password.request')
            ->with('info', 'Kata sandi awal hanya dikirim satu kali setelah aktivasi. Untuk membuat kata sandi baru, verifikasi OTP melalui fitur Lupa Kata Sandi.');
    }

    /**
     * Legacy password form redirect for backward compatibility.
     */
    public function showPasswordForm(): RedirectResponse
    {
        return redirect()->route('login')
            ->with('info', 'Password sementara dibuat otomatis dan dikirim melalui WhatsApp setelah verifikasi OTP.');
    }

    /**
     * Legacy save password redirect for backward compatibility.
     */
    public function savePassword(): RedirectResponse
    {
        return redirect()->route('login');
    }

    /**
     * Generate cryptographically secure alphanumeric temporary password.
     */
    public static function generateTemporaryPassword(int $length = 10): string
    {
        // Unambiguous characters avoiding 0, O, 1, I, l
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';
        $max = strlen($chars) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, $max)];
        }

        return $password;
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
