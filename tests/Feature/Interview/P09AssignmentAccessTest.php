<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\AccountStatus;
use App\Enums\DocumentVerificationStatus;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\Interview\InterviewAccessService;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class P09AssignmentAccessTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    private function scenario(): array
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
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);
        $reg = app(ApproveAndAssignQueueNumberAction::class)->execute($reg, $admin, null, null, $lease->generation);
        $stage = InterviewStage::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_1', 'stage_order' => 1,
        ]);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('interviewer');
        $assignment = InterviewAssignment::create([
            'user_id' => $actor->id, 'interview_stage_id' => $stage->id, 'interview_batch_id' => $batch->id,
            'is_active' => true, 'can_import' => false,
        ]);

        $attendance = app(InterviewAttendanceService::class);
        $attendance->checkIn($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision);
        $attendance->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic originals checked');

        return [$reg, $batch, $stage, $actor, $assignment, $admin];
    }

    private function denied(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected authorization denial.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_exact_assignment_and_revocation_are_checked_fresh(): void
    {
        [$reg, $batch, $stage, $actor, $assignment] = $this->scenario();
        $access = app(InterviewAccessService::class);
        $this->assertSame($assignment->id, $access->assertRegistration($actor, $reg, $stage)->id);
        $this->assertSame([$assignment->id], array_column($access->assignmentsFor($actor), 'id'));
        $assignment->update(['is_active' => false]);
        $this->denied(fn () => $access->assertRegistration($actor, $reg, $stage));
        $this->assertSame([], $access->assignmentsFor($actor));
    }

    public function test_wrong_actor_mixed_role_and_suspended_actor_are_denied(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $access = app(InterviewAccessService::class);
        $admin->givePermissionTo('view_interview_recaps');
        $this->denied(fn () => $access->assertRegistration($admin, $reg, $stage));
        $actor->assignRole('admin_ppdb');
        $this->denied(fn () => $access->assertRegistration($actor, $reg, $stage));
        $actor->removeRole('admin_ppdb');
        $actor->update(['account_status' => AccountStatus::SUSPENDED]);
        $this->denied(fn () => $access->assertRegistration($actor, $reg, $stage));
    }

    public function test_unpublished_inactive_period_and_import_are_denied(): void
    {
        [$reg, $batch, $stage, $actor] = $this->scenario();
        $access = app(InterviewAccessService::class);
        $this->denied(fn () => $access->assertRegistration($actor, $reg, $stage, 'import'));
        $reg->forceFill(['common_published_at' => null])->save();
        $this->denied(fn () => $access->assertRegistration($actor, $reg, $stage));
        $reg->forceFill(['common_published_at' => now()])->save();
        $reg->admissionPeriod->update(['is_active' => false]);
        $this->denied(fn () => $access->assertRegistration($actor, $reg, $stage));
    }

    public function test_session_binding_and_document_hold_are_enforced(): void
    {
        [$reg, $batch, $stage, $actor, $assignment] = $this->scenario();
        $access = app(InterviewAccessService::class);
        $session = InterviewSession::create([
            'registration_id' => $reg->id, 'interview_stage_id' => $stage->id,
            'interviewer_id' => $actor->id, 'status' => 'IN_PROGRESS', 'started_at' => now(),
        ]);
        $this->denied(fn () => $access->assertSession($actor, $session));
        $session->forceFill(['interview_assignment_id' => $assignment->id])->save();
        $this->assertSame($assignment->id, $access->assertSession($actor, $session)->id);
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::PENDING]);
        $this->denied(fn () => $access->assertSession($actor, $session));
    }

    public function test_http_lookup_requires_assignment_and_revocation_blocks_all_session_routes(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $this->actingAs($actor)->get(route('interview.index'))->assertOk()->assertSee('assignment_id');
        $this->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number])->assertUnprocessable();
        $this->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id + 999])->assertForbidden();
        $data = ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id];
        $this->post(route('interview.lookup'), $data)->assertRedirect();
        $session = InterviewSession::query()->sole();
        $this->assertSame($assignment->id, (int) $session->interview_assignment_id);
        $this->post(route('interview.lookup'), $data)->assertRedirect(route('interview.session', $session));
        $this->assertDatabaseCount('interview_sessions', 1);
        $this->get(route('interview.session', $session))->assertOk();
        $this->get(route('interview.session.photo', $session))->assertOk();
        $assignment->update(['is_active' => false]);
        $this->get(route('interview.session', $session))->assertForbidden();
        $this->get(route('interview.session.photo', $session))->assertForbidden();
        $this->postJson(route('interview.session.cancel', $session))->assertForbidden();
        $this->postJson(route('interview.session.submit', $session), ['scores' => [1 => 1]])->assertForbidden();
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'status' => 'IN_PROGRESS']);
        $this->actingAs($admin)->get(route('interview.session', $session))->assertForbidden();
    }

    public function test_legacy_role_and_unassigned_interviewer_cannot_lookup(): void
    {
        [$reg, $batch, $stage, $actor, $assignment] = $this->scenario();
        $other = User::factory()->admin()->create();
        $other->assignRole('interviewer');
        $data = ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id];
        $this->actingAs($other)->postJson(route('interview.lookup'), $data)->assertForbidden();
        $other->syncRoles(['interviewer_stage_1']);
        $this->actingAs($other)->postJson(route('interview.lookup'), $data)->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_assignment_management_http_requires_exact_superadmin(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        $data = ['is_active' => false, 'can_import' => false, 'reason' => 'Synthetic revoke'];
        $admin->givePermissionTo('interview.manage_master');
        $this->actingAs($admin)->putJson(route('admin.interview-assignments.update', $assignment), $data)->assertForbidden();
        $this->actingAs($super)->putJson(route('admin.interview-assignments.update', $assignment), $data)->assertOk();
        $this->assertFalse($assignment->fresh()->is_active);
        $this->getJson(route('admin.interview-assignments.index'))->assertOk()->assertJsonPath('data.0.id', $assignment->id);
    }

    public function test_multi_assignment_and_moved_schedule_deny_old_session(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $otherBatch = InterviewBatch::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'batch_number' => 2,
            'sequence_start' => 111, 'sequence_end' => 120, 'quota' => 10,
            'schedule_kind' => 'common', 'interview_date' => now()->addDays(2)->toDateString(),
        ]);
        $other = InterviewAssignment::create([
            'user_id' => $actor->id, 'interview_stage_id' => $stage->id, 'interview_batch_id' => $otherBatch->id,
            'is_active' => true, 'can_import' => false,
        ]);
        $this->assertCount(2, app(InterviewAccessService::class)->assignmentsFor($actor));
        $this->actingAs($actor)->postJson(route('interview.lookup'), [
            'identifier' => $reg->registration_number, 'assignment_id' => $other->id,
        ])->assertForbidden();
        $this->post(route('interview.lookup'), [
            'identifier' => $reg->registration_number, 'assignment_id' => $assignment->id,
        ])->assertRedirect();
        $session = InterviewSession::query()->sole();
        app(InterviewScheduleService::class)->assign(
            $reg, $admin, 'common', $otherBatch->id, $reg->schedule_revision, 'Synthetic move');
        $reg->refresh();
        $attendance = app(InterviewAttendanceService::class);
        $attendance->checkIn($admin, $reg, $otherBatch, $reg->data_revision, $reg->schedule_revision);
        $attendance->recordPhysical($admin, $reg, $otherBatch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic recheck');
        $this->get(route('interview.session', $session))->assertForbidden();
        $this->get(route('interview.session.photo', $session))->assertForbidden();
        $this->postJson(route('interview.lookup'), [
            'identifier' => $reg->registration_number, 'assignment_id' => $other->id,
        ])->assertForbidden();
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'interview_assignment_id' => $assignment->id]);
    }

    public function test_empty_session_cancel_and_nonempty_preservation(): void
    {
        [$reg, $batch, $stage, $actor, $assignment] = $this->scenario();
        $data = ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id];
        $this->actingAs($actor)->post(route('interview.lookup'), $data)->assertRedirect();
        $session = InterviewSession::query()->sole();
        $this->postJson(route('interview.session.submit', $session), ['scores' => [1 => 99]])->assertStatus(409);
        $this->assertDatabaseCount('interview_scores', 0);
        $session->update(['notes' => 'Synthetic draft']);
        $this->postJson(route('interview.session.cancel', $session))->assertStatus(409);
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'notes' => 'Synthetic draft']);
        $session->update(['notes' => null]);
        $this->post(route('interview.session.cancel', $session))->assertRedirect(route('interview.index'));
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_dynamic_role_can_login_and_admin_can_grant_assignment_through_http(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $this->post(route('admin.login.store'), ['email' => $actor->email, 'password' => 'password123'])
            ->assertRedirect(route('interview.index'));
        $response = $this->get(route('interview.index'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])->assertRedirect();
        $session = InterviewSession::query()->sole();
        $response = $this->get(route('interview.session', $session))->assertOk()->assertDontSee('id="scoring-form"', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response = $this->get(route('interview.session.photo', $session))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        $other = User::factory()->admin()->create();
        $other->assignRole('interviewer');
        $data = ['user_id' => $other->id, 'interview_stage_id' => $stage->id, 'interview_batch_id' => $batch->id, 'is_active' => true, 'can_import' => false, 'reason' => 'Synthetic grant'];
        $this->actingAs($super)->postJson(route('admin.interview-assignments.store'), $data)->assertOk()->assertJsonPath('user_id', $other->id);
        $this->assertDatabaseCount('interview_assignments', 2);
    }
}
