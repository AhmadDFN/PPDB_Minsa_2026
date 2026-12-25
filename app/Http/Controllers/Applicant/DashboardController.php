<?php

declare(strict_types=1);

namespace App\Http\Controllers\Applicant;

use App\Enums\PdfDocumentType;
use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Services\Applicant\ApplicantHomeService;
use App\Services\Applicant\ApplicantProfileService;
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
     * Display the applicant home: one next step first, then what is still missing.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $applicant = $user->applicant;

        $maskedNik = $user->nik_encrypted ? NikManager::mask($user->getDecryptedNik() ?? '') : '****************';
        $activePeriod = $this->profileService->getActiveAdmissionPeriod();
        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        $completionPeriod = $registration?->admissionPeriod ?? $activePeriod;
        $completion = $this->profileService->getCompletionSummary($applicant, $completionPeriod);
        $age = $this->profileService->calculateAge($applicant, $activePeriod);
        $registration = $completion['registration'] ?? $registration;
        $pdfVersions = $registration?->pdfVersions()
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->get() ?? collect();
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
                : ($version->data_revision !== $registration?->data_revision
                    ? 'outdated'
                    : ($version->version_number === $latestPdfVersionNumbers->get($type)
                        ? 'current'
                        : 'superseded'));

            return [$version->id => $status];
        });

        $canEdit = $this->registrationEditService->canEdit($registration);
        $proofAction = $this->proofAction($registration, $pdfVersions, $pdfVersionStatuses);

        return view('applicant.dashboard', [
            'home' => $this->homeService->build($applicant, $registration, $completion, $canEdit, $proofAction),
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
            'canEdit' => $canEdit,
            'closesAt' => $canEdit && $registration?->isSubmitted() !== true ? $completionPeriod?->end_date : null,
            'canEditProgram' => ($activePeriod?->isOpen() ?? false)
                && ($registration === null || $registration->isDraft()),
        ]);
    }

    /**
     * Tombol bukti yang berlaku: bukti pengiriman sebelum disahkan, bukti
     * pendaftaran bernomor sesudahnya. Dibuat ulang bila datanya berubah.
     *
     * @param  Collection<int, mixed>  $pdfVersions
     * @param  Collection<int, string>  $statuses
     * @return array{label: string, url: string, method: 'GET'|'POST'}|null
     */
    private function proofAction(?Registration $registration, Collection $pdfVersions, Collection $statuses): ?array
    {
        if (! $registration?->isSubmitted()) {
            return null;
        }

        [$type, $name, $route] = $registration->registration_number !== null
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
