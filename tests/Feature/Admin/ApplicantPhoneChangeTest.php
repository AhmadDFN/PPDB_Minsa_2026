<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Actions\Authentication\ChangeApplicantPhoneAction;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\OtpPurpose;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\ApplicantPhoneChangeLog;
use App\Models\Registration;
use App\Models\User;
use App\Models\UserOtpToken;
use App\Services\Authentication\OtpService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicantPhoneChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_admin_ppdb_can_change_phone_after_identity_verification_and_old_otp_is_invalidated(): void
    {
        $admin = $this->admin('admin_ppdb');
        [$applicant, $registration, $user] = $this->applicant();
        $oldOtp = $this->otp($user, '081111111111');
        $registrationNumber = $registration->registration_number;

        $response = $this->actingAs($admin)->post(route('admin.applicants.change-phone', $applicant), [
            'phone' => '082222222222',
            'reason' => 'Nomor lama tidak lagi dikuasai wali.',
            'identity_verified' => '1',
        ]);

        $response->assertRedirect(route('admin.applicants.show', $registration));
        $response->assertSessionHas('success');
        $this->assertSame('082222222222', $user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);
        $this->assertSame($registrationNumber, $registration->fresh()->registration_number);
        $this->assertFalse($oldOtp->fresh()->isValid());
        $this->assertDatabaseHas('applicant_phone_change_logs', [
            'applicant_id' => $applicant->id,
            'changed_by' => $admin->id,
            'reason' => 'Nomor lama tidak lagi dikuasai wali.',
            'identity_verified' => true,
        ]);
        $log = ApplicantPhoneChangeLog::query()->firstOrFail();
        $this->assertSame('082222222222', $log->new_phone);
        $this->assertStringNotContainsString('082222222222', $log->getRawOriginal('new_phone_encrypted'));
    }

    public function test_action_rejects_actor_without_identity_permission(): void
    {
        $interviewer = $this->admin('interviewer_stage_1');
        [$applicant, , $user] = $this->applicant();

        $this->expectException(AuthorizationException::class);

        app(ChangeApplicantPhoneAction::class)->execute(
            $applicant,
            $interviewer,
            '082222222222',
            'Nomor lama tidak lagi dikuasai wali.',
            true,
        );

        $this->assertSame('081111111111', $user->fresh()->phone);
    }

    public function test_same_phone_is_rejected_without_audit_log(): void
    {
        $admin = $this->admin('admin_ppdb');
        [$applicant, $registration, $user] = $this->applicant();

        $this->actingAs($admin)->from(route('admin.applicants.show', $registration))
            ->post(route('admin.applicants.change-phone', $applicant), [
                'phone' => '081111111111',
                'reason' => 'Memastikan nomor wali yang sudah tersimpan.',
                'identity_verified' => '1',
            ])->assertSessionHasErrors(['phone']);

        $this->assertSame('081111111111', $user->fresh()->phone);
        $this->assertDatabaseCount('applicant_phone_change_logs', 0);
    }

    public function test_interviewer_cannot_change_phone(): void
    {
        $interviewer = $this->admin('interviewer_stage_1');
        [$applicant] = $this->applicant();

        $this->actingAs($interviewer)->post(route('admin.applicants.change-phone', $applicant), [
            'phone' => '082222222222',
            'reason' => 'Nomor lama tidak aktif.',
            'identity_verified' => '1',
        ])->assertForbidden();
    }

    public function test_phone_change_requires_reason_and_identity_verification(): void
    {
        $admin = $this->admin('admin_ppdb');
        [$applicant, , $user] = $this->applicant();

        $this->actingAs($admin)->post(route('admin.applicants.change-phone', $applicant), [
            'phone' => '082222222222',
        ])->assertSessionHasErrors(['reason', 'identity_verified']);

        $this->assertSame('081111111111', $user->fresh()->phone);
    }

    private function admin(string $role): User
    {
        $user = User::factory()->create([
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function applicant(): array
    {
        $user = User::factory()->create([
            'phone' => '081111111111',
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::PENDING_ACTIVATION,
        ]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);
        $period = AdmissionPeriod::factory()->active()->create();
        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'registration_number' => '270123',
        ]);

        return [$applicant, $registration, $user];
    }

    private function otp(User $user, string $phone): UserOtpToken
    {
        $plainOtp = '123456';

        return UserOtpToken::factory()->create([
            'user_id' => $user->id,
            'phone' => $phone,
            'purpose' => OtpPurpose::ACTIVATION,
            'otp_hash' => OtpService::computeHash($user->id, OtpPurpose::ACTIVATION->value, $plainOtp, $phone),
            'expires_at' => now()->addMinutes(5),
        ]);
    }
}
