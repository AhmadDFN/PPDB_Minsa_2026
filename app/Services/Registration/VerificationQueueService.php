<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\AccountStatus;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationSubmissionSnapshot;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationQueueService
{
    private const OPEN_ROW_CHUNK = 200;

    /** Every relation state() reads, so a list costs a fixed number of queries per chunk. */
    private const STATE_RELATIONS = [
        'applicant.user', 'applicant.address', 'applicant.guardians', 'applicant.education',
        'admissionPeriod.documentRequirements', 'admissionPeriodProgram.program',
        'documents.requirement', 'consent', 'submissionSnapshots', 'activeReopenWindow',
    ];

    /**
     * Load registrations for a read-only list; state() then answers without further queries.
     *
     * @return Collection<int, Registration>
     */
    public function loadForList(Builder $query): Collection
    {
        return $this->withStateData($query)->get()->each($this->markPreloaded(...));
    }

    /**
     * Exact state of every submitted registration that may still need work, keyed by ID.
     * A registration that is not in the list is approved, unchanged, and has every required
     * document approved in the database, i.e. "completed". Files on disk are not checked for those.
     *
     * @return array{states: array<int, string>, fully_approved: array<int, true>}
     */
    public function openStates(?int $periodId): array
    {
        $states = [];
        $fullyApproved = [];
        $requirements = app(DocumentRequirementService::class);
        $open = Registration::query()->submitted()
            ->when($periodId !== null, fn (Builder $query) => $query->where('admission_period_id', $periodId))
            ->where(fn (Builder $query) => $query
                ->whereNull('verified_at')
                ->orWhereNull('submitted_at')
                ->orWhereNull('registration_number')
                ->orWhereNotNull('review_returned_at')
                ->orWhereColumn('submitted_data_revision', '!=', 'data_revision')
                ->orWhereHas('activeReopenWindow')
                ->orWhereHas('documents', fn (Builder $document) => $document->where('verification_status', '!=', DocumentVerificationStatus::APPROVED->value))
                ->orWhereExists($this->requiredWithoutApprovedDocument()));

        foreach ($this->withStateData($open)->lazyById(self::OPEN_ROW_CHUNK, 'registrations.id', 'id') as $registration) {
            $this->markPreloaded($registration);
            $states[$registration->id] = $state = $this->state($registration);
            if (in_array($state, ['ready', 'completed'], true) && $requirements->hasAllRequiredApproved($registration)
                && $requirements->missingRequiredUploads($registration)->isEmpty()) {
                $fullyApproved[$registration->id] = true;
            }
        }

        return ['states' => $states, 'fully_approved' => $fullyApproved];
    }

    /** Required for this registration but without an approved document, e.g. a requirement added after approval. */
    private function requiredWithoutApprovedDocument(): Builder
    {
        return DocumentRequirement::query()->selectRaw('1')
            ->whereColumn('document_requirements.admission_period_id', 'registrations.admission_period_id')
            ->where('document_requirements.is_required', true)
            ->where(fn (Builder $program) => $program->whereNull('document_requirements.program_id')
                ->orWhereIn('document_requirements.program_id', AdmissionPeriodProgram::query()->select('program_id')
                    ->whereColumn('admission_period_programs.id', 'registrations.admission_period_program_id')))
            ->where(fn (Builder $pathway) => $pathway->where('registrations.pathway', 'prestasi')
                ->orWhereRaw('UPPER(TRIM(document_requirements.code)) NOT IN (?, ?)', [DocumentRequirementService::RECOMMENDATION_CODE, DocumentRequirementService::CERTIFICATE_CODE]))
            ->where(fn (Builder $nisn) => $nisn->whereRaw('UPPER(document_requirements.code) <> ?', ['NISN'])
                ->orWhereNotExists(Applicant::query()->selectRaw('1')->whereColumn('applicants.id', 'registrations.applicant_id')
                    ->whereNotNull('nisn_unavailable_reason')->where('nisn_unavailable_reason', '!=', '')))
            ->whereNotExists(RegistrationDocument::query()->selectRaw('1')
                ->whereColumn('registration_documents.registration_id', 'registrations.id')
                ->whereColumn('registration_documents.document_requirement_id', 'document_requirements.id')
                ->where('verification_status', DocumentVerificationStatus::APPROVED->value));
    }

    private function withStateData(Builder $query): Builder
    {
        return $query->with(self::STATE_RELATIONS)->select('registrations.*')->selectSub(
            DB::table('registration_section_drafts')->selectRaw('COUNT(*)')
                ->whereColumn('registration_section_drafts.registration_id', 'registrations.id')->whereNotNull('payload'),
            'pending_drafts_count',
        );
    }

    private function markPreloaded(Registration $registration): void
    {
        $registration->readsPreloadedRelations = true;
    }

    public function hasActiveReopen(Registration $registration): bool
    {
        if ($registration->readsPreloadedRelations) {
            return $registration->activeReopenWindow !== null;
        }

        return $registration->reopenWindows()->whereNull('closed_at')->where('expires_at', '>', now())->exists();
    }

    public function hasRequiredCorrections(Registration $registration): bool
    {
        $ids = app(DocumentRequirementService::class)->requiredForRegistration($registration)->modelKeys();

        return $registration->documentRows()->whereIn('document_requirement_id', $ids)
            ->whereIn('verification_status', [DocumentVerificationStatus::REJECTED, DocumentVerificationStatus::REVISION_REQUIRED])->isNotEmpty();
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
            || $this->hasPendingDraft($registration)) {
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

    private function hasPendingDraft(Registration $registration): bool
    {
        return $registration->readsPreloadedRelations
            ? (int) $registration->getAttribute('pending_drafts_count') > 0
            : app(SectionDraftService::class)->pending($registration);
    }

    private function validSnapshot(Registration $registration): bool
    {
        $consent = $registration->readsPreloadedRelations ? $registration->consent : $registration->consent()->first();
        if (! $consent || ! $consent->is_agreed || ! $consent->agreed_at || ! filled($consent->statement_text)
            || ! filled($consent->consent_version) || ! filled($consent->accepted_by_name)) {
            return false;
        }
        $snapshot = ($registration->readsPreloadedRelations ? $registration->submissionSnapshots : $registration->submissionSnapshots())
            ->where('data_revision', $registration->submitted_data_revision)->first();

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
