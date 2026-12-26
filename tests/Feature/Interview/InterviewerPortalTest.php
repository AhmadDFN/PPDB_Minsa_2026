<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Interview\StartInterviewSessionAction;
use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\DocumentVerificationStatus;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Registration;
use App\Models\User;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

/**
 * Interviewer portal behaviour on the P09 assignment-based flow.
 *
 * Legacy stage roles no longer authorize anything; every actor needs an
 * explicit assignment plus a checked-in, document-ready candidate.
 */
class InterviewerPortalTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function staff(string $role, string $name, string $email): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password123'),
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * A checked-in, document-ready candidate plus assignment for $actor.
     *
     * @return array{0: Registration, 1: InterviewBatch, 2: InterviewStage, 3: InterviewAssignment, 4: User}
     */
    private function scenario(User $actor, int $stageOrder = 1, string $kind = 'common'): array
    {
        Storage::fake('ppdb_private');
        $reg = $this->readyRegistration();
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'batch_number' => 1,
            'sequence_start' => 101, 'sequence_end' => 110, 'quota' => 10,
            'schedule_kind' => $kind, 'interview_date' => now()->addDay()->toDateString(),
        ]);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);
        $reg = app(ApproveAndAssignQueueNumberAction::class)->execute($reg, $admin, null, null, $lease->generation);
        $stage = InterviewStage::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_'.$stageOrder, 'stage_order' => $stageOrder,
        ]);
        $assignment = InterviewAssignment::create([
            'user_id' => $actor->id, 'interview_stage_id' => $stage->id, 'interview_batch_id' => $batch->id,
            'is_active' => true, 'can_import' => false,
        ]);
        $attendance = app(InterviewAttendanceService::class);
        $attendance->checkIn($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision);
        $attendance->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic originals checked');

        return [$reg, $batch, $stage, $assignment, $admin];
    }

    public function test_interviewer_is_redirected_to_interview_portal_after_login_and_forbidden_from_admin_area(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');

        $this->post('/admin/login', ['email' => $interviewer->email, 'password' => 'password123'])
            ->assertRedirect(route('interview.index'));

        $this->actingAs($interviewer)->get('/dashboard')->assertRedirect(route('interview.index'));
        $this->actingAs($interviewer)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($interviewer)->get('/admin/pendaftar')->assertForbidden();
    }

    public function test_interviewer_lookup_rejects_unverified_candidate(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');
        [$reg, , $stage, $assignment] = $this->scenario($interviewer);

        // Revoking document approval puts the candidate back behind the verification gate.
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::PENDING]);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])
            ->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_sequential_gate_stage_2_requires_stage_1_final(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji Calistung', 'penguji2@minsatama.sch.id');
        [$reg, , , $assignment2] = $this->scenario($interviewer, 2);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment2->id])
            ->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_sequential_gate_stage_3_requires_unggulan_program(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji Unggulan', 'penguji3@minsatama.sch.id');
        [$reg, , , $assignment3] = $this->scenario($interviewer, 3);

        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment3->id])
            ->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 0);

        // Stage 3 is reserved for the Unggulan program: a Reguler candidate stays locked out.
        $this->assertSame('REGULER', $reg->admissionPeriodProgram->program->code);
    }

    public function test_soft_lock_prevents_concurrent_grading_and_expired_session_is_not_taken_over_automatically(): void
    {
        $owner = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');
        $other = $this->staff('interviewer', 'Penguji BTQ 2', 'penguji1b@minsatama.sch.id');
        [$reg, $batch, $stage, $assignment] = $this->scenario($owner);
        $session = app(StartInterviewSessionAction::class)->execute($owner, $reg, $stage, $assignment->id);
        $session->forceFill(['started_at' => now()->subMinutes(10)])->save();

        $otherAssignment = InterviewAssignment::create([
            'user_id' => $other->id, 'interview_stage_id' => $stage->id, 'interview_batch_id' => $batch->id,
            'is_active' => true, 'can_import' => false,
        ]);

        // Another interviewer cannot grade this candidate while the session is fresh.
        $this->actingAs($other)
            ->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $otherAssignment->id])
            ->assertForbidden();

        // Even after 35 minutes there is no automatic takeover: the session still belongs to its owner.
        $session->forceFill(['started_at' => now()->subMinutes(35)])->save();
        $this->actingAs($other)
            ->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $otherAssignment->id])
            ->assertForbidden();
        $this->assertSame($owner->id, $session->fresh()->interviewer_id);
        $this->actingAs($other)->get(route('interview.session', $session))->assertForbidden();
    }

    public function test_final_assessment_locks_session_and_prevents_interviewer_reentry(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');
        [$reg, , $stage, $assignment] = $this->scenario($interviewer);
        $session = app(StartInterviewSessionAction::class)->execute($interviewer, $reg, $stage, $assignment->id);

        $this->actingAs($interviewer)
            ->get(route('interview.session', $session))
            ->assertOk()
            ->assertSee('Penilaian '.$stage->title)
            ->assertSee($reg->applicant->full_name);
        $this->actingAs($interviewer)->get(route('interview.session.photo', $session))->assertOk();

        $payload = [
            'data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision,
            'expected_revision' => 0, 'expected_rubric_version' => 1,
            'values' => ['jilid' => 'Jilid 4'], 'notes' => 'Siswa sangat lancar membaca jilid 4.',
        ];
        $this->actingAs($interviewer)
            ->post(route('interview.assessment.final', $session), $payload)
            ->assertRedirect(route('interview.index'));

        $session->refresh();
        $this->assertSame('COMPLETED', $session->status);
        $this->assertNotNull($session->completed_at);

        // Absolute score isolation: the interviewer cannot re-enter the locked session.
        $this->actingAs($interviewer)->get(route('interview.session', $session))->assertForbidden();
        $this->actingAs($interviewer)->get(route('interview.session.photo', $session))->assertForbidden();
        $this->actingAs($interviewer)
            ->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])
            ->assertForbidden();
    }

    public function test_interviewer_can_cancel_in_progress_session(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');
        [$reg, , $stage, $assignment] = $this->scenario($interviewer);
        $session = app(StartInterviewSessionAction::class)->execute($interviewer, $reg, $stage, $assignment->id);

        $this->actingAs($interviewer)
            ->post(route('interview.session.cancel', $session))
            ->assertRedirect(route('interview.index'))
            ->assertSessionHas('info');
        $this->assertDatabaseMissing('interview_sessions', ['id' => $session->id]);
    }

    public function test_assignment_is_required_for_session_photo_and_cancel(): void
    {
        $owner = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');
        $stranger = $this->staff('interviewer', 'Penguji BTQ 2', 'penguji1b@minsatama.sch.id');
        [$reg, , $stage, $assignment] = $this->scenario($owner);
        $session = app(StartInterviewSessionAction::class)->execute($owner, $reg, $stage, $assignment->id);

        $this->actingAs($stranger)->get(route('interview.session', $session))->assertForbidden();
        $this->actingAs($stranger)->get(route('interview.session.photo', $session))->assertForbidden();
        $this->actingAs($stranger)->post(route('interview.session.cancel', $session))->assertForbidden();
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id]);

        $assignment->update(['is_active' => false]);
        // Swap actors cleanly: auth.session would log the new user out on the previous user's hash.
        $this->flushSession();
        $this->actingAs($owner)->get(route('interview.session', $session))->assertForbidden();
        $this->actingAs($owner)->post(route('interview.session.cancel', $session))->assertForbidden();
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id]);
        $this->assertSame(1, InterviewSession::query()->count());
    }

    public function test_legacy_final_form_is_disabled_in_favour_of_versioned_endpoint(): void
    {
        $interviewer = $this->staff('interviewer', 'Penguji BTQ 1', 'penguji1@minsatama.sch.id');
        [$reg, , $stage, $assignment] = $this->scenario($interviewer);
        $session = app(StartInterviewSessionAction::class)->execute($interviewer, $reg, $stage, $assignment->id);

        $this->actingAs($interviewer)
            ->post(route('interview.session.submit', $session), ['scores' => [1 => 85], 'notes' => 'Synthetic legacy write'])
            ->assertStatus(409);
        $this->assertSame('IN_PROGRESS', $session->fresh()->status);
        $this->assertSame(0, $session->latestAssessment()->count());
        $this->assertDatabaseCount('interview_assessment_revisions', 0);
    }
}
