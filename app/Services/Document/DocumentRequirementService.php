<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

class DocumentRequirementService
{
    public const CERTIFICATE_CODE = 'PIAGAM_PRESTASI';

    public const RECOMMENDATION_CODE = 'SURAT_REKOMENDASI_PRESTASI';

    public const RECOMMENDATION_SOURCES = ['tk_ra_paud_asal', 'min_1_kota_madiun'];

    /** @var array<string, Collection<int, DocumentRequirement>> Request-scoped memo. */
    private array $requirementsByRegistration = [];

    public function recommendationRequirement(Registration $registration): ?DocumentRequirement
    {
        if ($registration->pathway !== 'prestasi') {
            return null;
        }

        // Deliberately NOT memoized across calls. An earlier period-keyed memo
        // served a stale answer when configuration changed within one request
        // (admin edits, or a gate evaluated before the row existed), which broke
        // fail-closed behaviour. One indexed query per call is the safe trade:
        // configuration integrity outranks a single saved query.
        $rows = $this->periodRequirementsWithCode($registration, self::RECOMMENDATION_CODE);

        // Exactly one configuration, global scope, and required. Ambiguous or
        // partial configuration is never treated as "no requirement".
        $row = $rows->first();

        return $rows->count() === 1 && $row->program_id === null && $row->is_required ? $row : null;
    }

    /** Missing or ambiguous configuration is never equivalent to no requirement. */
    public function recommendationIssues(Registration $registration, bool $requireApproved = false): array
    {
        if ($registration->pathway !== 'prestasi') {
            return [];
        }

        $requirement = $this->recommendationRequirement($registration);
        if (! $requirement) {
            return ['Persyaratan surat rekomendasi Jalur Undangan belum dikonfigurasi dengan benar'];
        }

        $issues = [];
        $certificate = $this->certificateRequirement($registration);
        if (! $certificate) {
            $issues[] = 'Persyaratan piagam Jalur Undangan belum dikonfigurasi dengan benar';
        } elseif ($requireApproved) {
            $document = $registration->documentRows()->where('document_requirement_id', $certificate->id)
                ->where('verification_status', DocumentVerificationStatus::APPROVED)->first();
            if (! $document || ! $document->file_path || ! Storage::disk((string) config('ppdb.documents.disk'))->exists($document->file_path)) {
                $issues[] = 'Piagam atau sertifikat belum tersedia dan disetujui';
            }
        }
        if (! in_array($registration->recommendation_source, self::RECOMMENDATION_SOURCES, true)) {
            $issues[] = 'Sumber surat rekomendasi Jalur Undangan belum valid';
        }

        if ($requireApproved) {
            $document = $registration->documentRows()->where('document_requirement_id', $requirement->id)
                ->where('verification_status', DocumentVerificationStatus::APPROVED)->first();
            if (! $document || ! $document->file_path || ! Storage::disk((string) config('ppdb.documents.disk'))->exists($document->file_path)) {
                $issues[] = 'Surat rekomendasi belum tersedia dan disetujui';
            }
        }

        return $issues;
    }

    private function certificateRequirement(Registration $registration): ?DocumentRequirement
    {
        if ($registration->pathway !== 'prestasi') {
            return null;
        }

        $rows = $this->periodRequirementsWithCode($registration, self::CERTIFICATE_CODE);
        $row = $rows->first();

        return $rows->count() === 1 && $row->program_id === null && $row->is_required ? $row : null;
    }

    /** @return Collection<int, DocumentRequirement> */
    private function periodRequirementsWithCode(Registration $registration, string $code): Collection
    {
        if ($registration->readsPreloadedRelations) {
            return $registration->admissionPeriod->documentRequirements
                ->filter(fn (DocumentRequirement $requirement): bool => strtoupper(trim($requirement->code)) === $code)
                ->sortBy('id')->values();
        }

        return DocumentRequirement::query()
            ->where('admission_period_id', (int) $registration->admission_period_id)
            ->whereRaw('UPPER(TRIM(code)) = ?', [$code])
            ->orderBy('id')
            ->get();
    }

    public function hasAllRequiredApproved(Registration $registration): bool
    {
        return $this->recommendationIssues($registration, true) === []
            && $this->unapprovedRequiredForRegistration($registration)->isEmpty();
    }

    public function activeRegistrationFor(Applicant $applicant): ?Registration
    {
        $period = AdmissionPeriod::query()
            ->where('status', AdmissionPeriodStatus::ACTIVE)
            ->where('is_active', true)
            ->first();

        if (! $period) {
            return null;
        }

        return $applicant->registrations()
            ->where('admission_period_id', $period->id)
            ->with('admissionPeriodProgram.program')
            ->first();
    }

    /**
     * @return Collection<int, DocumentRequirement>
     */
    public function forRegistration(Registration $registration): Collection
    {
        $registration->loadMissing('admissionPeriodProgram');
        $registration->loadMissing('applicant');
        // Memoized per registration id + program + NISN exception: the
        // dashboard asks for the same set several times per request.
        $cacheKey = implode(':', [
            $registration->id,
            (string) $registration->admission_period_id,
            (string) $registration->admission_period_program_id,
            (string) $registration->pathway,
            (string) $registration->recommendation_source,
            $registration->applicant?->nisn_unavailable_reason ? 'no-nisn' : 'nisn',
        ]);
        if (isset($this->requirementsByRegistration[$cacheKey])) {
            return $this->requirementsByRegistration[$cacheKey];
        }

        $programId = $registration->admissionPeriodProgram?->program_id;

        $requirements = $registration->readsPreloadedRelations
            ? $registration->admissionPeriod->documentRequirements
                ->filter(fn (DocumentRequirement $requirement): bool => $requirement->program_id === null || $requirement->program_id === $programId)
                ->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values()
            : DocumentRequirement::query()
                ->where('admission_period_id', $registration->admission_period_id)
                ->where(function ($query) use ($programId): void {
                    $query->whereNull('program_id');

                    if ($programId !== null) {
                        $query->orWhere('program_id', $programId);
                    }
                })
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

        $recommendation = $this->recommendationRequirement($registration);
        $certificate = $this->certificateRequirement($registration);
        $requirements = $requirements->filter(fn (DocumentRequirement $requirement): bool => match (strtoupper(trim($requirement->code))) {
            self::RECOMMENDATION_CODE => $requirement->id === $recommendation?->id,
            self::CERTIFICATE_CODE => $requirement->id === $certificate?->id,
            default => true,
        })->values();

        $registration->loadMissing('applicant');
        if ($registration->applicant?->nisn_unavailable_reason) {
            $requirements = $requirements
                ->reject(fn (DocumentRequirement $requirement): bool => strtoupper($requirement->code) === 'NISN')
                ->values();
        }

        return $this->requirementsByRegistration[$cacheKey] = $requirements;
    }

    /**
     * Effective required requirements for a registration (program-scoped + global,
     * with the NISN exclusion applied). Single source of truth for every gate.
     *
     * @return Collection<int, DocumentRequirement>
     */
    public function requiredForRegistration(Registration $registration): Collection
    {
        return $this->forRegistration($registration)
            ->where('is_required', true)
            ->values();
    }

    /**
     * Required requirements that have no uploaded (existing file) document.
     *
     * @return Collection<int, DocumentRequirement>
     */
    public function missingRequiredUploads(Registration $registration): Collection
    {
        $required = $this->requiredForRegistration($registration);

        if ($required->isEmpty()) {
            return $required;
        }

        $presentIds = $registration->documentRows()
            ->whereIn('document_requirement_id', $required->modelKeys())
            ->filter(fn ($document): bool => $document->file_path !== null && $document->file_path !== '')
            ->pluck('document_requirement_id')
            ->all();

        return $required
            ->reject(fn (DocumentRequirement $requirement): bool => in_array($requirement->id, $presentIds, true))
            ->values();
    }

    /**
     * Required requirements that are not yet APPROVED for this registration.
     *
     * @return Collection<int, DocumentRequirement>
     */
    public function unapprovedRequiredForRegistration(Registration $registration): Collection
    {
        $required = $this->requiredForRegistration($registration);

        if ($required->isEmpty()) {
            return $required;
        }

        $approvedIds = $registration->documentRows()
            ->where('verification_status', DocumentVerificationStatus::APPROVED)
            ->pluck('document_requirement_id')
            ->all();

        return $required
            ->reject(fn (DocumentRequirement $requirement): bool => in_array($requirement->id, $approvedIds, true))
            ->values();
    }

    public function findForRegistrationOrFail(int|string $requirementId, Registration $registration): DocumentRequirement
    {
        $requirement = $this->forRegistration($registration)
            ->firstWhere('id', (int) $requirementId);

        if (! $requirement) {
            throw (new ModelNotFoundException)->setModel(DocumentRequirement::class, [$requirementId]);
        }

        return $requirement;
    }
}
