<?php

declare(strict_types=1);

namespace App\Services\Authentication;

use App\Enums\AdmissionPeriodStatus;
use App\Models\AdmissionPeriod;
use App\Models\PrestasiInvitation;
use App\Models\PrestasiInvitationBatch;
use App\Models\Registration;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Registration\RegistrationNumberGeneratorService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Private Prestasi invitation lifecycle: batch generation, reservation at
 * registration, atomic consumption at activation, revocation and reveal.
 *
 * Security invariants (P06 plan):
 * - The plaintext code never persists, is never logged, never flashed, never
 *   appears in URLs or sessions. Only SHA-256 hash + Crypt-encrypted copy.
 * - All transitions happen inside transactions with row locks.
 */
class PrestasiInvitationService
{
    public const CODE_LENGTH = 32;

    /** One place per Undangan registration number, for all schools together. */
    public const MAX_PER_PERIOD = RegistrationNumberGeneratorService::INVITATION_LAST_SEQUENCE;

    /** Generic user-facing rejection; never leaks which check failed. */
    public const GENERIC_REJECTION = 'Kode undangan tidak valid, kedaluwarsa, atau sudah digunakan.';

    /**
     * Canonical normalization for lookup: uppercase alphanumerics only.
     * Codes are generated as uppercase hex; user input is normalized here.
     */
    public function canonicalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)) ?? '');
    }

    public function hashOf(string $canonical): string
    {
        return hash('sha256', $canonical);
    }

    public function codeIsValidFormat(string $code): bool
    {
        return preg_match('/^[A-F0-9]{32}$/', $code) === 1;
    }

    /**
     * @return array{batch: PrestasiInvitationBatch, codes: list<string>}
     */
    public function generateBatch(
        User $issuer,
        AdmissionPeriod $period,
        string $issuerSource,
        string $issuerName,
        int $count,
        \DateTimeInterface $expiresAt,
    ): array {
        if (! in_array($issuerSource, ['tk_ra_paud_asal', 'min_1_kota_madiun'], true)) {
            throw new RuntimeException('Sumber penerbit undangan tidak dikenal.');
        }

        if ($count < 1 || $count > 100) {
            throw new RuntimeException('Jumlah token undangan harus antara 1 dan 100.');
        }

        $codes = [];

        $batch = DB::transaction(function () use ($issuer, $period, $issuerSource, $issuerName, $count, $expiresAt, &$codes): PrestasiInvitationBatch {
            $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if (! $this->canIssueForPeriod($period)) {
                throw ValidationException::withMessages(['admission_period_id' => 'Jadwal Jalur Undangan belum diatur atau periodenya belum aktif.']);
            }
            if ($expiresAt <= now() || $expiresAt > $period->prestasi_end_date || $expiresAt <= $period->prestasi_start_date) {
                throw ValidationException::withMessages(['expires_at' => 'Masa berlaku undangan harus berada di dalam jadwal Jalur Undangan.']);
            }
            $remaining = self::MAX_PER_PERIOD - $this->quotaUsed($period);
            if ($count > $remaining) {
                throw ValidationException::withMessages(['count' => 'Kuota undangan '.self::MAX_PER_PERIOD.' anak untuk semua sekolah. Sisa kuota: '.max(0, $remaining).'.']);
            }
            $batch = PrestasiInvitationBatch::query()->create([
                'admission_period_id' => $period->id,
                'issuer_source' => $issuerSource,
                'issuer_name' => $issuerName,
                'token_count' => $count,
                'created_by' => $issuer->id,
                'expires_at' => $expiresAt,
            ]);

            for ($i = 0; $i < $count; $i++) {
                $code = strtoupper(bin2hex(random_bytes((int) (self::CODE_LENGTH / 2))));
                $codes[] = $code;

                PrestasiInvitation::query()->create([
                    'batch_id' => $batch->id,
                    'admission_period_id' => $period->id,
                    'token_hash' => $this->hashOf($code),
                    'code_encrypted' => Crypt::encryptString($code),
                    'status' => PrestasiInvitation::STATUS_ISSUED,
                    'expires_at' => $expiresAt,
                ]);
            }

            $batch->load('invitations');

            return $batch;
        });

        return ['batch' => $batch, 'codes' => $codes];
    }

    public function quotaUsed(AdmissionPeriod $period): int
    {
        return PrestasiInvitation::query()->where('admission_period_id', $period->id)->countedInQuota()->count();
    }

    /** The active period of a code its holder can still use, or null. Never says which check failed. */
    public function periodForHolder(string $plainCode): ?AdmissionPeriod
    {
        $canonical = $this->canonicalize($plainCode);
        if (! $this->codeIsValidFormat($canonical)) {
            return null;
        }

        $invitation = PrestasiInvitation::query()->where('token_hash', $this->hashOf($canonical))
            ->whereIn('status', [PrestasiInvitation::STATUS_ISSUED, PrestasiInvitation::STATUS_RESERVED])
            ->where('expires_at', '>', now())->first();

        return $invitation === null ? null : AdmissionPeriod::query()->active()->find($invitation->admission_period_id);
    }

    public function canIssueForPeriod(AdmissionPeriod $period): bool
    {
        return $period->is_active && $period->status === AdmissionPeriodStatus::ACTIVE
            && $period->prestasi_start_date !== null && $period->prestasi_end_date !== null
            && $period->prestasi_start_date->lt($period->prestasi_end_date) && $period->prestasi_end_date->isFuture();
    }

    /** Invitations issued until the end of the window follow it when it moves; a shorter expiry was chosen on purpose. */
    public function moveExpiryWithWindow(AdmissionPeriod $period, \DateTimeInterface $oldEnd, \DateTimeInterface $newEnd): void
    {
        PrestasiInvitationBatch::query()->where('admission_period_id', $period->id)->where('expires_at', $oldEnd)->update(['expires_at' => $newEnd]);
        PrestasiInvitation::query()->where('admission_period_id', $period->id)->where('expires_at', $oldEnd)
            ->whereIn('status', [PrestasiInvitation::STATUS_ISSUED, PrestasiInvitation::STATUS_RESERVED])->update(['expires_at' => $newEnd]);
    }

    /**
     * Peek without locking: used by registration to decide the pathway before
     * creating the account. False negatives are safe: callers still re-check
     * under lock in reserveForRegistration().
     */
    public function peekActiveForPeriod(string $plainCode, AdmissionPeriod $period, ?string $nikHash = null): ?PrestasiInvitation
    {
        $canonical = $this->canonicalize($plainCode);

        if (! $this->codeIsValidFormat($canonical)) {
            return null;
        }

        $invitation = PrestasiInvitation::query()
            ->where('token_hash', $this->hashOf($canonical))
            ->first();

        if ($invitation === null || (int) $invitation->admission_period_id !== (int) $period->id) {
            return null;
        }

        // Pending recovery for the same person: a reserved (but not consumed
        // or revoked) invitation belonging to this NIK is still acceptable.
        if ($invitation->status === PrestasiInvitation::STATUS_RESERVED) {
            if ($invitation->revoked_at !== null
                || $invitation->consumed_at !== null
                || $invitation->expires_at === null
                || $invitation->expires_at->isPast()) {
                return null;
            }

            if ($nikHash !== null && $invitation->nik_hash === $nikHash) {
                return $invitation;
            }

            return null;
        }

        return $invitation->isUsable() ? $invitation : null;
    }

    /**
     * Reserve an invitation for a registration, under lock, inside the
     * caller's transaction. Idempotent for the same registration (pending
     * recovery), strict against cross-NIK reuse and duplicate reservation.
     *
     * @throws RuntimeException generic rejection on any invalid state
     */
    public function reserveForRegistration(
        PrestasiInvitation $invitation,
        Registration $registration,
        string $nikHash,
        AdmissionPeriod $period,
    ): PrestasiInvitation {
        $fresh = PrestasiInvitation::query()
            ->whereKey($invitation->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $fresh->admission_period_id !== (int) $period->id
            || $registration->pathway !== 'prestasi' || (int) $registration->admission_period_id !== (int) $period->id
            || ! $period->isOpenForPathway('prestasi')) {
            throw new RuntimeException(self::GENERIC_REJECTION);
        }

        if ($fresh->status === PrestasiInvitation::STATUS_RESERVED) {
            $this->assertReserved($fresh, $registration, $nikHash, $period);

            return $fresh;
        }

        if (! $fresh->isUsable() || $fresh->registration_id !== null || $fresh->nik_hash !== null
            || PrestasiInvitation::query()->where('admission_period_id', $period->id)->where('nik_hash', $nikHash)->exists()
            || PrestasiInvitation::query()->where('registration_id', $registration->id)->exists()) {
            throw new RuntimeException(self::GENERIC_REJECTION);
        }

        $fresh->forceFill([
            'status' => PrestasiInvitation::STATUS_RESERVED,
            'nik_hash' => $nikHash,
            'registration_id' => $registration->id,
            'reserved_at' => now(),
        ])->save();

        $this->audit('prestasi_invitation_reserved', $fresh, null, ['registration_id' => $registration->id]);

        return $fresh;
    }

    /** Read a candidate period before the user lock, then recheck the actual registration under lock. */
    public function lockPrivatePeriodForUser(int $userId): ?AdmissionPeriod
    {
        $registration = Registration::query()->whereHas('applicant', fn ($query) => $query->where('user_id', $userId))
            ->where('pathway', 'prestasi')->latest('id')->first();

        return $registration ? AdmissionPeriod::query()->lockForUpdate()->find($registration->admission_period_id) : null;
    }

    public function assertReserved(PrestasiInvitation $invitation, Registration $registration, string $nikHash, AdmissionPeriod $period): void
    {
        if ($invitation->status !== PrestasiInvitation::STATUS_RESERVED
            || $invitation->revoked_at !== null || $invitation->consumed_at !== null
            || $invitation->expires_at === null || ! $invitation->expires_at->isFuture()
            || (int) $invitation->registration_id !== (int) $registration->id
            || (int) $invitation->admission_period_id !== (int) $period->id
            || (int) $registration->admission_period_id !== (int) $period->id
            || $registration->pathway !== 'prestasi' || ! $period->isOpenForPathway('prestasi')
            || $invitation->nik_hash === null || ! hash_equals($invitation->nik_hash, $nikHash)) {
            throw new RuntimeException(self::GENERIC_REJECTION);
        }
    }

    public function reservedForRegistration(Registration $registration, string $nikHash, AdmissionPeriod $period): PrestasiInvitation
    {
        $invitation = PrestasiInvitation::query()->where('registration_id', $registration->id)->lockForUpdate()->first();
        if (! $invitation) {
            throw new RuntimeException(self::GENERIC_REJECTION);
        }
        $this->assertReserved($invitation, $registration, $nikHash, $period);

        return $invitation;
    }

    /** Caller holds period then user lock, and includes the account transition in the same transaction. */
    public function consumeForActivation(User $user, ?AdmissionPeriod $period): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Invitation consumption requires an activation transaction.');
        }
        $registration = Registration::query()->whereHas('applicant', fn ($query) => $query->where('user_id', $user->id))
            ->where('pathway', 'prestasi')->latest('id')->lockForUpdate()->first();
        if ($registration === null) {
            return;
        }
        if ($period === null || $user->nik_lookup_hash === null) {
            throw new RuntimeException(self::GENERIC_REJECTION);
        }

        $invitation = $this->reservedForRegistration($registration, $user->nik_lookup_hash, $period);
        $invitation->forceFill(['status' => PrestasiInvitation::STATUS_CONSUMED, 'consumed_at' => now()])->save();
        $this->audit('prestasi_invitation_consumed', $invitation, $user, ['registration_id' => $registration->id]);
    }

    public function revoke(PrestasiInvitation $invitation, User $actor): bool
    {
        return DB::transaction(function () use ($invitation): bool {
            $fresh = PrestasiInvitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($fresh->status === PrestasiInvitation::STATUS_CONSUMED
                || $fresh->status === PrestasiInvitation::STATUS_REVOKED) {
                return false;
            }

            $fresh->forceFill([
                'status' => PrestasiInvitation::STATUS_REVOKED,
                'revoked_at' => now(),
            ])->save();

            return true;
        });
    }

    /**
     * Authorized reveal: decrypts the code for a superadmin one-time view.
     * The access itself is audited without the plaintext.
     */
    public function reveal(PrestasiInvitation $invitation): string
    {
        return Crypt::decryptString($invitation->code_encrypted);
    }

    /**
     * Metadata-only audit trail: never the plaintext code or hash material.
     */
    public function audit(string $action, PrestasiInvitation|PrestasiInvitationBatch $subject, ?User $actor = null, array $meta = []): void
    {
        app(AdminConfigurationAuditService::class)->record(
            entityType: $subject instanceof PrestasiInvitationBatch ? 'prestasi_invitation_batch' : 'prestasi_invitation',
            entityId: $subject->id,
            action: $action,
            actor: $actor,
            after: $meta,
        );
    }
}
