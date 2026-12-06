<?php

declare(strict_types=1);

namespace App\Actions\Authentication;

use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Models\Applicant;
use App\Models\PtspActivationToken;
use App\Models\User;
use App\Services\Authentication\OtpService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IssuePtspActivationTokenAction
{
    public function __construct(private readonly OtpService $otpService) {}

    /**
     * Issue a single PTSP activation authorization with two delivery methods:
     * a 64-hex link/QR token and a 12-hex manual code. Both share one record,
     * so consuming either invalidates the other (AUTH-13).
     *
     * @return array{token: string, manual_code: string}
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     */
    public function execute(Applicant $applicant, User $actor, bool $identityVerified): array
    {
        if (! $actor->can('verify_applicant_identity')) {
            throw new AuthorizationException('Anda tidak berwenang menerbitkan token aktivasi PTSP.');
        }

        if (! $identityVerified) {
            throw new InvalidArgumentException('Pemeriksaan identitas wajib dikonfirmasi.');
        }

        return DB::transaction(function () use ($applicant, $actor): array {
            $user = User::query()->lockForUpdate()->findOrFail($applicant->user_id);
            if ($user->account_status !== AccountStatus::PENDING_ACTIVATION) {
                throw new InvalidArgumentException('Token PTSP hanya dapat diterbitkan untuk akun yang menunggu aktivasi.');
            }

            // Reissue invalidates every prior outstanding authorization (AUTH-13).
            PtspActivationToken::query()
                ->where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->update(['expires_at' => now()->subSecond()]);

            foreach ([OtpPurpose::ACTIVATION, OtpPurpose::PASSWORD_RESET] as $purpose) {
                $this->otpService->invalidatePrevious($user, $purpose->value);
            }

            $plainToken = bin2hex(random_bytes(32));
            $plainManualCode = strtoupper(bin2hex(random_bytes(6)));

            PtspActivationToken::create([
                'user_id' => $user->id,
                'issued_by' => $actor->id,
                'token_hash' => hash('sha256', $plainToken),
                'manual_code_hash' => hash('sha256', $plainManualCode),
                'expires_at' => now()->addMinutes(10),
                'consumed_at' => null,
                'identity_verified_at' => now(),
            ]);

            return ['token' => $plainToken, 'manual_code' => $plainManualCode];
        });
    }
}
