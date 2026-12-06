<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\User;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use App\Services\Authentication\OtpService;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SelfServicePhoneChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ArrayOtpDelivery::clear();
    }

    /** Create an authenticated applicant with a verified phone */
    private function createApplicant(string $phone = '081234567890'): User
    {
        $nik = '3573010101190001';
        $user = User::factory()->create([
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
            'phone' => $phone,
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'password' => Hash::make('password123'),
            'password_is_initial' => false,
        ]);

        return $user;
    }

    /**
     * AUTH-08: Authenticated user can initiate phone change.
     * Requires reauthentication (current password).
     */
    public function test_authenticated_user_can_initiate_phone_change(): void
    {
        $user = $this->createApplicant();
        $otpService = app(OtpService::class);

        // Initiate: verify current password + send OTP to old number
        $response = $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567899',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // OTP should have been sent to old number
        $oldOtp = ArrayOtpDelivery::latestOtpFor('081234567890');
        $this->assertNotNull($oldOtp);
    }

    /**
     * AUTH-08: Phone change rejected without correct current password.
     */
    public function test_phone_change_rejected_with_wrong_current_password(): void
    {
        $user = $this->createApplicant();

        $response = $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'WrongPassword!',
                'new_phone' => '081234567899',
            ]);

        $response->assertSessionHasErrors('current_password');

        // No OTP should have been sent
        $this->assertNull(ArrayOtpDelivery::latestOtpFor('081234567890'));
    }

    /**
     * AUTH-08: Phone change requires OTP verification for BOTH old and new numbers.
     * Both OTPs must be verified before the phone is updated.
     */
    public function test_phone_change_requires_dual_otp_verification(): void
    {
        $user = $this->createApplicant('081234567890');
        $otpService = app(OtpService::class);

        // Step 1: Initiate
        $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567899',
            ]);

        // OTP sent to old number
        $oldOtp = ArrayOtpDelivery::latestOtpFor('081234567890');
        $this->assertNotNull($oldOtp);

        // Step 2: Verify old OTP
        $response = $this->actingAs($user)
            ->post(route('applicant.phone_change.verify_old'), [
                'old_otp' => $oldOtp,
            ]);

        $response->assertRedirect();
        // OTP should be sent to new number
        $newOtp = ArrayOtpDelivery::latestOtpFor('081234567899');
        $this->assertNotNull($newOtp);

        // Step 3: Verify new OTP → phone should be updated
        $response = $this->actingAs($user)
            ->post(route('applicant.phone_change.verify_new'), [
                'new_otp' => $newOtp,
            ]);

        $response->assertRedirect(route('applicant.dashboard'));
        $response->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('081234567899', $user->phone);
    }

    /**
     * AUTH-08: Phone is NOT updated if only one OTP is verified.
     */
    public function test_phone_not_updated_if_only_old_otp_verified(): void
    {
        $user = $this->createApplicant('081234567890');

        $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567899',
            ]);

        $oldOtp = ArrayOtpDelivery::latestOtpFor('081234567890');

        // Verify old OTP only
        $this->actingAs($user)
            ->post(route('applicant.phone_change.verify_old'), [
                'old_otp' => $oldOtp,
            ]);

        // Phone should NOT be changed
        $user->refresh();
        $this->assertSame('081234567890', $user->phone);
    }

    /**
     * AUTH-08: Sibling registrations with same phone are preserved after phone change.
     */
    public function test_phone_change_preserves_sibling_registrations(): void
    {
        $nik1 = '3573010101190001';
        $nik2 = '3573010101190002';
        $sharedPhone = '081234567890';

        $user1 = User::factory()->create([
            'nik_lookup_hash' => NikManager::hash($nik1),
            'nik_encrypted' => NikManager::encrypt($nik1),
            'phone' => $sharedPhone,
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'password' => Hash::make('password123'),
            'password_is_initial' => false,
        ]);

        $user2 = User::factory()->create([
            'nik_lookup_hash' => NikManager::hash($nik2),
            'nik_encrypted' => NikManager::encrypt($nik2),
            'phone' => $sharedPhone,
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'password' => Hash::make('password123'),
            'password_is_initial' => false,
        ]);

        // Change phone for user1
        $this->actingAs($user1)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567899',
            ]);

        $oldOtp = ArrayOtpDelivery::latestOtpFor($sharedPhone);

        $this->actingAs($user1)
            ->post(route('applicant.phone_change.verify_old'), [
                'old_otp' => $oldOtp,
            ]);

        $newOtp = ArrayOtpDelivery::latestOtpFor('081234567899');

        $this->actingAs($user1)
            ->post(route('applicant.phone_change.verify_new'), [
                'new_otp' => $newOtp,
            ]);

        // user1 phone changed, user2 phone unchanged
        $this->assertSame('081234567899', $user1->fresh()->phone);
        $this->assertSame($sharedPhone, $user2->fresh()->phone);
    }

    /**
     * AUTH-08: Phone change is rate limited.
     */
    public function test_phone_change_is_rate_limited(): void
    {
        $user = $this->createApplicant();

        // First attempt succeeds
        $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567899',
            ]);

        // Second attempt immediately should be rate limited
        $response = $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567888',
            ]);

        $response->assertSessionHasErrors();
    }

    /**
     * AUTH-08: New phone cannot be same as old phone.
     */
    public function test_new_phone_cannot_be_same_as_old(): void
    {
        $user = $this->createApplicant('081234567890');

        $response = $this->actingAs($user)
            ->post(route('applicant.phone_change.initiate'), [
                'current_password' => 'password123',
                'new_phone' => '081234567890',
            ]);

        $response->assertSessionHasErrors('new_phone');
    }

    /**
     * AUTH-08: Guest cannot access phone change routes.
     */
    public function test_guest_cannot_access_phone_change(): void
    {
        $this->get(route('applicant.phone_change.form'))
            ->assertRedirect(route('login'));
    }
}
