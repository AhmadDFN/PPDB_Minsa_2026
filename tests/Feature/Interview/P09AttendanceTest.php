<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\Interview\InterviewAttendanceService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class P09AttendanceTest extends TestCase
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

        return [$reg, $batch, $stage, $actor, $assignment, $admin];
    }

    public function test_check_in_idempotent_and_physical_hold_blocks_start(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $service = app(InterviewAttendanceService::class);
        $this->assertSame('not_checked_in', $service->status($admin, $reg, $batch)['attendance']);
        $data = ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision];
        $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])->assertStatus(409);
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.check-in', [$reg, $batch]), $data)->assertOk()->assertJsonPath('physical', 'pending');
        $this->postJson(route('admin.interview-attendance.check-in', [$reg, $batch]), $data)->assertOk()->assertJsonPath('revision', 0);
        $this->assertDatabaseCount('interview_attendances', 1);
        $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])->assertStatus(409);
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'mismatch', 'expected_revision' => 0, 'reason' => 'Synthetic mismatch'])->assertOk()->assertJsonPath('physical', 'mismatch');
        $this->actingAs($actor)->postJson(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])->assertStatus(409);
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'matched', 'expected_revision' => 0, 'reason' => 'Synthetic corrected originals'])->assertStatus(409);
        $this->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'matched', 'expected_revision' => 1, 'reason' => 'Synthetic corrected originals rechecked'])->assertOk()->assertJsonPath('physical', 'matched');
        $this->actingAs($actor)->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])->assertRedirect();
        $this->assertDatabaseCount('interview_sessions', 1);
        $session = InterviewSession::query()->sole();
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'mismatch', 'expected_revision' => 2, 'reason' => 'Synthetic newly discovered mismatch'])->assertOk();
        $this->actingAs($actor)->get(route('interview.session', $session))->assertStatus(409);
        $this->get(route('interview.session.photo', $session))->assertStatus(409);
        $this->get(route('interview.index'))->assertOk()->assertDontSee('Lanjutkan Penilaian');
        $this->assertDatabaseCount('interview_sessions', 1);
    }

    public function test_scanned_proof_link_finds_the_same_child_as_the_typed_number(): void
    {
        [$reg, $batch, , $actor, $assignment, $admin] = $this->scenario();
        $link = route('public.registration-pdfs.verify', ['token' => str_repeat('a', 64), 'registration_number' => $reg->registration_number]);
        $lookup = ['identifier' => $link, 'assignment_id' => $assignment->id];

        $this->actingAs($actor)->post(route('interview.attendance.lookup'), $lookup)
            ->assertSessionHasNoErrors()->assertSee($reg->registration_number);

        $data = ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision];
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.check-in', [$reg, $batch]), $data)->assertOk();
        $this->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'matched', 'expected_revision' => 0, 'reason' => 'Synthetic originals checked'])->assertOk();
        $this->actingAs($actor)->post(route('interview.lookup'), $lookup)->assertRedirect();
        $this->assertSame($reg->id, InterviewSession::query()->sole()->registration_id);
    }

    public function test_other_scanned_links_are_not_accepted_as_a_registration_number(): void
    {
        [$reg, , , $actor, $assignment] = $this->scenario();

        foreach (['https://example.test/?registration_number='.$reg->registration_number, route('public.registration-pdfs.verify', ['token' => str_repeat('a', 64)])] as $link) {
            $this->actingAs($actor)->post(route('interview.attendance.lookup'), ['identifier' => $link, 'assignment_id' => $assignment->id])
                ->assertSessionHasErrors('identifier');
        }
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_status_allowlist_and_wrong_actor_are_denied(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $data = ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision];
        $this->actingAs($actor)->postJson(route('interview.attendance.check-in', [$reg, $batch]), $data)->assertOk();
        $this->postJson(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'matched', 'expected_revision' => 0, 'reason' => 'Synthetic'])->assertForbidden();
        $response = $this->actingAs($admin)->getJson(route('admin.interview-attendance.status', [$reg, $batch]))->assertOk();
        $this->assertSame(['registration_id', 'batch_id', 'data_revision', 'schedule_revision', 'attendance', 'physical', 'revision', 'checked_in_at'], array_keys($response->json()));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $assignment->update(['is_active' => false]);
        $this->actingAs($actor)->postJson(route('interview.attendance.check-in', [$reg, $batch]), $data)->assertForbidden();
        $this->actingAs($reg->applicant->user)->getJson(route('admin.interview-attendance.status', [$reg, $batch]))->assertForbidden();
    }

    public function test_revision_change_preserves_history_and_requires_recheck(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $service = app(InterviewAttendanceService::class);
        $service->checkIn($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision);
        $service->recordPhysical($admin, $reg, $batch, $reg->data_revision, $reg->schedule_revision, 0, 'matched', 'Synthetic check');
        $service->assertReady($reg, $batch);
        $old = $reg->schedule_revision;
        $reg->increment('schedule_revision');
        $this->actingAs($admin)->postJson(route('admin.interview-attendance.check-in', [$reg, $batch]), ['data_revision' => $reg->data_revision, 'schedule_revision' => $old])->assertStatus(409);
        $this->assertSame('not_checked_in', $service->status($admin, $reg, $batch)['attendance']);
        $this->assertDatabaseCount('interview_attendances', 1);
        $this->expectException(HttpException::class);
        $service->assertReady($reg, $batch);
    }

    public function test_html_monitor_and_check_in_without_exposing_scores(): void
    {
        [$reg, $batch, $stage, $actor, $assignment, $admin] = $this->scenario();
        $data = ['data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision];
        $this->actingAs($admin)->get(route('admin.interview-attendance.index', ['batch_id' => $batch->id]))->assertOk()->assertSee('Catat kehadiran')->assertSee($reg->registration_number)->assertDontSee('Rekap Nilai Wawancara');
        $this->actingAs($actor)->post(route('interview.attendance.lookup'), ['assignment_id' => $assignment->id, 'identifier' => $reg->registration_number])->assertOk()->assertSee('Catat kehadiran');
        $this->post(route('interview.attendance.check-in', [$reg, $batch]), $data)->assertRedirect(route('interview.index'));
        $this->actingAs($admin)->get(route('admin.interview-attendance.index', ['batch_id' => $batch->id]))->assertOk()->assertSee('Simpan pemeriksaan');
        $this->post(route('admin.interview-attendance.physical', [$reg, $batch]), $data + ['physical' => 'matched', 'expected_revision' => 0, 'reason' => 'Synthetic check'])->assertRedirect(route('admin.interview-attendance.index', ['batch_id' => $batch->id]));
        $this->get(route('admin.interview-attendance.index', ['batch_id' => $batch->id]))->assertOk()->assertSee('Dokumen fisik: Sesuai');
        $this->actingAs($actor)->get(route('admin.interview-attendance.index'))->assertForbidden();
        $this->assertDatabaseCount('interview_sessions', 0);
    }

    public function test_blocked_start_explains_the_reason_instead_of_a_bare_error_page(): void
    {
        [$reg, $batch, , $actor, $assignment, $admin] = $this->scenario();
        $second = InterviewStage::factory()->create([
            'admission_period_id' => $reg->admission_period_id, 'code' => 'STAGE_2', 'stage_order' => 2,
        ]);
        $secondAssignment = InterviewAssignment::create([
            'user_id' => $actor->id, 'interview_stage_id' => $second->id, 'interview_batch_id' => $batch->id,
            'is_active' => true, 'can_import' => false,
        ]);
        $this->actingAs($actor);

        foreach ([route('interview.lookup'), route('interview.attendance.lookup')] as $url) {
            $this->post($url, ['identifier' => '999999', 'assignment_id' => $assignment->id])
                ->assertForbidden()->assertSee('Nomor pendaftaran tidak ditemukan')->assertSee(route('interview.index'));
        }
        $this->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $secondAssignment->id])
            ->assertForbidden()->assertSee('Nilai tahap sebelumnya belum final');
        $this->post(route('interview.lookup'), ['identifier' => $reg->registration_number, 'assignment_id' => $assignment->id])
            ->assertStatus(409)->assertSee('Check-in dan pemeriksaan seluruh dokumen asli wajib selesai.');
        $this->assertDatabaseCount('interview_sessions', 0);

        $this->actingAs($admin)->get(route('interview.index'))->assertForbidden()->assertDontSee('Portal Pewawancara');
    }
}
