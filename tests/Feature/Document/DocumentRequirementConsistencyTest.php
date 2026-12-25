<?php

declare(strict_types=1);

namespace Tests\Feature\Document;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Actions\Registration\SubmitRegistrationAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\ApplicantEducation;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Document\DocumentCompletenessService;
use App\Services\Document\DocumentRequirementService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * UAT-01 — Document requirement consistency.
 *
 * The effective requirement set must be identical for the applicant view,
 * completeness calculation, submit validation, verification, approval and
 * interview gating. The NISN exclusion (nisn_unavailable_reason) applies
 * everywhere. The submit gate only checks presence; the approval/interview
 * gates additionally require APPROVED.
 */
class DocumentRequirementConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private AdmissionPeriod $period;

    private AdmissionPeriodProgram $periodProgram;

    private Program $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');

        $this->period = AdmissionPeriod::factory()->create(['status' => 'active', 'is_active' => true]);
        $this->program = Program::factory()->create(['code' => 'REGULER', 'is_active' => true]);
        $this->periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $this->period->id,
            'program_id' => $this->program->id,
            'is_active' => true,
        ]);
    }

    public function test_nisn_requirement_is_excluded_everywhere_when_reason_recorded(): void
    {
        $registration = $this->registration(nisnUnavailableReason: 'Belum terbit');
        $nisn = $this->requirement('NISN', required: true);
        $kk = $this->requirement('KK', required: true);

        $service = app(DocumentRequirementService::class);

        $effective = $service->requiredForRegistration($registration)->pluck('code')->all();
        $this->assertNotContains('NISN', $effective, 'NISN must be excluded when a reason is recorded.');
        $this->assertContains('KK', $effective);

        // Applicant view (forRegistration) must agree with the required set.
        $viewCodes = $service->forRegistration($registration)->pluck('code')->all();
        $this->assertNotContains('NISN', $viewCodes);
        $this->assertContains('KK', $viewCodes);

        // Only KK is required now; uploading it makes the registration complete
        // and lets the approval gate pass without any NISN document.
        $this->document($registration, $kk, DocumentVerificationStatus::APPROVED);

        $summary = app(DocumentCompletenessService::class)->summarize($registration);
        $this->assertSame(1, $summary['required_count']);
        $this->assertTrue($summary['is_complete'], 'KK-only set must be considered complete.');
        $this->assertTrue($registration->fresh()->hasAllRequiredDocumentsApproved());

        $approved = $this->approve($this->submit($registration));
        $this->assertNotNull($approved->registration_number);

        // NISN requirement row still exists in the period, just not effective here.
        $this->assertDatabaseHas('document_requirements', ['id' => $nisn->id]);
    }

    public function test_nisn_required_but_not_available_blocks_until_approved(): void
    {
        $registration = $this->registration(); // no exclusion reason
        $nisn = $this->requirement('NISN', required: true);
        $kk = $this->requirement('KK', required: true);

        $service = app(DocumentRequirementService::class);
        $this->assertContains('NISN', $service->requiredForRegistration($registration)->pluck('code')->all());

        // KK uploaded and approved, NISN missing entirely.
        $this->document($registration, $kk, DocumentVerificationStatus::APPROVED);

        $summary = app(DocumentCompletenessService::class)->summarize($registration);
        $this->assertSame(2, $summary['required_count']);
        $this->assertFalse($summary['is_complete']);
        $this->assertContains('Bukti NISN', $summary['missing']);
        $this->assertFalse($registration->fresh()->hasAllRequiredDocumentsApproved());

        $this->expectException(ValidationException::class);
        $this->submit($registration);
    }

    public function test_other_required_document_missing_blocks_submit_gate_and_approval(): void
    {
        $registration = $this->registration();
        $kk = $this->requirement('KK', required: true);
        $akta = $this->requirement('AKTA', required: true);

        $documentService = app(DocumentRequirementService::class);
        $missing = $documentService->missingRequiredUploads($registration->fresh(['admissionPeriodProgram.program']));
        $this->assertEqualsCanonicalizing(['KK', 'AKTA'], $missing->pluck('code')->all());

        // Only KK present → AKTA still reported as a missing upload.
        $this->document($registration, $kk, DocumentVerificationStatus::PENDING);
        $missing = $documentService->missingRequiredUploads($registration->fresh(['admissionPeriodProgram.program']));
        $this->assertSame(['AKTA'], $missing->pluck('code')->all());

        // Approving only KK must not satisfy the approval gate (AKTA pending upload).
        $this->document($registration, $akta, DocumentVerificationStatus::PENDING);
        $this->assertFalse($registration->fresh()->hasAllRequiredDocumentsApproved());

        $registration = $this->submit($registration);
        try {
            $this->approve($registration);
            $this->fail('Pending required documents must block approval.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('documents', $e->errors());
        }
    }

    public function test_all_required_documents_approved_passes_every_gate(): void
    {
        $registration = $this->registration();
        $kk = $this->requirement('KK', required: true);
        $akta = $this->requirement('AKTA', required: true);
        $this->requirement('PIAGAM', required: false);

        $this->document($registration, $kk, DocumentVerificationStatus::APPROVED);
        $this->document($registration, $akta, DocumentVerificationStatus::APPROVED);

        $fresh = $registration->fresh(['admissionPeriodProgram.program']);
        $this->assertTrue($fresh->hasAllRequiredDocumentsApproved());

        $summary = app(DocumentCompletenessService::class)->summarize($fresh);
        $this->assertSame(2, $summary['required_count'], 'Optional requirement must not count as required.');
        $this->assertTrue($summary['is_complete']);

        $this->assertTrue(
            app(DocumentRequirementService::class)->unapprovedRequiredForRegistration($fresh)->isEmpty()
        );

        $approved = $this->approve($this->submit($fresh));
        $this->assertNotNull($approved->registration_number);
        $this->assertNotNull($approved->verified_at);
    }

    private function requirement(string $code, bool $required): DocumentRequirement
    {
        return DocumentRequirement::factory()->create([
            'admission_period_id' => $this->period->id,
            'program_id' => null,
            'code' => $code,
            'name' => strtoupper($code) === 'NISN' ? 'Bukti NISN' : $code,
            'is_required' => $required,
        ]);
    }

    private function registration(?string $nisnUnavailableReason = null): Registration
    {
        $user = User::factory()->applicant()->create();
        $applicant = Applicant::factory()->create([
            'user_id' => $user->id,
            'nisn_unavailable_reason' => $nisnUnavailableReason,
        ]);

        ApplicantAddress::factory()->create(['applicant_id' => $applicant->id, 'distance_to_school_km' => 2]);
        ApplicantGuardian::factory()->father()->create(['applicant_id' => $applicant->id]);
        ApplicantGuardian::factory()->mother()->create(['applicant_id' => $applicant->id]);
        ApplicantEducation::factory()->create(['applicant_id' => $applicant->id]);

        return Registration::factory()->draft()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgram->id,
        ]);
    }

    private function document(Registration $registration, DocumentRequirement $requirement, DocumentVerificationStatus $status): RegistrationDocument
    {
        $document = RegistrationDocument::factory()->create([
            'registration_id' => $registration->id,
            'document_requirement_id' => $requirement->id,
            'verification_status' => $status,
        ]);

        // Completeness checks the file exists on disk; write it to the fake disk.
        Storage::disk('ppdb_private')->put($document->file_path, 'synthetic');

        return $document;
    }

    private function submit(Registration $registration): Registration
    {
        return app(SubmitRegistrationAction::class)->execute($registration->applicant->user, 'Synthetic guardian', null, null, $registration->id, $registration->data_revision);
    }

    private function approve(Registration $registration): Registration
    {
        $actor = $this->admin();
        $generation = app(RegistrationReviewLeaseService::class)->acquire($registration, $actor)->generation;

        return app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $actor, null, null, $generation);
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole('admin_ppdb');

        return $user;
    }
}
