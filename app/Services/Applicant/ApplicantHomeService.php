<?php

declare(strict_types=1);

namespace App\Services\Applicant;

use App\Enums\DocumentVerificationStatus;
use App\Enums\PreviousEducationLevel;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\InterviewStage;
use App\Models\Registration;
use App\Services\Document\DocumentRequirementService;
use App\Services\Registration\SectionDraftService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Menentukan satu langkah berikutnya yang ditampilkan di beranda wali murid.
 *
 * Kelas ini hanya membaca. Aturan boleh-tidaknya mengubah data tetap ada di
 * RegistrationEditService, dan syarat kirim tetap ada di aksi pengiriman.
 *
 * @phpstan-type HomeAction array{label: string, url: string, method: 'GET'|'POST'}
 * @phpstan-type HomePart array{key: string, name: string, detail: string, done: bool, current: bool, editable: bool, url: string}
 * @phpstan-type PublishedSlot array{batch_id: int, title: string, date: string, start_time: string, end_time: string}
 * @phpstan-type HomeSchedule array{common: PublishedSlot|null, psychology: PublishedSlot|null, ready: bool}
 */
class ApplicantHomeService
{
    public const TURN_APPLICANT = 'applicant';

    public const TURN_COMMITTEE = 'committee';

    public const TURN_NONE = 'none';

    /** Urutan isian, sama dengan urutan halaman formulir: nama, halaman, dan yang perlu disiapkan. */
    private const SECTIONS = [
        'biodata' => ['Data Anak', 'applicant.biodata.edit', 'Siapkan Kartu Keluarga dan akta kelahiran anak.'],
        'address' => ['Alamat', 'applicant.address.edit', 'Siapkan Kartu Keluarga.'],
        'father' => ['Data Ayah', 'applicant.parents.edit', 'Siapkan KTP ayah.'],
        'mother' => ['Data Ibu', 'applicant.parents.edit', 'Siapkan KTP ibu.'],
        'guardian' => ['Data Wali', 'applicant.parents.edit', 'Siapkan KTP wali.'],
        'contacts' => ['Kontak Keluarga', 'applicant.parents.edit', 'Pilih penanggung jawab dan nomor yang bisa dihubungi.'],
        'education' => ['Sekolah Asal', 'applicant.education.edit', 'TK, RA, PAUD, atau belum sekolah.'],
        'program' => ['Pilihan Program', 'applicant.program.edit', 'Pilih program yang dituju.'],
    ];

    public function __construct(
        protected DocumentRequirementService $requirementService,
        protected SectionDraftService $draftService
    ) {}

    /**
     * @param  array<string, mixed>  $completion  Hasil ApplicantProfileService::getCompletionSummary()
     * @param  array<string, bool>  $access  Hasil RegistrationEditService::canEditSnapshot() untuk tampilan ini
     * @param  HomeSchedule  $schedule  Hanya jadwal yang sudah diterbitkan
     * @param  HomeAction|null  $proofAction  Tombol untuk membuka bukti pendaftaran yang berlaku
     * @return array{
     *     state: string,
     *     turn: string,
     *     title: string,
     *     message: string|null,
     *     hint: string|null,
     *     action: HomeAction|null,
     *     fixes: list<array{name: string, note: string|null, url: string}>,
     *     status: string,
     *     parts: list<HomePart>,
     *     steps: list<array{name: string, note: string|null, status: 'done'|'current'|'todo'}>,
     *     progress: array{unit: string, done: int, total: int, segments: list<'done'|'current'|'todo'>}
     * }
     */
    public function build(
        Applicant $applicant,
        ?Registration $registration,
        array $completion,
        array $access,
        array $schedule,
        ?array $proofAction = null
    ): array {
        $sections = $this->sections($registration, $completion);
        $fixes = $this->fixes($registration);
        $card = $this->card($registration, $completion, $access, $schedule, $proofAction, $sections, $fixes);

        // Catatan yang belum bisa ditindaklanjuti wali (berkas masih dipegang panitia) tidak ditampilkan dulu.
        if (! in_array($card['state'], ['fix', 'fix_locked'], true)) {
            $fixes = [];
        }

        $parts = $this->parts($applicant, $registration, $completion, $access, $sections, $card['state']);
        $steps = $this->steps($card['state'], $registration, $completion, $schedule, $sections, $fixes);

        return [
            ...$card,
            'fixes' => $fixes,
            'status' => $this->statusText($card['state'], $registration),
            'parts' => $parts,
            'steps' => $steps,
            'progress' => $this->progress($registration, $parts, $steps),
        ];
    }

    /**
     * Bagian yang harus lengkap sebelum dikirim: semua isian, lalu berkas.
     *
     * @param  array<string, bool>  $access
     * @param  list<array{key: string, name: string, done: bool, url: string}>  $sections
     * @return list<HomePart>
     */
    private function parts(
        Applicant $applicant,
        ?Registration $registration,
        array $completion,
        array $access,
        array $sections,
        string $state
    ): array {
        $firstMissing = collect($sections)->firstWhere('done', false);

        $parts = array_map(fn (array $section): array => [
            ...$section,
            'detail' => $section['done']
                ? $this->savedDetail($section['key'], $applicant, $registration, $completion)
                : self::SECTIONS[$section['key']][2],
            'current' => $state === 'filling' && $section['key'] === $firstMissing['key'],
            'editable' => $access[$this->accessKey($section['key'])] ?? false,
        ], $sections);

        $documents = $completion['documents'];

        $parts[] = [
            'key' => 'documents',
            'name' => 'Foto berkas',
            'detail' => match (true) {
                $documents['required_count'] === 0 => 'Daftar berkas belum tersedia.',
                (bool) $documents['is_complete'] => $documents['uploaded_count'].' dari '.$documents['required_count'].' berkas wajib',
                default => $documents['uploaded_count'].' dari '.$documents['required_count'].' berkas wajib sudah masuk.',
            },
            'done' => (bool) $documents['is_complete'],
            'current' => $state === 'upload',
            'editable' => $access['documents'] ?? false,
            'url' => route('applicant.documents.index'),
        ];

        return $parts;
    }

    /** Ayah, ibu, wali, dan kontak keluarga memakai satu izin karena berada di satu halaman. */
    private function accessKey(string $section): string
    {
        return in_array($section, ['father', 'mother', 'guardian', 'contacts'], true) ? 'parents' : $section;
    }

    private function savedDetail(string $key, Applicant $applicant, ?Registration $registration, array $completion): string
    {
        $detail = match ($key) {
            'biodata' => $applicant->full_name,
            'address' => collect([$applicant->address?->kelurahan, $applicant->address?->city])->filter()->implode(', '),
            'father' => $applicant->father?->name,
            'mother' => $applicant->mother?->name,
            'guardian' => $applicant->guardian?->name,
            'contacts' => filled($applicant->primary_contact) ? 'Kontak utama: '.$applicant->primary_contact : null,
            'education' => $applicant->education?->education_level === PreviousEducationLevel::NONE
                ? 'Belum sekolah'
                : $applicant->education?->school_name,
            'program' => $completion['program']['selected_program']
                .($registration?->pathway === 'prestasi' ? ', Jalur Undangan' : ''),
        };

        return filled($detail) ? $detail : 'Sudah lengkap';
    }

    private function statusText(string $state, ?Registration $registration): string
    {
        return match (true) {
            in_array($state, ['fix', 'fix_locked'], true) => 'Perlu diperbaiki',
            in_array($state, ['resubmit', 'resubmit_locked'], true) => 'Belum dikirim ulang',
            $state === 'reopened' => 'Data dibuka lagi',
            $registration === null => 'Belum mendaftar',
            ! $registration->isSubmitted() => 'Belum dikirim ke panitia',
            $state === 'upload' => 'Berkas belum lengkap',
            $registration->isVerified() => 'Berkas sudah diterima',
            default => 'Sedang diperiksa panitia',
        };
    }

    /**
     * Sebelum dikirim yang dihitung bagian isian, sesudahnya tahap pendaftaran.
     *
     * @param  list<HomePart>  $parts
     * @param  list<array{name: string, note: string|null, status: string}>  $steps
     * @return array{unit: string, done: int, total: int, segments: list<string>}
     */
    private function progress(?Registration $registration, array $parts, array $steps): array
    {
        $isSubmitted = (bool) $registration?->isSubmitted();

        $segments = $isSubmitted
            ? array_column($steps, 'status')
            : array_map(fn (array $part): string => match (true) {
                $part['done'] => 'done',
                $part['current'] => 'current',
                default => 'todo',
            }, $parts);

        return [
            'unit' => $isSubmitted ? 'tahap' : 'bagian',
            'done' => count(array_keys($segments, 'done', true)),
            'total' => count($segments),
            'segments' => $segments,
        ];
    }

    /**
     * @param  list<array{key: string, name: string, done: bool, url: string}>  $sections
     * @param  array<string, bool>  $access
     * @param  HomeSchedule  $schedule
     * @param  list<array{name: string, code: string, note: string|null, url: string}>  $fixes
     * @return array{state: string, turn: string, title: string, message: string|null, hint: string|null, action: HomeAction|null}
     */
    private function card(
        ?Registration $registration,
        array $completion,
        array $access,
        array $schedule,
        ?array $proofAction,
        array $sections,
        array $fixes
    ): array {
        if ($registration?->isSubmitted()) {
            return $this->submittedCard($registration, $completion, $access, $schedule, $proofAction, $fixes);
        }

        if (! $access['edit']) {
            return $this->closedCard($registration);
        }

        return $this->fillingCard($registration, $completion, $sections);
    }

    /**
     * @param  list<array{name: string, code: string, note: string|null, url: string}>  $fixes
     */
    private function fixCard(array $fixes, bool $canEdit): array
    {
        $first = $fixes[0];
        $isSingle = count($fixes) === 1;

        if (! $canEdit) {
            return $this->make(
                'fix_locked',
                self::TURN_APPLICANT,
                $isSingle ? $first['name'].' perlu diperbaiki' : count($fixes).' berkas perlu diperbaiki',
                'Waktu perbaikan di HP sudah ditutup. Datang ke loket PTSP supaya petugas membukanya lagi.',
            );
        }

        return $this->make(
            'fix',
            self::TURN_APPLICANT,
            $isSingle ? $this->verb($first['code'], true).' '.$first['name'] : 'Perbaiki '.count($fixes).' berkas',
            null,
            null,
            $this->link($isSingle ? $this->shortLabel($first['code'], true) : 'Mulai perbaiki', $first['url']),
        );
    }

    /**
     * Sesudah dikirim, data hanya terbuka bila panitia mengembalikannya atau
     * superadmin membuka akses koreksi. Sesudah diperbaiki harus dikirim ulang.
     *
     * @param  array<string, bool>  $access
     * @param  HomeSchedule  $schedule
     * @param  list<array{name: string, code: string, note: string|null, url: string}>  $fixes
     */
    private function submittedCard(
        Registration $registration,
        array $completion,
        array $access,
        array $schedule,
        ?array $proofAction,
        array $fixes
    ): array {
        if ($fixes !== [] && $access['documents']) {
            return $this->fixCard($fixes, true);
        }

        $needsResubmission = $registration->needsResubmission();
        // Data lama tanpa catatan revisi kiriman tidak dianggap sebagai koreksi yang tertunda.
        $isReturned = $registration->review_returned_at !== null
            || ($needsResubmission && $registration->submitted_data_revision !== null);

        if ($isReturned && ! $access['edit'] && ! $registration->pathwayIsOpen()) {
            return $fixes !== []
                ? $this->fixCard($fixes, false)
                : $this->make(
                    'resubmit_locked',
                    self::TURN_APPLICANT,
                    'Datang ke loket PTSP',
                    'Perbaikan Anda belum dikirim ulang, tetapi waktunya sudah ditutup. Minta petugas membukanya lagi.',
                );
        }

        $missing = $access['documents'] ? $this->firstMissingRequirement($registration, $completion) : null;

        if ($missing !== null) {
            return $this->uploadCard($missing, 'Panitia masih memerlukan berkas ini.');
        }

        $reopenWindow = $access['edit'] ? $registration->activeReopenWindow : null;
        $deadline = $reopenWindow !== null
            ? 'Akses perubahan data dibuka sampai '.$reopenWindow->expires_at->translatedFormat('j F Y, H.i').' WIB.'
            : null;

        if ($needsResubmission && $access['edit']) {
            return $this->make(
                'resubmit',
                self::TURN_APPLICANT,
                'Kirim ulang pendaftaran',
                'Perbaikan sudah tersimpan, tetapi belum dikirim lagi ke panitia.',
                $deadline,
                $this->link('Periksa dan kirim ulang', route('applicant.registration.review')),
            );
        }

        if ($reopenWindow !== null) {
            return $this->make(
                'reopened',
                self::TURN_APPLICANT,
                'Perbaiki data Anda',
                $reopenWindow->reason,
                $deadline,
                $this->link('Buka data saya', route('applicant.registration.review')),
            );
        }

        if (! $registration->isVerified()) {
            return $this->make(
                'waiting_review',
                self::TURN_COMMITTEE,
                'Anda tinggal menunggu',
                'Pendaftaran sudah terkirim. Panitia sedang memeriksa berkas Anda.',
                'Buka halaman ini lagi untuk melihat hasilnya.',
                $proofAction,
            );
        }

        if ($this->interviewsCompleted($registration)) {
            return $this->make(
                'interviewed',
                self::TURN_NONE,
                'Wawancara sudah selesai',
                'Terima kasih sudah datang. Tidak ada lagi yang perlu Anda isi di sini.',
                null,
                $proofAction,
            );
        }

        $published = $this->publishedSlots($schedule);
        $upcoming = array_values(array_filter($published, fn (array $slot): bool => $slot['date'] >= today()->toDateString()));

        if ($upcoming !== []) {
            return $this->make(
                'come_to_school',
                self::TURN_APPLICANT,
                'Datang ke madrasah',
                $upcoming[0]['label'].': '.$upcoming[0]['when'].'.',
                $schedule['ready'] ? 'Bawa bukti pendaftaran Anda.' : 'Jadwal lainnya menyusul. Buka halaman ini lagi untuk melihatnya.',
                $proofAction,
            );
        }

        if (! $schedule['ready'] || $published === []) {
            return $this->make(
                'waiting_schedule',
                self::TURN_COMMITTEE,
                'Tunggu jadwal datang',
                'Berkas Anda sudah diterima. Panitia sedang menyiapkan jadwal ke madrasah.',
                'Buka halaman ini lagi untuk melihat jadwalnya.',
                $proofAction,
            );
        }

        return $this->make(
            'schedule_passed',
            self::TURN_APPLICANT,
            'Jadwal Anda sudah lewat',
            'Jadwal terakhir '.$published[count($published) - 1]['when'].'. Kalau belum datang, hubungi loket PTSP.',
            null,
            $proofAction,
        );
    }

    /**
     * Jadwal yang sudah diterbitkan, urut tanggal, siap dibaca wali.
     *
     * @param  array{common: PublishedSlot|null, psychology: PublishedSlot|null}  $schedule
     * @return list<array{kind: string, label: string, title: string, date: string, when: string}>
     */
    public function publishedSlots(array $schedule): array
    {
        return collect(['common' => 'BTA dan Calistung', 'psychology' => 'Psikologi'])
            ->filter(fn (string $label, string $kind): bool => ($schedule[$kind] ?? null) !== null)
            ->map(fn (string $label, string $kind): array => [
                'kind' => $kind,
                'label' => $label,
                'title' => $schedule[$kind]['title'],
                'date' => $schedule[$kind]['date'],
                'when' => self::when($schedule[$kind]),
            ])
            ->sortBy('date')
            ->values()
            ->all();
    }

    /**
     * @param  array{date: string, start_time: string, end_time: string}  $slot
     */
    public static function when(array $slot): string
    {
        $text = CarbonImmutable::parse($slot['date'])->translatedFormat('l, j F Y');

        if (filled($slot['start_time'])) {
            $text .= ', pukul '.str_replace(':', '.', $slot['start_time'])
                .(filled($slot['end_time']) ? ' sampai '.str_replace(':', '.', $slot['end_time']) : '').' WIB';
        }

        return $text;
    }

    private function closedCard(?Registration $registration): array
    {
        $upcomingPeriod = $registration === null
            ? AdmissionPeriod::query()->active()->where('start_date', '>', now())->orderBy('start_date')->first()
            : null;

        if ($upcomingPeriod !== null) {
            return $this->make(
                'not_open_yet',
                self::TURN_COMMITTEE,
                'Pendaftaran belum dibuka',
                'Pendaftaran dibuka '.$upcomingPeriod->start_date->translatedFormat('l, j F Y, H.i').' WIB.',
                'Masuk lagi pada tanggal itu untuk mulai mengisi.',
            );
        }

        return $this->make(
            'closed',
            self::TURN_NONE,
            'Pendaftaran sedang ditutup',
            $registration !== null
                ? 'Formulir Anda belum terkirim. Hubungi loket PTSP untuk menanyakan langkah selanjutnya.'
                : 'Belum ada pendaftaran yang dibuka saat ini.',
        );
    }

    /**
     * @param  list<array{key: string, name: string, done: bool, url: string}>  $sections
     */
    private function fillingCard(?Registration $registration, array $completion, array $sections): array
    {
        foreach ($sections as $index => $section) {
            if ($section['done']) {
                continue;
            }

            $isFirst = $index === 0;
            $next = $sections[$index + 1] ?? null;
            // Data Ayah dan Data Ibu berada di satu halaman dan disimpan bersama.
            $sharesPage = $section['key'] === 'father' && $next !== null && ! $next['done'];

            return $this->make(
                'filling',
                self::TURN_APPLICANT,
                ($isFirst ? 'Mulai isi ' : 'Lanjut isi ').($sharesPage ? 'Data Ayah dan Ibu' : $section['name']),
                match (true) {
                    $isFirst => 'Siapkan Kartu Keluarga dan akta kelahiran anak.',
                    $sharesPage => $sections[$index - 1]['name'].' sudah tersimpan. Siapkan KTP ayah dan ibu, karena keduanya diisi di satu halaman.',
                    default => $sections[$index - 1]['name'].' sudah tersimpan.',
                },
                $isFirst ? 'Boleh berhenti setelah satu halaman disimpan, lalu dilanjutkan lain waktu.' : null,
                $this->link($isFirst ? 'Mulai isi' : 'Lanjutkan', $section['url']),
            );
        }

        $missing = $registration !== null ? $this->firstMissingRequirement($registration, $completion) : null;

        if ($missing !== null) {
            return $this->uploadCard(
                $missing,
                $completion['documents']['uploaded_count'] > 0
                    ? $completion['documents']['uploaded_count'].' dari '.$completion['documents']['required_count'].' berkas wajib sudah masuk.'
                    : 'Semua isian sudah tersimpan. Sekarang kirim foto berkasnya.',
            );
        }

        // Jalur Undangan bisa tertahan oleh syarat selain berkas, misalnya sumber surat rekomendasi.
        if ($registration !== null && $completion['documents']['missing'] !== []) {
            return $this->make(
                'upload',
                self::TURN_APPLICANT,
                'Lengkapi berkas Jalur Undangan',
                $completion['documents']['missing'][0].'.',
                'Kalau tidak bisa dilengkapi sendiri, hubungi loket PTSP.',
                $this->link('Buka halaman berkas', route('applicant.documents.index')),
            );
        }

        if (! $completion['documents']['is_complete']) {
            return $this->make(
                'documents_unavailable',
                self::TURN_COMMITTEE,
                'Tunggu daftar berkas',
                'Isian Anda sudah tersimpan. Panitia belum menyiapkan daftar berkas yang harus dikirim.',
                'Buka halaman ini lagi nanti.',
            );
        }

        $draftSection = $registration !== null ? $this->draftService->pendingSection($registration) : null;

        if ($draftSection !== null) {
            return $this->make(
                'unsaved_draft',
                self::TURN_APPLICANT,
                'Simpan isian yang tertunda',
                'Ada isian yang belum sempat disimpan. Pulihkan lalu simpan, atau buang.',
                null,
                $this->link('Buka isiannya', route('applicant.'.$draftSection.'.edit')),
            );
        }

        return $this->make(
            'ready_to_submit',
            self::TURN_APPLICANT,
            'Periksa, lalu kirim',
            'Semua isian dan berkas wajib sudah lengkap, tetapi belum terkirim ke panitia.',
            null,
            $this->link('Periksa dan kirim', route('applicant.registration.review')),
        );
    }

    private function uploadCard(DocumentRequirement $requirement, string $message): array
    {
        $code = strtoupper((string) $requirement->code);

        return $this->make(
            'upload',
            self::TURN_APPLICANT,
            $this->verb($code, false).' '.$this->displayName($requirement),
            $message,
            null,
            $this->link($this->shortLabel($code, false), $this->documentUrl($requirement->id)),
        );
    }

    /**
     * @return list<array{key: string, name: string, done: bool, url: string}>
     */
    private function sections(?Registration $registration, array $completion): array
    {
        $sections = [];

        // Wali dan kontak keluarga hanya dihitung bila memang diminta, sama dengan syarat kirim.
        $isSkipped = [
            'guardian' => ! $completion['guardian']['has_guardian'],
            'contacts' => ! $registration?->family_contact_required && $completion['contacts']['is_complete'],
        ];

        foreach (self::SECTIONS as $key => [$name, $route]) {
            if ($isSkipped[$key] ?? false) {
                continue;
            }

            $sections[] = [
                'key' => $key,
                'name' => $name,
                'done' => (bool) $completion[$key]['is_complete'],
                'url' => route($route),
            ];
        }

        return $sections;
    }

    /**
     * Berkas yang dikembalikan panitia. Berkas opsional yang ditolak tidak
     * menahan pendaftaran, jadi tidak dijadikan tugas untuk wali.
     *
     * @return list<array{name: string, code: string, note: string|null, url: string}>
     */
    private function fixes(?Registration $registration): array
    {
        if ($registration === null) {
            return [];
        }

        $requirements = $this->requirementService->forRegistration($registration)->keyBy('id');

        return $registration->documents()
            ->whereIn('document_requirement_id', $requirements->keys())
            ->whereIn('verification_status', [
                DocumentVerificationStatus::REVISION_REQUIRED,
                DocumentVerificationStatus::REJECTED,
            ])
            ->get()
            ->filter(fn ($document): bool => $requirements[$document->document_requirement_id]->is_required
                || $document->verification_status === DocumentVerificationStatus::REVISION_REQUIRED)
            ->sortBy(fn ($document): int => $requirements->keys()->search($document->document_requirement_id))
            ->map(function ($document) use ($requirements): array {
                $requirement = $requirements[$document->document_requirement_id];

                return [
                    'name' => $this->displayName($requirement),
                    'code' => strtoupper((string) $requirement->code),
                    'note' => $document->verification_reason,
                    'url' => $this->documentUrl($requirement->id),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array{key: string, name: string, done: bool, url: string}>  $sections
     * @param  list<array{name: string, code: string, note: string|null, url: string}>  $fixes
     * @return list<array{name: string, note: string|null, status: string}>
     */
    private function steps(
        string $state,
        ?Registration $registration,
        array $completion,
        array $schedule,
        array $sections,
        array $fixes
    ): array {
        $slots = $this->publishedSlots($schedule);
        $current = match ($state) {
            'filling', 'unsaved_draft', 'reopened', 'not_open_yet' => 1,
            'upload', 'documents_unavailable', 'fix', 'fix_locked' => 2,
            'ready_to_submit', 'resubmit', 'resubmit_locked' => 3,
            'waiting_review', 'waiting_schedule' => 4,
            'come_to_school', 'schedule_passed' => 5,
            default => 0,
        };

        $submitted = (bool) $registration?->isSubmitted();
        $verified = (bool) $registration?->isVerified();
        $doneSections = count(array_filter($sections, fn (array $section): bool => $section['done']));
        $documents = $completion['documents'];
        $uploaded = $documents['uploaded_count'].' dari '.$documents['required_count'];

        $done = [
            1 => $doneSections === count($sections),
            2 => (bool) $documents['is_complete'] && $fixes === [],
            3 => $submitted && ! in_array($state, ['resubmit', 'resubmit_locked'], true),
            4 => $verified,
            5 => $state === 'interviewed',
        ];

        $notes = [
            1 => $done[1] ? 'Selesai' : $doneSections.' dari '.count($sections).' selesai',
            2 => match (true) {
                $fixes !== [] => count($fixes).' perlu diperbaiki',
                $done[2] => 'Selesai',
                $documents['uploaded_count'] > 0 => $uploaded.' masuk',
                default => null,
            },
            3 => match (true) {
                $done[3] => 'Sudah dikirim',
                $submitted => 'Perlu dikirim ulang',
                default => null,
            },
            4 => match (true) {
                $state === 'waiting_schedule' => 'Menyiapkan jadwal',
                $verified => 'Diterima',
                $state === 'waiting_review' => 'Sedang diperiksa',
                default => null,
            },
            5 => match (true) {
                $done[5] => 'Selesai',
                $slots !== [] => collect($slots)
                    ->map(fn (array $slot): string => CarbonImmutable::parse($slot['date'])->translatedFormat('j M'))
                    ->unique()
                    ->implode(' dan '),
                default => null,
            },
        ];

        if ($state === 'reopened') {
            $notes[1] = 'Dibuka lagi';
        }

        $names = [1 => 'Isi data', 'Foto berkas', 'Periksa dan kirim', 'Tunggu panitia', 'Datang ke madrasah'];

        return array_values(array_map(fn (int $number): array => [
            'name' => $names[$number],
            'note' => $notes[$number],
            'status' => match (true) {
                $number === $current => 'current',
                $done[$number] => 'done',
                default => 'todo',
            },
        ], array_keys($names)));
    }

    private function firstMissingRequirement(Registration $registration, array $completion): ?DocumentRequirement
    {
        $missingName = $completion['documents']['missing'][0] ?? null;

        if ($missingName === null) {
            return null;
        }

        return $this->requirementService->requiredForRegistration($registration)->firstWhere('name', $missingName);
    }

    /**
     * Aturan tahap mengikuti rekap wawancara: program unggulan menjalani semua
     * tahap aktif, program lain hanya tahap dengan cakupan ALL.
     */
    private function interviewsCompleted(Registration $registration): bool
    {
        $isUnggulan = str_contains(
            strtoupper((string) $registration->admissionPeriodProgram?->program?->code),
            'UNGGULAN',
        );

        /** @var Collection<int, int> $stageIds */
        $stageIds = InterviewStage::query()
            ->where('admission_period_id', $registration->admission_period_id)
            ->where('is_active', true)
            ->when(! $isUnggulan, fn ($query) => $query->where('program_scope', 'ALL'))
            ->pluck('id');

        if ($stageIds->isEmpty()) {
            return false;
        }

        return $registration->interviewSessions()
            ->whereIn('interview_stage_id', $stageIds)
            ->where('status', 'COMPLETED')
            ->distinct()
            ->count('interview_stage_id') === $stageIds->count();
    }

    private function documentUrl(int $requirementId): string
    {
        return route('applicant.documents.index').'#berkas-'.$requirementId;
    }

    /** Keterangan dalam kurung, misalnya "(3x4)", tetap ada di halaman berkas. */
    private function displayName(DocumentRequirement $requirement): string
    {
        return Str::of($requirement->name)->replaceMatches('/\s*\([^)]*\)/u', '')->trim()->toString();
    }

    private function verb(string $code, bool $again): string
    {
        $verb = $code === 'FOTO' ? 'Kirim' : 'Foto';

        return $again ? $verb.' ulang' : $verb;
    }

    private function shortLabel(string $code, bool $again): string
    {
        return match ($code) {
            'KK' => $this->verb($code, $again).' KK',
            'AKTA' => $this->verb($code, $again).' akta',
            default => $again ? 'Kirim ulang' : 'Kirim berkas',
        };
    }

    /**
     * @return HomeAction
     */
    private function link(string $label, string $url): array
    {
        return ['label' => $label, 'url' => $url, 'method' => 'GET'];
    }

    /**
     * @param  HomeAction|null  $action
     */
    private function make(
        string $state,
        string $turn,
        string $title,
        ?string $message = null,
        ?string $hint = null,
        ?array $action = null
    ): array {
        return compact('state', 'turn', 'title', 'message', 'hint', 'action');
    }
}
