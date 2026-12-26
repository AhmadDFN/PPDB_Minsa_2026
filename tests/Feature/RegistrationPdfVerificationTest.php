<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Enums\PdfDocumentType;
use App\Models\InterviewBatch;
use App\Models\RegistrationPdfVersion;
use App\Models\User;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistrationPdfVerificationTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\P07ReadyRegistration;

    public function test_valid_token_shows_minimal_public_verification_without_applicant_pii(): void
    {
        Storage::fake('ppdb_private');
        $token = str_repeat('a', 64);
        $version = $this->createFinalVersion($token);

        $this->get(route('public.registration-pdfs.verify', [
            'token' => $token,
            'registration_number' => $version->registration->registration_number,
        ]))
            ->assertOk()
            ->assertSee('Dokumen valid dan merupakan versi terbaru.')
            ->assertSee($version->registration->registration_number)
            ->assertSee(strtoupper(substr($version->file_hash, 0, 16)))
            ->assertDontSee($version->registration->applicant->full_name)
            ->assertDontSee($version->registration->applicant->user->getDecryptedNik())
            ->assertDontSee('Unduh PDF');
    }

    public function test_verification_rejects_a_mismatched_registration_number(): void
    {
        Storage::fake('ppdb_private');
        $token = str_repeat('b', 64);
        $version = $this->createFinalVersion($token);

        $this->get(route('public.registration-pdfs.verify', [
            'token' => $token,
            'registration_number' => 'PPDB/WRONG/00000',
        ]))->assertNotFound();
    }

    public function test_verification_marks_old_or_corrupted_pdf_as_unverified(): void
    {
        Storage::fake('ppdb_private');
        $token = str_repeat('c', 64);
        $version = $this->createFinalVersion($token);
        $version->registration->update(['data_revision' => 2]);

        $this->get(route('public.registration-pdfs.verify', [
            'token' => $token,
            'registration_number' => $version->registration->registration_number,
        ]))
            ->assertOk()
            ->assertSee('data pendaftaran telah berubah');

        Storage::disk('ppdb_private')->put($version->file_path, "%PDF-1.7\nTampered content");

        $this->get(route('public.registration-pdfs.verify', [
            'token' => $token,
            'registration_number' => $version->registration->registration_number,
        ]))
            ->assertOk()
            ->assertSee('Dokumen tidak dapat diverifikasi.');
    }

    public function test_unknown_verification_token_returns_404(): void
    {
        $this->get(route('public.registration-pdfs.verify', [
            'token' => str_repeat('d', 64),
            'registration_number' => 'PPDB/2026/REGULER/00001',
        ]))->assertNotFound();
    }

    private function createFinalVersion(string $token): RegistrationPdfVersion
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $registration = $this->readyRegistration();
        $actor = User::factory()->admin()->create();
        $actor->assignRole('admin_ppdb');
        InterviewBatch::factory()->create([
            'admission_period_id' => $registration->admission_period_id,
            'batch_number' => 1, 'schedule_kind' => 'common', 'sequence_start' => 101,
            'sequence_end' => 170, 'quota' => 70, 'reserved_slots' => 0,
            'interview_date' => now()->addDay()->toDateString(),
        ]);
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($registration, $actor);
        $registration = app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $actor, null, null, $lease->generation)->fresh();
        $path = 'ppdb/pdfs/'.$registration->id.'/final/version-1.pdf';
        $contents = "%PDF-1.7\nVerified registration document";
        Storage::disk('ppdb_private')->put($path, $contents);

        return RegistrationPdfVersion::factory()->final()->create([
            'registration_id' => $registration->id,
            'document_type' => PdfDocumentType::FINAL,
            'version_number' => 1,
            'data_revision' => $registration->data_revision,
            'schedule_revision' => $registration->schedule_revision,
            'file_path' => $path,
            'file_hash' => hash('sha256', $contents),
            'storage_disk' => 'ppdb_private',
            'mime_type' => 'application/pdf',
            'file_size_bytes' => strlen($contents),
            'verification_token_hash' => hash('sha256', $token),
        ]);
    }
}
