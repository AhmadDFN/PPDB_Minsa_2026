<?php

declare(strict_types=1);

namespace App\Services\Applicant;

use App\Enums\AdmissionPeriodStatus;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Registration;
use App\Services\Document\DocumentCompletenessService;
use App\Services\Registration\RegistrationReadinessService;
use Carbon\Carbon;

class ApplicantProfileService
{
    public function __construct(
        protected DocumentCompletenessService $documentCompletenessService,
        protected RegistrationReadinessService $readinessService
    ) {}

    /**
     * Retrieve current active admission period.
     */
    public function getActiveAdmissionPeriod(?Applicant $applicant = null): ?AdmissionPeriod
    {
        return AdmissionPeriod::query()
            ->where('status', AdmissionPeriodStatus::ACTIVE)
            ->where('is_active', true)
            ->with(['periodPrograms.program', 'programs'])
            ->get()
            ->first(function (AdmissionPeriod $period) use ($applicant): bool {
                $pathway = $applicant?->registrations()->where('admission_period_id', $period->id)->value('pathway') ?? 'umum';

                return $period->isOpenForPathway($pathway);
            });
    }

    /**
     * Calculate dynamic age of an applicant against the admission period's age reference date.
     * Age is NEVER persisted permanently in the database.
     *
     * @return array{years: int, months: int, days: int, formatted: string, reference_date: ?string}
     */
    public function calculateAge(Applicant $applicant, ?AdmissionPeriod $period = null): array
    {
        $targetPeriod = $period ?? $this->getActiveAdmissionPeriod($applicant);
        $refDate = $targetPeriod?->age_reference_date ?? Carbon::now();

        $calc = $applicant->calculateAgeAt($refDate);
        $calc['reference_date'] = $refDate->locale('id')->translatedFormat('d F Y');

        return $calc;
    }

    /**
     * Calculate comprehensive profile completion summary dynamically based on saved data.
     *
     * @return array{
     *     biodata: array{status: string, label: string, is_complete: bool},
     *     address: array{status: string, label: string, is_complete: bool},
     *     father: array{status: string, label: string, is_complete: bool},
     *     mother: array{status: string, label: string, is_complete: bool},
     *     guardian: array{status: string, label: string, is_complete: bool, has_guardian: bool},
     *     education: array{status: string, label: string, is_complete: bool},
     *     program: array{status: string, label: string, is_complete: bool, selected_program: ?string},
     *     documents: array{required_count: int, uploaded_count: int, missing: list<string>, percentage: int, is_complete: bool},
     *     overall_percentage: int,
     *     is_all_complete: bool,
     *     registration: ?Registration
     * }
     */
    public function getCompletionSummary(Applicant $applicant, ?AdmissionPeriod $period = null, ?Registration $registrationIn = null): array
    {
        $applicant->loadMissing(['address', 'guardians', 'education']);

        $activePeriod = $period ?? $this->getActiveAdmissionPeriod($applicant);
        $registration = null;

        if ($activePeriod) {
            // Reuse the caller's registration when it belongs to the same period:
            // re-querying produced a second instance that lazy-loaded the same
            // admission period program all over again.
            $registration = $registrationIn;
            if ($registration === null || $registration->admission_period_id !== $activePeriod->id) {
                $registration = Registration::query()
                    ->where('applicant_id', $applicant->id)
                    ->where('admission_period_id', $activePeriod->id)
                    ->with(['admissionPeriodProgram.program'])
                    ->first();
            }
        }

        $missing = $this->readinessService->profileMissing($applicant, $registration);
        // Reuse the period already resolved by the caller when it is the same row.
        if ($period !== null && $activePeriod?->id === $period->id) {
            $activePeriod = $period;
        }
        $hasBasicBio = filled($applicant->full_name) && filled($applicant->gender)
            && filled($applicant->birth_place) && filled($applicant->birth_date);
        $biodataStatus = $this->completionStatus($missing['biodata'] === [], $hasBasicBio);
        $addressStatus = $this->completionStatus($missing['address'] === [], $applicant->address !== null);
        $fatherStatus = $this->completionStatus($missing['father'] === [], $applicant->father !== null);
        $motherStatus = $this->completionStatus($missing['mother'] === [], $applicant->mother !== null);
        $educationStatus = $this->completionStatus($missing['education'] === [], $applicant->education !== null);
        $contactStatus = $this->completionStatus($missing['contacts'] === [], filled($applicant->primary_contact));
        $hasGuardian = $applicant->guardian !== null;
        $guardianStatus = $hasGuardian
            ? $this->completionStatus($missing['guardian'] === [], true)
            : ['status' => 'tidak_diisi', 'label' => 'Tidak Diisi (Opsional)', 'is_complete' => true];
        $guardianStatus['has_guardian'] = $hasGuardian;

        // 7. Program Selection Status
        $hasProgram = $registration && $registration->admission_period_program_id !== null;
        $selectedProgramName = $registration?->admissionPeriodProgram?->program?->name;
        $programStatus = [
            'status' => $hasProgram ? 'lengkap' : 'belum_dipilih',
            'label' => $hasProgram ? "Dipilih ({$selectedProgramName})" : 'Belum Dipilih',
            'is_complete' => (bool) $hasProgram,
            'selected_program' => $selectedProgramName,
        ];

        $documentStatus = $this->documentCompletenessService->summarize($registration);

        // Calculate overall progress across profile, program, and required documents.
        $mandatoryItems = [
            $biodataStatus['is_complete'],
            $addressStatus['is_complete'],
            $fatherStatus['is_complete'],
            $motherStatus['is_complete'],
            $educationStatus['is_complete'],
            $programStatus['is_complete'],
            $documentStatus['is_complete'],
        ];

        if ($registration?->family_contact_required || $missing['contacts'] !== []) {
            $mandatoryItems[] = $contactStatus['is_complete'];
        }

        if ($hasGuardian) {
            $mandatoryItems[] = $guardianStatus['is_complete'];
        }

        $completedCount = count(array_filter($mandatoryItems));
        $totalMandatory = count($mandatoryItems);
        $percentage = (int) round(($completedCount / $totalMandatory) * 100);

        return [
            'biodata' => $biodataStatus,
            'address' => $addressStatus,
            'father' => $fatherStatus,
            'mother' => $motherStatus,
            'guardian' => $guardianStatus,
            'contacts' => $contactStatus,
            'education' => $educationStatus,
            'program' => $programStatus,
            'documents' => $documentStatus,
            'overall_percentage' => $percentage,
            'is_all_complete' => $completedCount === $totalMandatory,
            'registration' => $registration,
        ];
    }

    /** @return array{status: string, label: string, is_complete: bool} */
    private function completionStatus(bool $complete, bool $started): array
    {
        return [
            'status' => $complete ? 'lengkap' : ($started ? 'belum_lengkap' : 'belum_diisi'),
            'label' => $complete ? 'Lengkap' : ($started ? 'Belum Lengkap' : 'Belum Diisi'),
            'is_complete' => $complete,
        ];
    }
}
