<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Registration;
use App\Models\RegistrationReviewLease;
use App\Models\User;
use App\Services\Registration\RegistrationEditService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * canEdit() reads the lease and the reopen window from the database on every
 * call (no memoization). These tests hold ONE service instance and ONE
 * previously loaded model, change state, and assert the change is observed
 * immediately without advancing the clock.
 *
 * Write authorization is unchanged: run() re-checks the lease and window under a
 * row lock inside the transaction.
 */
class EditAuthorizationFreshnessTest extends TestCase
{
    use RefreshDatabase;

    private RegistrationEditService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->service = app(RegistrationEditService::class);
    }

    private function submittedRegistration(): Registration
    {
        $period = AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->subDay(), 'end_date' => now()->addDays(5),
        ]);
        $user = User::factory()->applicant()->create(['password_is_initial' => false]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);

        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'pathway' => 'umum',
        ]);
        $registration->forceFill([
            'status' => RegistrationStatus::SUBMITTED,
            'submitted_at' => now(),
        ])->save();

        return $registration->fresh();
    }

    private function openWindow(Registration $registration): void
    {
        $registration->reopenWindows()->create([
            'opened_by' => User::factory()->admin()->create()->id,
            'reason' => 'Koreksi alamat sintetis',
            'expires_at' => now()->addHour(),
            'opened_at' => now(),
            'sections' => ['address'],
        ]);
    }

    public function test_lease_acquired_is_observed_immediately(): void
    {
        $registration = $this->submittedRegistration();
        $this->openWindow($registration);

        // One previously loaded model, reused for every call.
        $this->assertTrue($this->service->canEdit($registration, 'address'));

        RegistrationReviewLease::query()->create([
            'registration_id' => $registration->id,
            'owner_user_id' => User::factory()->admin()->create()->id,
            'generation' => 1,
            'acquired_at' => now(),
            'heartbeat_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ]);

        // Same instance, no clock advance.
        $this->assertFalse($this->service->canEdit($registration, 'address'));
    }

    public function test_lease_released_is_observed_immediately(): void
    {
        $registration = $this->submittedRegistration();
        $this->openWindow($registration);
        $lease = RegistrationReviewLease::query()->create([
            'registration_id' => $registration->id,
            'owner_user_id' => User::factory()->admin()->create()->id,
            'generation' => 1,
            'acquired_at' => now(),
            'heartbeat_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->assertFalse($this->service->canEdit($registration, 'address'));

        $lease->delete();

        $this->assertTrue($this->service->canEdit($registration, 'address'));
    }

    public function test_window_expiry_within_the_old_minute_granularity_is_observed(): void
    {
        $registration = $this->submittedRegistration();
        $registration->reopenWindows()->create([
            'opened_by' => User::factory()->admin()->create()->id,
            'reason' => 'Koreksi alamat sintetis',
            'expires_at' => now()->addSeconds(2),
            'opened_at' => now(),
            'sections' => ['address'],
        ]);

        $this->assertTrue($this->service->canEdit($registration, 'address'));

        $this->travel(3)->seconds();
        $this->assertFalse($this->service->canEdit($registration, 'address'));
    }

    public function test_window_closed_is_observed_immediately(): void
    {
        $registration = $this->submittedRegistration();
        $this->openWindow($registration);

        $this->assertTrue($this->service->canEdit($registration, 'address'));

        $registration->reopenWindows()->update(['closed_at' => now()]);

        $this->assertFalse($this->service->canEdit($registration, 'address'));
    }
}
