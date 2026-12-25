<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Enums\PdfDocumentType;
use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Services\Applicant\ApplicantHomeService;
use App\Services\Applicant\ApplicantProfileService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationEditService;
use App\Support\NikManager;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected ApplicantProfileService $profileService,
        protected RegistrationEditService $registrationEditService,
        protected ApplicantHomeService $homeService
    ) {}

    /**
     * One-pass read snapshot for presentation.
     *
     * canEdit() is intentionally uncached (it must never serve a stale lease or
     * window), and the dashboard asks for eight sections. Reading the two inputs
     * once here keeps the page inside its query budget WITHOUT caching anything:
     * the snapshot lives for this render only, and every authoritative gate
     * (PDF, interview, attendance, scoring, writes) still calls canEdit() itself.
     *
     * @return array<string, bool>
     */
    private function editSnapshot(?Registration $registration): array
    {
        return $this->registrationEditService->canEditSnapshot(
            $registration,
            [null, 'biodata', 'address', 'parents', 'education', 'documents', 'program'],
        );
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $applicant = $user->applicant;

        $maskedNik = $user->nik_encrypted ? NikManager::mask($user->getDecryptedNik() ?? '') : '****************';
        $activePeriod = $this->profileService->getActiveAdmissionPeriod($applicant);
        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        $completionPeriod = $registration?->admissionPeriod ?? $activePeriod;
        $completion = $this->profileService->getCompletionSummary($applicant, $completionPeriod, $registration);
        $age = $this->profileService->calculateAge($applicant, $completionPeriod);
        $registration = $completion['registration'] ?? $registration;
        $schedule = app(InterviewScheduleService::class);
        // Explicit read snapshot: publishedSchedule() is not memoized (its answer
        // depends on mutable state), so fetch it once and derive the boolean from
        // the same snapshot instead of querying again inside allRequiredPublished().
        $scheduleSummary = $registration ? $schedule->publishedSchedule($registration) : ['common' => null, 'psychology' => null];
        $scheduleReady = $registration !== null && $schedule->requiredPublishedFrom($registration, $scheduleSummary);
        $pdfVersions = $registration?->pdfVersions()
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->get() ?? collect();
        $editSnapshot = $this->editSnapshot($registration);
        $latestPdfVersionNumbers = $pdfVersions
            ->groupBy(fn ($version): string => $version->document_type->value)
            ->map(fn ($versions): int => (int) $versions->max('version_number'));
        $pdfVersionStatuses = $pdfVersions->mapWithKeys(function ($version) use (
            $registration,
            $latestPdfVersionNumbers
        ): array {
            $type = $version->document_type->value;
            $status = $type === PdfDocumentType::DRAFT->value && $registration?->isSubmitted()
                ? 'archived'
                : ($version->isOutdated()
                    ? 'outdated'
                    : ($version->version_number === $latestPdfVersionNumbers->get($type)
                        ? 'current'
                        : 'superseded'));

            return [$version->id => $status];
        });

        $isSubmitted = (bool) $registration?->isSubmitted();
        $proofAction = $this->proofAction($registration, $pdfVersions, $pdfVersionStatuses, $scheduleReady);

        return view('applicant.dashboard', [
            'home' => $this->homeService->build(
                $applicant,
                $registration,
                $completion,
                $editSnapshot,
                [...$scheduleSummary, 'ready' => $scheduleReady],
                $proofAction,
            ),
            'proofAction' => $proofAction,
            'user' => $user,
            'applicant' => $applicant,
            'documents' => $completion['documents'],
            'nikDisplay' => NikManager::readableMask($maskedNik),
            'phoneDisplay' => PhoneNumber::readable($user->phone),
            'age' => $age,
            'registration' => $registration,
            'pdfVersions' => $pdfVersions,
            'pdfVersionStatuses' => $pdfVersionStatuses,
            'canEdit' => $editSnapshot['edit'],
            'closesAt' => $editSnapshot['edit'] && ! $isSubmitted
                ? ($registration?->pathway === 'prestasi' ? $completionPeriod?->prestasi_end_date : $completionPeriod?->end_date)
                : null,
            'scheduleSlots' => $this->homeService->publishedSlots($scheduleSummary),
            'scheduleReady' => $scheduleReady,
            'scheduleRevision' => (int) ($registration?->schedule_revision ?? 0),
            'rescheduleOptions' => $registration ? $schedule->applicantOptions($registration) : [],
            'pendingReschedules' => $registration ? $schedule->pendingRequests($registration) : [],
        ]);
    }

    /**
     * Tombol bukti yang berlaku: bukti pengiriman sebelum disahkan, bukti
     * pendaftaran bernomor sesudah semua jadwal wajib terbit. Dibuat ulang bila
     * datanya berubah.
     *
     * @param  Collection<int, mixed>  $pdfVersions
     * @param  Collection<int, string>  $statuses
     * @return array{label: string, url: string, method: 'GET'|'POST'}|null
     */
    private function proofAction(
        ?Registration $registration,
        Collection $pdfVersions,
        Collection $statuses,
        bool $scheduleReady
    ): ?array {
        if (! $registration?->isSubmitted()) {
            return null;
        }

        $isNumbered = $registration->registration_number !== null;

        if ($isNumbered && ! $scheduleReady) {
            return null;
        }

        [$type, $name, $route] = $isNumbered
            ? [PdfDocumentType::FINAL, 'bukti pendaftaran', 'applicant.registration.pdf.final']
            : [PdfDocumentType::SUBMISSION_RECEIPT, 'bukti pengiriman', 'applicant.registration.pdf.submission-receipt'];

        $latest = $pdfVersions->first(fn ($version): bool => $version->document_type === $type);

        if ($latest !== null && $statuses->get($latest->id) === 'current') {
            return [
                'label' => 'Unduh '.$name,
                'url' => route('applicant.registration.pdf.download', $latest),
                'method' => 'GET',
            ];
        }

        return [
            'label' => ($latest === null ? 'Buat ' : 'Perbarui ').$name,
            'url' => route($route),
            'method' => 'POST',
        ];
    }
}
