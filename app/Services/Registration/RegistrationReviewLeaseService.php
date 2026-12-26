<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\AccountStatus;
use App\Models\AdmissionPeriod;
use App\Models\Registration;
use App\Models\RegistrationReviewLease;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RegistrationReviewLeaseService
{
    public function __construct(private readonly AdminConfigurationAuditService $audit) {}

    public function acquire(Registration $registration, User $actor): RegistrationReviewLease
    {
        return DB::transaction(function () use ($registration, $actor): RegistrationReviewLease {
            $lockedRegistration = $this->lockRegistration($registration);
            $this->assertReviewer($actor);
            $this->assertEligible($lockedRegistration);
            $lease = RegistrationReviewLease::query()->where('registration_id', $lockedRegistration->id)->lockForUpdate()->first();
            $now = now();

            if ($lease && $lease->isActive()) {
                if ($lease->owner_user_id !== $actor->id) {
                    throw new ConflictHttpException('Pendaftaran sedang ditinjau petugas lain.');
                }

                return $lease;
            }

            if (! $lease) {
                $lease = RegistrationReviewLease::query()->create([
                    'registration_id' => $lockedRegistration->id,
                    'owner_user_id' => $actor->id,
                    'generation' => 1,
                    'acquired_at' => $now,
                    'heartbeat_at' => $now,
                    'expires_at' => $now->copy()->addMinutes($this->ttlMinutes()),
                ]);

                return $lease;
            }

            $lease->forceFill([
                'owner_user_id' => $actor->id,
                'generation' => $lease->generation + 1,
                'acquired_at' => $now,
                'heartbeat_at' => $now,
                'expires_at' => $now->copy()->addMinutes($this->ttlMinutes()),
            ])->save();

            return $lease->refresh();
        });
    }

    public function heartbeat(Registration $registration, User $actor, int $generation): RegistrationReviewLease
    {
        return DB::transaction(function () use ($registration, $actor, $generation): RegistrationReviewLease {
            $lockedRegistration = $this->lockRegistration($registration);
            $this->assertReviewer($actor);
            $lease = $this->lockedLease($lockedRegistration);
            $this->assertOwnedActive($lease, $actor, $generation);
            $this->assertEligible($lockedRegistration);
            $now = now();
            $lease->forceFill(['heartbeat_at' => $now, 'expires_at' => $now->copy()->addMinutes($this->ttlMinutes())])->save();

            return $lease->refresh();
        });
    }

    public function release(Registration $registration, User $actor, int $generation): void
    {
        DB::transaction(function () use ($registration, $actor, $generation): void {
            $lockedRegistration = $this->lockRegistration($registration);
            $this->assertReviewer($actor);
            $lease = $this->lockedLease($lockedRegistration);
            $this->assertOwnedActive($lease, $actor, $generation);
            $lease->forceFill(['owner_user_id' => null, 'expires_at' => null, 'heartbeat_at' => null])->save();
        });
    }

    public function forceRelease(Registration $registration, User $actor, string $reason): void
    {
        $this->assertExactSuperadmin($actor);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi, maksimal 255 karakter.']);
        }

        DB::transaction(function () use ($registration, $actor, $reason): void {
            $lockedRegistration = $this->lockRegistration($registration);
            $this->assertExactSuperadmin($actor);
            $lease = $this->lockedLease($lockedRegistration);
            if (! $lease->isActive()) {
                throw new ConflictHttpException('Lease tidak aktif.');
            }

            $before = ['owner_user_id' => $lease->owner_user_id, 'generation' => $lease->generation];
            $lease->forceFill(['owner_user_id' => null, 'expires_at' => null, 'heartbeat_at' => null])->save();
            $this->audit->record('registration_review_lease', $lease->id, 'force_release', $actor, $before, ['owner_user_id' => null, 'generation' => $lease->generation, 'reason' => $reason]);
        });
    }

    public function assertHeld(Registration $registration, User $actor, int $generation): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Lease assertion requires transaction.');
        }
        $this->assertReviewer($actor);
        $lease = RegistrationReviewLease::query()->where('registration_id', $registration->id)->lockForUpdate()->first();
        $this->assertOwnedActive($lease, $actor, $generation);
    }

    public function hasActive(Registration $registration): bool
    {
        $lease = RegistrationReviewLease::query()->where('registration_id', $registration->id)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first();

        return $lease?->isActive() ?? false;
    }

    public function clearAfterApproval(Registration $registration, User $actor, int $generation): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Lease release requires transaction.');
        }
        $this->assertReviewer($actor);
        $lease = $this->lockedLease($registration);
        $this->assertOwnedActive($lease, $actor, $generation);
        $lease->forceFill(['owner_user_id' => null, 'expires_at' => null, 'heartbeat_at' => null])->save();
    }

    private function lockedLease(Registration $registration): RegistrationReviewLease
    {
        $lease = RegistrationReviewLease::query()->where('registration_id', $registration->id)->lockForUpdate()->first();
        if (! $lease) {
            throw new ConflictHttpException('Lease tidak ditemukan.');
        }

        return $lease;
    }

    private function assertOwnedActive(?RegistrationReviewLease $lease, User $actor, int $generation): void
    {
        if ($generation < 1) {
            throw ValidationException::withMessages(['review_generation' => 'Generasi lease tidak valid.']);
        }
        if (! $lease || $lease->owner_user_id !== $actor->id || $lease->generation !== $generation) {
            throw new ConflictHttpException('Lease berubah atau dimiliki petugas lain.');
        }
        if (! $lease->isActive()) {
            throw new ConflictHttpException('Lease telah kedaluwarsa. Ambil lease baru.');
        }
    }

    private function assertExactSuperadmin(User $actor): void
    {
        $this->assertReviewer($actor);
        abort_unless($actor->fresh()?->getRoleNames()->all() === ['superadmin'], 403);
    }

    private function assertReviewer(User $actor): void
    {
        $fresh = $actor->fresh();
        abort_unless($fresh && $fresh->isAdmin() && $fresh->account_status === AccountStatus::ACTIVE
            && count($fresh->getRoleNames()) === 1
            && in_array($fresh->getRoleNames()->first(), ['admin_ppdb', 'superadmin'], true)
            && $fresh->can('verify_documents'), 403);
    }

    private function assertEligible(Registration $registration): void
    {
        if (app(VerificationQueueService::class)->state($registration) !== 'ready') {
            throw new HttpException(422, 'Pendaftaran belum siap ditinjau.');
        }
    }

    private function lockRegistration(Registration $registration): Registration
    {
        AdmissionPeriod::query()->whereKey($registration->admission_period_id)->lockForUpdate()->firstOrFail();
        $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();
        abort_unless($locked->admission_period_id === $registration->admission_period_id, 409);

        return $locked;
    }

    private function ttlMinutes(): int
    {
        return max(1, (int) config('ppdb.review_lease_minutes', 15));
    }
}
