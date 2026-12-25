<?php

declare(strict_types=1);

namespace App\Actions\Authentication;

use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Models\Applicant;
use App\Models\PtspActivationToken;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Authentication\OtpService;
use App\Support\NikManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use InvalidArgumentException;

class RegenerateInitialPasswordAction
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly AdminConfigurationAuditService $audit,
    ) {}

    public static function eligible(User $user): bool
    {
        return $user->isApplicant()
            && $user->account_status === AccountStatus::ACTIVE
            && $user->password_is_initial;
    }

    public static function credentialVersion(User $user): string
    {
        return hash_hmac('sha256', 'initial-rotation|'.$user->id.'|'.$user->password, (string) config('app.key'));
    }

    public function execute(Applicant $applicant, User $actor, bool $identityVerified, string $expectedVersion): string
    {
        if (! $actor->fresh()?->canRegenerateInitialPassword()) {
            throw new AuthorizationException;
        }
        if (! $identityVerified) {
            throw new InvalidArgumentException('Pemeriksaan identitas wajib dikonfirmasi.');
        }

        $actorKey = 'initial-password-regenerate:staff:'.$actor->id;
        $targetKey = 'initial-password-regenerate:applicant:'.$applicant->id;
        if (RateLimiter::tooManyAttempts($actorKey, 20) || RateLimiter::tooManyAttempts($targetKey, 3)) {
            throw new InvalidArgumentException('Batas bantuan kata sandi sementara tercapai. Silakan coba kembali beberapa saat lagi.');
        }
        RateLimiter::hit($actorKey, 600);
        RateLimiter::hit($targetKey, 600);

        return DB::transaction(function () use ($applicant, $actor, $expectedVersion): string {
            $user = User::query()->lockForUpdate()->findOrFail($applicant->user_id);
            if (! self::eligible($user) || ! hash_equals(self::credentialVersion($user), $expectedVersion)) {
                throw new InvalidArgumentException('Akun tidak lagi memenuhi syarat atau data telah berubah. Buka ulang detail pendaftar.');
            }

            $date = $applicant->fresh()?->birth_date?->format('Y-m-d');
            $nik = $user->getDecryptedNik() ?? '';
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $password = NikManager::generateInitialPassword($nik, $date);
                if (! Hash::check($password, $user->password)) {
                    break;
                }
            }
            if (Hash::check($password, $user->password)) {
                throw new InvalidArgumentException('Kata sandi baru belum dapat dibuat. Silakan coba kembali.');
            }

            $user->update([
                'password' => Hash::make($password),
                'password_is_initial' => true,
                'must_change_password' => false,
                'password_changed_at' => null,
                'remember_token' => Str::random(60),
            ]);

            foreach (OtpPurpose::cases() as $purpose) {
                $this->otpService->invalidatePrevious($user, $purpose->value);
            }
            PtspActivationToken::query()->where('user_id', $user->id)
                ->whereNull('consumed_at')->update(['expires_at' => now()->subSecond()]);

            $this->audit->record(
                'applicant', $applicant->id, 'initial_password_regenerated', $actor,
                ['password_is_initial' => true],
                ['password_is_initial' => true, 'identity_verified' => true, 'reason' => 'forgot_initial_password', 'channel' => 'ptsp'],
            );

            return $password;
        });
    }
}
