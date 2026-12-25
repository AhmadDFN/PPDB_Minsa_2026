<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\PreviousEducationLevel;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\ApplicantEducation;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Beranda wali murid: satu langkah berikutnya untuk setiap keadaan pendaftaran.
 */
class ApplicantHomeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Applicant $applicant;

    private AdmissionPeriod $period;

    private Registration $registration;

    private DocumentRequirement $familyCard;

    private DocumentRequirement $birthCertificate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-18 10:00:00');
        Storage::fake('ppdb_private');

        $nik = '3573000000000001';
        $this->user = User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ]);
        $this->applicant = Applicant::factory()->create([
            'user_id' => $this->user->id,
            'full_name' => 'Aisyah Contoh',
            'child_order' => null,
            'siblings_count' => null,
        ]);
        $this->period = AdmissionPeriod::factory()->create([
            'start_date' => now()->subDay(),
            'end_date' => now()->addWeek(),
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
        ]);
        $program = Program::factory()->create(['code' => 'REGULER', 'name' => 'Program Reguler', 'is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $this->period->id,
            'program_id' => $program->id,
            'is_active' => true,
        ]);
        $this->registration = Registration::query()->create([
            'applicant_id' => $this->applicant->id,
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::DRAFT,
            'data_revision' => 1,
        ]);
        $this->familyCard = $this->requirement('KK', 'Kartu Keluarga', 1);
        $this->birthCertificate = $this->requirement('AKTA', 'Akta Kelahiran', 2);
    }

    public function test_new_applicant_is_sent_to_the_first_form_instead_of_the_review_page(): void
    {
        $this->assertHome('filling', 'Langkah Anda sekarang', 'Mulai isi Data Anak', 'Mulai isi', route('applicant.biodata.edit'))
            ->assertSee('Siapkan Kartu Keluarga dan akta kelahiran anak.')
            ->assertSee('1 dari 7 bagian selesai');
    }

    public function test_returning_applicant_continues_at_the_first_unfinished_section(): void
    {
        $this->completeBiodata();
        $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Alamat', 'Lanjutkan', route('applicant.address.edit'))
            ->assertSee('Data Anak sudah tersimpan.');

        $this->completeAddress();
        $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Data Ayah dan Ibu', 'Lanjutkan', route('applicant.parents.edit'))
            ->assertSee('keduanya diisi di satu halaman');

        $this->completeGuardian('father');
        $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Data Ibu', 'Lanjutkan', route('applicant.parents.edit'))
            ->assertSee('Data Ayah sudah tersimpan.');

        $this->completeGuardian('mother');
        $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Sekolah Asal', 'Lanjutkan', route('applicant.education.edit'));
    }

    public function test_applicant_without_a_program_is_sent_to_the_program_page(): void
    {
        $this->completeForms();
        $this->registration->update(['admission_period_program_id' => null]);

        $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Pilihan Program', 'Lanjutkan', route('applicant.program.edit'));
    }

    public function test_missing_documents_are_requested_one_at_a_time(): void
    {
        $this->completeForms();
        $this->assertHome('upload', 'Langkah Anda sekarang', 'Foto Kartu Keluarga', 'Foto KK', $this->documentUrl($this->familyCard));

        $this->upload($this->familyCard);
        $this->assertHome('upload', 'Langkah Anda sekarang', 'Foto Akta Kelahiran', 'Foto akta', $this->documentUrl($this->birthCertificate))
            ->assertSee('1 dari 2 berkas wajib sudah masuk.');
    }

    public function test_document_link_points_to_an_existing_place_on_the_document_page(): void
    {
        $this->actingAs($this->user)
            ->get(route('applicant.documents.index'))
            ->assertOk()
            ->assertSee('id="berkas-'.$this->familyCard->id.'"', false);
    }

    public function test_complete_draft_is_told_it_has_not_been_sent_yet(): void
    {
        $this->completeForms();
        $this->upload($this->familyCard);
        $this->upload($this->birthCertificate);

        $this->assertHome('ready_to_submit', 'Langkah Anda sekarang', 'Periksa, lalu kirim', 'Periksa dan kirim', route('applicant.registration.review'))
            ->assertSee('belum terkirim ke panitia');
    }

    public function test_submitted_applicant_is_told_to_wait(): void
    {
        $this->submit();

        $this->assertHome('waiting_review', 'Giliran panitia', 'Anda tinggal menunggu', 'Buat bukti pengiriman', route('applicant.registration.pdf.submission-receipt'))
            ->assertSee('Sedang diperiksa')
            ->assertDontSee('Lanjutkan');
    }

    public function test_returned_document_shows_the_note_and_goes_straight_to_that_document(): void
    {
        $this->submit();
        $this->review($this->familyCard, DocumentVerificationStatus::REVISION_REQUIRED, 'Bagian bawah kartu terpotong.');

        $this->assertHome('waiting_review', 'Giliran panitia', 'Anda tinggal menunggu')
            ->assertDontSee('Bagian bawah kartu terpotong.');

        $this->returnToApplicant();

        $this->assertHome('fix', 'Langkah Anda sekarang', 'Foto ulang Kartu Keluarga', 'Foto ulang KK', $this->documentUrl($this->familyCard))
            ->assertSee('Catatan panitia: Bagian bawah kartu terpotong.')
            ->assertSee('1 perlu diperbaiki')
            ->assertDontSee('Anda tinggal menunggu');
    }

    public function test_several_returned_documents_are_all_listed(): void
    {
        $this->submit();
        $this->review($this->familyCard, DocumentVerificationStatus::REVISION_REQUIRED, 'Buram.');
        $this->review($this->birthCertificate, DocumentVerificationStatus::REJECTED, 'Bukan akta anak ini.');
        $this->returnToApplicant();

        $this->assertHome('fix', 'Langkah Anda sekarang', 'Perbaiki 2 berkas', 'Mulai perbaiki', $this->documentUrl($this->familyCard))
            ->assertSee('Catatan panitia: Buram.')
            ->assertSee('Catatan panitia: Bukan akta anak ini.');
    }

    public function test_replaced_document_must_be_sent_again_before_waiting(): void
    {
        $this->submit();
        $this->review($this->familyCard, DocumentVerificationStatus::REVISION_REQUIRED, 'Buram.');
        $this->returnToApplicant();
        $this->review($this->familyCard, DocumentVerificationStatus::PENDING, null);

        $this->assertHome('resubmit', 'Langkah Anda sekarang', 'Kirim ulang pendaftaran', 'Periksa dan kirim ulang', route('applicant.registration.review'))
            ->assertSee('belum dikirim lagi ke panitia')
            ->assertSee('Perlu dikirim ulang');

        $this->registration->forceFill([
            'review_returned_at' => null,
            'submitted_data_revision' => $this->registration->data_revision,
        ])->save();

        $this->assertHome('waiting_review', 'Giliran panitia', 'Anda tinggal menunggu');
    }

    public function test_rejected_optional_document_does_not_become_a_task(): void
    {
        $optional = $this->requirement('PIAGAM', 'Sertifikat / Piagam Kejuaraan (opsional)', 3, false);
        $this->submit();
        $this->upload($optional);
        $this->review($optional, DocumentVerificationStatus::REJECTED, 'Tidak terbaca.');

        $this->assertHome('waiting_review', 'Giliran panitia', 'Anda tinggal menunggu');
    }

    public function test_returned_document_after_the_period_closes_points_to_the_service_desk(): void
    {
        $this->submit();
        $this->review($this->familyCard, DocumentVerificationStatus::REVISION_REQUIRED, 'Buram.');
        $this->returnToApplicant();
        $this->period->update(['end_date' => now()->subHour()]);

        $this->assertHome('fix_locked', 'Langkah Anda sekarang', 'Kartu Keluarga perlu diperbaiki')
            ->assertSee('Datang ke loket PTSP')
            ->assertDontSee('Foto ulang KK');
    }

    public function test_reopened_registration_shows_the_reason_and_deadline(): void
    {
        $this->submit();
        $this->registration->update(['verified_at' => now(), 'registration_number' => '270001']);
        $this->registration->reopenWindows()->create([
            'opened_by' => $this->user->id,
            'reason' => 'Nama ibu belum sesuai KK.',
            'expires_at' => now()->addDay(),
            'opened_at' => now(),
        ]);

        $this->assertHome('reopened', 'Langkah Anda sekarang', 'Perbaiki data Anda', 'Buka data saya', route('applicant.registration.review'))
            ->assertSee('Nama ibu belum sesuai KK.')
            ->assertSee('19 November 2026, 10.00 WIB');
    }

    public function test_verified_applicant_without_a_schedule_waits_for_it(): void
    {
        $this->submit();
        $this->registration->update(['verified_at' => now(), 'registration_number' => '270001']);

        $this->assertHome('waiting_schedule', 'Giliran panitia', 'Tunggu jadwal datang')
            ->assertSee('Bukti bernomor bisa dibuat setelah semua jadwal wajib diterbitkan.')
            ->assertDontSee(route('applicant.registration.pdf.final'), false);
    }

    public function test_schedule_stays_hidden_until_it_is_published(): void
    {
        $this->schedule('2026-11-25', isPublished: false);

        $this->assertHome('waiting_schedule', 'Giliran panitia', 'Tunggu jadwal datang')
            ->assertDontSee('25 November 2026')
            ->assertDontSee('25 Nov')
            ->assertDontSee('Gelombang contoh');
    }

    public function test_applicant_can_ask_for_another_schedule_from_the_dashboard(): void
    {
        $this->schedule('2026-11-25');
        $target = InterviewBatch::factory()->create([
            'admission_period_id' => $this->period->id,
            'interview_date' => '2026-11-26',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'title' => 'Gelombang lain',
        ]);
        $other = Registration::query()->create([
            'applicant_id' => Applicant::factory()->create()->id,
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->registration->admission_period_program_id,
            'status' => RegistrationStatus::SUBMITTED,
            'data_revision' => 1,
        ]);
        $other->forceFill([
            'submitted_data_revision' => 1,
            'verified_at' => now(),
            'registration_number' => '270002',
            'interview_batch_id' => $target->id,
            'common_published_at' => now()->subMinute(),
        ])->save();

        $this->assertHome('come_to_school', 'Langkah Anda sekarang', 'Datang ke madrasah')
            ->assertSee('Minta jadwal lain')
            ->assertSee('Kamis, 26 November 2026, pukul 09.00 sampai 11.00 WIB (Gelombang lain)');

        $this->post(route('applicant.schedule.request', $this->registration), [
            'kind' => 'common',
            'target_batch_id' => $target->id,
            'expected_schedule_revision' => (int) $this->registration->fresh()->schedule_revision,
            'reason' => 'Anak sakit.',
        ])->assertSessionHas('success');

        $this->assertHome('come_to_school', 'Langkah Anda sekarang', 'Datang ke madrasah')
            ->assertSee('Permintaan jadwal BTA dan Calistung')
            ->assertSee('Batalkan permintaan')
            ->assertDontSee('Minta jadwal lain');
    }

    public function test_reopened_registration_only_offers_the_opened_sections(): void
    {
        $this->submit();
        $this->registration->reopenWindows()->create([
            'opened_by' => $this->user->id,
            'reason' => 'Alamat belum sesuai KK.',
            'expires_at' => now()->addDay(),
            'opened_at' => now(),
            'sections' => ['address'],
        ]);

        $this->assertHome('reopened', 'Langkah Anda sekarang', 'Perbaiki data Anda')
            ->assertSee('aria-label="Ubah Alamat"', false)
            ->assertDontSee('aria-label="Ubah Data Anak"', false);
    }

    public function test_family_contact_is_a_part_when_the_registration_requires_it(): void
    {
        $this->completeForms();
        $this->registration->update(['family_contact_required' => true]);

        $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Kontak Keluarga', 'Lanjutkan', route('applicant.parents.edit'))
            ->assertSee('6 dari 8 bagian selesai');
    }

    public function test_unsaved_automatic_draft_is_resolved_before_sending(): void
    {
        $this->completeForms();
        $this->upload($this->familyCard);
        $this->upload($this->birthCertificate);
        DB::table('registration_section_drafts')->insert([
            'registration_id' => $this->registration->id,
            'section' => 'address',
            'base_revision' => 1,
            'section_revision' => 1,
            'payload' => 'terenkripsi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertHome('unsaved_draft', 'Langkah Anda sekarang', 'Simpan isian yang tertunda', 'Buka isiannya', route('applicant.address.edit'));
    }

    public function test_scheduled_applicant_sees_the_day_and_time(): void
    {
        $this->schedule('2026-11-25');

        $this->assertHome('come_to_school', 'Langkah Anda sekarang', 'Datang ke madrasah')
            ->assertSee('Rabu, 25 November 2026, pukul 08.00 sampai 10.00 WIB.');
    }

    public function test_past_schedule_and_finished_interview_are_told_apart(): void
    {
        $this->schedule('2026-11-17');
        $stage = InterviewStage::factory()->create([
            'admission_period_id' => $this->period->id,
            'program_scope' => 'ALL',
            'is_active' => true,
        ]);

        $this->assertHome('schedule_passed', 'Langkah Anda sekarang', 'Jadwal Anda sudah lewat');

        InterviewSession::query()->create([
            'registration_id' => $this->registration->id,
            'interview_stage_id' => $stage->id,
            'interviewer_id' => $this->user->id,
            'status' => 'COMPLETED',
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $this->assertHome('interviewed', null, 'Wawancara sudah selesai')
            ->assertDontSee('lulus')
            ->assertDontSee('diterima di madrasah');
    }

    public function test_closed_and_upcoming_periods_are_explained(): void
    {
        $this->period->update(['end_date' => now()->subHour()]);
        $this->assertHome('closed', null, 'Pendaftaran sedang ditutup')
            ->assertSee('Formulir Anda belum terkirim.');

        $this->registration->delete();
        $this->period->update(['start_date' => '2026-12-01 08:00:00', 'end_date' => '2026-12-31 15:00:00']);
        $this->assertHome('not_open_yet', 'Giliran panitia', 'Pendaftaran belum dibuka')
            ->assertSee('Selasa, 1 Desember 2026, 08.00 WIB');
    }

    public function test_unfinished_and_saved_parts_are_listed_apart(): void
    {
        $this->completeBiodata();
        $this->completeAddress();
        $this->completeGuardian('father');

        $response = $this->assertHome('filling', 'Langkah Anda sekarang', 'Lanjut isi Data Ibu');
        $home = $response->viewData('home');
        $parts = collect($home['parts'])->keyBy('key');

        $this->assertSame(['mother', 'education', 'documents'], $parts->where('done', false)->keys()->all());
        $this->assertSame(['mother'], $parts->where('current', true)->keys()->all());
        $this->assertSame('Aisyah Contoh', $parts['biodata']['detail']);
        $this->assertSame('Program Reguler', $parts['program']['detail']);
        $this->assertSame(['done', 'done', 'done', 'current', 'todo', 'done', 'todo'], $home['progress']['segments']);

        $response->assertSee('4 dari 7 bagian selesai')
            ->assertSee('Belum dikirim ke panitia')
            ->assertSee('Pendaftaran dibuka sampai 25 November 2026.')
            ->assertSeeInOrder(['Masih perlu diisi', 'Tinggal 3 bagian lagi', 'Data Ibu', 'Isi sekarang', 'Sekolah Asal', 'Foto berkas', 'Sudah tersimpan', 'Data Anak', 'Selesaikan 3 bagian lagi'])
            ->assertSee('aria-label="Ubah Data Anak"', false)
            ->assertDontSee('aria-label="Ubah Data Ibu"', false);
    }

    public function test_saved_answers_cannot_be_opened_while_registration_is_closed(): void
    {
        $this->completeBiodata();
        $this->period->update(['end_date' => now()->subHour()]);

        $this->assertHome('closed', null, 'Pendaftaran sedang ditutup')
            ->assertSee('Sudah tersimpan')
            ->assertDontSee('aria-label="Ubah Data Anak"', false)
            ->assertDontSee('Isi sekarang')
            ->assertDontSee('Pendaftaran dibuka sampai');
    }

    public function test_proof_is_locked_until_the_registration_is_sent(): void
    {
        $this->assertHome('filling', 'Langkah Anda sekarang', 'Mulai isi Data Anak')
            ->assertSee('setelah pendaftaran dikirim')
            ->assertSee('Buat cetakan sementara')
            ->assertDontSee('Cetak, lalu serahkan ke loket PTSP madrasah, Senin sampai Jumat, 07.00 sampai 15.00 WIB. Bukti ini');

        $this->submit();
        $this->registration->update(['verified_at' => now(), 'registration_number' => '270001']);

        $this->assertHome('waiting_schedule', 'Giliran panitia', 'Tunggu jadwal datang')
            ->assertSee('270001')
            ->assertSee('Berkas sudah diterima')
            ->assertSee('3 dari 5 tahap selesai')
            ->assertDontSee('Buat cetakan sementara');
    }

    public function test_every_applicant_page_offers_the_same_menu_and_sign_out(): void
    {
        foreach (['applicant.dashboard', 'applicant.biodata.edit', 'applicant.documents.index'] as $page) {
            $this->actingAs($this->user)
                ->get(route($page))
                ->assertOk()
                ->assertSeeInOrder(['Beranda', 'Formulir', 'Berkas', 'Ringkasan', 'Akun', 'Ganti kata sandi', 'Keluar dari akun'])
                ->assertSee('action="'.route('logout').'"', false)
                ->assertSee('3573 •••• •••• 0001')
                ->assertDontSee('3573000000000001');
        }
    }

    private function assertHome(
        string $state,
        ?string $turn,
        string $title,
        ?string $button = null,
        ?string $url = null
    ): TestResponse {
        $response = $this->actingAs($this->user->fresh())->get(route('applicant.dashboard'))->assertOk();
        $home = $response->viewData('home');

        $this->assertSame($state, $home['state']);
        $this->assertSame($title, $home['title']);
        $this->assertCount(5, $home['steps']);
        $this->assertLessThanOrEqual(1, collect($home['steps'])->where('status', 'current')->count());
        $response->assertSeeInOrder(array_filter([$turn, $title, $button]));

        if ($button !== null) {
            $this->assertSame($button, $home['action']['label']);
            $this->assertSame($url, $home['action']['url']);
        }

        return $response;
    }

    private function requirement(string $code, string $name, int $order, bool $required = true): DocumentRequirement
    {
        return DocumentRequirement::factory()->create([
            'admission_period_id' => $this->period->id,
            'program_id' => null,
            'code' => $code,
            'name' => $name,
            'is_required' => $required,
            'sort_order' => $order,
        ]);
    }

    private function documentUrl(DocumentRequirement $requirement): string
    {
        return route('applicant.documents.index').'#berkas-'.$requirement->id;
    }

    private function completeBiodata(): void
    {
        $this->applicant->update(['child_order' => 1, 'siblings_count' => 1]);
    }

    private function completeAddress(): void
    {
        ApplicantAddress::factory()->create(['applicant_id' => $this->applicant->id]);
    }

    private function completeGuardian(string $relationship): void
    {
        ApplicantGuardian::factory()->{$relationship}()->create(['applicant_id' => $this->applicant->id]);
    }

    private function completeForms(): void
    {
        $this->completeBiodata();
        $this->completeAddress();
        $this->completeGuardian('father');
        $this->completeGuardian('mother');
        ApplicantEducation::factory()->create([
            'applicant_id' => $this->applicant->id,
            'education_level' => PreviousEducationLevel::NONE,
        ]);
    }

    private function upload(DocumentRequirement $requirement): void
    {
        $path = 'uji/'.$requirement->id.'.pdf';
        Storage::disk('ppdb_private')->put($path, 'contoh');
        RegistrationDocument::factory()->create([
            'registration_id' => $this->registration->id,
            'document_requirement_id' => $requirement->id,
            'file_path' => $path,
            'verification_status' => DocumentVerificationStatus::PENDING,
        ]);
    }

    private function review(DocumentRequirement $requirement, DocumentVerificationStatus $status, ?string $reason): void
    {
        $this->registration->documents()
            ->where('document_requirement_id', $requirement->id)
            ->firstOrFail()
            ->update(['verification_status' => $status, 'verification_reason' => $reason]);
    }

    private function submit(): void
    {
        $this->completeForms();
        $this->upload($this->familyCard);
        $this->upload($this->birthCertificate);
        $this->registration->forceFill([
            'status' => RegistrationStatus::SUBMITTED,
            'submitted_at' => now(),
            'submitted_data_revision' => $this->registration->data_revision,
        ])->save();
    }

    /** Panitia selesai memeriksa dan mengembalikan pendaftaran, sama seperti VerificationQueueService. */
    private function returnToApplicant(): void
    {
        $this->registration->forceFill([
            'review_returned_at' => now(),
            'data_revision' => $this->registration->data_revision + 1,
        ])->save();
    }

    private function schedule(string $date, bool $isPublished = true): void
    {
        $this->submit();
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $this->period->id,
            'interview_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'title' => 'Gelombang contoh',
        ]);
        $this->registration->forceFill([
            'verified_at' => now(),
            'registration_number' => '270001',
            'interview_batch_id' => $batch->id,
            'common_published_at' => $isPublished ? now()->subMinute() : null,
        ])->save();
    }
}
