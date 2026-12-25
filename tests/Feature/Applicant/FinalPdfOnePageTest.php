<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Actions\Registration\GenerateRegistrationPdfAction;
use App\Enums\DocumentVerificationStatus;
use App\Enums\PdfDocumentType;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Registration\RegistrationReviewLeaseService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class FinalPdfOnePageTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    private ?ViewContract $finalView = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('ppdb_private');
        $this->seed(RoleAndPermissionSeeder::class);
        View::composer('pdf.registration.final', function (ViewContract $view): void {
            $this->finalView = $view;
        });
    }

    public function test_regular_final_pdf_is_one_page_with_the_owner_layout(): void
    {
        $registration = $this->approvedRegistration();
        $applicant = $registration->applicant;
        $applicant->father->update(['is_alive' => false, 'status_label' => 'Tidak di ketahui']);

        $this->assertSame(1, $this->pageCount($this->finalPdf($registration)));

        $html = $this->finalHtml();
        foreach (['FORMULIR PENDAFTARAN (PMB)', 'MIN 1 KOTA MADIUN', 'DATA SISWA', 'DATA ORANG TUA', 'JADWAL', 'REGULER', 'Tidak diketahui', 'Yang membuat pernyataan', 'Synthetic guardian', 'BTA dan Calistung', '2000'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString((string) $registration->registration_number, $html);
        $this->assertStringNotContainsString('DATA WALI', $html);
        $this->assertStringNotContainsString($applicant->user->getDecryptedNik(), $html);
        $this->assertStringNotContainsString((string) $applicant->father->nik, $html);
        $this->assertStringNotContainsString('/verifikasi/', $html);
    }

    public function test_final_pdf_qr_contains_only_the_registration_number(): void
    {
        $registration = $this->approvedRegistration();
        $this->finalPdf($registration);

        $expected = (new Writer(new ImageRenderer(new RendererStyle(160, 2), new SvgImageBackEnd)))
            ->writeString((string) $registration->registration_number);

        $this->assertSame(
            'data:image/svg+xml;base64,'.base64_encode($expected),
            $this->finalView?->getData()['qrCodeDataUri'],
        );
    }

    public function test_unggulan_final_pdf_with_guardian_and_two_schedules_is_one_page(): void
    {
        $registration = $this->approvedRegistration(unggulan: true, guardian: true);

        $this->assertSame(1, $this->pageCount($this->finalPdf($registration)));

        $html = $this->finalHtml();
        foreach (['UNGGULAN', 'DATA WALI', 'BTA dan Calistung', 'Psikologi'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_longest_accepted_data_still_fits_one_page_without_being_cut(): void
    {
        $registration = $this->approvedRegistration(unggulan: true, guardian: true);
        $applicant = $registration->applicant;
        $name = $this->longText('Muḥammad', 255);
        $place = $this->longText('Kabupaten', 100);
        $address = $this->longText('Jalan Mawar', 500);
        $applicant->update(['full_name' => $name, 'birth_place' => $place]);
        $applicant->education->update(['school_name' => $this->longText('Taman', 255)]);
        $region = ['address_line' => $address, 'kelurahan' => $place, 'kecamatan' => $place, 'city' => $place, 'province' => $place];
        $applicant->address->update($region);
        foreach ($applicant->guardians as $guardian) {
            $guardian->update(['name' => $name, 'birth_place' => $place, ...$region]);
        }
        $registration->consent->forceFill(['accepted_by_name' => $name])->saveQuietly();

        $this->assertSame(1, $this->pageCount($this->finalPdf($registration)));
        $this->assertStringContainsString($address, $this->finalHtml());
    }

    private function approvedRegistration(bool $unggulan = false, bool $guardian = false): Registration
    {
        if ($unggulan) {
            Program::query()->firstOrCreate(['code' => 'REGULER'], ['name' => 'Reguler', 'is_active' => true]);
        }
        $registration = $this->readyRegistration();
        if ($guardian) {
            ApplicantGuardian::factory()->guardian()->create(['applicant_id' => $registration->applicant_id]);
        }
        if ($unggulan) {
            $registration->admissionPeriodProgram->program->update(['code' => 'UNGGULAN', 'name' => 'Unggulan']);
        }
        foreach (['common', 'psychology'] as $index => $kind) {
            InterviewBatch::factory()->create([
                'admission_period_id' => $registration->admission_period_id,
                'batch_number' => $index + 1, 'schedule_kind' => $kind,
                'sequence_start' => 1, 'sequence_end' => 70, 'quota' => 70, 'reserved_slots' => 0,
                'interview_date' => now()->addDays($index + 1)->toDateString(),
            ]);
        }
        $this->addPhoto($registration);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);

        return app(ApproveAndAssignQueueNumberAction::class)
            ->execute($registration, $admin, null, null, $lease->generation)
            ->fresh();
    }

    private function addPhoto(Registration $registration): void
    {
        $requirement = DocumentRequirement::factory()->create([
            'admission_period_id' => $registration->admission_period_id, 'program_id' => null,
            'code' => 'PAS_FOTO', 'name' => 'Pas Foto Calon Siswa', 'is_required' => false,
        ]);
        $document = RegistrationDocument::factory()->create([
            'registration_id' => $registration->id, 'document_requirement_id' => $requirement->id,
            'file_path' => 'ppdb/documents/pas-foto.jpg', 'mime_type' => 'image/jpeg',
        ]);
        Storage::disk('ppdb_private')->put($document->file_path, UploadedFile::fake()->image('pas-foto.jpg', 400, 600)->getContent());
    }

    private function finalPdf(Registration $registration): string
    {
        $version = app(GenerateRegistrationPdfAction::class)
            ->execute($registration, $registration->applicant->user, PdfDocumentType::FINAL);
        $bytes = (string) Storage::disk('ppdb_private')->get($version->file_path);
        if ($directory = getenv('PDF_SAMPLE_DIR')) {
            file_put_contents($directory.'/'.$this->name().'.pdf', $bytes);
        }

        return $bytes;
    }

    private function finalHtml(): string
    {
        $this->assertNotNull($this->finalView);

        return html_entity_decode($this->finalView->render(), ENT_QUOTES);
    }

    private function pageCount(string $pdf): int
    {
        return (int) preg_match_all('~/Type\s*/Page\b(?!s)~', $pdf);
    }

    private function longText(string $word, int $length): string
    {
        return rtrim(mb_substr(str_repeat($word.' ', $length), 0, $length - 1)).'Z';
    }
}
