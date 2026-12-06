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

class DocumentRequirementService
{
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
        $programId = $registration->admissionPeriodProgram?->program_id;

        $requirements = DocumentRequirement::query()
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

        $registration->loadMissing('applicant');
        if ($registration->applicant?->nisn_unavailable_reason) {
            $requirements = $requirements
                ->reject(fn (DocumentRequirement $requirement): bool => strtoupper($requirement->code) === 'NISN')
                ->values();
        }

        return $requirements;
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

        $presentIds = $registration->documents()
            ->whereIn('document_requirement_id', $required->modelKeys())
            ->get()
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

        $approvedIds = $registration->documents()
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
