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
        $this->assertHome('filling', 'Giliran Anda', 'Mulai isi Data Anak', 'Mulai isi', route('applicant.biodata.edit'))
            ->assertSee('Siapkan Kartu Keluarga dan akta kelahiran anak.')
            ->assertSee('1 dari 6 selesai');
    }

    public function test_returning_applicant_continues_at_the_first_unfinished_section(): void
    {
        $this->completeBiodata();
        $this->assertHome('filling', 'Giliran Anda', 'Lanjut isi Alamat', 'Lanjutkan', route('applicant.address.edit'))
            ->assertSee('Data Anak sudah tersimpan.');

        $this->completeAddress();
        $this->assertHome('filling', 'Giliran Anda', 'Lanjut isi Data Ayah dan Ibu', 'Lanjutkan', route('applicant.parents.edit'))
            ->assertSee('keduanya diisi di satu halaman');

        $this->completeGuardian('father');
        $this->assertHome('filling', 'Giliran Anda', 'Lanjut isi Data Ibu', 'Lanjutkan', route('applicant.parents.edit'))
            ->assertSee('Data Ayah sudah tersimpan.');

        $this->completeGuardian('mother');
        $this->assertHome('filling', 'Giliran Anda', 'Lanjut isi Sekolah Asal', 'Lanjutkan', route('applicant.education.edit'));
    }

    public function test_applicant_without_a_program_is_sent_to_the_program_page(): void
    {
        $this->completeForms();
        $this->registration->update(['admission_period_program_id' => null]);

        $this->assertHome('filling', 'Giliran Anda', 'Lanjut isi Pilihan Program', 'Lanjutkan', route('applicant.program.edit'));
    }

    public function test_missing_documents_are_requested_one_at_a_time(): void
    {
        $this->completeForms();
        $this->assertHome('upload', 'Giliran Anda', 'Foto Kartu Keluarga', 'Foto KK', $this->documentUrl($this->familyCard));

        $this->upload($this->familyCard);
        $this->assertHome('upload', 'Giliran Anda', 'Foto Akta Kelahiran', 'Foto akta', $this->documentUrl($this->birthCertificate))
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

        $this->assertHome('ready_to_submit', 'Giliran Anda', 'Periksa, lalu kirim', 'Periksa dan kirim', route('applicant.registration.review'))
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

        $this->assertHome('fix', 'Giliran Anda', 'Foto ulang Kartu Keluarga', 'Foto ulang KK', $this->documentUrl($this->familyCard))
            ->assertSee('Catatan panitia: Bagian bawah kartu terpotong.')
            ->assertSee('1 perlu diperbaiki')
            ->assertDontSee('Anda tinggal menunggu');
    }

    public function test_several_returned_documents_are_all_listed(): void
    {
        $this->submit();
        $this->review($this->familyCard, DocumentVerificationStatus::REVISION_REQUIRED, 'Buram.');
        $this->review($this->birthCertificate, DocumentVerificationStatus::REJECTED, 'Bukan akta anak ini.');

        $this->assertHome('fix', 'Giliran Anda', 'Perbaiki 2 berkas', 'Mulai perbaiki', $this->documentUrl($this->familyCard))
            ->assertSee('Catatan panitia: Buram.')
            ->assertSee('Catatan panitia: Bukan akta anak ini.');
    }

    public function test_applicant_waits_again_after_the_returned_document_is_replaced(): void
    {
        $this->submit();
        $this->review($this->familyCard, DocumentVerificationStatus::REVISION_REQUIRED, 'Buram.');
        $this->review($this->familyCard, DocumentVerificationStatus::PENDING, null);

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
        $this->period->update(['end_date' => now()->subHour()]);

        $this->assertHome('fix_locked', 'Giliran Anda', 'Kartu Keluarga perlu diperbaiki')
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

        $this->assertHome('reopened', 'Giliran Anda', 'Perbaiki data Anda', 'Buka data saya', route('applicant.registration.review'))
            ->assertSee('Nama ibu belum sesuai KK.')
            ->assertSee('19 November 2026, 10.00 WIB');
    }

    public function test_verified_applicant_without_a_schedule_waits_for_it(): void
    {
        $this->submit();
        $this->registration->update(['verified_at' => now(), 'registration_number' => '270001']);

        $this->assertHome('waiting_schedule', 'Giliran panitia', 'Tunggu jadwal datang', 'Buat bukti pendaftaran', route('applicant.registration.pdf.final'));
    }

    public function test_scheduled_applicant_sees_the_day_and_time(): void
    {
        $this->schedule('2026-11-25');

        $this->assertHome('come_to_school', 'Giliran Anda', 'Datang ke madrasah')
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

        $this->assertHome('schedule_passed', 'Giliran Anda', 'Jadwal Anda sudah lewat');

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
        $this->registration->update(['status' => RegistrationStatus::SUBMITTED, 'submitted_at' => now()]);
    }

    private function schedule(string $date): void
    {
        $this->submit();
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $this->period->id,
            'interview_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);
        $this->registration->update([
            'verified_at' => now(),
            'registration_number' => '270001',
            'interview_batch_id' => $batch->id,
        ]);
    }
}
