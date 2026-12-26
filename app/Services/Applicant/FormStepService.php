<?php

declare(strict_types=1);

namespace App\Services\Applicant;

use App\Models\Applicant;
use App\Services\Registration\RegistrationEditService;

/**
 * Bilah langkah dan petunjuk di bagian atas halaman formulir wali murid.
 *
 * Kelas ini hanya membaca. Tanda selesai mengikuti syarat kirim yang sama
 * dengan beranda, bukan urutan halaman yang pernah dibuka.
 *
 * @phpstan-type FormStep array{number: int, label: string, url: string, status: 'done'|'current'|'missing'|'todo'}
 */
class FormStepService
{
    /** Urutan halaman: nama pendek, rute, dan yang perlu disiapkan sebelum mengisi. */
    private const STEPS = [
        1 => ['Data anak', 'applicant.biodata.edit', 'Kartu Keluarga dan akta kelahiran anak'],
        2 => ['Alamat', 'applicant.address.edit', 'Kartu Keluarga, lalu tunjuk letak rumah di peta'],
        3 => ['Orang tua', 'applicant.parents.edit', 'KTP ayah, KTP ibu, dan nomor HP yang aktif'],
        4 => ['Sekolah asal', 'applicant.education.edit', 'Nama TK, RA, atau PAUD dan NPSN-nya'],
        5 => ['Program', 'applicant.program.edit', 'Cukup pilih satu program'],
        6 => ['Berkas', 'applicant.documents.index', 'Foto atau PDF berkas yang jelas terbaca'],
        7 => ['Periksa dan kirim', 'applicant.registration.review', 'Baca ulang semua isian sebelum dikirim'],
    ];

    public function __construct(
        protected ApplicantProfileService $profileService,
        protected RegistrationEditService $registrationEditService
    ) {}

    /**
     * @return array{
     *     steps: list<FormStep>,
     *     current: FormStep,
     *     done: int,
     *     prepare: string,
     *     next: FormStep|null,
     *     pending: FormStep|null,
     *     behind: list<FormStep>,
     *     submitted: bool
     * }
     */
    public function build(Applicant $applicant, int $currentStep): array
    {
        $registration = $this->registrationEditService->registrationForApplicant($applicant);
        $completion = $this->profileService->getCompletionSummary($applicant, $registration?->admissionPeriod, $registration);
        $isSubmitted = (bool) $registration?->isSubmitted();

        $isDone = [
            1 => (bool) $completion['biodata']['is_complete'],
            2 => (bool) $completion['address']['is_complete'],
            3 => $completion['father']['is_complete'] && $completion['mother']['is_complete']
                && $completion['guardian']['is_complete'] && $completion['contacts']['is_complete'],
            4 => (bool) $completion['education']['is_complete'],
            5 => (bool) $completion['program']['is_complete'],
            6 => (bool) $completion['documents']['is_complete'],
            7 => $isSubmitted,
        ];

        $steps = [];
        foreach (self::STEPS as $number => [$label, $route]) {
            $steps[] = [
                'number' => $number,
                'label' => $label,
                'url' => route($route),
                'status' => match (true) {
                    $number === $currentStep => 'current',
                    $isDone[$number] => 'done',
                    $number < $currentStep => 'missing',
                    default => 'todo',
                },
            ];
        }

        return [
            'steps' => $steps,
            'current' => $steps[$currentStep - 1],
            'done' => count(array_filter($isDone)),
            'prepare' => self::STEPS[$currentStep][2],
            // Tombol simpan selalu membuka halaman berikutnya; bila halaman itu sudah lengkap, yang masih kurang ikut disebut.
            'next' => $steps[$currentStep] ?? null,
            'pending' => collect($steps)->first(
                fn (array $step): bool => $step['number'] > $currentStep + 1 && $step['number'] < 7 && ! $isDone[$step['number']],
            ),
            'behind' => array_values(array_filter($steps, fn (array $step): bool => $step['status'] === 'missing')),
            'submitted' => $isSubmitted,
        ];
    }
}
