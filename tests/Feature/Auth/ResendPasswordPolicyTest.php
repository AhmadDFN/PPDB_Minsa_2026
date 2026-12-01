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
            'must_change_password' => true,
        ]);

        return $user;
    }

    /**
     * Sprint 1 #7: When WhatsApp delivery fails, the old password hash must NOT change.
     */
    public function test_resend_password_failure_does_not_rotate_hash(): void
    {
        $oldPassword = 'OldPassword123!';
        $user = $this->createActivatedUser($oldPassword);
        $originalHash = $user->password;

        ArrayOtpDelivery::failNext();

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect();
        $response->assertSessionHas('warning');

        $user->refresh();
        $this->assertSame($originalHash, $user->password, 'Password hash must not change when delivery fails.');
        $this->assertTrue(Hash::check($oldPassword, $user->password), 'Old password must still be valid.');
    }

    /**
     * Sprint 1 #7: When delivery succeeds, the old password is invalidated and the new one is active.
     */
    public function test_resend_password_success_rotates_hash(): void
    {
        $oldPassword = 'OldPassword123!';
        $user = $this->createActivatedUser($oldPassword);

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $user->refresh();
        $this->assertFalse(Hash::check($oldPassword, $user->password), 'Old password must be invalidated.');

        $newPassword = ArrayOtpDelivery::latestPasswordFor('081234567800');
        $this->assertNotNull($newPassword);
        $this->assertTrue(Hash::check($newPassword, $user->password), 'New password must be valid.');
    }

    /**
     * Sprint 1 #7: Rate limit still enforced (3 attempts per 600 seconds).
     */
    public function test_resend_password_rate_limit_enforced(): void
    {
        $user = $this->createActivatedUser();

        for ($i = 0; $i < 3; $i++) {
            $this->withSession(['activated_user_id' => $user->id])
                ->post(route('activation.resend_password'));
        }

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertStringContainsString('tunggu', session('error'));
    }

    /**
     * Sprint 1 #7: Cannot resend if account does not require password change.
     */
    public function test_resend_password_rejected_if_no_must_change(): void
    {
        $user = $this->createActivatedUser();
        $user->update(['must_change_password' => false]);

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('info');
    }
}
