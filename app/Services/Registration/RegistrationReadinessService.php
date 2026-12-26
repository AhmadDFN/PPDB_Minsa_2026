<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\AdmissionPeriodStatus;
use App\Enums\GuardianRelationship;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\ApplicantGuardian;
use App\Models\Registration;
use App\Services\Applicant\FamilyContactService;
use App\Services\Document\DocumentCompletenessService;

class RegistrationReadinessService
{
    public function __construct(
        private DocumentCompletenessService $documentCompletenessService
    ) {}

    /**
     * @return array{
     *     is_complete: bool,
     *     can_submit_after_consent: bool,
     *     sections: array<string, array{label: string, is_complete: bool, missing: list<string>}>,
     *     missing_documents: list<string>,
     *     blocking_messages: list<string>
     * }
     */
    public function assess(
        Applicant $applicant,
        ?Registration $registration,
        bool $consentAccepted = false,
        bool $forPdf = false,
        bool $authorizedReopen = false
    ): array {
        $profile = $this->profileMissing($applicant, $registration,
            forSubmission: ! $forPdf && ($consentAccepted || ($registration?->needsResubmission() ?? false)));

        $period = $registration?->admissionPeriod;
        if ($registration === null) {
            $period = AdmissionPeriod::query()
                ->where('is_active', true)
                ->where('status', AdmissionPeriodStatus::ACTIVE)
                ->first();
        }

        $periodMissing = [];
        if ($registration !== null && $registration->applicant_id !== $applicant->id) {
            $periodMissing[] = 'Pendaftaran tidak terikat pada akun ini';
        } elseif ($period === null || (! $forPdf && ! $authorizedReopen && ! ($registration?->pathwayIsOpen($period) ?? $period->isOpen()))) {
            $periodMissing[] = 'Periode pendaftaran tidak sedang dibuka';
        }

        $programMissing = [];
        $periodProgram = $registration?->admissionPeriodProgram;
        $programCode = strtoupper(trim((string) $periodProgram?->program?->code));
        $programCodeIsAllowed = in_array(
            $programCode,
            config('ppdb.registration.program_codes', []),
            true,
        );

        if (
            $registration === null
            || $registration->applicant_id !== $applicant->id
            || $registration->admission_period_program_id === null
        ) {
            $programMissing[] = 'Pilihan program pendaftaran';
        } elseif (
            $periodProgram === null
            || $period === null
            || $periodProgram->admission_period_id !== $period->id
            || (! $forPdf && (! $periodProgram->is_active || ! $periodProgram->program?->is_active))
            || ! $programCodeIsAllowed
        ) {
            $programMissing[] = 'Program tidak tersedia pada periode aktif';
        }

        $documentSummary = $this->documentCompletenessService->summarize($registration);
        $missingDocuments = $documentSummary['missing'];
        $documentsMissing = $missingDocuments;

        if ($documentSummary['required_count'] === 0 && ! $documentSummary['is_complete']) {
            $documentsMissing[] = 'Persyaratan dokumen wajib belum dikonfigurasi';
        }

        $consentConfigured = trim((string) config('ppdb.registration.consent_statement')) !== ''
            && trim((string) config('ppdb.registration.consent_version')) !== '';
        $consentExists = $registration?->consent?->is_agreed === true;
        $consentMissing = $forPdf
            ? ($consentExists ? [] : ['Pernyataan persetujuan historis tidak ditemukan'])
            : (! $consentConfigured
                ? ['Pernyataan persetujuan belum dikonfigurasi oleh madrasah']
                : ($consentAccepted || $consentExists
                    ? []
                    : ['Pernyataan kebenaran data dan nama orang tua/wali']));

        $sections = [
            'biodata' => $this->section('Biodata calon siswa', $profile['biodata']),
            'address' => $this->section('Alamat domisili', $profile['address']),
            'father' => $this->section('Data ayah', $profile['father']),
            'mother' => $this->section('Data ibu', $profile['mother']),
            'guardian' => $this->section('Data wali (opsional)', $profile['guardian']),
            'contacts' => $this->section('Kontak keluarga', $profile['contacts']),
            'education' => $this->section('Pendidikan sebelumnya', $profile['education']),
            'period' => $this->section('Periode pendaftaran', $periodMissing),
            'program' => $this->section('Pilihan program', $programMissing),
            'documents' => $this->section('Dokumen wajib', $documentsMissing),
            'consent' => $this->section('Persetujuan orang tua/wali', $consentMissing),
        ];

        if (! $forPdf && $registration !== null && app(SectionDraftService::class)->pending($registration)) {
            $sections['drafts'] = $this->section('Draf otomatis', ['Pulihkan dan simpan atau buang draf formulir yang tertunda']);
        }

        $blockingMessages = [];
        foreach ($sections as $section) {
            if (! $section['is_complete']) {
                $blockingMessages[] = $section['label'].': '.implode(', ', $section['missing']).'.';
            }
        }

        $canSubmitAfterConsent = collect($sections)
            ->except('consent')
            ->every(fn (array $section): bool => $section['is_complete'])
            && $consentConfigured;

        return [
            'is_complete' => $blockingMessages === [],
            'can_submit_after_consent' => $canSubmitAfterConsent,
            'sections' => $sections,
            'missing_documents' => $missingDocuments,
            'blocking_messages' => $blockingMessages,
        ];
    }

    /**
     * One profile completeness contract for dashboard and submission.
     * Historical submitted records are not retroactively required to have new fields.
     *
     * @return array<string, list<string>>
     */
    public function profileMissing(Applicant $applicant, ?Registration $registration, bool $forSubmission = false): array
    {
        $applicant->loadMissing(['user', 'address', 'guardians', 'education']);
        // father/mother/guardian derive from the already-loaded guardians
        // collection, so they cost no extra query each.
        foreach (['father', 'mother', 'guardian'] as $relation) {
            if (! $applicant->relationLoaded($relation)) {
                $applicant->setRelation($relation, $applicant->guardians->first(
                    fn (ApplicantGuardian $guardian): bool => $guardian->relationship_type === match ($relation) {
                        'father' => GuardianRelationship::FATHER,
                        'mother' => GuardianRelationship::MOTHER,
                        default => GuardianRelationship::GUARDIAN,
                    }
                ));
            }
        }
        $historical = ! $forSubmission && $registration?->isSubmitted() && $registration->submitted_data_revision === null
            && $registration->applicant_id === $applicant->id;

        $biodataMissing = $this->missingFields($applicant, [
            'full_name' => 'Nama lengkap',
            'gender' => 'Jenis kelamin',
            'birth_place' => 'Tempat lahir',
            'birth_date' => 'Tanggal lahir',
            'child_order' => 'Urutan anak',
            'siblings_count' => 'Jumlah saudara',
            'religion' => 'Agama',
            'family_card_number_encrypted' => 'Nomor Kartu Keluarga',
            'hobby' => 'Hobi',
            'aspiration' => 'Cita-cita',
            'residence_status' => 'Status tempat tinggal',
            'travel_time' => 'Waktu tempuh',
            'transportation' => 'Transportasi',
        ]);

        if (! $historical) {
            $biodataMissing = array_merge($biodataMissing, $this->missingFields($applicant, [
                'height_cm' => 'Tinggi badan',
                'weight_kg' => 'Berat badan',
                'family_status' => 'Status dalam keluarga',
            ]));
        }

        if (
            $this->isMissing($applicant->user?->nik_encrypted)
            || $this->isMissing($applicant->user?->nik_lookup_hash)
        ) {
            $biodataMissing[] = 'NIK calon siswa';
        }
        if (! $applicant->nisn_unavailable_reason && $this->isMissing($applicant->nisn)) {
            $biodataMissing[] = 'NISN calon siswa';
        }

        $addressMissing = $this->missingFields($applicant->address, [
            'address_line' => 'Alamat jalan/dusun',
            'kelurahan' => 'Kelurahan/desa',
            'kecamatan' => 'Kecamatan',
            'city' => 'Kota/kabupaten',
            'province' => 'Provinsi',
            'rt' => 'RT',
            'rw' => 'RW',
            'postal_code' => 'Kode pos',
            'distance_to_school_km' => 'Jarak ke madrasah',
        ]);

        $educationMissing = [];
        $education = $applicant->education;

        if ($education === null || $education->education_level === null) {
            $educationMissing[] = 'Jenjang pendidikan sebelumnya';
        } else {
            if ($this->isMissing($education->school_name)) {
                $educationMissing[] = 'Nama sekolah/lembaga asal';
            }
            if ($this->isMissing($education->npsn)) {
                $educationMissing[] = 'NPSN sekolah asal';
            }
        }

        $contactErrors = app(FamilyContactService::class)->errors($applicant, (bool) $registration?->family_contact_required);
        $contactLabels = ['responsibility' => 'Penanggung jawab', 'primary_contact' => 'Kontak utama', 'alternative_contact' => 'Kontak alternatif'];
        $contactMissing = array_map(fn (string $key): string => $contactLabels[$key], array_keys($contactErrors));

        return [
            'contacts' => $contactMissing,
            'biodata' => $biodataMissing,
            'address' => $addressMissing,
            'father' => $this->parentMissing($applicant->father, 'ayah'),
            'mother' => $this->parentMissing($applicant->mother, 'ibu'),
            // Old submitted records were allowed incomplete optional guardian details.
            'guardian' => $applicant->guardian && ! $historical ? $this->parentMissing($applicant->guardian, 'wali') : [],
            'education' => $educationMissing,
        ];
    }

    /** @return list<string> */
    private function parentMissing(?ApplicantGuardian $parent, string $label): array
    {
        if ($parent === null) {
            return ['Status '.$label];
        }

        $status = $parent->status_label ?? ($parent->is_alive ? 'Masih Hidup' : 'Sudah Meninggal');
        if (! in_array($status, ['Masih Hidup', 'Sudah Meninggal', 'Tidak di ketahui'], true)
            || ($status === 'Masih Hidup') !== $parent->is_alive) {
            return ['Status '.$label];
        }

        if ($status !== 'Masih Hidup') {
            return [];
        }

        return $this->missingFields($parent, [
            'name' => 'Nama '.$label,
            'nik' => 'NIK '.$label,
            'education' => 'Pendidikan terakhir '.$label,
            'occupation' => 'Pekerjaan '.$label,
            'monthly_income' => 'Penghasilan '.$label,
            'birth_place' => 'Tempat lahir '.$label,
            'birth_date' => 'Tanggal lahir '.$label,
            'residence' => 'Domisili '.$label,
            'address_line' => 'Alamat '.$label,
            'rt' => 'RT '.$label,
            'rw' => 'RW '.$label,
            'province' => 'Provinsi '.$label,
            'city' => 'Kota/kabupaten '.$label,
            'kecamatan' => 'Kecamatan '.$label,
            'kelurahan' => 'Kelurahan '.$label,
            'postal_code' => 'Kode pos '.$label,
            'residence_status' => 'Status tempat tinggal '.$label,
        ]);
    }

    /**
     * @param  array<string, string>  $fields
     * @return list<string>
     */
    private function missingFields(?object $model, array $fields): array
    {
        $missing = [];

        foreach ($fields as $field => $label) {
            if ($model === null || $this->isMissing($model->{$field} ?? null)) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    private function isMissing(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /**
     * @param  list<string>  $missing
     * @return array{label: string, is_complete: bool, missing: list<string>}
     */
    private function section(string $label, array $missing): array
    {
        return [
            'label' => $label,
            'is_complete' => $missing === [],
            'missing' => $missing,
        ];
    }
}
