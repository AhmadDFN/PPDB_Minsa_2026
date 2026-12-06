<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Authentication\RedeemPtspActivationTokenAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RedeemPtspActivationTokenRequest;
use App\Models\PtspActivationToken;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

class PtspActivationController extends Controller
{
    private const MAX_MANUAL_ATTEMPTS = 5;

    private const MANUAL_DECAY_SECONDS = 600;

    public function show(): Response
    {
        // AUTH-14: no token in URL path or query. The page reads the fragment
        // via JavaScript and POSTs it in the request body.
        return response()
            ->view('auth.ptsp-activation')
            ->header('Cache-Control', 'no-store, max-age=0')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function store(RedeemPtspActivationTokenRequest $request, RedeemPtspActivationTokenAction $action): RedirectResponse
    {
        $passwordChoice = $request->validated('password_choice');
        $isAuto = $passwordChoice === 'auto';

        if ($isAuto) {
            // AUTH-15 option A: system generates password in AUTH-03 format.
            // Inspect the token to get the user without consuming it.
            if ($request->filled('token')) {
                $tokenRecord = $action->inspect((string) $request->validated('token'));
            } else {
                // For manual code, look up by manual_code_hash.
                $normalizedCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->validated('manual_code')));
                $tokenRecord = PtspActivationToken::query()
                    ->where('manual_code_hash', hash('sha256', $normalizedCode))
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', now())
                    ->first();
            }

            abort_if($tokenRecord === null, 404);

            $user = User::findOrFail($tokenRecord->user_id);
            $nik = $user->getDecryptedNik();
            $birthDate = $user->applicant?->birth_date?->format('Y-m-d');
            $password = NikManager::generateInitialPassword($nik, $birthDate);
        } else {
            // AUTH-15 option B: guardian's custom password.
            $password = $request->validated('password');
        }

        if ($request->filled('manual_code')) {
            $this->throttleManualCode($request);
            $user = $action->executeManualCode((string) $request->validated('manual_code'), $password, $isAuto);
            RateLimiter::clear($this->manualThrottleKey($request));
        } else {
            $user = $action->execute((string) $request->validated('token'), $password, $isAuto);
        }

        if ($isAuto) {
            // AUTH-06: display the auto-generated password once via the
            // shared password-display page, then redirect to login.
            session([
                'activated_user_id' => $user->id,
                'password_dispatched' => false,
                'otp_password_display' => Crypt::encryptString($password),
            ]);

            return redirect()->route('activation.password_display');
        }

        return redirect()->route('login')->with('success', 'Aktivasi PTSP berhasil. Silakan masuk menggunakan kata sandi yang baru Anda buat.');
    }

    private function throttleManualCode(Request $request): void
    {
        $key = $this->manualThrottleKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_MANUAL_ATTEMPTS)) {
            abort(429, 'Terlalu banyak percobaan kode aktivasi manual. Silakan coba lagi nanti.');
        }

        RateLimiter::hit($key, self::MANUAL_DECAY_SECONDS);
    }

    private function manualThrottleKey(Request $request): string
    {
        return 'ptsp-manual:'.$request->ip();
    }
}
