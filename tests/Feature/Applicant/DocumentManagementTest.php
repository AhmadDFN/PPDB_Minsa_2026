<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Actions\Document\UploadRegistrationDocumentAction;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationDocumentRevision;
use App\Models\User;
use App\Services\Registration\RegistrationEditService;
use App\Support\NikManager;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\UploadPdfFixture;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_document_names_and_incomplete_images_leave_no_file(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');
        $png = UploadedFile::fake()->image('sample.png', 30, 40)->get();
        foreach (['scan.txt.png' => $png, 'scan.png' => substr($png, 0, 32),  'incomplete.pdf' => "%PDF-1.4\nunfinished", 'empty.png' => '', 'scan.pdf' => $png] as $name => $bytes) {
            $this->actingAs($user)->post(route('applicant.documents.upload', $requirement->id), [
                'file' => UploadedFile::fake()->createWithContent($name, $bytes),
            ])->assertSessionHasErrors('file');
            $this->assertDatabaseCount('registration_documents', 0);
            $this->assertSame([], Storage::disk('ppdb_private')->allFiles());
        }
    }

    public function test_dots_followed_by_digits_or_spaces_are_allowed_but_hidden_extensions_are_not(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');
        $upload = fn (string $name) => $this->actingAs($user)->post(route('applicant.documents.upload', $requirement->id), [
            'file' => $this->pdfFile($name, 1024),
        ]);

        foreach (['surat.php.pdf', 'surat.pdf.pdf', 'surat. .php.pdf', '.php.pdf', 'surat..pdf'] as $name) {
            $upload($name)->assertSessionHasErrors('file');
            $this->assertDatabaseCount('registration_documents', 0);
        }

        foreach (['WhatsApp Image 2026-12-25 at 10.30.15.pdf', 'KK Moh. Ali.pdf'] as $name) {
            $upload($name)->assertSessionHasNoErrors();
            $this->assertSame($name, RegistrationDocument::sole()->original_name);
        }
    }

    public function test_rehearsal_special_filename_preview(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');
        foreach (['Éka.pdf', 'Foto 100%.pdf', 'Pas Foto – 100%.png'] as $name) {
            $this->actingAs($user)->post(route('applicant.documents.upload', $requirement->id), [
                'file' => str_ends_with($name, '.png') ? UploadedFile::fake()->image($name, 30, 40) : $this->pdfFile($name, 1024),
            ])->assertSessionHasNoErrors();
            $response = $this->get(route('applicant.documents.preview', RegistrationDocument::sole()->id))->assertOk();
            $this->assertStringContainsString(rawurlencode($name), $response->headers->get('Content-Disposition'));
        }
        $revision = RegistrationDocumentRevision::oldest('id')->firstOrFail();
        $preview = $this->get(route('applicant.documents.revisions.preview', [RegistrationDocument::sole()->id, $revision->id]))->assertOk();
        $this->assertStringContainsString(rawurlencode('Éka.pdf'), $preview->headers->get('Content-Disposition'));
    }

    private function createRegistration(?int $limitKb = null): array
    {
        $nik = sprintf('3573%012d', User::query()->count() + 1);
        $user = User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);
        $period = AdmissionPeriod::factory()->create(
            AdmissionPeriod::query()->where('is_active', true)->exists()
                ? ['status' => AdmissionPeriodStatus::CLOSED, 'is_active' => false]
                : ['status' => AdmissionPeriodStatus::ACTIVE, 'is_active' => true],
        );
        $program = Program::factory()->create();
        $periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => $program->id,
            'is_active' => true,
        ]);
        $registration = Registration::query()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::DRAFT,
            'data_revision' => 1,
        ]);
        $requirement = DocumentRequirement::factory()->create(array_filter([
            'admission_period_id' => $period->id,
            'program_id' => null,
            'max_size_kb' => $limitKb,
        ], static fn ($value) => $value !== null));

        return [$user, $applicant, $registration, $requirement];
    }

    private function pdfFile(string $name, int $sizeBytes): UploadedFile
    {
        $content = UploadPdfFixture::bytes($sizeBytes);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_guest_cannot_view_document_management_or_private_files(): void
    {
        $this->get(route('applicant.documents.index'))->assertRedirect(route('login'));
    }

    public function test_photo_guidance_is_shown_only_on_the_photo_requirement(): void
    {
        [$user, , $registration] = $this->createRegistration();
        DocumentRequirement::factory()->create([
            'admission_period_id' => $registration->admission_period_id, 'program_id' => null,
            'code' => 'FOTO', 'name' => 'Pas Foto Calon Siswa (3x4)', 'is_required' => true,
        ]);

        $response = $this->actingAs($user)->get(route('applicant.documents.index'))->assertOk()->assertSeeInOrder([
            'Pas Foto Calon Siswa (3x4)', 'Ketentuan foto', 'Foto anak sendiri', 'Foto formal', 'Pakaian bebas, yang penting rapi.', 'Pastikan wajah anak terlihat jelas.',
        ]);
        $this->assertSame(1, substr_count((string) $response->getContent(), 'Ketentuan foto'));
    }

    public function test_applicant_can_view_document_requirements_and_upload_form(): void
    {
        [$user, $applicant, $registration, $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');

        $this->assertSame(
            $registration->id,
            app(RegistrationEditService::class)->registrationForApplicant($applicant)?->id,
        );

        $this->actingAs($user)
            ->get(route('applicant.documents.index'))
            ->assertOk()
            ->assertSee($requirement->name)
            ->assertSee('5 MB')
            ->assertSee(route('applicant.documents.upload', $requirement->id), false);
    }

    public function test_applicant_can_upload_file_below_global_limit(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('bukti.pdf', 100 * 1024)],
        );

        $response->assertRedirect(route('applicant.documents.index'));
        $this->assertDatabaseCount('registration_documents', 1);
        $document = RegistrationDocument::firstOrFail();
        $this->assertStringStartsWith('ppdb/documents/', $document->file_path);
        $this->assertSame(
            hash_file('sha256', Storage::disk('ppdb_private')->path($document->file_path)),
            $document->file_hash,
        );
    }

    public function test_file_exactly_5120_kb_is_accepted(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('batas.pdf', 5120 * 1024)],
        );

        $response->assertRedirect(route('applicant.documents.index'));
        $document = RegistrationDocument::firstOrFail();
        $this->assertSame(5120 * 1024, $document->file_size_bytes);
        $this->assertSame(64, strlen($document->file_hash));
    }

    public function test_file_above_global_limit_is_rejected(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('terlalu-besar.pdf', 5120 * 1024 + 1)],
        );

        $response->assertSessionHasErrors([
            'file' => 'Ukuran berkas tidak boleh lebih dari 5120 KB.',
        ]);
        $this->assertDatabaseCount('registration_documents', 0);
    }

    public function test_smaller_per_document_limit_is_enforced(): void
    {
        [$user, , , $requirement] = $this->createRegistration(64);
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('diatas-limit.pdf', 65 * 1024)],
        );

        $response->assertSessionHasErrors([
            'file' => 'Ukuran berkas tidak boleh lebih dari 64 KB.',
        ]);
        $this->assertDatabaseCount('registration_documents', 0);

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('dibawah-limit.pdf', 64 * 1024)],
        )->assertRedirect(route('applicant.documents.index'));
        $this->assertDatabaseCount('registration_documents', 1);
    }

    public function test_document_requirement_cannot_exceed_global_limit(): void
    {
        [, , $registration] = $this->createRegistration();

        try {
            DocumentRequirement::factory()->create([
                'admission_period_id' => $registration->admission_period_id,
                'max_size_kb' => 15361,
            ]);
            $this->fail('A document requirement above the global limit should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('max_size_kb', $exception->errors());
        }
    }

    public function test_invalid_extension_and_mime_spoofing_are_rejected(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('dokumen.txt', 1024)],
        )->assertSessionHasErrors('file');

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('dokumen.jpg', 1024)],
        )->assertSessionHasErrors('file');

        $this->assertDatabaseCount('registration_documents', 0);
    }

    public function test_applicant_cannot_access_another_applicants_document(): void
    {
        [$owner, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');
        $this->actingAs($owner)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('milik-pemilik.pdf', 1024)],
        );
        $document = RegistrationDocument::firstOrFail();
        [$otherApplicant] = $this->createRegistration();

        $this->actingAs($otherApplicant)
            ->get(route('applicant.documents.preview', $document->id))
            ->assertNotFound();

        $this->actingAs($otherApplicant)
            ->get(route('applicant.documents.download', $document->id))
            ->assertNotFound();
    }

    public function test_replacement_preserves_old_file_and_exposes_private_revision_history(): void
    {
        [$user, , , $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');
        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('pertama.pdf', 1024)],
        )->assertRedirect(route('applicant.documents.index'));
        $document = RegistrationDocument::firstOrFail();
        $oldPath = $document->file_path;

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            [
                'file' => $this->pdfFile('pengganti.pdf', 2048),
                'reason' => 'Hasil pindai <script>alert(1)</script>',
            ],
        )->assertRedirect(route('applicant.documents.index'));

        $document->refresh();
        $revision = RegistrationDocumentRevision::firstOrFail();
        $this->assertNotSame($oldPath, $document->file_path);
        Storage::disk('ppdb_private')->assertExists($oldPath);
        Storage::disk('ppdb_private')->assertExists($document->file_path);
        $this->assertSame($oldPath, $revision->file_path);
        $this->assertSame('Hasil pindai <script>alert(1)</script>', $revision->reason);

        $this->actingAs($user)
            ->get(route('applicant.documents.index'))
            ->assertOk()
            ->assertSee('Hasil pindai &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->actingAs($user)
            ->get(route('applicant.documents.revisions.preview', [$document->id, $revision->id]))
            ->assertOk();
        $this->actingAs($user)
            ->get(route('applicant.documents.revisions.download', [$document->id, $revision->id]))
            ->assertOk();
    }

    public function test_database_failure_cleans_newly_stored_file(): void
    {
        [, , $registration, $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');
        $event = 'eloquent.creating: '.RegistrationDocument::class;
        Event::listen($event, static function (): void {
            throw new RuntimeException('Simulated database persistence failure.');
        });

        try {
            app(UploadRegistrationDocumentAction::class)->execute(
                $registration,
                $requirement,
                $this->pdfFile('gagal-simpan.pdf', 1024),
            );
            $this->fail('The simulated database failure should be surfaced.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated database persistence failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }

        $this->assertSame([], Storage::disk('ppdb_private')->allFiles());
        $this->assertDatabaseCount('registration_documents', 0);
    }

    public function test_dashboard_includes_document_completeness(): void
    {
        [$user, , $registration, $requirement] = $this->createRegistration();
        Storage::fake('ppdb_private');

        $this->actingAs($user)
            ->get(route('applicant.dashboard'))
            ->assertOk()
            ->assertSee('0 dari 1 berkas wajib');

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('lengkap.pdf', 1024)],
        );

        $this->actingAs($user)
            ->get(route('applicant.dashboard'))
            ->assertOk()
            ->assertSee('1 dari 1 berkas wajib');

        $this->assertSame($registration->id, RegistrationDocument::firstOrFail()->registration_id);
    }

    public function test_file_just_over_5120_kb_is_accepted_when_requirement_allows(): void
    {
        [$user, , , $requirement] = $this->createRegistration(15360);
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('diatas-lima-mb.pdf', 5121 * 1024)],
        );

        $response->assertRedirect(route('applicant.documents.index'));
        $this->assertDatabaseCount('registration_documents', 1);
        $this->assertSame(5121 * 1024, RegistrationDocument::firstOrFail()->file_size_bytes);
    }

    public function test_file_exactly_15360_kb_is_accepted_at_absolute_boundary(): void
    {
        [$user, , , $requirement] = $this->createRegistration(15360);
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('batas-absolut.pdf', 15360 * 1024)],
        );

        $response->assertRedirect(route('applicant.documents.index'));
        $this->assertSame(15360 * 1024, RegistrationDocument::firstOrFail()->file_size_bytes);
    }

    public function test_file_above_absolute_boundary_is_rejected_with_dynamic_message(): void
    {
        [$user, , , $requirement] = $this->createRegistration(15360);
        Storage::fake('ppdb_private');

        $response = $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('melebihi-absolut.pdf', 15360 * 1024 + 1)],
        );

        $response->assertSessionHasErrors([
            'file' => 'Ukuran berkas tidak boleh lebih dari 15360 KB.',
        ]);
        $this->assertDatabaseCount('registration_documents', 0);
    }

    public function test_lowered_global_clamps_uploads_and_preserves_legacy_requirement_row(): void
    {
        [$user, , , $requirement] = $this->createRegistration(5120);
        Storage::fake('ppdb_private');
        config(['ppdb.documents.global_max_size_kb' => 1024]);

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('diatas-global-turun.pdf', 2048 * 1024)],
        )->assertSessionHasErrors([
            'file' => 'Ukuran berkas tidak boleh lebih dari 1024 KB.',
        ]);
        $this->assertDatabaseCount('registration_documents', 0);

        $this->actingAs($user)->post(
            route('applicant.documents.upload', $requirement->id),
            ['file' => $this->pdfFile('tepat-global-turun.pdf', 1024 * 1024)],
        )->assertRedirect(route('applicant.documents.index'));
        $this->assertDatabaseCount('registration_documents', 1);

        $this->assertSame(5120, $requirement->fresh()->max_size_kb);
    }

    public function test_admin_new_requirement_default_matches_effective_global(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('superadmin');

        $this->actingAs($admin)
            ->get(route('admin.document-requirements.create'))
            ->assertOk()
            ->assertSee('value="15360"', false);
    }

    public function test_admin_can_store_requirement_at_effective_global_and_rejects_above_it(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('superadmin');
        $period = AdmissionPeriod::factory()->create();

        $payload = [
            'admission_period_id' => $period->id,
            'program_id' => '',
            'code' => 'DOC_15MB',
            'name' => 'Dokumen 15 MB',
            'description' => '',
            'is_required' => '1',
            'allowed_mimes' => 'application/pdf,image/jpeg,image/png',
            'max_size_kb' => 15360,
            'sort_order' => 1,
        ];

        $this->actingAs($admin)
            ->post(route('admin.document-requirements.store'), $payload)
            ->assertRedirect(route('admin.document-requirements.index'));
        $this->assertDatabaseHas('document_requirements', ['code' => 'DOC_15MB', 'max_size_kb' => 15360]);

        $payload['code'] = 'DOC_16MB';
        $payload['max_size_kb'] = 15361;
        $this->actingAs($admin)
            ->post(route('admin.document-requirements.store'), $payload)
            ->assertSessionHasErrors('max_size_kb');
        $this->assertDatabaseMissing('document_requirements', ['code' => 'DOC_16MB']);
    }
}
