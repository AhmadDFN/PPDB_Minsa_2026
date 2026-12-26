<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Enums\RegistrationStatus;
use App\Models\InterviewBatch;
use App\Models\Registration;
use App\Models\User;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\P07ReadyRegistration;
use Tests\TestCase;

/**
 * publishedSchedule() is intentionally not memoized: its answer depends on
 * mutable state (clock, batch activation, publication timestamps, verification,
 * reopen window). These tests hold ONE service instance and ONE previously
 * loaded model, change state, and assert the change is observed immediately
 * without advancing the clock.
 */
class P08PublicationFreshnessTest extends TestCase
{
    use P07ReadyRegistration, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function staff(string $role = 'admin_ppdb'): User
    {
        $user = User::factory()->admin()->create();
        $user->assignRole($role);

        return $user;
    }

    private function approvedRegistration(User $admin): Registration
    {
        $registration = $this->readyRegistration();
        $registration->documents()->update(['verification_status' => DocumentVerificationStatus::APPROVED]);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);

        return app(ApproveAndAssignQueueNumberAction::class)->execute($registration, $admin, null, null, $lease->generation);
    }

    private function commonBatch(Registration $registration): InterviewBatch
    {
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $registration->admission_period_id,
            'batch_number' => 1,
            'sequence_start' => 1,
            'sequence_end' => 5,
            'quota' => 5,
            'schedule_kind' => 'common',
            'title' => 'Synthetic common',
            'interview_date' => now()->addDay()->toDateString(),
            'is_active' => true,
        ]);

        Registration::query()->whereKey($registration->id)->update([
            'interview_batch_id' => $batch->id,
            'common_published_at' => now()->subMinute(),
        ]);

        return $batch;
    }

    public function test_withdrawn_publication_is_observed_immediately(): void
    {
        $admin = $this->staff();
        $registration = $this->approvedRegistration($admin);
        $this->commonBatch($registration);

        $service = app(InterviewScheduleService::class);
        // One previously loaded model, reused for both calls.
        $model = $registration->fresh();
        $this->assertTrue($service->allRequiredPublished($model));

        Registration::query()->whereKey($model->id)->update(['common_published_at' => null]);

        // No clock advance, same service, same (now stale) model instance.
        $this->assertFalse($service->allRequiredPublished($model));
    }

    public function test_batch_disabled_is_observed_immediately(): void
    {
        $admin = $this->staff();
        $registration = $this->approvedRegistration($admin);
        $batch = $this->commonBatch($registration);

        $service = app(InterviewScheduleService::class);
        $model = $registration->fresh();
        $this->assertTrue($service->allRequiredPublished($model));

        $batch->forceFill(['is_active' => false])->save();

        $this->assertFalse($service->allRequiredPublished($model));
    }

    public function test_verification_invalidated_is_observed_immediately(): void
    {
        $admin = $this->staff();
        $registration = $this->approvedRegistration($admin);
        $this->commonBatch($registration);

        $service = app(InterviewScheduleService::class);
        $model = $registration->fresh();
        $this->assertTrue($service->allRequiredPublished($model));

        Registration::query()->whereKey($model->id)->update([
            'status' => RegistrationStatus::SUBMITTED,
            'verified_at' => null,
        ]);

        $this->assertFalse($service->allRequiredPublished($model));
    }

    public function test_reopen_window_opened_is_observed_immediately(): void
    {
        $admin = $this->staff();
        $registration = $this->approvedRegistration($admin);
        $this->commonBatch($registration);

        $service = app(InterviewScheduleService::class);
        $model = $registration->fresh();
        $this->assertTrue($service->allRequiredPublished($model));

        $model->reopenWindows()->create([
            'opened_by' => $this->staff('superadmin')->id,
            'reason' => 'Koreksi sintetis',
            'expires_at' => now()->addHour(),
            'opened_at' => now(),
            'sections' => ['address'],
        ]);

        $this->assertFalse($service->allRequiredPublished($model));
    }

    public function test_reopen_window_closed_is_observed_immediately(): void
    {
        $admin = $this->staff();
        $registration = $this->approvedRegistration($admin);
        $this->commonBatch($registration);

        $window = $registration->reopenWindows()->create([
            'opened_by' => $this->staff('superadmin')->id,
            'reason' => 'Koreksi sintetis',
            'expires_at' => now()->addHour(),
            'opened_at' => now(),
            'sections' => ['address'],
        ]);

        $service = app(InterviewScheduleService::class);
        $model = $registration->fresh();
        $this->assertFalse($service->allRequiredPublished($model));

        $window->forceFill(['closed_at' => now()])->save();

        $this->assertTrue($service->allRequiredPublished($model));
    }
}
