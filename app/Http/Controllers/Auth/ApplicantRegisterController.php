<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Authentication\RegisterApplicantAction;
use App\Exceptions\OtpPhoneLimitException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ApplicantRegisterRequest;
use App\Http\Requests\Auth\InvitationRegisterRequest;
use App\Models\AdmissionPeriod;
use App\Models\OtpWaitlistEntry;
use App\Services\Authentication\PrestasiInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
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
            'notYetOpen' => $period === null || $period->start_date->isFuture(),
        ]);
    }

    /** Private page opened from an invitation QR; its schedule is only shown to a code holder. */
    public function createInvitation(): Response|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('applicant.dashboard');
        }

        return response()->view('auth.invitation-register')
            ->header('Cache-Control', 'no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function checkInvitation(Request $request, PrestasiInvitationService $invitations): JsonResponse
    {
        $code = $request->input('invitation_code');
        $period = is_string($code) ? $invitations->periodForHolder($code) : null;

        if ($period?->prestasi_start_date === null || $period->prestasi_end_date === null) {
            return response()->json(['message' => PrestasiInvitationService::GENERIC_REJECTION], 422);
        }

        $format = fn (\DateTimeInterface $date): string => Carbon::instance($date)->translatedFormat('l, d F Y, H.i').' WIB';

        return response()->json([
            'open' => $period->isOpenForPathway('prestasi'),
            'not_started' => $period->prestasi_start_date->isFuture(),
            'starts_at' => $format($period->prestasi_start_date),
            'ends_at' => $format($period->prestasi_end_date),
            'academic_year' => $period->academic_year,
        ]);
    }

    /**
     * Public (Umum) registration or pending registration recovery.
     */
    public function store(ApplicantRegisterRequest $request, RegisterApplicantAction $action): RedirectResponse
    {
        return $this->register($request, $action);
    }

    public function storeInvitation(InvitationRegisterRequest $request, RegisterApplicantAction $action): RedirectResponse
    {
        return $this->register($request, $action);
    }

    private function register(ApplicantRegisterRequest $request, RegisterApplicantAction $action): RedirectResponse
    {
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
