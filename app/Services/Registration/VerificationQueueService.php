<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\AccountStatus;
use App\Enums\DocumentVerificationStatus;
use App\Models\Registration;
use App\Models\RegistrationSubmissionSnapshot;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationQueueService
{
    public function hasActiveReopen(Registration $registration): bool
    {
        return $registration->reopenWindows()->whereNull('closed_at')->where('expires_at', '>', now())->exists();
    }

    public function hasRequiredCorrections(Registration $registration): bool
    {
        $ids = app(DocumentRequirementService::class)->requiredForRegistration($registration)->modelKeys();

        return $registration->documents()->whereIn('document_requirement_id', $ids)
            ->whereIn('verification_status', [DocumentVerificationStatus::REJECTED->value, DocumentVerificationStatus::REVISION_REQUIRED->value])->exists();
    }

    public function state(Registration $registration): string
    {
        if (! $registration->isSubmitted() || $registration->submitted_at === null) {
            return 'blocked';
        }
        if ($registration->review_returned_at !== null || $this->hasActiveReopen($registration)
            || ($registration->submitted_data_revision !== null && $registration->submitted_data_revision !== $registration->data_revision)
            || $this->hasRequiredCorrections($registration)) {
            return 'correction';
        }
        // Preserve readable completed legacy records; never infer a historical submission snapshot.
        if ($registration->isVerified() && $registration->submitted_data_revision === null) {
            return filled($registration->registration_number) ? 'completed' : 'blocked';
        }
        if ($registration->submitted_data_revision === null || ! $this->validSnapshot($registration)
            || app(SectionDraftService::class)->pending($registration)) {
            return 'blocked';
        }
        // Review is allowed after admissions close; use the historical-readiness branch,
        // not the open-calendar submit gate.
        if (! app(RegistrationReadinessService::class)->assess($registration->applicant, $registration, forPdf: true)['is_complete']) {
            return 'blocked';
        }

        if ($registration->isVerified()) {
            return $registration->hasAllRequiredDocumentsApproved() ? 'completed' : 'blocked';
        }

        return 'ready';
    }

    private function validSnapshot(Registration $registration): bool
    {
        $consent = $registration->consent()->first();
        if (! $consent || ! $consent->is_agreed || ! $consent->agreed_at || ! filled($consent->statement_text)
            || ! filled($consent->consent_version) || ! filled($consent->accepted_by_name)) {
            return false;
        }
        $snapshot = $registration->submissionSnapshots()->where('data_revision', $registration->submitted_data_revision)->first();

        try {
            return $snapshot !== null && $snapshot->submitted_at?->eq($registration->submitted_at)
                && $snapshot->consent_snapshot === RegistrationSubmissionSnapshot::consentData($consent);
        } catch (DecryptException) {
            return false;
        }
    }

    public function assertReady(Registration $registration): void
    {
        if ($this->state($registration) !== 'ready') {
            throw ValidationException::withMessages(['registration' => 'Pendaftaran belum siap diverifikasi. Muat ulang antrean.']);
        }
    }

    /**
     * Same-second submissions are ordered by their immutable submission snapshot,
     * not by account/registration creation. ID is the final stable fallback.
     * Call after the controller's state bucket ordering.
     */
    public function orderByReadyTime(Builder $query): Builder
    {
        return $query->orderBy('registrations.submitted_at')
            ->orderBy(RegistrationSubmissionSnapshot::query()->select('id')
                ->whereColumn('registration_submission_snapshots.registration_id', 'registrations.id')
                ->whereColumn('registration_submission_snapshots.data_revision', 'registrations.submitted_data_revision')
                ->limit(1))
            ->orderBy('registrations.id');
    }

    /** Caller holds same-year admission-period locks before locking registrations. */
    public function assertOldestReady(Registration $registration): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Pemeriksaan FIFO memerlukan transaksi.');
        }
        $candidates = $this->orderByReadyTime(Registration::query()->submitted()->whereNull('verified_at')
            ->whereHas('admissionPeriod', fn ($query) => $query->whereIn('academic_year', array_unique([
                $registration->admissionPeriod->academic_year,
                str_replace('/', '-', $registration->admissionPeriod->academic_year),
                str_replace('-', '/', $registration->admissionPeriod->academic_year),
            ])))
            ->where('registrations.submitted_at', '<=', $registration->submitted_at))
            ->lockForUpdate()->get();
        foreach ($candidates as $candidate) {
            if ($candidate->id === $registration->id) {
                return;
            }
            if ($this->state($candidate) === 'ready') {
                throw ValidationException::withMessages(['registration' => 'Masih ada pendaftaran siap yang lebih dahulu dalam antrean tahun ajaran.']);
            }
        }
        throw ValidationException::withMessages(['registration' => 'Posisi antrean berubah. Muat ulang antrean.']);
    }

    /** Caller has authorized the reviewer generation and locked period then registration. */
    public function returnForCorrection(Registration $registration, User $actor, int $generation): void
    {
        if (DB::transactionLevel() === 0 || ! $actor->isAdmin() || $actor->account_status !== AccountStatus::ACTIVE
            || count($actor->getRoleNames()) !== 1 || ! in_array($actor->getRoleNames()->first(), ['admin_ppdb', 'superadmin'], true)
            || ! $actor->can('verify_documents')) {
            abort(403);
        }
        app(RegistrationReviewLeaseService::class)->assertHeld($registration, $actor, $generation);
        if (! $registration->isSubmitted() || $registration->isVerified()) {
            throw ValidationException::withMessages(['registration' => 'Pendaftaran tidak dapat dikembalikan untuk koreksi.']);
        }
        if ($registration->review_returned_at !== null) {
            return;
        }
        $oldRevision = $registration->data_revision;
        $registration->forceFill(['review_returned_at' => now(), 'data_revision' => $oldRevision + 1])->save();
        $registration->logs()->create([
            'user_id' => $actor->id, 'action' => 'returned_for_correction',
            'from_revision' => $oldRevision, 'to_revision' => $registration->data_revision,
            'changes' => ['review_returned' => true], 'created_at' => now(),
        ]);
    }
}
