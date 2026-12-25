<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Registration;
use App\Models\User;
use App\Services\Registration\RegistrationEditService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationEditPolicyTest extends TestCase
{
    use RefreshDatabase;

    private RegistrationEditService $editService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        AdmissionPeriod::factory()->active()->create();
        $this->editService = app(RegistrationEditService::class);
    }

    /**
     * Sprint 1 #4: canEdit() returns false for verified registration with an open period
     * and no reopen window.
     */
    public function test_can_edit_returns_false_for_verified_registration_with_open_period(): void
    {
        $registration = $this->createVerifiedRegistration();

        $canEdit = $this->editService->canEdit($registration);

        $this->assertFalse($canEdit, 'Verified registration must be locked even when the period is open.');
    }

    /**
     * Sprint 1 #4: canEdit() returns true for a draft registration when the period is open.
     */
    public function test_can_edit_returns_true_for_draft_registration_with_open_period(): void
    {
        $registration = $this->createDraftRegistration();

        $canEdit = $this->editService->canEdit($registration);

        $this->assertTrue($canEdit, 'Draft registration must be editable when the period is open.');
    }

    /**
     * Sprint 1 #4: canEdit() returns true for a verified registration with an active reopen window.
     */
    public function test_can_edit_returns_true_for_verified_registration_with_active_reopen_window(): void
    {
        $registration = $this->createVerifiedRegistration();

        $registration->reopenWindows()->create([
            'opened_by' => User::factory()->admin()->create()->id,
            'reason' => 'Koreksi nama',
            'expires_at' => now()->addMinutes(30),
            'opened_at' => now(),
        ]);

        $canEdit = $this->editService->canEdit($registration);

        $this->assertTrue($canEdit, 'Verified registration must be editable with an active reopen window.');
    }

    /**
     * Sprint 1 #4: canEdit() returns false for a verified registration with an expired reopen window.
     */
    public function test_can_edit_returns_false_for_verified_registration_with_expired_reopen_window(): void
    {
        $registration = $this->createVerifiedRegistration();

        $registration->reopenWindows()->create([
            'opened_by' => User::factory()->admin()->create()->id,
            'reason' => 'Koreksi nama',
            'expires_at' => now()->subMinutes(5),
            'opened_at' => now()->subMinutes(35),
            'closed_at' => now()->subMinutes(5),
        ]);

        $canEdit = $this->editService->canEdit($registration);

        $this->assertFalse($canEdit);
    }

    private function createVerifiedRegistration(): Registration
    {
        $user = User::factory()->create([
            'account_status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $applicant = Applicant::factory()->create(['user_id' => $user->id]);

        $period = AdmissionPeriod::query()->where('is_active', true)->firstOrFail();

        return Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'registration_number' => '270001',
            'status' => RegistrationStatus::SUBMITTED,
            'verified_at' => now(),
            'submitted_at' => now(),
        ]);
    }

    private function createDraftRegistration(): Registration
    {
        $user = User::factory()->create([
            'account_status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $applicant = Applicant::factory()->create(['user_id' => $user->id]);

        $period = AdmissionPeriod::query()->where('is_active', true)->firstOrFail();

        return Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'status' => RegistrationStatus::DRAFT,
            'verified_at' => null,
            'submitted_at' => null,
        ]);
    }
}
