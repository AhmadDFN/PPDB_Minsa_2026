<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResendPasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();
        AdmissionPeriod::factory()->active()->create();
    }

    private function createActivatedUser(string $oldPassword = 'OldPassword123!'): User
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone' => '081234567800',
            'phone_verified_at' => now(),
            'password' => Hash::make($oldPassword),
            'must_change_password' => false,
            'password_is_initial' => true,
        ]);

        return $user;
    }

    /**
     * Legacy resend redirects to the OTP recovery flow and never sends credentials.
     */
    public function test_legacy_resend_redirects_to_recovery_without_rotating_hash(): void
    {
        $oldPassword = 'OldPassword123!';
        $user = $this->createActivatedUser($oldPassword);
        $originalHash = $user->password;

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('info');
        $this->assertSame([], ArrayOtpDelivery::allPasswords());

        $user->refresh();
        $this->assertSame($originalHash, $user->password);
        $this->assertTrue(Hash::check($oldPassword, $user->password));
    }

    /**
     * Legacy activation resend must not rotate or redispatch the initial password.
     */
    public function test_legacy_resend_does_not_rotate_password_or_dispatch_credentials(): void
    {
        $oldPassword = 'OldPassword123!';
        $user = $this->createActivatedUser($oldPassword);
        $originalHash = $user->password;

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('info');
        $this->assertSame([], ArrayOtpDelivery::allPasswords());
        $this->assertNull(session('otp_password_display'));

        $user->refresh();
        $this->assertSame($originalHash, $user->password);
        $this->assertTrue(Hash::check($oldPassword, $user->password));
    }

    /**
     * Legacy resend is not a separate password reset endpoint.
     */
    public function test_legacy_resend_ignores_activation_session_state(): void
    {
        $user = $this->createActivatedUser();
        $originalHash = $user->password;
        $user->update(['password_is_initial' => false]);

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('info');
        $this->assertSame([], ArrayOtpDelivery::allPasswords());
        $this->assertSame($originalHash, $user->fresh()->password);
    }
}
