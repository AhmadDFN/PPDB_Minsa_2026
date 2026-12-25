<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Actions\Registration\GenerateRegistrationPdfAction;
use App\Actions\Registration\OpenRegistrationReopenAction;
use App\Enums\DocumentVerificationStatus;
use App\Enums\PdfDocumentType;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\ApplicantEducation;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\RegistrationLog;
use App\Models\User;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Services\Registration\VerificationQueueService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class P07SubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('ppdb_private');

    }

    private function fixture(?AdmissionPeriod $period = null, ?AdmissionPeriodProgram $program = null, ?DocumentRequirement $requirement = null, string $pathway = 'umum'): Registration
    {
        $period ??= AdmissionPeriod::factory()->active()->create(['start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $program ??= AdmissionPeriodProgram::factory()->create(['admission_period_id' => $period->id, 'program_id' => Program::factory()->create(['code' => 'REGULER', 'is_active' => true])->id, 'is_active' => true]);
        $requirement ??= DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'is_required' => true]);
        $user = User::factory()->applicant()->create(['password_is_initial' => false]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);
        ApplicantAddress::factory()->create(['applicant_id' => $applicant->id, 'distance_to_school_km' => 2]);
        ApplicantGuardian::factory()->father()->create(['applicant_id' => $applicant->id]);
        ApplicantGuardian::factory()->mother()->create(['applicant_id' => $applicant->id]);
        ApplicantEducation::factory()->create(['applicant_id' => $applicant->id]);
        $registration = Registration::factory()->create(['applicant_id' => $applicant->id, 'admission_period_id' => $period->id, 'admission_period_program_id' => $program->id, 'pathway' => $pathway]);
        $doc = RegistrationDocument::factory()->create(['registration_id' => $registration->id, 'document_requirement_id' => $requirement->id, 'verification_status' => DocumentVerificationStatus::PENDING]);
        Storage::disk('ppdb_private')->put($doc->file_path, 'synthetic document');

        return $registration;
    }

    private function payload(Registration $registration): array
    {
        return ['registration_id' => $registration->id, 'expected_data_revision' => $registration->data_revision, 'consent' => '1', 'consent_name' => 'Synthetic guardian'];
    }

    private function submit(Registration $registration): Registration
    {
        $this->actingAs($registration->applicant->user)->post(route('applicant.registration.submit'), $this->payload($registration))
            ->assertSessionHas('success');

        return $registration->fresh();
    }

    private function reviewer(): User
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('admin_ppdb');

        return $actor;
    }

    private function acquire(Registration $registration, User $actor): int
    {
        return app(RegistrationReviewLeaseService::class)->acquire($registration, $actor)->generation;
    }

    private function approvalRejected(Registration $registration, User $actor, ?int $generation, string $field): void
    {
        try {
            app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $actor, null, null, $generation);
            $this->fail('Approval should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_approval_enforces_fifo_and_generation_then_keeps_number_on_reverify(): void
    {
        $first = $this->submit($this->fixture());
        $this->travel(1)->minutes();
        $second = $this->submit($this->fixture($first->admissionPeriod, $first->admissionPeriodProgram, $first->documents()->firstOrFail()->requirement));
        $actor = $this->reviewer();
        $first->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $second->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $firstGeneration = $this->acquire($first, $actor);
        $secondGeneration = $this->acquire($second, $actor);
        $this->approvalRejected($second, $actor, $secondGeneration, 'registration');
        $this->approvalRejected($first, $actor, null, 'review_generation');
        $this->assertDatabaseCount('yearly_registration_sequences', 0);
        $action = app(ApproveAndAssignQueueNumberAction::class);
        $approved = $action->execute($first, $actor, null, null, $firstGeneration);
        $this->assertTrue($approved->isVerified());
        $number = $approved->registration_number;
        $sequence = $approved->queue_sequence;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $number);
        $this->assertSame($number, $action->execute($approved, $actor)->registration_number);
        $other = $action->execute($second, $actor, null, null, $secondGeneration);
        $this->assertSame($sequence + 1, $other->queue_sequence);
        $this->assertNotSame($number, $other->registration_number);

        // Explicit existing reopen permits correction, not reallocation of official identity.
        $first->admissionPeriod->update(['is_active' => false, 'status' => 'closed']);
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        $window = app(OpenRegistrationReopenAction::class)->execute($approved, $super, 'Synthetic correction', now()->addHour()->toDateTimeString(), ['biodata']);
        $this->travel(1)->minutes();
        app(RegistrationEditService::class)->run($approved->applicant, $approved->applicant->user, null, null, function () use ($approved) {
            $approved->applicant()->update(['full_name' => 'Synthetic corrected applicant']);
        }, section: 'biodata', expectedDataRevision: $approved->data_revision, expectedRegistrationId: $approved->id);
        $approved->refresh();
        $this->assertFalse($approved->isVerified());
        $this->assertSame($number, $approved->registration_number);
        $this->assertSame('correction', app(VerificationQueueService::class)->state($approved));
        $this->approvalRejected($approved, $actor, 1, 'registration');
        $resubmitted = $this->submit($approved);
        $this->assertNotNull($window->fresh()->closed_at);
        $this->assertSame('ready', app(VerificationQueueService::class)->state($resubmitted));
        $generation = $this->acquire($resubmitted, $actor);
        $reverified = $action->execute($resubmitted, $actor, null, null, $generation);
        $this->assertSame($number, $reverified->registration_number);
        $this->assertSame($sequence, $reverified->queue_sequence);
        $this->assertSame($other->queue_sequence, (int) DB::table('yearly_registration_sequences')->value('last_sequence'));
    }

    public function test_required_missing_file_and_legacy_submission_block_number_issuance(): void
    {
        $registration = $this->submit($this->fixture());
        $actor = $this->reviewer();
        $doc = $registration->documents()->firstOrFail();
        $doc->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $this->acquire($registration, $actor);
        Storage::disk('ppdb_private')->delete($doc->file_path);
        $this->approvalRejected($registration, $actor, 1, 'registration');
        Storage::disk('ppdb_private')->put($doc->file_path, 'synthetic document');
        $registration->forceFill(['submitted_data_revision' => null])->save();
        $this->assertSame('blocked', app(VerificationQueueService::class)->state($registration));
        $this->approvalRejected($registration, $actor, 1, 'registration');
        $this->assertNull($registration->fresh()->registration_number);
        $this->assertDatabaseCount('yearly_registration_sequences', 0);
    }

    public function test_same_second_fifo_follows_submission_not_registration_creation_and_return_moves_back(): void
    {
        $this->travelTo(now()->startOfSecond());
        $olderDraft = $this->fixture();
        $newerDraft = $this->fixture($olderDraft->admissionPeriod, $olderDraft->admissionPeriodProgram, $olderDraft->documents()->firstOrFail()->requirement);
        $first = $this->submit($newerDraft);
        $second = $this->submit($olderDraft);
        $this->assertTrue($first->submitted_at->eq($second->submitted_at));
        $actor = $this->reviewer();
        $firstGeneration = $this->acquire($first, $actor);
        $secondGeneration = $this->acquire($second, $actor);
        $queue = app(VerificationQueueService::class);
        $this->assertSame([$first->id, $second->id], $queue->orderByReadyTime(Registration::query()->whereIn('id', [$first->id, $second->id]))->pluck('id')->all());
        $this->approvalRejected($second, $actor, 1, 'registration');
        DB::transaction(function () use ($queue, $first, $actor, $firstGeneration): void {
            AdmissionPeriod::query()->whereKey($first->admission_period_id)->lockForUpdate()->firstOrFail();
            $locked = Registration::query()->lockForUpdate()->findOrFail($first->id);
            $queue->returnForCorrection($locked, $actor, $firstGeneration);
            app(RegistrationReviewLeaseService::class)->clearAfterApproval($locked, $actor, $firstGeneration);
        });
        $first->refresh();
        $this->assertSame('correction', $queue->state($first));
        $this->assertNotNull($first->review_returned_at);
        $this->assertDatabaseCount('registration_submission_snapshots', 2);
        $first = $this->submit($first);
        $this->assertSame('ready', $queue->state($first));
        $this->assertSame([$second->id, $first->id], $queue->orderByReadyTime(Registration::query()->whereIn('id', [$first->id, $second->id]))->pluck('id')->all());
        $generation = $this->acquire($first, $actor);
        $this->approvalRejected($first, $actor, $generation, 'registration');
    }

    public function test_approval_failure_rolls_back_sequence_and_rejects_unauthorized_actor(): void
    {
        $registration = $this->submit($this->fixture());
        $actor = $this->reviewer();
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $this->acquire($registration, $actor);
        $action = app(ApproveAndAssignQueueNumberAction::class);
        try {
            $action->execute($registration, $registration->applicant->user, null, null, 1);
            $this->fail('Applicant cannot approve.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        RegistrationLog::creating(function ($log) {
            if ($log->action === 'verified_and_queued') {
                throw new \RuntimeException('Synthetic audit write failure');
            }
        });
        try {
            $action->execute($registration, $actor, null, null, 1);
            $this->fail('Audit failure must roll back approval.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit write failure', $e->getMessage());
        }
        $this->assertDatabaseCount('yearly_registration_sequences', 0);
        $this->assertNull($registration->fresh()->registration_number);
        $this->assertNull($registration->fresh()->verified_at);
    }

    public function test_live_reviewer_blocks_edit_and_retained_number_does_not_allow_final_pdf(): void
    {
        $registration = $this->submit($this->fixture());
        $actor = $this->reviewer();
        $this->acquire($registration, $actor);
        $this->assertFalse(app(RegistrationEditService::class)->canEdit($registration));
        try {
            app(RegistrationEditService::class)->run($registration->applicant, $registration->applicant->user, null, null, fn () => $this->fail('Edit callback must not execute.'));
            $this->fail('Live lease must block edit.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('registration', $e->errors());
        }
        $registration->forceFill(['registration_number' => '279999', 'queue_sequence' => 9999])->save();
        try {
            app(GenerateRegistrationPdfAction::class)->execute($registration, $registration->applicant->user, PdfDocumentType::FINAL);
            $this->fail('Number alone must not allow final PDF.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pdf', $e->errors());
        }
        try {
            $registration->update(['registration_number' => '279998']);
            $this->fail('Official number must be immutable.');
        } catch (\LogicException $e) {
            $this->assertSame('279999', $registration->fresh()->registration_number);
        }
    }

    public function test_prestasi_and_umum_share_fifo_across_periods_and_closed_window(): void
    {
        $privatePeriod = AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(2), 'end_date' => now()->addDays(5),
            'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDay(),
        ]);
        $private = $this->fixture($privatePeriod, pathway: 'prestasi');
        $this->actingAs($private->applicant->user)->post(route('applicant.registration.submit'), $this->payload($private))->assertSessionHasErrors('registration');
        $recommendation = DocumentRequirement::factory()->create([
            'admission_period_id' => $privatePeriod->id, 'program_id' => null,
            'code' => 'SURAT_REKOMENDASI_PRESTASI', 'is_required' => true,
        ]);
        $document = RegistrationDocument::factory()->create(['registration_id' => $private->id, 'document_requirement_id' => $recommendation->id]);
        Storage::disk('ppdb_private')->put($document->file_path, 'synthetic recommendation');
        $certificate = DocumentRequirement::factory()->create(['admission_period_id' => $private->admission_period_id, 'program_id' => null, 'code' => 'PIAGAM_PRESTASI', 'is_required' => true]);
        $proof = RegistrationDocument::factory()->create(['registration_id' => $private->id, 'document_requirement_id' => $certificate->id]);
        Storage::disk('ppdb_private')->put($proof->file_path, 'synthetic certificate');
        $private->forceFill(['recommendation_source' => 'min_1_kota_madiun'])->save();
        $private = $this->submit($private);
        $privatePeriod->update(['is_active' => false, 'status' => 'closed']);
        $this->travel(1)->minutes();
        $publicPeriod = AdmissionPeriod::factory()->active()->create(['start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $publicProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $publicPeriod->id, 'program_id' => $private->admissionPeriodProgram->program_id, 'is_active' => true,
        ]);
        $public = $this->submit($this->fixture($publicPeriod, $publicProgram));
        $actor = $this->reviewer();
        $private->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $public->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $privateGeneration = $this->acquire($private, $actor);
        $publicGeneration = $this->acquire($public, $actor);
        $this->approvalRejected($public, $actor, $publicGeneration, 'registration');
        $batch = fn (AdmissionPeriod $period, int $start, int $end): InterviewBatch => InterviewBatch::factory()->create([
            'admission_period_id' => $period->id, 'sequence_start' => $start, 'sequence_end' => $end, 'quota' => 100,
            'schedule_kind' => 'common', 'interview_date' => now()->addDay()->toDateString(),
        ]);
        $invitationBatch = $batch($privatePeriod, 1, 100);
        $publicBatch = $batch($publicPeriod, 101, 200);
        $action = app(ApproveAndAssignQueueNumberAction::class);
        $first = $action->execute($private, $actor, null, null, $privateGeneration);
        $second = $action->execute($public, $actor, null, null, $publicGeneration);
        $this->assertSame('270001', $first->registration_number);
        $this->assertSame('270101', $second->registration_number);
        $this->assertSame($invitationBatch->id, $first->interview_batch_id);
        $this->assertSame($publicBatch->id, $second->interview_batch_id);
    }

    public function test_pending_overlay_blocks_submit_and_late_autosave_is_rejected(): void
    {
        $registration = $this->fixture();
        $user = $registration->applicant->user;
        $url = '/pendaftar/draf/'.$registration->id.'/biodata';
        $this->actingAs($user)->putJson($url, [
            'data_revision' => $registration->data_revision, 'section_revision' => 0, 'fields' => ['full_name' => 'Synthetic overlay'],
        ])->assertOk();
        $this->post(route('applicant.registration.submit'), $this->payload($registration))->assertSessionHasErrors('registration');
        $this->assertDatabaseCount('registration_submission_snapshots', 0);
        $this->deleteJson($url, ['data_revision' => $registration->data_revision, 'section_revision' => 1])->assertOk();
        $this->submit($registration);
        $this->putJson($url, [
            'data_revision' => $registration->data_revision, 'section_revision' => 2, 'fields' => ['full_name' => 'Late overlay'],
        ])->assertStatus(409);
    }

    public function test_stale_or_foreign_review_cannot_submit(): void
    {
        $registration = $this->fixture();
        $this->actingAs($registration->applicant->user)
            ->post(route('applicant.registration.submit'), array_replace($this->payload($registration), ['expected_data_revision' => 999]))
            ->assertSessionHasErrors('registration');
        $this->assertTrue($registration->fresh()->isDraft());
        $this->post(route('applicant.registration.submit'), array_replace($this->payload($registration), ['registration_id' => $registration->id + 1]))
            ->assertSessionHasErrors('registration');
        $this->assertTrue($registration->fresh()->isDraft());
    }

    public function test_submit_preserves_snapshot_on_retry_and_resubmits_changed_revision(): void
    {
        $registration = $this->fixture();
        $user = $registration->applicant->user;
        $payload = $this->payload($registration);
        $this->actingAs($user)->post(route('applicant.registration.submit'), $payload)->assertSessionHas('success');
        $registration->refresh();
        $this->assertSame($registration->data_revision, $registration->submitted_data_revision);
        $first = $registration->submitted_at->toDateTimeString();
        $this->assertDatabaseCount('registration_submission_snapshots', 1);
        $this->travel(2)->minutes();
        $this->post(route('applicant.registration.submit'), array_replace($payload, ['consent_name' => 'Other synthetic name']))->assertSessionHas('success');
        $this->assertSame($first, $registration->fresh()->submitted_at->toDateTimeString());
        $this->assertSame('Synthetic guardian', $registration->consent()->firstOrFail()->accepted_by_name);
        $this->assertDatabaseCount('registration_submission_snapshots', 1);
        $this->seed(RoleAndPermissionSeeder::class);
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        app(OpenRegistrationReopenAction::class)->execute($registration, $super, 'Synthetic correction', now()->addHour()->toDateTimeString(), ['biodata']);
        app(RegistrationEditService::class)->run($registration->applicant, $user, null, null, function () use ($registration) {
            $registration->applicant()->update(['full_name' => 'Synthetic correction']);
        }, section: 'biodata', expectedDataRevision: $registration->data_revision, expectedRegistrationId: $registration->id);
        $registration->refresh();
        $this->assertGreaterThan($registration->submitted_data_revision, $registration->data_revision);
        $this->assertSame('correction', app(VerificationQueueService::class)->state($registration));
        $this->post(route('applicant.registration.submit'), $payload)->assertSessionHasErrors('registration');
        $this->post(route('applicant.registration.submit'), $this->payload($registration))->assertSessionHas('success');
        $this->assertTrue($registration->fresh()->submitted_at->gt($first));
        $this->assertDatabaseCount('registration_submission_snapshots', 2);
        $this->assertSame('ready', app(VerificationQueueService::class)->state($registration->fresh()));
        $this->assertNull($registration->fresh()->registration_number);
    }
}
