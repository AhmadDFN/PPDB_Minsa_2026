<?php

declare(strict_types=1);

namespace App\Services\Authentication;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class NikAuthService
{
    public function __construct(private readonly LoginThrottle $throttle = new LoginThrottle) {}

    /**
     * Authenticate an applicant by NIK and password.
     * Returns generic error messages to prevent NIK enumeration.
     *
     * @return array{success: bool, user: ?User, message: string, code: string}
     */
    public function authenticate(string $nik, string $password, string $ipAddress): array
    {
        $identifier = $this->identifier($nik);
        $seconds = $this->throttle->blockedFor('applicant', $identifier, $ipAddress);

        if ($seconds !== null) {
            return [
                'success' => false,
                'user' => null,
                'message' => "Terlalu banyak percobaan masuk yang gagal. Silakan coba lagi dalam {$seconds} detik.",
                'code' => 'RATE_LIMITED',
            ];
        }

        try {
            $normalizedNik = NikManager::normalize($nik);
            $nikHash = NikManager::hash($normalizedNik);
        } catch (InvalidArgumentException) {
            $this->throttle->recordFailure('applicant', $identifier, $ipAddress);

            return [
                'success' => false,
                'user' => null,
                'message' => 'NIK atau kata sandi yang Anda masukkan salah.',
                'code' => 'INVALID_CREDENTIALS',
            ];
        }

        /** @var User|null $user */
        $user = User::where('nik_lookup_hash', $nikHash)->first();

        // Generic error if account not found, or not an applicant, or password mismatch
        if (! $user || $user->account_type !== AccountType::APPLICANT || ! Hash::check($password, $user->password)) {
            $this->throttle->recordFailure('applicant', $identifier, $ipAddress);

            return [
                'success' => false,
                'user' => null,
                'message' => 'NIK atau kata sandi yang Anda masukkan salah.',
                'code' => 'INVALID_CREDENTIALS',
            ];
        }

        // Account exists and password matches, now verify account status
        if ($user->account_status === AccountStatus::PENDING_ACTIVATION) {
            return [
                'success' => false,
                'user' => $user,
                'message' => 'Akun pendaftaran Anda belum diaktifkan. Silakan selesaikan aktivasi akun melalui kode OTP terlebih dahulu.',
                'code' => 'PENDING_ACTIVATION',
            ];
        }

        if ($user->account_status === AccountStatus::SUSPENDED) {
            return [
                'success' => false,
                'user' => null,
                'message' => 'Akun Anda sedang dinonaktifkan oleh panitia. Silakan hubungi panitia '.SystemSetting::getShortName().' MIN 1 Kota Madiun.',
                'code' => 'ACCOUNT_SUSPENDED',
            ];
        }

        if ($user->account_status !== AccountStatus::ACTIVE) {
            return [
                'success' => false,
                'user' => null,
                'message' => 'Status akun tidak valid untuk masuk ke sistem.',
                'code' => 'INVALID_STATUS',
            ];
        }

        // Clear rate limiter upon successful authentication
        $this->throttle->clearAccount('applicant', $identifier, $ipAddress);

        return [
            'success' => true,
            'user' => $user,
            'message' => 'Autentikasi berhasil.',
            'code' => 'SUCCESS',
        ];
    }

    /**
     * Compute a throttle key combining hashed NIK and client IP address.
     */
    public function throttleKey(string $nik, string $ipAddress): string
    {
        return $this->throttle->accountIpKey('applicant', $this->identifier($nik), $ipAddress);
    }

    private function identifier(string $nik): string
    {
        return preg_replace('/\D/', '', $nik) ?? '';
    }

    /**
     * Clear rate limiter for an applicant.
     */
    public function clearThrottle(string $nik, string $ipAddress): void
    {
        $this->throttle->clearAccount('applicant', $this->identifier($nik), $ipAddress);
    }
}
