<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\AccountStatus;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\RegistrationStatus;
use App\Jobs\ProcessOutboxMessageJob;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\CommunicationConsent;
use App\Models\CommunicationOutbox;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\NonConsentContactLog;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Communication\CommunicationChannelService;
use App\Services\Communication\ScheduleNotificationService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScheduleNotificationTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\P07ReadyRegistration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_non_admin_cannot_access_schedule_notifications(): void
    {
        $applicant = User::factory()->applicant()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($applicant)
            ->get(route('admin.schedule-notifications.index'))
            ->assertForbidden();
    }

    public function test_admin_ppdb_can_access_index(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->get(route('admin.schedule-notifications.index'))
            ->assertOk()
            ->assertSee('Notifikasi Jadwal Wawancara');
    }

    public function test_index_links_to_delivery_status_and_sending_asks_for_confirmation(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(2, consentCount: 1);

        $this->actingAs($admin)
            ->get(route('admin.schedule-notifications.index'))
            ->assertOk()
            ->assertSee(route('admin.schedule-notifications.status', $batch));

        $this->actingAs($admin)
            ->get(route('admin.schedule-notifications.preview', $batch))
            ->assertOk()
            ->assertSee("return confirm('Kirim jadwal wawancara lewat WhatsApp kepada 1 wali sekarang?", false);

        $this->actingAs($admin)
            ->get(route('admin.schedule-notifications.status', $batch))
            ->assertOk()
            ->assertSee("return confirm('Kirim pemberitahuan perubahan jadwal", false);
    }

    public function test_preview_shows_recipients_with_consent_status(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(2, consentCount: 1);

        $this->actingAs($admin)
            ->get(route('admin.schedule-notifications.preview', $batch))
            ->assertOk()
            ->assertSee('WhatsApp')
            ->assertSee('Telepon');
    }

    public function test_send_creates_outbox_for_consent_and_contact_log_for_non_consent(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-123'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(2, consentCount: 1);

        $this->actingAs($admin)
            ->post(route('admin.schedule-notifications.send', $batch))
            ->assertRedirect();

        // 1 outbox for consent=yes, 1 contact log for consent=no
        $this->assertSame(1, CommunicationOutbox::where('interview_batch_id', $batch->id)->count());
        $this->assertSame(1, NonConsentContactLog::where('interview_batch_id', $batch->id)->count());
    }

    public function test_duplicate_send_does_not_create_duplicate_entries(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-123'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        // First send
        $this->actingAs($admin)->post(route('admin.schedule-notifications.send', $batch));
        // Second send — idempotency prevents duplicates
        $this->actingAs($admin)->post(route('admin.schedule-notifications.send', $batch));

        $this->assertSame(1, CommunicationOutbox::where('interview_batch_id', $batch->id)->count(),
            'Duplicate send must not create duplicate outbox entries.');
    }

    public function test_schedule_change_only_notifies_previously_notified(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-123'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(2, consentCount: 2);

        // Initial send
        $this->actingAs($admin)->post(route('admin.schedule-notifications.send', $batch));
        $initialCount = CommunicationOutbox::where('interview_batch_id', $batch->id)->count();
        $this->assertSame(2, $initialCount);

        // Schedule change — should create 2 more (schedule_change type)
        $this->actingAs($admin)->post(route('admin.schedule-notifications.send-change', $batch));

        $changeCount = CommunicationOutbox::where('interview_batch_id', $batch->id)
            ->where('notification_type', 'schedule_change')
            ->count();
        $this->assertSame(2, $changeCount, 'Schedule change must notify all previously notified recipients.');
    }

    public function test_schedule_change_skips_unnotified_registrations(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(2, consentCount: 2);

        // No initial send — schedule change should create 0 entries
        $service = app(ScheduleNotificationService::class);
        $result = $service->createScheduleChangeOutbox($batch, $admin);

        $this->assertSame(0, $result['sent_count'],
            'Schedule change must not notify registrations that were never notified.');
    }

    public function test_contact_status_can_be_updated(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 0);

        // Send to create non-consent contact log
        $this->actingAs($admin)->post(route('admin.schedule-notifications.send', $batch));

        $log = NonConsentContactLog::where('interview_batch_id', $batch->id)->first();
        $this->assertNotNull($log);

        $this->actingAs($admin)
            ->post(route('admin.schedule-notifications.update-contact', [$batch, $log]), [
                'status' => 'contacted_success',
                'note' => 'Wali telah diberi tahu',
            ])
            ->assertRedirect();

        $this->assertSame('contacted_success', $log->fresh()->status);
        $this->assertSame('Wali telah diberi tahu', $log->fresh()->note);
        $this->assertNotNull($log->fresh()->contacted_at);
    }

    public function test_status_page_shows_summary(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        $this->actingAs($admin)
            ->get(route('admin.schedule-notifications.status', $batch))
            ->assertOk()
            ->assertSee('Menunggu')
            ->assertSee('Terkirim')
            ->assertSee('Gagal');
    }

    // --- Phase 4 Closure Verification ---

    public function test_stale_schedule_not_sent_after_batch_edit(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-stale'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        // Create outbox entries (schedule_version = hash of batch.updated_at)
        $service = app(ScheduleNotificationService::class);
        $result = $service->createOutboxEntries($batch, $admin);
        $this->assertSame(1, $result['sent_count']);

        // Advance clock so batch update produces a different updated_at
        Carbon::setTestNow(now()->addMinute());

        // Edit the batch — this changes updated_at and invalidates the schedule_version
        $batch->update(['title' => 'Gelombang Updated']);
        $batch->refresh();

        Carbon::setTestNow(); // reset

        // Process the outbox entry — job should detect stale schedule and abort
        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->first();
        $this->assertNotNull($entry);

        (new ProcessOutboxMessageJob($entry))->handle(
            app(CommunicationChannelService::class)
        );

        $entry->refresh();
        $this->assertSame('failed', $entry->status, 'Stale schedule entry must be marked failed.');
        $this->assertSame('stale_schedule', $entry->last_error);
    }

    public function test_consent_revoked_prevents_send(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-consent'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);

        $entry = CommunicationOutbox::query()->where('interview_batch_id', $batch->id)->first();

        // Revoke consent
        $registration = $batch->registrations()->first();
        $user = $registration->applicant->user;
        CommunicationConsent::where('user_id', $user->id)->update(['is_granted' => false]);

        // Process — job should detect revoked consent and abort
        (new ProcessOutboxMessageJob($entry))->handle(
            app(CommunicationChannelService::class)
        );

        $entry->refresh();
        $this->assertSame('failed', $entry->status, 'Entry with revoked consent must be marked failed.');
        $this->assertSame('consent_revoked', $entry->last_error);
    }

    public function test_retry_only_resets_failed_not_unknown_or_processing(): void
    {
        Queue::fake();

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(3, consentCount: 3);

        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);

        // Manually set different statuses
        $entries = CommunicationOutbox::where('interview_batch_id', $batch->id)->get();
        $entries[0]->update(['status' => 'failed', 'attempts' => 1, 'failed_at' => now()]);
        $entries[1]->update(['status' => 'unknown', 'attempts' => 1]);
        $entries[2]->update(['status' => 'processing', 'attempts' => 1]);

        // Mock the channel service to prevent actual sends during retry dispatch
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'retry-test'])]);

        $resetCount = $service->retryFailed($batch, $admin);

        $this->assertSame(1, $resetCount, 'Only FAILED entries should be reset.');
        $this->assertSame('pending', $entries[0]->fresh()->status);
        $this->assertSame('unknown', $entries[1]->fresh()->status, 'UNKNOWN must not be retried.');
        $this->assertSame('processing', $entries[2]->fresh()->status, 'PROCESSING must not be retried.');
    }

    public function test_processing_stuck_after_worker_disconnect_is_not_blind_retried(): void
    {
        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(1, consentCount: 1);

        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);

        // Simulate worker crash after provider request: entry stuck in PROCESSING
        $entry = CommunicationOutbox::where('interview_batch_id', $batch->id)->first();
        $entry->update(['status' => 'processing', 'attempts' => 1]);

        // retryFailed should NOT pick up PROCESSING entries
        $resetCount = $service->retryFailed($batch, $admin);
        $this->assertSame(0, $resetCount, 'Stuck PROCESSING entries must not be blind-retried.');
        $this->assertSame('processing', $entry->fresh()->status);
    }

    public function test_schedule_change_only_for_previously_notified_and_currently_eligible(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'test-change'])]);

        $admin = $this->createAdmin();
        $batch = $this->createBatchWithRegistrations(2, consentCount: 2);

        // Initial send
        $service = app(ScheduleNotificationService::class);
        $service->createOutboxEntries($batch, $admin);

        // Add a new registration that was NEVER notified
        $period = $batch->admissionPeriod;
        $periodProgram = $period->periodPrograms()->first();
        $newUser = User::factory()->applicant()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'phone' => '089999999999',
        ]);
        $newApplicant = Applicant::factory()->for($newUser)->create();
        Registration::factory()->create([
            'applicant_id' => $newApplicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::SUBMITTED,
            'submitted_at' => now(),
            'registration_number' => '270099',
            'verified_at' => now(),
            'data_revision' => 1,
            'submitted_data_revision' => 1,
            'common_published_at' => now(),
            'schedule_revision' => 1,
            'queue_sequence' => 99,
            'interview_batch_id' => $batch->id,
        ]);
        CommunicationConsent::create([
            'user_id' => $newUser->id,
            'purpose' => CommunicationConsent::WHATSAPP_COMMUNICATION,
            'consent_version' => '1.0',
            'statement_text' => 'Test',
            'is_granted' => true,
            'decided_at' => now(),
        ]);

        // Schedule change — new registration should NOT receive it
        $result = $service->createScheduleChangeOutbox($batch, $admin);

        $this->assertSame(2, $result['sent_count'], 'Schedule change must only go to previously notified, not new registration.');
        $changeEntries = CommunicationOutbox::where('interview_batch_id', $batch->id)
            ->where('notification_type', 'schedule_change')
            ->pluck('registration_id')
            ->toArray();
        $this->assertNotContains($newApplicant->registrations()->first()->id, $changeEntries,
            'New registration (never notified) must not receive schedule change.');
    }

    public function test_approval_does_not_auto_send_schedule(): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'message_id' => 'should-not-be-called'])]);

        $admin = $this->createAdmin();
        Storage::fake('ppdb_private');
        $registration = $this->readyRegistration();
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED, 'verified_at' => now()]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);
        app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $admin, null, null, $lease->generation);

        // No outbox entries should exist — approval must not auto-send schedule
        $this->assertSame(0, CommunicationOutbox::count(),
            'Approval must not create outbox entries or auto-send schedule.');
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
}
