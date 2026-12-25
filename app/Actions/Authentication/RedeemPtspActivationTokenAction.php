<?php

declare(strict_types=1);

namespace App\Actions\Authentication;

use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Models\AdmissionPeriod;
use App\Models\PtspActivationToken;
use App\Models\User;
use App\Services\Authentication\OtpService;
use App\Services\Authentication\PrestasiInvitationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RedeemPtspActivationTokenAction
{
    public function __construct(private readonly OtpService $otpService) {}

    public function inspect(string $plainToken): ?PtspActivationToken
    {
        return PtspActivationToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Redeem via the link/QR token (AUTH-14: token arrives in the POST body).
     */
    public function execute(string $plainToken, string $password, bool $isAutoPassword = false): User
    {
        return $this->executeByHash('token_hash', hash('sha256', $plainToken), $password, $isAutoPassword);
    }

    /**
     * Redeem via the manual activation code (AUTH-11). Shares the same record
     * and atomic consumption as the token, so either method invalidates the
     * other (AUTH-13).
     */
    public function executeManualCode(string $manualCode, string $password, bool $isAutoPassword = false): User
    {
        return $this->executeByHash('manual_code_hash', hash('sha256', $this->normalizeManualCode($manualCode)), $password, $isAutoPassword);
    }

    private function executeByHash(string $column, string $hash, string $password, bool $isAutoPassword): User
    {
        return DB::transaction(function () use ($column, $hash, $password, $isAutoPassword): User {
            $candidate = PtspActivationToken::query()->where($column, $hash)->first();
            abort_if($candidate === null, 404);
            $period = app(PrestasiInvitationService::class)->lockPrivatePeriodForUser($candidate->user_id);
            $user = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
            $token = $this->lockValidToken($column, $hash);
            abort_if($token->user_id !== $user->id, 404);

            return $this->consume($token, $user, $period, $password, $isAutoPassword);
        });
    }

    private function lockValidToken(string $column, string $hash): PtspActivationToken
    {
        /** @var PtspActivationToken|null $token */
        $token = PtspActivationToken::query()
            ->where($column, $hash)
            ->lockForUpdate()
            ->first();

        abort_if($token === null, 404);
        abort_if($token->consumed_at !== null || $token->expires_at->isPast(), 404);

        return $token;
    }

    private function consume(PtspActivationToken $token, User $user, ?AdmissionPeriod $period, string $password, bool $isAutoPassword = false): User
    {
        abort_if($user->account_status !== AccountStatus::PENDING_ACTIVATION, 404);

        $user->update([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => null,
            'password' => Hash::make($password),
            'must_change_password' => false,
            // AUTH-15: auto-generated password is the initial system password;
            // custom password chosen by guardian is not initial.
            'password_is_initial' => $isAutoPassword,
            'password_changed_at' => $isAutoPassword ? null : now(),
        ]);

        // P06A: atomic invitation consumption for Prestasi registrations.
        // Invalidated invitation blocks activation (fail closed).
        try {
            app(PrestasiInvitationService::class)->consumeForActivation($user, $period);
        } catch (RuntimeException) {
            throw new HttpException(404, PrestasiInvitationService::GENERIC_REJECTION);
        }

        foreach ([OtpPurpose::ACTIVATION, OtpPurpose::PASSWORD_RESET] as $purpose) {
            $this->otpService->invalidatePrevious($user, $purpose->value);
        }

        $token->update(['consumed_at' => now()]);

        return $user->refresh();
    }

    private function normalizeManualCode(string $manualCode): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $manualCode));
    }
}
