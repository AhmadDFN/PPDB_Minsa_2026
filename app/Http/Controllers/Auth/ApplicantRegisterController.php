<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Authentication\RegisterApplicantAction;
use App\Exceptions\OtpPhoneLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ApplicantRegisterRequest;
use App\Models\AdmissionPeriod;
use App\Models\OtpWaitlistEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use InvalidArgumentException;

class ApplicantRegisterController extends Controller
{
    /**
     * Show initial registration form for prospective applicants.
     */
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('applicant.dashboard');
        }

        $period = AdmissionPeriod::query()->active()->first();

        return view('auth.applicant-register', [
            'closedNotice' => $period ? $period->publicRegistrationNotice() : 'Pendaftaran belum dibuka',
        ]);
    }

    /**
     * Handle initial applicant registration or pending registration recovery.
     */
    public function store(
        ApplicantRegisterRequest $request,
        RegisterApplicantAction $action
    ): RedirectResponse {
        $ipLimit = (int) config('ppdb.registration_ip_limit', 30);
        $throttleKey = 'register:ip:'.$request->ip();
        if ($ipLimit !== 0 && RateLimiter::tooManyAttempts($throttleKey, $ipLimit)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($throttleKey) / 60));

            return back()
                ->withInput($request->except(['consent', 'invitation_code']))
                ->withErrors(['nik' => "Terlalu banyak pendaftaran dari jaringan ini. Silakan coba lagi dalam {$minutes} menit."]);
        }
        if ($ipLimit !== 0) {
            RateLimiter::hit($throttleKey, 600);
        }

        try {
            $result = $action->execute($request->validated());

            // Store user id in session to facilitate multi-step activation
            session(['activation_user_id' => $result['user']->id]);

            if ($result['otp_wait_minutes'] !== null) {
                return redirect()->route('activation.form')->with('warning', OtpWaitlistEntry::notice($result['otp_wait_minutes']));
            }

            if ($result['otp_delivery_uncertain']) {
                return redirect()->route('activation.form')->with(
                    'warning',
                    'Pengiriman kode OTP belum dapat dipastikan. Jika pesan masuk, gunakan kode tersebut di sini. Jika belum, tunggu sebentar sebelum meminta kode baru.'
                );
            }

            if (! $result['otp_dispatched']) {
                $message = $request->boolean('whatsapp_consent')
                    ? 'Permintaan pendaftaran sudah diterima, tetapi kode verifikasi belum berhasil dikirim. '.$result['otp_error']
                    : 'Permintaan pendaftaran sudah diterima tanpa persetujuan WhatsApp. Aktivasi akun dibantu di loket PTSP pada hari kerja pukul 07.00 - 15.00 WIB.';

                return redirect()->route('activation.form')->with('warning', $message);
            }

            $successMessage = ! empty($result['is_recovery'])
                ? 'Data pendaftaran dengan NIK ini berhasil dipulihkan. Nomor WhatsApp telah diperbarui dan kode OTP verifikasi baru telah dikirimkan.'
                : 'Pendaftaran akun awal berhasil. Kode OTP verifikasi 6 digit telah dikirimkan ke nomor WhatsApp orang tua/wali.';

            return redirect()->route('activation.form')->with('success', $successMessage);
        } catch (OtpPhoneLimitException $e) {
            return back()
                ->withInput($request->except(['consent', 'invitation_code']))
                ->withErrors(['phone' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withInput($request->except(['consent', 'invitation_code']))
                ->withErrors(['nik' => $e->getMessage()]);
        }
    }
}
