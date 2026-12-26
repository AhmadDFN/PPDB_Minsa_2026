<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Actions\Registration\ChangeRegistrationProgramAction;
use App\Actions\Registration\OpenRegistrationReopenAction;
use App\Actions\Registration\SubmitRegistrationAction;
use App\Data\Communication\SendMessageResult;
use App\Enums\DocumentVerificationStatus;
use App\Enums\OutboxStatus;
use App\Jobs\ProcessOutboxMessageJob;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\CommunicationConsent;
use App\Models\InterviewBatch;
use App\Models\InterviewRescheduleRequest;
use App\Models\Program;
use App\Models\Registration;
use App\Models\User;
use App\Services\Communication\CommunicationChannelService;
use App\Services\Communication\ScheduleNotificationService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

class P08SchedulingTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('ppdb_private');
    }

    private function staff(string $role = 'admin_ppdb'): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole($role);

        return $user;
    }

    private function batch(Registration $reg, int $num, int $start, int $end, int $quota, int $reserved = 0, string $kind = 'common', int $day = 1, string $startTime = '08:00', string $endTime = '12:00'): InterviewBatch
    {
        return InterviewBatch::factory()->create(['admission_period_id' => $reg->admission_period_id, 'batch_number' => $num, 'sequence_start' => $start, 'sequence_end' => $end, 'quota' => $quota, 'reserved_slots' => $reserved, 'schedule_kind' => $kind, 'title' => 'Synthetic batch '.$num, 'interview_date' => now()->addDays($day)->toDateString(), 'start_time' => $startTime, 'end_time' => $endTime]);
    }

    private function unggulanRegistration(User $super): Registration
    {
        $reg = $this->readyRegistration();
        $target = AdmissionPeriodProgram::factory()->create(['admission_period_id' => $reg->admission_period_id, 'program_id' => Program::factory()->create(['code' => 'UNGGULAN', 'is_active' => true])->id, 'is_active' => true]);
        // Change program via actual approved workflow, then resubmit.
        app(OpenRegistrationReopenAction::class)->execute($reg, $super, 'Synthetic program correction', now()->addHour()->toDateTimeString(), ['program']);
        $reg = app(ChangeRegistrationProgramAction::class)->execute($reg, $reg->applicant->user, $target->id, $reg->data_revision);

        return app(SubmitRegistrationAction::class)->execute($reg->applicant->user, 'Synthetic guardian', null, null, $reg->id, $reg->data_revision);
    }

    private function approve(Registration $reg, User $admin): Registration
    {
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);

        return app(ApproveAndAssignQueueNumberAction::class)->execute($reg, $admin, null, null, $lease->generation);
    }

    public function test_legacy_verified_registration_recovers_via_audited_resubmission(): void
    {
        $admin = $this->staff();
        $super = $this->staff('superadmin');
        $reg = $this->readyRegistration();
        $this->batch($reg, 1, 101, 101, 2);
        $reg = $this->approve($reg, $admin);
        $number = $reg->registration_number;
        $reg->submissionSnapshots()->delete();
        $reg->forceFill(['submitted_data_revision' => null])->save();
        $applicant = $reg->applicant;
        $schedule = app(InterviewScheduleService::class);
        $this->assertFalse($schedule->allRequiredPublished($reg));
        $this->actingAs($applicant->user)->post(route('applicant.registration.pdf.final'))->assertSessionHas('error');
        $this->assertFalse($reg->submissionSnapshots()->exists());

        app(OpenRegistrationReopenAction::class)->execute($reg, $super, 'Synthetic legacy record confirmation', now()->addHour()->toDateTimeString(), ['address']);
        app(RegistrationEditService::class)->run($applicant, $applicant->user, null, null,
            fn () => $applicant->address()->update(['address_line' => 'Synthetic confirmed address']),
            section: 'address', expectedDataRevision: $reg->data_revision, expectedRegistrationId: $reg->id);
        $reg->refresh();
        $this->assertFalse($reg->isVerified());
        $this->assertFalse($reg->submissionSnapshots()->exists());
        $reg = app(SubmitRegistrationAction::class)->execute($applicant->user, 'Synthetic guardian', null, null, $reg->id, $reg->data_revision);
        $this->assertSame($reg->data_revision, $reg->submitted_data_revision);
        $this->assertSame(1, $reg->submissionSnapshots()->whereNull('data_revision')->count());
        $this->assertSame(1, $reg->submissionSnapshots()->where('data_revision', $reg->data_revision)->count());
        $this->assertFalse($schedule->allRequiredPublished($reg));
        $reg = $this->approve($reg, $admin);
        $this->assertSame($number, $reg->registration_number);
        $this->assertTrue($schedule->allRequiredPublished($reg));
        $this->post(route('applicant.registration.pdf.final'))->assertSessionHas('success');
    }

    public function test_capacity_reserved_range_and_actual_admin_view(): void
    {
        $admin = $this->staff();
        $first = $this->readyRegistration();
        $second = $this->readyRegistration();
        $third = $this->readyRegistration();
        $batch = $this->batch($first, 1, 101, 103, 2, 1);
        $outside = $this->batch($first, 2, 150, 160, 10, 0, 'common', 2);
        $first = $this->approve($first, $admin);
        $second = $this->approve($second, $admin);
        $third = $this->approve($third, $admin);
        $this->assertSame($batch->id, $first->interview_batch_id);
        $this->assertNull($second->interview_batch_id);
        $this->assertNull($third->interview_batch_id);
        $this->assertNotNull($third->registration_number);
        $this->assertSame(0, $outside->assignedCount());
        $data = ['kind' => 'common', 'batch_id' => $batch->id, 'expected_schedule_revision' => $second->schedule_revision, 'reason' => 'Synthetic reserve'];
        $this->actingAs($second->applicant->user)->postJson(route('admin.interview-scheduling.assign', $second), $data)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.interview-scheduling.assign', $second), $data)->assertSessionHas('success');
        $this->assertSame(2, $batch->assignedCount());
        $this->postJson(route('admin.interview-scheduling.assign', $third), array_replace($data, ['expected_schedule_revision' => $third->schedule_revision]))->assertStatus(422);
        $this->postJson(route('admin.interview-scheduling.assign', $second), $data)->assertStatus(409);
        $this->get(route('admin.interview-scheduling.index'))->assertOk()->assertSee('Operasi Penjadwalan Wawancara')->assertSee('Synthetic batch 1');
        $this->actingAs($first->applicant->user)->get(route('applicant.dashboard'))->assertOk()->assertSee('Synthetic batch 1')->assertDontSee('Synthetic batch 2')
            ->assertSee($batch->interview_date->translatedFormat('l, j F Y').', pukul '.str_replace(':', '.', substr((string) $batch->start_time, 0, 5)).' sampai '.str_replace(':', '.', substr((string) $batch->end_time, 0, 5)).' WIB');
    }

    public function test_manual_publication_reschedule_swap_and_pdf_version(): void
    {
        $admin = $this->staff();
        $super = $this->staff('superadmin');
        $reg = $this->readyRegistration();
        $other = $this->readyRegistration();
        $service = app(InterviewScheduleService::class);
        $service->setPublicationMode($reg->admissionPeriod, $super, 'manual', null);
        $a = $this->batch($reg, 1, 101, 101, 2);
        $b = $this->batch($reg, 2, 102, 102, 2, 0, 'common', 2);
        $reg = $this->approve($reg, $admin);
        $other = $this->approve($other, $admin);
        $user = $reg->applicant->user;
        $this->assertSame($a->id, $reg->interview_batch_id);
        $this->assertFalse($service->allRequiredPublished($reg));
        $this->actingAs($user)->get(route('applicant.dashboard'))->assertOk()->assertDontSee('Synthetic batch 1');
        $this->post(route('applicant.registration.pdf.final'))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.interview-scheduling.publish-batch', $a), ['reason' => 'Synthetic publish'])->assertSessionHas('success');
        $this->post(route('admin.interview-scheduling.publish-batch', $b), ['reason' => 'Synthetic publish'])->assertSessionHas('success');
        $reg->refresh();
        $other->refresh();
        $this->assertTrue($service->allRequiredPublished($reg));
        $this->actingAs($user)->post(route('applicant.registration.pdf.final'))->assertSessionHas('success');
        $version = $reg->pdfVersions()->where('document_type', 'final')->firstOrFail();
        $this->assertFalse($version->isOutdated());
        $this->assertSame($reg->schedule_revision, $version->schedule_revision);
        $requestData = ['kind' => 'common', 'target_batch_id' => $b->id, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic change'];
        $this->post(route('applicant.schedule.request', $reg), $requestData)->assertSessionHas('success');
        $request = InterviewRescheduleRequest::firstOrFail();
        $this->assertSame($a->id, $reg->fresh()->interview_batch_id);
        $this->assertFalse($version->fresh()->isOutdated());
        $this->actingAs($other->applicant->user)->postJson(route('applicant.schedule.cancel', $request))->assertNotFound();
        $this->actingAs($admin)->post(route('admin.interview-scheduling.decide', $request), ['decision' => 'approve', 'reason' => 'Synthetic approve'])->assertSessionHas('success');
        $reg->refresh();
        $this->assertSame($b->id, $reg->interview_batch_id);
        $this->assertTrue($version->fresh()->isOutdated());
        $this->assertSame('270101', $reg->registration_number);
        $service->assign($reg, $admin, 'common', $a->id, $reg->schedule_revision, 'Synthetic return');
        $reg->refresh();
        $service->swap($reg, $other, $admin, 'common', $reg->schedule_revision, $other->schedule_revision, 'Synthetic swap');
        $this->assertSame($b->id, $reg->fresh()->interview_batch_id);
        $this->assertSame($a->id, $other->fresh()->interview_batch_id);
        $this->assertSame(1, $a->assignedCount());
        $this->assertSame(1, $b->assignedCount());
    }

    public function test_automatic_assignment_skips_a_session_that_has_ended(): void
    {
        $this->travelTo(now()->setTime(7, 0));
        $admin = $this->staff();
        $running = $this->readyRegistration();
        $waiting = $this->readyRegistration();
        $late = $this->readyRegistration();
        $today = $this->batch($running, 1, 101, 110, 5, day: 0);

        $this->travelTo(now()->setTime(11, 59));
        $this->assertSame($today->id, $this->approve($running, $admin)->interview_batch_id);

        $this->travelTo(now()->setTime(12, 0));
        $waiting = $this->approve($waiting, $admin);
        $this->assertNull($waiting->interview_batch_id);
        $this->assertNotNull($waiting->registration_number);

        $tomorrow = $this->batch($running, 2, 101, 110, 5, day: 1);
        $this->assertSame($tomorrow->id, $this->approve($late, $admin)->interview_batch_id);
    }

    public function test_applicant_is_not_offered_a_session_that_has_ended(): void
    {
        $this->travelTo(now()->setTime(7, 0));
        $admin = $this->staff();
        $first = $this->readyRegistration();
        $second = $this->readyRegistration();
        $today = $this->batch($first, 1, 101, 101, 5, day: 0);
        $this->batch($first, 2, 102, 102, 5, day: 1);
        $this->approve($first, $admin);
        $second = $this->approve($second, $admin);
        $schedule = app(InterviewScheduleService::class);

        $this->assertSame([$today->id], array_column($schedule->applicantOptions($second)['common'], 'id'));
        $this->travelTo(now()->setTime(12, 0));
        $this->assertSame([], $schedule->applicantOptions($second)['common']);
    }

    public function test_unggulan_separate_day_and_scheduled_publication(): void
    {
        $admin = $this->staff();
        $super = $this->staff('superadmin');
        $reg = $this->unggulanRegistration($super);
        $service = app(InterviewScheduleService::class);
        $service->setPublicationMode($reg->admissionPeriod, $super, 'scheduled', now()->addMinutes(5));
        $common = $this->batch($reg, 1, 101, 102, 2);
        $same = $this->batch($reg, 2, 101, 101, 2, 0, 'psychology', 1);
        $valid = $this->batch($reg, 3, 102, 103, 2, 0, 'psychology', 2);
        $reg = $this->approve($reg, $admin);
        $this->assertSame($common->id, $reg->interview_batch_id);
        $this->assertNull($reg->psychology_batch_id);
        $this->actingAs($admin)->postJson(route('admin.interview-scheduling.assign', $reg), ['kind' => 'psychology', 'batch_id' => $same->id, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic conflict'])->assertStatus(422);
        $service->assign($reg, $admin, 'psychology', $valid->id, $reg->schedule_revision, 'Synthetic alternate');
        $reg->refresh();
        $this->assertFalse($service->allRequiredPublished($reg));
        $this->travel(6)->minutes();
        $this->assertTrue($service->allRequiredPublished($reg));
        $this->actingAs($reg->applicant->user)->get(route('applicant.dashboard'))->assertOk()->assertSee('Synthetic batch 1')->assertSee('Synthetic batch 3')->assertDontSee('Synthetic batch 2');
        $this->assertSame('270101', $reg->registration_number);
    }

    public function test_unggulan_same_day_after_common_stage_is_assigned_and_published(): void
    {
        $admin = $this->staff();
        $super = $this->staff('superadmin');
        $reg = $this->unggulanRegistration($super);
        $service = app(InterviewScheduleService::class);
        $service->setPublicationMode($reg->admissionPeriod, $super, 'scheduled', now()->addMinutes(5));
        $common = $this->batch($reg, 1, 101, 101, 2);
        $psychology = $this->batch($reg, 2, 101, 101, 2, 0, 'psychology', 1, '12:00', '14:00');

        $reg = $this->approve($reg, $admin)->fresh();

        $this->assertSame($common->id, $reg->interview_batch_id);
        $this->assertSame($psychology->id, $reg->psychology_batch_id);
        $this->travel(6)->minutes();
        $this->assertSame($psychology->id, $service->publishedSchedule($reg)['psychology']['batch_id']);
        $this->assertTrue($service->allRequiredPublished($reg));
    }

    public function test_unggulan_same_day_overlapping_or_before_common_stage_is_rejected(): void
    {
        $admin = $this->staff();
        $reg = $this->unggulanRegistration($this->staff('superadmin'));
        $this->batch($reg, 1, 101, 101, 2);
        $overlapping = $this->batch($reg, 2, 101, 101, 2, 0, 'psychology', 1, '11:59', '13:00');
        $earlier = $this->batch($reg, 3, 101, 101, 2, 0, 'psychology', 1, '06:00', '08:00');

        $reg = $this->approve($reg, $admin)->fresh();

        $this->assertNull($reg->psychology_batch_id);
        foreach ([$overlapping, $earlier] as $batch) {
            $this->actingAs($admin)->postJson(route('admin.interview-scheduling.assign', $reg), ['kind' => 'psychology', 'batch_id' => $batch->id, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic conflict'])
                ->assertStatus(422)->assertJsonValidationErrors(['batch_id' => 'harus dimulai setelah BTA dan Calistung selesai']);
        }
        $this->assertNull($reg->fresh()->psychology_batch_id);
    }

    public function test_common_stage_cannot_move_past_same_day_unggulan_start(): void
    {
        $admin = $this->staff();
        $reg = $this->unggulanRegistration($this->staff('superadmin'));
        $common = $this->batch($reg, 1, 101, 101, 2);
        $this->batch($reg, 2, 101, 101, 2, 0, 'psychology', 1, '12:00', '14:00');
        $later = $this->batch($reg, 3, 102, 102, 2, 0, 'common', 1, '12:00', '15:00');
        $reg = $this->approve($reg, $admin)->fresh();

        $this->actingAs($admin)->postJson(route('admin.interview-scheduling.assign', $reg), ['kind' => 'common', 'batch_id' => $later->id, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic conflict'])
            ->assertStatus(422)->assertJsonValidationErrors(['batch_id' => 'harus dimulai setelah BTA dan Calistung selesai']);
        $this->assertSame($common->id, $reg->fresh()->interview_batch_id);
    }

    /** @return array<string, mixed> */
    private function batchForm(InterviewBatch $batch, array $changes = []): array
    {
        // The edit dialog fills its fields from this same JSON.
        $json = json_decode((string) json_encode($batch->fresh()), true);

        return array_replace([
            ...array_intersect_key($json, array_flip(['batch_number', 'title', 'quota', 'sequence_start', 'sequence_end', 'schedule_kind', 'reserved_slots'])),
            'interview_date' => substr($json['interview_date'], 0, 10),
            'start_time' => substr($json['start_time'], 0, 5), 'end_time' => substr($json['end_time'], 0, 5), 'is_active' => '1',
        ], $changes);
    }

    public function test_session_hours_stay_editable_after_children_are_placed(): void
    {
        $super = $this->staff('superadmin');
        $reg = $this->unggulanRegistration($super);
        $common = $this->batch($reg, 1, 101, 101, 2);
        $psychology = $this->batch($reg, 2, 101, 101, 2, 0, 'psychology', 1, '13:00', '14:00');
        $reg = $this->approve($reg, $this->staff())->fresh();
        $service = app(InterviewScheduleService::class);
        $this->actingAs($reg->applicant->user)->post(route('applicant.registration.pdf.final'))->assertSessionHas('success');
        $version = $reg->pdfVersions()->where('document_type', 'final')->firstOrFail();
        $this->assertFalse($version->fresh()->isOutdated());
        $this->travel(5)->minutes();
        $date = $common->interview_date->toDateString();
        $this->actingAs($super);

        $this->put(route('admin.interview-batches.update', $common), $this->batchForm($common, ['end_time' => '13:00']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($date, $common->fresh()->interview_date->toDateString());
        $this->assertSame('13:00', $service->publishedSchedule($reg->fresh())['common']['end_time']);
        $this->assertSame($reg->schedule_revision, $reg->fresh()->schedule_revision);
        $this->assertTrue($version->fresh()->isOutdated());

        // Running into the Unggulan session would silently withdraw the published schedule.
        $this->put(route('admin.interview-batches.update', $common), $this->batchForm($common, ['end_time' => '13:30']))
            ->assertSessionHasErrors(['end_time' => "Jam ini bertabrakan dengan sesi 'Synthetic batch 2' (13.00 sampai 14.00) yang diikuti anak yang sama. Ubah jam sesi itu lebih dulu."]);
        $this->put(route('admin.interview-batches.update', $psychology), $this->batchForm($psychology, ['start_time' => '12:30']))->assertSessionHasErrors('end_time');
        $this->put(route('admin.interview-batches.update', $psychology), $this->batchForm($psychology, ['start_time' => '13:30', 'end_time' => '15:00']))->assertSessionHasNoErrors();
        $this->put(route('admin.interview-batches.update', $common), $this->batchForm($common, ['end_time' => '13:30']))->assertSessionHasNoErrors();
        $this->assertTrue($service->allRequiredPublished($reg->fresh()));

        $this->put(route('admin.interview-batches.update', $common), $this->batchForm($common, ['interview_date' => now()->addDays(3)->toDateString()]))->assertSessionHasErrors('batch');
        $this->assertSame($date, $common->fresh()->interview_date->toDateString());
    }

    public function test_scope_cancel_reject_withdraw_and_batch_master(): void
    {
        $admin = $this->staff();
        $super = $this->staff('superadmin');
        $reg = $this->readyRegistration();
        $other = $this->readyRegistration();
        $a = $this->batch($reg, 1, 101, 101, 2);
        $b = $this->batch($reg, 2, 102, 102, 2, 0, 'common', 2);
        $reg = $this->approve($reg, $admin)->fresh();
        $other = $this->approve($other, $admin)->fresh();
        $this->actingAs($admin)->get(route('admin.interview-batches.index'))->assertForbidden();
        $this->actingAs($super)->get(route('admin.interview-batches.index'))->assertOk()->assertSee('Synthetic batch 1');
        $foreign = AdmissionPeriod::factory()->create(['is_active' => false]);
        $foreignBatch = InterviewBatch::factory()->create(['admission_period_id' => $foreign->id, 'schedule_kind' => 'common']);
        $this->actingAs($admin)->postJson(route('admin.interview-scheduling.assign', $reg), [
            'kind' => 'common', 'batch_id' => $foreignBatch->id, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic cross period',
        ])->assertStatus(422);
        $user = $reg->applicant->user;
        $requestData = ['kind' => 'common', 'target_batch_id' => $b->id, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic request'];
        $this->actingAs($user)->post(route('applicant.schedule.request', $reg), $requestData)->assertSessionHas('success');
        $request = InterviewRescheduleRequest::latest('id')->firstOrFail();
        $this->post(route('applicant.schedule.cancel', $request))->assertSessionHas('success');
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->post(route('applicant.schedule.request', $reg), $requestData)->assertSessionHas('success');
        $request = InterviewRescheduleRequest::latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.interview-scheduling.decide', $request), ['decision' => 'reject', 'reason' => 'Synthetic reject'])->assertSessionHas('success');
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame($a->id, $reg->fresh()->interview_batch_id);
        $this->assertSame($reg->schedule_revision, $reg->fresh()->schedule_revision);
        $this->actingAs($user)->post(route('applicant.registration.pdf.final'))->assertSessionHas('success');
        $version = $reg->pdfVersions()->where('document_type', 'final')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.interview-scheduling.publish', $reg), ['kind' => 'common', 'published' => false, 'expected_schedule_revision' => $reg->schedule_revision, 'reason' => 'Synthetic withdraw'])->assertSessionHas('success');
        $this->assertTrue($version->fresh()->isOutdated());
        $this->actingAs($user)->get(route('applicant.dashboard'))->assertOk()->assertDontSee('Synthetic batch 1');
        $this->post(route('applicant.registration.pdf.final'))->assertSessionHas('error');
    }

    public function test_unggulan_batch_notification_reaches_its_registrations(): void
    {
        $admin = $this->staff();
        $reg = $this->unggulanRegistration($this->staff('superadmin'));
        $common = $this->batch($reg, 1, 101, 101, 2);
        $psychology = $this->batch($reg, 2, 101, 101, 2, 0, 'psychology', 1, '12:00', '14:00');
        $reg = $this->approve($reg, $admin)->fresh();
        CommunicationConsent::query()->updateOrCreate(
            ['user_id' => $reg->applicant->user_id, 'purpose' => CommunicationConsent::WHATSAPP_COMMUNICATION],
            ['is_granted' => true, 'consent_version' => 'synthetic', 'statement_text' => 'Synthetic consent', 'decided_at' => now()],
        );

        $index = $this->actingAs($admin)->get(route('admin.schedule-notifications.index'))->assertOk();
        $index->assertSeeInOrder(['Synthetic batch 2', 'data-label="Pendaftar"', '>1</td>'], false);
        $this->get(route('admin.schedule-notifications.preview', $psychology))->assertOk()
            ->assertSee($reg->registration_number)->assertSee('Gelombang / Sesi: Synthetic batch 2');

        $service = app(ScheduleNotificationService::class);
        $result = $service->createOutboxEntries($psychology->fresh(), $admin);
        $this->assertSame(1, $result['sent_count']);
        $this->assertStringContainsString('Synthetic batch 2', $result['entries'][0]->message_body);
        $this->assertSame(0, $service->createOutboxEntries($psychology->fresh(), $admin)['sent_count']);
        $this->assertSame(1, $service->createOutboxEntries($common->fresh(), $admin)['sent_count']);

        $channel = $this->mock(CommunicationChannelService::class);
        $channel->shouldReceive('sendMessage')->once()->andReturn(new SendMessageResult(accepted: true, providerMessageId: 'synthetic-id'));
        (new ProcessOutboxMessageJob($result['entries'][0]))->handle($channel);
        $this->assertSame(OutboxStatus::SENT->value, $result['entries'][0]->fresh()->status);
    }
}
