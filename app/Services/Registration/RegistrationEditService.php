<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Registration;
use App\Models\RegistrationReopenWindow;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RegistrationEditService
{
    public function registrationForApplicant(Applicant $applicant): ?Registration
    {
        $reopenedRegistration = Registration::query()
            ->where('applicant_id', $applicant->id)
            ->where('status', RegistrationStatus::SUBMITTED)
            ->whereHas('reopenWindows', fn ($query) => $query
                ->whereNull('closed_at')
                ->where('expires_at', '>', now()))
            ->with(['admissionPeriod', 'admissionPeriodProgram.program'])
            ->latest('id')
            ->first();

        if ($reopenedRegistration !== null) {
            return $reopenedRegistration;
        }

        $activePeriod = AdmissionPeriod::query()
            ->where('is_active', true)
            ->where('status', AdmissionPeriodStatus::ACTIVE)
            ->orderByDesc('id')
            ->first();

        if ($activePeriod?->isOpen()) {
            return $applicant->registrations()
                ->where('admission_period_id', $activePeriod->id)
                ->with(['admissionPeriod', 'admissionPeriodProgram.program'])
                ->first();
        }

        if ($activePeriod !== null) {
            return $applicant->registrations()
                ->where('admission_period_id', $activePeriod->id)
                ->with(['admissionPeriod', 'admissionPeriodProgram.program'])
                ->first();
        }

        return $applicant->registrations()
            ->with(['admissionPeriod', 'admissionPeriodProgram.program'])
            ->latest('id')
            ->first();
    }

    public function canEdit(?Registration $registration, ?string $section = null): bool
    {
        if ($registration === null) {
            return AdmissionPeriod::query()
                ->where('is_active', true)
                ->where('status', AdmissionPeriodStatus::ACTIVE)
                ->get()
                ->contains(fn (AdmissionPeriod $period): bool => $period->isOpen());
        }

        $registration->loadMissing('admissionPeriod');
        if ($registration->isSubmitted() && app(RegistrationReviewLeaseService::class)->hasActive($registration)) {
            return false;
        }
        if ($registration->isSubmitted()) {
            // Not memoized: the window can open, expire or be closed between two
            // calls in the same request, and this answer drives UI affordances.
            // A single indexed lookup per section is cheaper than a wrong hint.
            $window = $registration->activeReopenWindow()->first();
            if ($window) {
                return $section === null || $window->permits($section);
            }

            return $registration->registration_number === null && $registration->review_returned_at !== null
                && $registration->pathwayIsOpen() && ($section === null || $section === 'documents');
        }

        return $registration->pathwayIsOpen();
    }

    /**
     * Resolve editability for many sections from ONE read of the lease and window.
     *
     * Presentation only: the returned snapshot is valid for this render. It must
     * not be stored or reused, and authoritative gates (PDF, interview,
     * attendance, scoring, and every write through run()) still call canEdit().
     *
     * @param  array<int, string|null>  $sections
     * @return array<string, bool>
     */
    public function canEditSnapshot(?Registration $registration, array $sections): array
    {
        if ($registration === null) {
            return array_fill_keys(array_map(fn ($s) => $s ?? 'edit', $sections), $this->canEdit(null));
        }

        $leaseHeld = $registration->isSubmitted()
            && app(RegistrationReviewLeaseService::class)->hasActive($registration);
        $window = $registration->isSubmitted() ? $registration->activeReopenWindow()->first() : null;

        $resolve = function (?string $section) use ($registration, $leaseHeld, $window): bool {
            if ($leaseHeld) {
                return false;
            }
            if ($registration->isSubmitted()) {
                if ($window) {
                    return $section === null || $window->permits($section);
                }

                return $registration->registration_number === null && $registration->review_returned_at !== null
                    && $registration->pathwayIsOpen() && ($section === null || $section === 'documents');
            }

            return $registration->pathwayIsOpen();
        };

        $snapshot = [];
        foreach ($sections as $section) {
            $snapshot[$section ?? 'edit'] = $resolve($section);
        }

        return $snapshot;
    }

    public function run(
        Applicant $applicant,
        User $user,
        ?string $ipAddress,
        ?string $userAgent,
        Closure $operation,
        ?Closure $cleanup = null,
        ?string $section = null,
        ?int $expectedDataRevision = null,
        ?int $expectedRegistrationId = null
    ): mixed {
        if ($applicant->user_id !== $user->id) {
            throw (new ModelNotFoundException)->setModel(Applicant::class, [$applicant->id]);
        }

        $result = null;
        $candidate = $this->registrationForApplicant($applicant);
        if ($expectedRegistrationId !== null && $expectedRegistrationId !== 0 && $candidate?->id !== $expectedRegistrationId) {
            throw ValidationException::withMessages(['registration' => 'Pendaftaran berubah. Muat ulang formulir.']);
        }

        try {
            return DB::transaction(function () use (
                $applicant,
                $candidate,
                $user,
                $ipAddress,
                $userAgent,
                $operation,
                $section,
                $expectedDataRevision,
                $expectedRegistrationId,
                &$result
            ): mixed {

                if ($candidate === null) {
                    $period = AdmissionPeriod::query()
                        ->where('is_active', true)
                        ->where('status', AdmissionPeriodStatus::ACTIVE)
                        ->lockForUpdate()
                        ->first();

                    if ($period?->isOpen()) {
                        Applicant::query()->lockForUpdate()->findOrFail($applicant->id);
                        if ($applicant->registrations()->where('admission_period_id', $period->id)->lockForUpdate()->first()) {
                            throw ValidationException::withMessages(['registration' => 'Pendaftaran berubah. Muat ulang formulir.']);
                        }
                        $result = $operation(null);

                        return $result;
                    }

                    throw ValidationException::withMessages([
                        'registration' => 'Perubahan data hanya dapat dilakukan selama periode pendaftaran dibuka.',
                    ]);
                }

                $period = AdmissionPeriod::query()
                    ->whereKey($candidate->admission_period_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $registration = Registration::query()
                    ->whereKey($candidate->id)
                    ->where('applicant_id', $applicant->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($registration->isSubmitted() && app(RegistrationReviewLeaseService::class)->hasActive($registration)) {
                    throw ValidationException::withMessages(['registration' => 'Pendaftaran sedang diperiksa petugas.']);
                }
                $reopenWindow = $registration->activeReopenWindow()->lockForUpdate()->first();
                if ($registration->isSubmitted()) {
                    if ($section === null || ! in_array($section, RegistrationReopenWindow::SECTIONS, true)
                        || $expectedRegistrationId !== $registration->id
                        || $expectedDataRevision === null || $expectedDataRevision !== $registration->data_revision
                        || ($reopenWindow && ! $reopenWindow->permits($section))
                        || (! $reopenWindow && ! ($section === 'documents' && $registration->registration_number === null
                            && $registration->review_returned_at !== null && $registration->pathwayIsOpen($period)))) {
                        throw ValidationException::withMessages(['registration' => 'Bagian tidak dibuka untuk koreksi atau versi berubah. Muat ulang formulir.']);
                    }
                } elseif (! $registration->pathwayIsOpen($period)
                    && ($registration->pathway !== 'umum' || $period->isOpenForPathway('prestasi'))) {
                    throw ValidationException::withMessages(['registration' => 'Perubahan data hanya dapat dilakukan selama periode terbuka.']);
                }

                Applicant::query()->lockForUpdate()->findOrFail($applicant->id);
                $before = $this->snapshot($applicant, $registration);

                $result = $operation($registration);

                $registration->refresh();
                $changedFields = $this->changedFields(
                    $before,
                    $this->snapshot($applicant, $registration),
                );

                if ($registration->isSubmitted()) {
                    // A permitted section must not become a route to write unrelated data.
                    foreach ($changedFields as $field) {
                        $fieldSection = explode('.', $field)[0];
                        if ($fieldSection === 'contacts') {
                            $fieldSection = 'parents';
                        }
                        // Biodata and education share the existing NISN availability flag.
                        if ($field === 'education.nisn_unavailable' && $section === 'biodata') {
                            $fieldSection = 'biodata';
                        }
                        if ($fieldSection !== $section) {
                            throw ValidationException::withMessages(['registration' => 'Perubahan melampaui bagian yang dibuka.']);
                        }
                    }
                }
                if ($changedFields !== []) {
                    $fromRevision = (int) $registration->data_revision;
                    $toRevision = $fromRevision + 1;
                    $previousVerification = $registration->verified_at?->toDateTimeString();
                    $previousVerifier = $registration->verified_by;
                    $registration->data_revision = $toRevision;
                    if ($registration->isSubmitted()) {
                        $registration->verified_at = null;
                        $registration->verified_by = null;
                    }
                    $registration->save();
                    $invalidatedDocuments = $registration->isSubmitted()
                        ? $this->invalidateAffectedDocuments($registration, $user, $changedFields) : [];

                    $registration->logs()->create([
                        'user_id' => $user->id,
                        'action' => $registration->isSubmitted() ? 'updated_after_submission' : 'updated_draft',
                        'from_revision' => $fromRevision,
                        'to_revision' => $toRevision,
                        'changes' => ['fields' => $changedFields] + ($invalidatedDocuments !== [] ? ['invalidated_document_ids' => $invalidatedDocuments] : []) + ($previousVerification !== null ? [
                            'invalidated_verified_at' => $previousVerification,
                            'invalidated_verified_by' => $previousVerifier,
                        ] : []),
                        'ip_address' => $ipAddress,
                        'user_agent' => $userAgent,
                        'created_at' => now(),
                    ]);
                }

                return $result;
            });
        } catch (Throwable $exception) {
            if ($result !== null && $cleanup !== null) {
                try {
                    $cleanup($result);
                } catch (Throwable $cleanupFailure) {
                    report($cleanupFailure);

                    throw new RuntimeException(
                        'Perubahan data gagal dan berkas baru tidak dapat dibersihkan.',
                        previous: $exception,
                    );
                }
            }

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Applicant $applicant, Registration $registration): array
    {
        $applicant = Applicant::query()
            ->with(['address', 'guardians', 'education'])
            ->findOrFail($applicant->id);

        $snapshot = [];
        foreach ([
            'full_name',
            'gender',
            'birth_place',
            'birth_date',
            'nisn',
            'child_order',
            'siblings_count',
            'height_cm',
            'weight_kg',
            'family_status',
            'family_card_number',
            'nisn_unavailable_reason',
            'religion',
            'hobby',
            'hobby_other',
            'aspiration',
            'aspiration_other',
            'residence_status',
            'travel_time',
            'transportation',
            'social_assistance_number',
        ] as $field) {
            $snapshot['biodata.'.$field] = $this->normalize($applicant->{$field});
        }

        foreach (['responsibility', 'primary_contact', 'alternative_contact'] as $field) {
            $snapshot['contacts.'.$field] = $this->normalize($applicant->{$field});
        }

        foreach ([
            'address_line',
            'rt',
            'rw',
            'kelurahan',
            'kecamatan',
            'city',
            'province',
            'postal_code',
            'distance_to_school_km',
            'latitude',
            'longitude',
            'province_code',
            'city_code',
            'district_code',
            'village_code',
        ] as $field) {
            $snapshot['address.'.$field] = $this->normalize($applicant->address?->{$field});
        }

        foreach ($applicant->guardians as $guardian) {
            $relationship = $this->normalize($guardian->relationship_type);

            foreach ([
                'name',
                'nik',
                'birth_place',
                'birth_date',
                'education',
                'occupation',
                'monthly_income',
                'phone',
                'is_alive',
                'status_label',
                'residence',
                'address_line',
                'rt',
                'rw',
                'province',
                'city',
                'kecamatan',
                'kelurahan',
                'postal_code',
                'residence_status',
                'province_code',
                'city_code',
                'district_code',
                'village_code',
            ] as $field) {
                $snapshot['parents.'.$relationship.'.'.$field] = $this->normalize($guardian->{$field});
            }
        }

        foreach (['education_level', 'school_name', 'npsn', 'city', 'nisn_unavailable'] as $field) {
            $snapshot['education.'.$field] = $this->normalize($applicant->education?->{$field});
        }

        $snapshot['program.admission_period_program_id'] = $registration->admission_period_program_id;
        $snapshot['documents.recommendation_source'] = $registration->recommendation_source;
        $snapshot['documents'] = $registration->documents()
            ->orderBy('document_requirement_id')
            ->get(['document_requirement_id', 'file_hash', 'verification_status'])
            ->map(fn ($document): array => [
                $document->document_requirement_id,
                $document->file_hash,
                $document->verification_status?->value,
            ])
            ->all();

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    private function changedFields(array $before, array $after): array
    {
        $fields = array_unique([...array_keys($before), ...array_keys($after)]);
        $changed = [];

        foreach ($fields as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /** Existing standard requirement codes only; custom requirement mapping needs explicit policy. */
    private function invalidateAffectedDocuments(Registration $registration, User $actor, array $changedFields): array
    {
        $codes = [];
        foreach ($changedFields as $field) {
            if (in_array($field, ['biodata.full_name', 'biodata.gender', 'biodata.birth_place', 'biodata.birth_date'], true)) {
                $codes = [...$codes, 'KK', 'AKTA', 'NISN'];
            } elseif (in_array($field, ['biodata.family_card_number', 'biodata.family_status', 'biodata.child_order', 'biodata.siblings_count'], true)
                || str_starts_with($field, 'address.') || str_starts_with($field, 'parents.')) {
                $codes[] = 'KK';
            } elseif (in_array($field, ['biodata.nisn', 'biodata.nisn_unavailable_reason', 'education.nisn_unavailable'], true)) {
                $codes[] = 'NISN';
            } elseif (str_starts_with($field, 'education.')) {
                $codes = [...$codes, 'SURAT_AKTIF_TK', 'NISN'];
            }
        }
        if ($codes === []) {
            return [];
        }
        $requirements = app(DocumentRequirementService::class)->forRegistration($registration)
            ->filter(fn ($requirement) => in_array(strtoupper(trim($requirement->code)), $codes, true))->modelKeys();
        $invalidated = [];
        foreach ($registration->documents()->whereIn('document_requirement_id', $requirements)
            ->where('verification_status', DocumentVerificationStatus::APPROVED->value)->lockForUpdate()->get() as $document) {
            $document->verificationHistory()->create([
                'actor_id' => $actor->id, 'from_status' => DocumentVerificationStatus::APPROVED,
                'to_status' => DocumentVerificationStatus::PENDING,
                'reason' => 'Data terkait berubah melalui akses koreksi.', 'created_at' => now(),
            ]);
            $document->forceFill(['verification_status' => DocumentVerificationStatus::PENDING,
                'verified_at' => null, 'verified_by' => null, 'verification_reason' => null])->save();
            $invalidated[] = $document->id;
        }

        return $invalidated;
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value;
    }
}
