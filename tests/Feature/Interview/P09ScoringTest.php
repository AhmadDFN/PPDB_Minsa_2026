<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Interview\StartInterviewSessionAction;
use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Actions\Registration\ChangeRegistrationProgramAction;
use App\Actions\Registration\OpenRegistrationReopenAction;
use App\Actions\Registration\SubmitRegistrationAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriodProgram;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Program;
use App\Models\User;
use App\Services\Interview\InterviewAssignmentService;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class P09ScoringTest extends TestCase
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

    private function start(array $context): InterviewSession
    {
        [$reg, $batch, $stage, $actor, $assignment] = $context;

        return app(StartInterviewSessionAction::class)->execute($actor, $reg, $stage, $assignment->id);
    }

    private function manager(): User
    {
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');

        return $super;
    }

    private function payload($reg, int $revision, array $values, ?string $notes = null): array
    {
        return ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision,
            'expected_revision' => $revision, 'expected_rubric_version' => 1, 'values' => $values, 'notes' => $notes];
    }

    public function test_bta_manual_draft_final_reopen_and_immutable_history(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $super = $this->manager();
        $session = $this->start($context);
        $draft = route('interview.assessment.draft', $session);
        $final = route('interview.assessment.final', $session);
        $this->actingAs($actor)->postJson($draft, $this->payload($reg, 0, ['jilid' => 'Jilid 2'], 'Synthetic note'))->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('total', null);
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'status' => 'IN_PROGRESS']);
        $this->postJson($final, $this->payload($reg, 0, ['jilid' => 'Jilid 3']))->assertStatus(409);
        $this->postJson($final, $this->payload($reg, 1, []))->assertUnprocessable();
        $this->postJson($final, $this->payload($reg, 1, ['jilid' => 'Jilid 3']))->assertOk()->assertJsonPath('status', 'final')->assertJsonPath('revision', 2);
        $this->postJson($draft, $this->payload($reg, 2, ['jilid' => 'Jilid 4']))->assertForbidden();
        $this->actingAs($admin)->getJson(route('admin.interview-assessment.history', $session))->assertForbidden();
        $this->actingAs($super)->getJson(route('admin.interview-assessment.history', $session))->assertOk()->assertJsonPath('data.0.values.jilid', 'Jilid 2');
        $this->postJson(route('admin.interview-assessment.reopen', $session), ['expected_revision' => 2, 'reason' => 'Synthetic correction required'])->assertOk()->assertJsonPath('revision', 3);
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'status' => 'IN_PROGRESS']);
        $this->actingAs($actor)->postJson($final, $this->payload($reg, 3, ['jilid' => 'Jilid 4']))->assertOk()->assertJsonPath('revision', 4);
        $this->assertDatabaseCount('interview_assessment_revisions', 4);
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'status' => 'COMPLETED']);
    }

    public function test_calistung_requires_explicit_scale_and_freezes_it_on_first_draft(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $prior = $this->start($context);
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $prior), $this->payload($reg, 0, ['jilid' => 'Jilid 1']))->assertOk();
        $stage2 = InterviewStage::factory()->create(['admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_2', 'stage_order' => 2]);
        $assignment2 = InterviewAssignment::create(['user_id' => $actor->id, 'interview_stage_id' => $stage2->id, 'interview_batch_id' => $batch->id, 'is_active' => true, 'can_import' => false]);
        $session = $this->start([$reg, $batch, $stage2, $actor, $assignment2]);
        $super = $this->manager();
        $values = ['membaca' => 3, 'menulis' => 4, 'berhitung' => 5];
        $draft = route('interview.assessment.draft', $session);
        $rubric = route('admin.interview-assessment.rubric', $stage2);
        $bounds = ['membaca' => ['min' => 1, 'max' => 5], 'menulis' => ['min' => 1, 'max' => 5], 'berhitung' => ['min' => 1, 'max' => 5]];
        $this->actingAs($actor)->postJson($draft, $this->payload($reg, 0, $values))->assertStatus(409);
        $this->actingAs($admin)->putJson($rubric, ['bounds' => $bounds, 'expected_version' => 0, 'reason' => 'Synthetic configuration'])->assertForbidden();
        $this->actingAs($super)->get(route('admin.interview-assessment.rubrics'))->assertOk()->assertSee('Simpan skala');
        $htmlBounds = array_map(fn ($range) => array_map('strval', $range), $bounds);
        $this->put($rubric, ['bounds' => $htmlBounds, 'expected_version' => '0', 'reason' => 'Synthetic configuration'])->assertRedirect(route('admin.interview-assessment.rubrics'));
        $this->actingAs($actor)->postJson($draft, $this->payload($reg, 0, ['membaca' => 6]))->assertUnprocessable();
        $this->postJson($draft, $this->payload($reg, 0, ['membaca' => 3]))->assertOk()->assertJsonPath('total', null);
        $this->actingAs($super)->get(route('admin.interview-assessment.rubrics'))->assertOk()->assertSee('Skala terkunci');
        $this->putJson($rubric, ['bounds' => $bounds, 'expected_version' => 1, 'reason' => 'Synthetic scale change'])->assertStatus(409);
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $this->payload($reg, 1, $values))->assertOk()->assertJsonPath('total', 12);
    }

    public function test_revoked_assignment_and_physical_hold_block_mutation(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $session = $this->start($context);
        $draft = route('interview.assessment.draft', $session);
        $this->actingAs($actor)->postJson($draft, $this->payload($reg, 0, ['jilid' => 'Jilid 1']))->assertOk();
        $this->postJson(route('interview.session.cancel', $session))->assertStatus(409);
        app(InterviewAttendanceService::class)->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 1, 'mismatch', 'Synthetic mismatch');
        $this->postJson(route('interview.assessment.final', $session), $this->payload($reg, 1, ['jilid' => 'Jilid 2']))->assertStatus(409);
        $assignment->update(['is_active' => false]);
        $this->postJson($draft, $this->payload($reg, 1, ['jilid' => 'Jilid 2']))->assertForbidden();
        $this->assertDatabaseCount('interview_assessment_revisions', 1);
    }

    public function test_psychology_unggulan_fixed_scale_and_sequence(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
        $reg = $this->readyRegistration();
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $super = $this->manager();
        $target = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $reg->admission_period_id,
            'program_id' => Program::factory()->create(['code' => 'UNGGULAN', 'is_active' => true])->id,
            'is_active' => true,
        ]);
        app(OpenRegistrationReopenAction::class)->execute($reg, $super, 'Synthetic program correction', now()->addHour()->toDateTimeString(), ['program']);
        $reg = app(ChangeRegistrationProgramAction::class)->execute($reg, $reg->applicant->user, $target->id, $reg->data_revision);
        $reg = app(SubmitRegistrationAction::class)->execute($reg->applicant->user, 'Synthetic guardian', null, null, $reg->id, $reg->data_revision);
        $common = InterviewBatch::factory()->create(['admission_period_id' => $reg->admission_period_id, 'batch_number' => 1, 'sequence_start' => 101, 'sequence_end' => 110, 'quota' => 10, 'schedule_kind' => 'common', 'interview_date' => now()->addDay()->toDateString()]);
        $psych = InterviewBatch::factory()->create(['admission_period_id' => $reg->admission_period_id, 'batch_number' => 2, 'sequence_start' => 101, 'sequence_end' => 110, 'quota' => 10, 'schedule_kind' => 'psychology', 'interview_date' => now()->addDays(2)->toDateString()]);
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);
        $reg = app(ApproveAndAssignQueueNumberAction::class)->execute($reg, $admin, null, null, $lease->generation);
        $this->assertSame($psych->id, $reg->psychology_batch_id);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('interviewer');
        $stages = [];
        $assignments = [];
        foreach ([1, 2, 3] as $order) {
            $stages[$order] = InterviewStage::factory()->create(['admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_'.$order, 'stage_order' => $order]);
            $assignments[$order] = InterviewAssignment::create(['user_id' => $actor->id, 'interview_stage_id' => $stages[$order]->id, 'interview_batch_id' => $order === 3 ? $psych->id : $common->id, 'is_active' => true, 'can_import' => $order === 3]);
        }
        $attendance = app(InterviewAttendanceService::class);
        foreach ([$common, $psych] as $batch) {
            $attendance->checkIn($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision);
            $attendance->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic originals checked');
        }
        $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignments[3]->id])->assertForbidden();
        $first = $this->start([$reg, $common, $stages[1], $actor, $assignments[1]]);
        $this->postJson(route('interview.assessment.final', $first), $this->payload($reg, 0, ['jilid' => 'Jilid 1']))->assertOk();
        $second = $this->start([$reg, $common, $stages[2], $actor, $assignments[2]]);
        $bounds = ['membaca' => ['min' => 1, 'max' => 5], 'menulis' => ['min' => 1, 'max' => 5], 'berhitung' => ['min' => 1, 'max' => 5]];
        $this->actingAs($super)->putJson(route('admin.interview-assessment.rubric', $stages[2]), ['bounds' => $bounds, 'expected_version' => 0, 'reason' => 'Synthetic scale'])->assertOk();
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $second), $this->payload($reg, 0, ['membaca' => 4, 'menulis' => 2, 'berhitung' => 3]))->assertOk()->assertJsonPath('total', 9);
        $schedule = app(InterviewScheduleService::class);
        $this->actingAs($super);
        $schedule->publish($reg, $super, 'psychology', false, $reg->schedule_revision, 'Synthetic unpublish psychology');
        $reg->refresh();
        $schedule->publish($reg, $super, 'psychology', true, $reg->schedule_revision, 'Synthetic republish psychology');
        $reg->refresh();
        $attendance->checkIn($admin, $reg, $psych, $reg->data_revision, $reg->schedule_revision);
        $attendance->recordPhysical($admin, $reg, $psych, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic originals checked again');
        $third = $this->start([$reg, $psych, $stages[3], $actor, $assignments[3]]);
        $this->actingAs($actor)->getJson(route('interview.assessment.current', $third))->assertOk()->assertJsonPath('rubric.bounds.kecerdasan.max', 5);
        $this->postJson(route('interview.assessment.final', $third), $this->payload($reg, 0, ['kecerdasan' => 6, 'kesiapan' => 4]))->assertUnprocessable();
        $this->postJson(route('interview.assessment.final', $third), $this->payload($reg, 0, ['kecerdasan' => 4, 'kesiapan' => 5], 'Synthetic readiness'))->assertOk()->assertJsonPath('total', 9);
        $this->getJson(route('interview.assessment.current', $third))->assertOk()->assertJsonPath('assessment.status', 'final');
        $this->actingAs($super)->postJson(route('admin.interview-assessment.reopen', $first), ['expected_revision' => 1, 'reason' => 'Synthetic downstream conflict'])->assertStatus(409);
        $this->getJson(route('admin.interview-recaps.index', ['completion_status' => 'completed', 'batch_id' => $psych->id]))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.stages.STAGE_3.total', 9);
        $this->getJson(route('admin.interview-recaps.index', ['completion_status' => 'incomplete']))->assertOk()->assertJsonCount(0, 'data');
        $reg->increment('schedule_revision');
        $this->getJson(route('admin.interview-recaps.index', ['completion_status' => 'completed']))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('admin.interview-recaps.index', ['completion_status' => 'incomplete']))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.stages.STAGE_3.status', 'revision_review');
    }

    public function test_legacy_writes_are_blocked_and_admin_cannot_read_new_scores(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $session = $this->start($context);
        $super = $this->manager();
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $this->payload($reg, 0, ['jilid' => 'Synthetic final']))->assertOk();
        $this->actingAs($admin)->getJson(route('admin.interview-assessment.history', $session))->assertForbidden();
        $this->getJson(route('interview.assessment.current', $session))->assertForbidden();
        $this->actingAs($super)->putJson(route('admin.interview-recaps.override', $session), ['scores' => [1 => 99], 'reason' => 'Synthetic legacy override'])->assertStatus(409);
        $this->get(route('admin.interview-recaps.export'))->assertOk();
        $this->assertDatabaseCount('interview_assessment_revisions', 1);
    }

    public function test_versioned_recap_and_csv_are_private_and_show_no_fabricated_total(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $session = $this->start($context);
        $super = $this->manager();
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $this->payload($reg, 0, ['jilid' => '=Synthetic formula'], 'Synthetic confidential'))->assertOk();
        $this->actingAs($admin)->getJson(route('admin.interview-recaps.index'))->assertForbidden();
        $this->getJson(route('admin.interview-recaps.export'))->assertForbidden();
        $admin->givePermissionTo(['view_interview_recaps', 'override_interview_scores']);
        $this->getJson(route('admin.interview-recaps.index'))->assertForbidden();
        $this->actingAs($actor)->getJson(route('admin.interview-recaps.index'))->assertForbidden();
        $this->actingAs($super);
        $response = $this->getJson(route('admin.interview-recaps.index'))->assertOk()
            ->assertJsonPath('data.0.stages.STAGE_1.values.jilid', '=Synthetic formula')
            ->assertJsonPath('data.0.stages.STAGE_1.total', null)
            ->assertJsonPath('data.0.stages.STAGE_2.status', 'not_started')
            ->assertJsonPath('data.0.stages.STAGE_3.status', 'not_required');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get(route('admin.interview-recaps.index'))->assertOk()->assertSee('Synthetic confidential');
        $this->getJson(route('admin.interview-recaps.index', ['completion_status' => 'completed']))->assertOk()->assertJsonCount(0, 'data');
        $csv = $this->get(route('admin.interview-recaps.export'))->assertOk();
        $this->assertStringContainsString('no-store', $csv->headers->get('Cache-Control'));
        $content = $csv->streamedContent();
        $this->assertStringContainsString("'=Synthetic formula", $content);
        $this->assertStringContainsString('Synthetic confidential', $content);
        $this->assertStringNotContainsString('Rata-rata', $content);
        $this->assertStringNotContainsString('Ranking', $content);
    }

    public function test_html_assignment_management_and_versioned_assessment_form(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $super = $this->manager();
        $this->actingAs($super)->get(route('admin.interview-assignments.index'))->assertOk()->assertSee('Penugasan Pewawancara');
        $this->put(route('admin.interview-assignments.update', $assignment), ['is_active' => '1', 'can_import' => '0', 'reason' => 'Synthetic UI'])->assertRedirect(route('admin.interview-assignments.index'));
        $this->actingAs($admin)->get(route('admin.interview-assignments.index'))->assertForbidden();
        $session = $this->start($context);
        $this->actingAs($actor)->get(route('interview.session', $session))->assertOk()->assertSee('versioned-assessment-form')->assertSee('values[jilid]', false)->assertDontSee('id="scoring-form"', false);
        $payload = $this->payload($reg, 0, ['jilid' => 'Jilid 2']);
        $this->post(route('interview.assessment.draft', $session), $payload)->assertRedirect(route('interview.session', $session));
        $this->get(route('interview.session', $session))->assertOk()->assertSee('Jilid 2');
        $this->post(route('interview.assessment.final', $session), $this->payload($reg, 1, ['jilid' => 'Jilid 3']))->assertRedirect(route('interview.index'));
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'status' => 'COMPLETED']);
        $recap = $this->actingAs($super)->get(route('admin.interview-recaps.index'))->assertOk()->assertSee('Reopen nilai');
        $this->assertSame(1, substr_count((string) $recap->getContent(), 'Reopen nilai'));
        $this->post(route('admin.interview-assessment.reopen', $session), ['expected_revision' => '2', 'reason' => 'Synthetic UI correction'])->assertRedirect(route('admin.interview-recaps.index'));
        $this->assertDatabaseHas('interview_sessions', ['id' => $session->id, 'status' => 'IN_PROGRESS']);
    }

    public function test_dt04_reopen_resubmit_reapproval_and_current_prior_final_gate(): void
    {
        $context = $this->scenario();
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $context;
        $super = $this->manager();
        $stage2 = InterviewStage::factory()->create(['admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_2', 'stage_order' => 2]);
        $assignment2 = app(InterviewAssignmentService::class)->setAssignment($super, $actor, $stage2, $batch, true, false, 'Synthetic assignment');
        $number = $reg->registration_number;
        $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $number, 'assignment_id' => $assignment2->id])->assertForbidden();
        $this->post(route('interview.lookup'), ['identifier' => $number, 'assignment_id' => $assignment->id])->assertRedirect();
        $session = InterviewSession::query()->sole();
        $this->postJson(route('interview.assessment.draft', $session), $this->payload($reg, 0, ['jilid' => 'Jilid 1']))->assertOk();
        $stale = $this->payload($reg, 1, ['jilid' => 'Jilid 2']);
        $this->actingAs($super)->post(route('admin.registrations.reopen.store', $reg), ['sections' => ['address'], 'reason' => 'Synthetic address correction', 'expires_at' => now()->addHour()->toDateTimeString()])->assertSessionHas('success');
        $this->actingAs($actor)->get(route('interview.session', $session))->assertForbidden();
        $this->postJson(route('interview.assessment.final', $session), $stale)->assertForbidden();
        $applicant = $reg->applicant;
        app(RegistrationEditService::class)->run($applicant, $applicant->user, null, null, fn () => $applicant->address()->update(['address_line' => 'Synthetic updated address']), section: 'address', expectedDataRevision: $reg->data_revision, expectedRegistrationId: $reg->id);
        $reg->refresh();
        $this->assertFalse($reg->isVerified());
        $this->assertSame($number, $reg->registration_number);
        $this->actingAs($applicant->user)->post(route('applicant.registration.submit'), ['registration_id' => $reg->id, 'expected_data_revision' => $reg->data_revision, 'consent' => '1', 'consent_name' => 'Synthetic guardian'])->assertSessionHas('success');
        $reg->refresh();
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);
        $this->actingAs($admin)->post(route('admin.document-verification.approve-registration', $reg), ['review_generation' => $lease->generation])->assertSessionHas('success');
        $reg->refresh();
        $this->assertTrue($reg->isVerified());
        $this->assertSame($number, $reg->registration_number);
        $this->actingAs($actor)->get(route('interview.session', $session))->assertStatus(409);
        $data = ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision];
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.check-in', [$reg, $batch]), $data)->assertOk();
        $this->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['expected_revision' => 0, 'physical' => 'matched', 'reason' => 'Synthetic recheck'])->assertOk();
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $stale)->assertStatus(409);
        $this->postJson(route('interview.assessment.final', $session), $this->payload($reg, 1, ['jilid' => 'Jilid 2']))->assertOk();
        $this->assertDatabaseCount('interview_assessment_revisions', 2);
        $schedule = app(InterviewScheduleService::class);
        $schedule->publish($reg, $admin, 'common', false, $reg->schedule_revision, 'Synthetic schedule withdrawal');
        $reg->refresh();
        $schedule->publish($reg, $admin, 'common', true, $reg->schedule_revision, 'Synthetic republish');
        $reg->refresh();
        $data = ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision];
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.check-in', [$reg, $batch]), $data)->assertOk();
        $this->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['expected_revision' => 0, 'physical' => 'matched', 'reason' => 'Synthetic recheck after republish'])->assertOk();
        $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $number, 'assignment_id' => $assignment2->id])->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 1);
        $this->actingAs($super)->getJson(route('admin.interview-recaps.index'))->assertOk()->assertJsonPath('data.0.stages.STAGE_1.status', 'revision_review');
        $this->postJson(route('admin.interview-assessment.reopen', $session), ['expected_revision' => 2, 'reason' => 'Synthetic revision reconciliation'])->assertOk();
        $this->actingAs($actor)->postJson(route('interview.assessment.final', $session), $this->payload($reg, 3, ['jilid' => 'Jilid 2']))->assertOk();
        $this->post(route('interview.lookup'), ['identifier' => $number, 'assignment_id' => $assignment2->id])->assertRedirect();
        $this->assertDatabaseCount('interview_sessions', 2);
    }
}
