<?php

declare(strict_types=1);

namespace App\Services\Authentication;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminAuthenticationService
{
    public function __construct(private readonly LoginThrottle $throttle = new LoginThrottle) {}

    /**
     * Authenticate an administrator by email and password.
     * Enforces account_type = admin, account_status = ACTIVE, and Spatie roles.
     *
     * @return array{success: bool, user: ?User, message: string, code: string}
     */
    public function authenticate(string $email, string $password, string $ipAddress): array
    {
        $identifier = $this->identifier($email);
        $seconds = $this->throttle->blockedFor('admin', $identifier, $ipAddress);

        if ($seconds !== null) {
            return [
                'success' => false,
                'user' => null,
                'message' => "Terlalu banyak percobaan masuk yang gagal. Silakan coba lagi dalam {$seconds} detik.",
                'code' => 'RATE_LIMITED',
            ];
        }

        /** @var User|null $user */
        $user = User::where('email', $identifier)->first();

        // Prevent admin login from authenticating applicant accounts or mismatched passwords
        if (! $user || $user->account_type !== AccountType::ADMIN || ! Hash::check($password, $user->password)) {
            $this->throttle->recordFailure('admin', $identifier, $ipAddress);

            return [
                'success' => false,
                'user' => null,
                'message' => 'Email atau kata sandi yang Anda masukkan salah.',
                'code' => 'INVALID_CREDENTIALS',
            ];
        }

        if ($user->account_status !== AccountStatus::ACTIVE) {
            return [
                'success' => false,
                'user' => null,
                'message' => 'Akun administrator Anda sedang tidak aktif. Silakan hubungi Superadmin.',
                'code' => 'ACCOUNT_INACTIVE',
            ];
        }

        // Verify Spatie roles
        if (! $user->hasAnyRole(['superadmin', 'admin_ppdb', 'interviewer', 'interviewer_stage_1', 'interviewer_stage_2', 'interviewer_stage_3'])) {
            return [
                'success' => false,
                'user' => null,
                'message' => 'Akun Anda tidak memiliki hak akses yang valid.',
                'code' => 'UNAUTHORIZED_ROLE',
            ];
        }

        if (! $user->hasAnyRole(['superadmin', 'admin_ppdb']) && $user->getRoleNames()->all() !== ['interviewer']) {
            return [
                'success' => false,
                'user' => null,
                'message' => 'Akun pewawancara belum dimigrasikan. Hubungi Superadmin.',
                'code' => 'INTERVIEWER_MIGRATION_REQUIRED',
            ];
        }

        $this->throttle->clearAccount('admin', $identifier, $ipAddress);

        return [
            'success' => true,
            'user' => $user,
            'message' => 'Autentikasi administrator berhasil.',
            'code' => 'SUCCESS',
        ];
    }

    /**
     * Compute a throttle key combining admin email and client IP.
     */
    public function throttleKey(string $email, string $ipAddress): string
    {
        return $this->throttle->accountIpKey('admin', $this->identifier($email), $ipAddress);
    }

    private function identifier(string $email): string
    {
        return strtolower(trim($email));
    }
}
