<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\OutboxStatus;
use App\Enums\RegistrationStatus;
use App\Jobs\ProcessOutboxMessageJob;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\CommunicationChannel;
use App\Models\CommunicationConsent;
use App\Models\CommunicationOutbox;
use App\Models\CommunicationSetting;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Communication\CommunicationChannelService;
use App\Services\Communication\CommunicationCredentialService;
use App\Services\Communication\ScheduleNotificationService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScheduleNotificationClosureTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\P07ReadyRegistration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    // Item 3: Stale schedule — worker must not send after batch is edited.
    public function test_stale_schedule_not_sent_after_batch_edit(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        // Create outbox entries
        $service = app(ScheduleNotificationService::class);
        $result = $service->createOutboxEntries($batch, $admin);
        $this->assertSame(1, $result['sent_count']);

        // Edit the batch (changes updated_at → new schedule_version)
        // Travel 1 second to ensure updated_at changes (SQLite second precision)
        $this->travel(1)->seconds();
        $batch->update(['start_time' => '09:00', 'end_time' => '13:00']);
        $this->travelBack();
        $batch->refresh();

        // Mock channel service — it should NEVER be called for stale entries
        $fakeService = $this->mock(CommunicationChannelService::class);
        $fakeService->shouldNotReceive('sendMessage');

        // Process the job — should detect stale version and NOT send
        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->first();
        $job = new ProcessOutboxMessageJob($entry);
        $job->handle($fakeService);

        $entry->refresh();
        $this->assertNotSame(OutboxStatus::SENT->value, $entry->status,
            'Stale schedule entry must not be marked as sent.');
        $this->assertNull($entry->sent_at, 'Stale schedule must not have sent_at set.');
    }

    public function test_withdrawn_schedule_cannot_send_queued_notification(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);
        $reg = $batch->registrations()->firstOrFail();
        $service = app(ScheduleNotificationService::class);
        $this->assertSame(1, $service->createOutboxEntries($batch, $admin)['sent_count']);
        app(InterviewScheduleService::class)->publish($reg, $admin, 'common', false, $reg->schedule_revision, 'Synthetic withdrawal');
        $fake = $this->mock(CommunicationChannelService::class);
        $fake->shouldNotReceive('sendMessage');
        $entry = CommunicationOutbox::query()->where('registration_id', $reg->id)->firstOrFail();
        (new ProcessOutboxMessageJob($entry))->handle($fake);
        $this->assertSame('stale_schedule', $entry->fresh()->last_error);
        $this->assertNull($entry->fresh()->sent_at);
    }

    // Item 4: Consent revoked — worker aborts.
    public function test_consent_revoked_aborts_send(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'should-not-reach'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);

        // Revoke consent
        $registration = Registration::where('interview_batch_id', $batch->id)->first();
        $user = $registration->applicant->user;
        CommunicationConsent::where('user_id', $user->id)->update(['is_granted' => false]);

        // Process job
        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->first();
        $job = new ProcessOutboxMessageJob($entry);
        $job->handle(app(CommunicationChannelService::class));

        $entry->refresh();
        $this->assertSame(OutboxStatus::FAILED->value, $entry->status, 'Consent-revoked entry must be FAILED.');
        $this->assertSame('consent_revoked', $entry->last_error);
        $this->assertNull($entry->sent_at, 'Must not have been sent.');
    }

    // Item 5: Unknown status not retried.
    public function test_unknown_status_not_retried(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        // Manually set an entry to UNKNOWN
        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);
        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->first();
        $entry->update(['status' => OutboxStatus::UNKNOWN->value, 'attempts' => 1]);

        Queue::fake();
        $retryCount = $service->retryFailed($batch, $admin);
        $this->assertSame(0, $retryCount, 'UNKNOWN entries must not be retried.');
        Queue::assertNothingPushed();
    }

    public function test_schedule_version_preserves_equivalent_mysql_times_but_detects_changed_seconds(): void
    {
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);
        $service = app(ScheduleNotificationService::class);
        $batch->start_time = '08:00';
        $version = $service->scheduleVersion($batch);
        $batch->start_time = '08:00:00';
        $this->assertSame($version, $service->scheduleVersion($batch));
        $batch->start_time = '08:00:01';
        $this->assertNotSame($version, $service->scheduleVersion($batch));
    }

    // Item 5b: Worker crash after provider call → exception handler marks FAILED.
    public function test_worker_exception_marks_failed_not_unknown(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);
        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->first();

        // Mock channel service to throw after claim
        $fakeService = $this->mock(CommunicationChannelService::class);
        $fakeService->shouldReceive('sendMessage')
            ->andThrow(new \RuntimeException('connection_reset'));

        $job = new ProcessOutboxMessageJob($entry);
        $job->handle($fakeService);

        $entry->refresh();
        $this->assertSame(OutboxStatus::FAILED->value, $entry->status, 'Exception must result in FAILED, not stuck PROCESSING.');
        $this->assertStringContainsString('connection_reset', (string) $entry->last_error);
    }

    public function test_schedule_message_uses_the_international_number_the_provider_accepts(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'id' => ['message-1']])]);
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);
        $channel = CommunicationChannel::query()->create([
            'provider_code' => 'fonnte',
            'channel_name' => 'Synthetic channel',
            'connection_status' => 'connected',
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
        app(CommunicationCredentialService::class)->store($channel, 'synthetic-device-token');
        CommunicationSetting::singleton()->forceFill(['active_channel_id' => $channel->id, 'database_provider_mode_enabled' => true])->save();

        app(ScheduleNotificationService::class)->createOutboxEntries($batch, $admin);
        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->sole();
        app()->call([new ProcessOutboxMessageJob($entry), 'handle']);

        $entry->refresh();
        $this->assertNull($entry->last_error);
        $this->assertSame(OutboxStatus::SENT->value, $entry->status);
        Http::assertSent(fn ($request): bool => $request['target'] === '6281234560001');
    }

    // Item 6: Schedule change only for relevant recipients.
    public function test_schedule_change_excludes_registrations_moved_to_different_batch(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-123'])]);

        $admin = $this->createAdmin();
        [$batch, $otherBatch, $regA, $regB] = $this->createTwoBatchesWithRegistrations();

        // Send initial schedule for batch A (both regs in batch A)
        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);

        // Move regB to otherBatch
        $regB->update(['interview_batch_id' => $otherBatch->id]);

        // Schedule change for batch A — regB should be excluded
        $result = $service->createScheduleChangeOutbox($batch, $admin);
        $this->assertSame(1, $result['sent_count'],
            'Schedule change must only notify registrations still in this batch.');
    }

    // Item 7: Authorization — interviewer cannot send.
    public function test_interviewer_cannot_access_schedule_notifications(): void
    {
        $interviewer = User::factory()->admin()->create([
            'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);
        $interviewer->assignRole('interviewer_stage_1');

        $this->actingAs($interviewer)
            ->get(route('admin.schedule-notifications.index'))
            ->assertForbidden();
    }

    // Item 8: Approval does not auto-send schedule.
    public function test_approval_does_not_create_outbox_entries(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-123'])]);

        $admin = $this->createAdmin();
        Storage::fake('ppdb_private');
        $reg = $this->readyRegistration();
        $reg->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED, 'verified_at' => now()]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($reg, $admin);

        // Approve the registration
        $action = app(ApproveAndAssignQueueNumberAction::class);
        $action->execute($reg, $admin, null, null, $lease->generation);

        // No outbox entries should exist
        $this->assertSame(0, CommunicationOutbox::count(),
            'Approval must not create outbox entries — schedule notification is a separate explicit action.');
    }

    // --- Helpers ---

    private function createAdmin(): User
    {
        $user = User::factory()->admin()->create([
            'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);
        $user->assignRole('admin_ppdb');

        return $user;
    }

    private function createBatchWithRegistrations(int $count, int $consentCount): InterviewBatch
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

        for ($i = 0; $i < $count; $i++) {
            $user = User::factory()->applicant()->create([
                'account_status' => AccountStatus::ACTIVE,
                'phone_verified_at' => now(),
                'phone' => '08123456'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
            ]);
            $applicant = Applicant::factory()->for($user)->create();

            $registration = Registration::factory()->create([
                'applicant_id' => $applicant->id,
                'admission_period_id' => $period->id,
                'admission_period_program_id' => $periodProgram->id,
                'status' => RegistrationStatus::SUBMITTED,
                'submitted_at' => now(),
                'registration_number' => '27000'.($i + 1),
                'verified_at' => now(),
                'data_revision' => 1,
                'submitted_data_revision' => 1,
                'common_published_at' => now(),
                'schedule_revision' => 1,
                'verified_by' => $user->id,
                'queue_sequence' => $i + 1,
                'interview_batch_id' => $batch->id,
            ]);

            RegistrationDocument::factory()->create([
                'registration_id' => $registration->id,
                'document_requirement_id' => $requirement->id,
                'verification_status' => DocumentVerificationStatus::APPROVED,
                'verified_at' => now(),
            ]);

            if ($i < $consentCount) {
                CommunicationConsent::create([
                    'user_id' => $user->id,
                    'registration_id' => $registration->id,
                    'purpose' => CommunicationConsent::WHATSAPP_COMMUNICATION,
                    'consent_version' => '1.0',
                    'statement_text' => 'Test consent',
                    'is_granted' => true,
                    'decided_at' => now(),
                ]);
            }
        }

        return $batch;
    }

    private function createTwoBatchesWithRegistrations(): array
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

        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $period->id,
            'is_active' => true,
            'sequence_start' => 1,
            'sequence_end' => 50,
            'batch_number' => 1,
            'interview_date' => now()->addDay()->toDateString(),
        ]);

        $otherBatch = InterviewBatch::factory()->create([
            'admission_period_id' => $period->id,
            'batch_number' => 2,
            'interview_date' => now()->addDays(2)->toDateString(),
            'is_active' => true,
            'sequence_start' => 51,
            'sequence_end' => 100,
        ]);

        $regs = [];
        foreach ([1, 2] as $i) {
            $user = User::factory()->applicant()->create([
                'account_status' => AccountStatus::ACTIVE,
                'phone_verified_at' => now(),
                'phone' => '08123456'.str_pad((string) ($i), 4, '0', STR_PAD_LEFT),
            ]);
            $applicant = Applicant::factory()->for($user)->create();
            $reg = Registration::factory()->create([
                'applicant_id' => $applicant->id,
                'admission_period_id' => $period->id,
                'admission_period_program_id' => $periodProgram->id,
                'status' => RegistrationStatus::SUBMITTED,
                'submitted_at' => now(),
                'registration_number' => '27000'.$i,
                'verified_at' => now(),
                'data_revision' => 1,
                'submitted_data_revision' => 1,
                'common_published_at' => now(),
                'schedule_revision' => 1,
                'verified_by' => $user->id,
                'queue_sequence' => $i,
                'interview_batch_id' => $batch->id,
            ]);
            CommunicationConsent::create([
                'user_id' => $user->id,
                'registration_id' => $reg->id,
                'purpose' => CommunicationConsent::WHATSAPP_COMMUNICATION,
                'consent_version' => '1.0',
                'statement_text' => 'Test consent',
                'is_granted' => true,
                'decided_at' => now(),
            ]);
            $regs[] = $reg;
        }

        return [$batch, $otherBatch, $regs[0], $regs[1]];
    }

    private function createApprovedRegistrationInBatch(): array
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

        $user = User::factory()->applicant()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'phone' => '081234560001',
        ]);
        $applicant = Applicant::factory()->for($user)->create();
        $reg = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::SUBMITTED,
            'submitted_at' => now(),
            'registration_number' => null,
            'verified_at' => null,
            'queue_sequence' => null,
            'interview_batch_id' => $batch->id,
        ]);

        RegistrationDocument::factory()->create([
            'registration_id' => $reg->id,
            'document_requirement_id' => $requirement->id,
            'verification_status' => DocumentVerificationStatus::APPROVED,
            'verified_at' => now(),
        ]);

        return [$batch, $period, $reg];
    }
}
