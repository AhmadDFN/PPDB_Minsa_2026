<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Interview\SubmitAndLockInterviewAction;
use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdminConfigurationAuditLog;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\Interview\InterviewAssignmentService;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class InterviewDocumentHoldAndAuditTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    private function setupReady(): array
    {
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
        $reg = $this->readyRegistration();
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'batch_number' => 1,
            'sequence_start' => 101, 'sequence_end' => 110, 'quota' => 10,
            'schedule_kind' => 'common', 'interview_date' => now()->addDay()->toDateString(),
        ]);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        $actor = User::factory()->admin()->create();
        $actor->assignRole('interviewer');
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);
        $reg = app(ApproveAndAssignQueueNumberAction::class)->execute($reg, $admin, null, null, $lease->generation);
        $stage = InterviewStage::factory()->create(['admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_1', 'stage_order' => 1]);
        $assignment = app(InterviewAssignmentService::class)->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic assignment');
        $attendance = app(InterviewAttendanceService::class);
        $attendance->checkIn($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision);
        $attendance->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic check');

        return [$reg, $batch, $stage, $actor, $assignment, $admin, $super];
    }

    private function lookup(array $setup): TestResponse
    {
        [$reg, , , $actor, $assignment] = $setup;

        return $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id]);
    }

    private function start(array $setup): InterviewSession
    {
        $this->lookup($setup)->assertRedirect();

        return InterviewSession::query()->sole();
    }

    private function payload($reg, int $revision, string $jilid): array
    {
        return ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision,
            'expected_revision' => $revision, 'expected_rubric_version' => 1, 'values' => ['jilid' => $jilid]];
    }

    private function assertDocumentHold(DocumentVerificationStatus $status): void
    {
        $setup = $this->setupReady();
        $setup[0]->documents()->update(['verification_status' => $status]);
        $this->lookup($setup)->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_document_pending_blocks_interview_lookup(): void
    {
        $this->assertDocumentHold(DocumentVerificationStatus::PENDING);
    }

    public function test_document_revision_required_blocks_interview_lookup(): void
    {
        $this->assertDocumentHold(DocumentVerificationStatus::REVISION_REQUIRED);
    }

    public function test_document_rejected_blocks_interview_lookup(): void
    {
        $this->assertDocumentHold(DocumentVerificationStatus::REJECTED);
    }

    public function test_all_documents_approved_allows_interview_lookup(): void
    {
        $setup = $this->setupReady();
        $session = $this->start($setup);
        $this->assertSame($setup[4]->id, (int) $session->interview_assignment_id);
    }

    public function test_re_approved_document_allows_interview_after_hold(): void
    {
        $setup = $this->setupReady();
        $setup[0]->documents()->update(['verification_status' => DocumentVerificationStatus::REVISION_REQUIRED]);
        $this->lookup($setup)->assertForbidden();
        $setup[0]->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $this->start($setup);
    }

    public function test_existing_session_blocked_when_document_status_changes(): void
    {
        $setup = $this->setupReady();
        $session = $this->start($setup);
        $setup[0]->documents()->update(['verification_status' => DocumentVerificationStatus::REVISION_REQUIRED]);
        $this->get(route('interview.session', $session))->assertForbidden();
        $this->get(route('interview.session.photo', $session))->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 1);
    }

    public function test_submit_blocked_when_document_status_changed_after_session_start(): void
    {
        $setup = $this->setupReady();
        $session = $this->start($setup);
        $setup[0]->documents()->update(['verification_status' => DocumentVerificationStatus::PENDING]);
        $this->postJson(route('interview.assessment.final', $session), $this->payload($setup[0], 0, 'Jilid 1'))->assertForbidden();
        $this->assertDatabaseCount('interview_assessment_revisions', 0);
        $this->assertSame('IN_PROGRESS', $session->fresh()->status);
    }

    public function test_versioned_correction_preserves_score_changes_and_audit(): void
    {
        $setup = $this->setupReady();
        [$reg, , , $actor, , , $super] = $setup;
        $session = $this->start($setup);
        $this->postJson(route('interview.assessment.final', $session), $this->payload($reg, 0, 'Jilid 1'))->assertOk();
        $this->actingAs($super)->postJson(route('admin.interview-assessment.reopen', $session), ['expected_revision' => 1, 'reason' => 'Synthetic correction'])->assertOk();
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $this->payload($reg, 2, 'Jilid 2'))->assertOk();
        $this->actingAs($super)->getJson(route('admin.interview-assessment.history', $session))
            ->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.values.jilid', 'Jilid 1')
            ->assertJsonPath('data.1.reason', 'Synthetic correction')
            ->assertJsonPath('data.2.values.jilid', 'Jilid 2');
        $audit = AdminConfigurationAuditLog::query()->where('entity_type', 'interview_assessment')->where('entity_id', $session->id)->where('action', 'reopened')->sole();
        $this->assertSame($super->id, $audit->user_id);
        $this->assertSame(1, $audit->before['revision']);
        $this->assertSame(2, $audit->after['revision']);
    }

    public function test_previous_override_history_remains_available(): void
    {
        $setup = $this->setupReady();
        [$reg, , , $actor, , , $super] = $setup;
        $session = $this->start($setup);
        $this->postJson(route('interview.assessment.final', $session), $this->payload($reg, 0, 'Jilid 1'))->assertOk();
        foreach ([1, 3] as $revision) {
            $this->actingAs($super)->postJson(route('admin.interview-assessment.reopen', $session), ['expected_revision' => $revision, 'reason' => 'Synthetic correction '.$revision])->assertOk();
            $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $this->payload($reg, $revision + 1, 'Jilid '.($revision + 1)))->assertOk();
        }
        $this->actingAs($super)->getJson(route('admin.interview-assessment.history', $session))->assertOk()->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.values.jilid', 'Jilid 1')->assertJsonPath('data.4.values.jilid', 'Jilid 4');
        $this->assertSame(2, AdminConfigurationAuditLog::query()->where('entity_type', 'interview_assessment')->where('entity_id', $session->id)->where('action', 'reopened')->count());
    }

    public function test_non_authorized_user_cannot_override_scores(): void
    {
        $setup = $this->setupReady();
        [$reg, , , $actor, , $admin] = $setup;
        $session = $this->start($setup);
        try {
            app(SubmitAndLockInterviewAction::class)->execute($actor, $session, [1 => 70]);
            $this->fail('Legacy direct action must not write scores.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->postJson(route('interview.assessment.final', $session), $this->payload($reg, 0, 'Jilid 1'))->assertOk();
        foreach ([$actor, $admin] as $unauthorized) {
            $this->actingAs($unauthorized)->postJson(route('admin.interview-assessment.reopen', $session), ['expected_revision' => 1, 'reason' => 'Synthetic unauthorized'])->assertForbidden();
        }
        $this->assertDatabaseCount('interview_assessment_revisions', 1);
    }
}
