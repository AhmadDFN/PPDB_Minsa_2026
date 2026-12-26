<?php

declare(strict_types=1);

namespace App\Actions\Authentication;

use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Models\User;
use App\Models\UserOtpToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ResetPasswordAction
{
    public static function eligible(User $user): bool
    {
        return $user->isApplicant() && $user->account_status === AccountStatus::ACTIVE
            && $user->phone_verified_at !== null && filled($user->phone);
    }

    private static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', json_encode([
            $user->id, $user->password, $user->phone,
            $user->phone_verified_at?->toISOString(),
            $user->account_status->value, $user->account_type->value,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /** @return array{user_id: int, token_id: int, fingerprint: string, expires_at: int} */
    public static function proof(User $user, UserOtpToken $token): array
    {
        return [
            'user_id' => $user->id,
            'token_id' => $token->id,
            'fingerprint' => self::fingerprint($user),
            'expires_at' => now()->addMinutes(10)->timestamp,
        ];
    }

    public static function validProof(User $user, mixed $proof): bool
    {
        return self::eligible($user)
            && is_array($proof)
            && ($proof['user_id'] ?? null) === $user->id
            && is_int($proof['token_id'] ?? null)
            && is_int($proof['expires_at'] ?? null)
            && now()->timestamp < $proof['expires_at']
            && is_string($proof['fingerprint'] ?? null)
            && hash_equals(self::fingerprint($user), $proof['fingerprint']);
    }

    public function execute(User $user, string $newPassword, mixed $proof): User
    {
        return DB::transaction(function () use ($user, $newPassword, $proof): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! self::validProof($locked, $proof)) {
                throw new InvalidArgumentException('Sesi pemulihan sudah tidak berlaku. Silakan ulangi pemulihan kata sandi atau hubungi PTSP.');
            }

            $token = UserOtpToken::query()
                ->where('user_id', $locked->id)
                ->where('purpose', OtpPurpose::PASSWORD_RESET->value)
                ->latest('id')->lockForUpdate()->first();

            if (! $token || $token->id !== $proof['token_id'] || ! $token->isVerified()
                || preg_replace('/\D/', '', $token->phone) !== preg_replace('/\D/', '', $locked->phone)) {
                throw new InvalidArgumentException('Sesi pemulihan sudah tidak berlaku. Silakan ulangi pemulihan kata sandi atau hubungi PTSP.');
            }

            // Changing the stored hash invalidates every proof bound to the previous credential.
            $locked->update([
                'password' => Hash::make($newPassword),
                'password_is_initial' => false,
                'password_changed_at' => now(),
                'remember_token' => Str::random(60),
            ]);

            return $locked->fresh();
        });
    }
}
