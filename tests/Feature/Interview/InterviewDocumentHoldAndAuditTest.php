<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Interview\AdminOverrideInterviewScoreAction;
use App\Actions\Interview\SubmitAndLockInterviewAction;
use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\InterviewCriterion;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InterviewDocumentHoldAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_document_pending_blocks_interview_lookup(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::PENDING);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number])
            ->assertSessionHasErrors(['identifier']);
    }

    public function test_document_revision_required_blocks_interview_lookup(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::REVISION_REQUIRED);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number])
            ->assertSessionHasErrors(['identifier']);
    }

    public function test_document_rejected_blocks_interview_lookup(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::REJECTED);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number])
            ->assertSessionHasErrors(['identifier']);
    }

    public function test_all_documents_approved_allows_interview_lookup(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::APPROVED);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number])
            ->assertRedirect(route('interview.session', InterviewSession::latest('id')->first()));
    }

    public function test_re_approved_document_allows_interview_after_hold(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::REVISION_REQUIRED);

        // Initially blocked
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number])
            ->assertSessionHasErrors(['identifier']);

        // Fix document: re-approve
        $setup['document']->update(['verification_status' => DocumentVerificationStatus::APPROVED]);

        // Now lookup succeeds
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number])
            ->assertRedirect(route('interview.session', InterviewSession::latest('id')->first()));
    }

    public function test_existing_session_blocked_when_document_status_changes(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::APPROVED);

        // Start interview session
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number]);

        $session = InterviewSession::latest('id')->first();
        $this->assertNotNull($session);

        // Document status changes to REVISION_REQUIRED after session started
        $setup['document']->update(['verification_status' => DocumentVerificationStatus::REVISION_REQUIRED]);

        // Resuming session should be blocked
        $this->actingAs($interviewer)
            ->get(route('interview.session', $session))
            ->assertRedirect(route('interview.index'))
            ->assertSessionHas('error');
    }

    public function test_submit_blocked_when_document_status_changed_after_session_start(): void
    {
        $interviewer = $this->createInterviewer();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::APPROVED);

        // Start interview session
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number]);

        $session = InterviewSession::latest('id')->first();

        // Document status changes
        $setup['document']->update(['verification_status' => DocumentVerificationStatus::PENDING]);

        // Submit scores should fail
        $scores = $setup['criteria']->pluck('id')->mapWithKeys(fn ($id) => [$id => 80])->toArray();
        $this->actingAs($interviewer)
            ->post(route('interview.session.submit', $session), ['scores' => $scores])
            ->assertSessionHasErrors(['scores']);
    }

    public function test_score_override_records_structured_score_changes(): void
    {
        $admin = $this->createAdmin();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::APPROVED);
        $interviewer = $this->createInterviewer();

        // Create and complete a session
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number]);
        $session = InterviewSession::latest('id')->first();

        $originalScores = $setup['criteria']->pluck('id')->mapWithKeys(fn ($id) => [$id => 75])->toArray();
        app(SubmitAndLockInterviewAction::class)->execute($interviewer, $session, $originalScores, 'Initial');

        // Override one score
        $criterionToChange = $setup['criteria']->first();
        $newScores = $originalScores;
        $newScores[$criterionToChange->id] = 90;

        app(AdminOverrideInterviewScoreAction::class)
            ->execute($admin, $session->fresh(), $newScores, 'Koreksi nilai karena kesalahan input', 'Updated note');

        // Check audit record has structured score_changes
        $audit = DB::table('admin_configuration_audit_logs')
            ->where('entity_type', 'interview_session')
            ->where('entity_id', $session->id)
            ->where('action', 'score_overridden')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit, 'Audit record must exist for score override.');
        $after = json_decode($audit->after, true);
        $this->assertArrayHasKey('score_changes', $after, 'Audit must include structured score_changes.');
        $this->assertCount(1, $after['score_changes'], 'Exactly one criterion should be in score_changes.');
        $this->assertSame($criterionToChange->id, $after['score_changes'][0]['criterion_id']);
        $this->assertSame(75, $after['score_changes'][0]['old_score']);
        $this->assertSame(90, $after['score_changes'][0]['new_score']);
        $this->assertSame($criterionToChange->title, $after['score_changes'][0]['criterion_title']);
    }

    public function test_previous_override_history_remains_available(): void
    {
        $admin = $this->createAdmin();
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::APPROVED);
        $interviewer = $this->createInterviewer();

        // Complete session
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number]);
        $session = InterviewSession::latest('id')->first();

        $scores = $setup['criteria']->pluck('id')->mapWithKeys(fn ($id) => [$id => 70])->toArray();
        app(SubmitAndLockInterviewAction::class)->execute($interviewer, $session, $scores, 'Initial');

        // First override
        $scores1 = $scores;
        $scores1[$setup['criteria']->first()->id] = 80;
        app(AdminOverrideInterviewScoreAction::class)->execute($admin, $session->fresh(), $scores1, 'Koreksi pertama minimal 10 karakter');

        // Second override
        $scores2 = $scores1;
        $scores2[$setup['criteria']->first()->id] = 90;
        app(AdminOverrideInterviewScoreAction::class)->execute($admin, $session->fresh(), $scores2, 'Koreksi kedua minimal 10 karakter');

        // Both audit records should exist
        $auditCount = DB::table('admin_configuration_audit_logs')
            ->where('entity_type', 'interview_session')
            ->where('entity_id', $session->id)
            ->where('action', 'score_overridden')
            ->count();
        $this->assertSame(2, $auditCount, 'Both override audit records must be preserved.');
    }

    public function test_non_authorized_user_cannot_override_scores(): void
    {
        $setup = $this->createSetup(docStatus: DocumentVerificationStatus::APPROVED);
        $interviewer = $this->createInterviewer();

        // Complete session
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $setup['registration']->registration_number]);
        $session = InterviewSession::latest('id')->first();
        $scores = $setup['criteria']->pluck('id')->mapWithKeys(fn ($id) => [$id => 70])->toArray();
        app(SubmitAndLockInterviewAction::class)->execute($interviewer, $session, $scores, 'Initial');

        // Interviewer tries to override (should be forbidden)
        $newScores = $scores;
        $newScores[$setup['criteria']->first()->id] = 90;

        $this->actingAs($interviewer)
            ->put(route('admin.interview-recaps.override', $session), [
                'scores' => $newScores,
                'reason' => 'Interviewer trying to override',
            ])
            ->assertForbidden();
    }

    private function createInterviewer(): User
    {
        $user = User::factory()->admin()->create([
            'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('interviewer_stage_1');

        return $user;
    }

    private function createAdmin(): User
    {
        $user = User::factory()->admin()->create([
            'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function createSetup(DocumentVerificationStatus $docStatus): array
    {
        $period = AdmissionPeriod::factory()->create([
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'academic_year' => 2027,
        ]);

        $program = Program::query()->firstOrCreate(['code' => 'REGULER'], ['name' => 'Reguler', 'is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => $program->id,
            'is_active' => true,
        ]);

        $requirement = DocumentRequirement::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => null,
            'is_required' => true,
        ]);

        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $period->id,
            'is_active' => true,
            'sequence_start' => 1,
            'sequence_end' => 100,
        ]);

        $stage = InterviewStage::factory()->create([
            'admission_period_id' => $period->id,
            'code' => 'STAGE_1',
            'stage_order' => 1,
            'is_active' => true,
        ]);

        $criteria = InterviewCriterion::factory()->count(2)->create([
            'interview_stage_id' => $stage->id,
            'is_active' => true,
        ]);

        $user = User::factory()->applicant()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
        ]);
        $applicant = Applicant::factory()->for($user)->create();

        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::SUBMITTED,
            'submitted_at' => now(),
            'registration_number' => '270001',
            'verified_at' => now(),
            'queue_sequence' => 1,
            'interview_batch_id' => $batch->id,
        ]);

        $document = RegistrationDocument::factory()->create([
            'registration_id' => $registration->id,
            'document_requirement_id' => $requirement->id,
            'verification_status' => $docStatus,
            'verified_at' => $docStatus === DocumentVerificationStatus::APPROVED ? now() : null,
        ]);

        return [
            'period' => $period,
            'program' => $program,
            'requirement' => $requirement,
            'batch' => $batch,
            'stage' => $stage,
            'criteria' => $criteria,
            'registration' => $registration,
            'document' => $document,
        ];
    }
}
