<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\UploadPdfFixture;
use Tests\TestCase;

class DocumentVerificationTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\P07ReadyRegistration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
    }

    public function test_verification_queue_only_lists_submitted_registrations(): void
    {
        $submitted = $this->documentFor(Registration::factory()->submitted()->create());
        $draft = $this->documentFor(Registration::factory()->draft()->create());

        $response = $this->actingAs($this->admin())->get(route('admin.document-verification.index'));

        $response->assertOk()
            ->assertSee($submitted->registration->applicant->full_name)
            ->assertDontSee($draft->registration->applicant->full_name);
    }

    public function test_document_list_is_expanded_only_for_the_registration_under_review(): void
    {
        $admin = $this->admin();
        $reviewed = $this->readyRegistration();
        $waiting = $this->documentFor(Registration::factory()->submitted()->create())->registration;
        app(RegistrationReviewLeaseService::class)->acquire($reviewed, $admin);
        $this->actingAs($admin);

        $queue = $this->verificationPage(['period_id' => 'all']);
        $this->assertSame(1, $queue->query('//section[@data-heartbeat-url]/details[@open]')->length);
        $this->assertSame(1, $queue->query('//section[@data-review-card]/details[not(@open)]')->length);

        $single = $this->verificationPage(['registration_id' => $waiting->id]);
        $this->assertSame(1, $single->query('//section[@data-review-card]/details[@open]')->length);
    }

    /**
     * @param  array<string, int|string>  $query
     */
    private function verificationPage(array $query = []): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML(
            $this->get(route('admin.document-verification.index', $query))->assertOk()->getContent(),
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );

        return new DOMXPath($document);
    }

    public function test_admin_without_permission_is_forbidden_and_preview_is_private(): void
    {
        $admin = $this->admin();
        $admin->syncRoles([]);
        $document = $this->documentFor(Registration::factory()->submitted()->create());
        Storage::disk('ppdb_private')->put($document->file_path, '%PDF-test');

        $this->actingAs($admin)->get(route('admin.document-verification.index'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.document-verification.preview', [$document->registration, $document]))->assertOk();
        $other = $this->documentFor(Registration::factory()->submitted()->create());
        $this->actingAs($this->admin())->get(route('admin.document-verification.preview', [$document->registration, $other]))->assertNotFound();
    }

    public function test_approve_and_revision_requirements_are_recorded_in_history_and_audit(): void
    {
        $admin = $this->admin();
        $registration = $this->readyRegistration();
        $document = $registration->documents()->firstOrFail();
        $leases = app(RegistrationReviewLeaseService::class);
        $lease = $leases->acquire($registration, $admin);

        $this->actingAs($admin)->post(route('admin.document-verification.revision', [$registration, $document]), ['review_generation' => $lease->generation])->assertSessionHasErrors('reason');
        $this->post(route('admin.document-verification.revision', [$registration, $document]), ['reason' => 'Foto kurang jelas', 'review_generation' => $lease->generation])->assertSessionHas('success');
        $document->refresh();
        $this->assertSame(DocumentVerificationStatus::REVISION_REQUIRED, $document->verification_status);
        $this->assertSame('Foto kurang jelas', $document->verification_reason);
        $this->assertDatabaseHas('registration_document_verifications', ['registration_document_id' => $document->id, 'to_status' => 'REVISION_REQUIRED']);
        $this->post(route('admin.document-verification.approve', [$registration, $document]), ['review_generation' => $lease->generation])->assertSessionHas('error');
        $this->assertSame(DocumentVerificationStatus::REVISION_REQUIRED, $document->fresh()->verification_status);
        $user = $registration->applicant->user;
        $this->actingAs($user)->post(route('applicant.documents.upload', $document->document_requirement_id), [
            'registration_id' => $registration->id, 'expected_data_revision' => $registration->fresh()->data_revision,
            'file' => UploadedFile::fake()->createWithContent('correction.pdf', UploadPdfFixture::bytes()),
        ])->assertSessionHas('success');
        $registration->refresh();
        $this->post(route('applicant.registration.submit'), ['registration_id' => $registration->id, 'expected_data_revision' => $registration->data_revision, 'consent' => '1', 'consent_name' => 'Synthetic guardian'])->assertSessionHas('success');
        $lease = $leases->acquire($registration->fresh(), $admin);
        $this->actingAs($admin)->post(route('admin.document-verification.approve', [$registration, $document]), ['review_generation' => $lease->generation])->assertSessionHas('success');
        $this->assertDatabaseHas('admin_configuration_audit_logs', ['entity_type' => 'registration_document', 'entity_id' => $document->id, 'action' => 'verification_APPROVED', 'user_id' => $admin->id]);
    }

    public function test_draft_documents_cannot_be_verified(): void
    {
        $document = $this->documentFor(Registration::factory()->draft()->create());
        $this->actingAs($this->admin())->post(route('admin.document-verification.approve', [$document->registration, $document]))->assertNotFound();
    }

    public function test_approval_failure_returns_generic_error_without_internal_details(): void
    {
        $document = $this->documentFor(Registration::factory()->submitted()->create());
        Storage::disk('ppdb_private')->put($document->file_path, '%PDF-test');

        $this->mock(ApproveAndAssignQueueNumberAction::class, function ($mock): void {
            $mock->shouldReceive('execute')
                ->once()
                ->andThrow(new \RuntimeException('SQLSTATE[HY000]: General error: 1 UNIQUE constraint failed: registration_number'));
        });

        $response = $this->actingAs($this->admin())
            ->post(route('admin.document-verification.approve-registration', [$document->registration]));

        $response->assertRedirect()
            ->assertSessionHas('error');

        $errorMessage = session('error');
        $this->assertStringNotContainsString('SQLSTATE', $errorMessage);
        $this->assertStringNotContainsString('UNIQUE constraint', $errorMessage);
        $this->assertStringNotContainsString('registration_number', $errorMessage);
        $this->assertSame('Gagal mengesahkan berkas. Silakan coba lagi atau hubungi administrator sistem.', $errorMessage);
    }

    public function test_queue_shows_interview_batch_title_and_every_document_form_has_csrf_token(): void
    {
        $registration = $this->readyRegistration();
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $registration->admission_period_id,
            'title' => 'Hari 1 - Gelombang Pagi',
        ]);
        $registration->update(['interview_batch_id' => $batch->id]);
        $document = $registration->documents()->firstOrFail();
        $admin = $this->admin();
        app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);

        $response = $this->actingAs($admin)
            ->get(route('admin.document-verification.index'))
            ->assertOk()
            ->assertSee('Hari 1 - Gelombang Pagi')
            ->assertSee('staff-panel')
            ->assertDontSee('Terkunci')
            ->assertDontSee('>Segera</span>', false);

        foreach (['approve', 'revision', 'reject'] as $action) {
            $url = preg_quote(e(route('admin.document-verification.'.$action, [$registration, $document])), '/');
            $this->assertMatchesRegularExpression('/action="'.$url.'"[^>]*>\s*<input type="hidden" name="_token"/', $response->getContent());
        }
    }

    public function test_applicant_detail_shows_interview_batch_title(): void
    {
        $registration = Registration::factory()->submitted()->create(['verified_at' => now()]);
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $registration->admission_period_id,
            'title' => 'Hari 1 - Gelombang Pagi',
        ]);
        $registration->update(['interview_batch_id' => $batch->id]);

        $this->actingAs($this->admin())
            ->get(route('admin.applicants.show', $registration))
            ->assertOk()
            ->assertSee('Hari 1 - Gelombang Pagi')
            ->assertDontSee('Belum Ditentukan');
    }

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function documentFor(Registration $registration): RegistrationDocument
    {
        $period = AdmissionPeriod::findOrFail($registration->admission_period_id);
        $programId = AdmissionPeriodProgram::findOrFail($registration->admission_period_program_id)->program_id;
        $requirement = DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => $programId]);

        return RegistrationDocument::factory()->create(['registration_id' => $registration->id, 'document_requirement_id' => $requirement->id]);
    }
}
