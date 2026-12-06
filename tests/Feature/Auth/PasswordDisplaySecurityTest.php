<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use App\Services\Authentication\OtpService;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordDisplaySecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ArrayOtpDelivery::clear();
    }

    /** Create a user with valid NIK and pending activation status */
    private function createPendingUser(): User
    {
        $nik = '3573010101190001';

        return User::factory()->create([
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
            'phone' => '081234567890',
            'account_status' => AccountStatus::PENDING_ACTIVATION,
            'phone_verified_at' => null,
            'account_type' => AccountType::APPLICANT,
        ]);
    }

    /** Activate the user via OTP verification and return the response */
    private function activateViaOtp(User $user)
    {
        $otpService = app(OtpService::class);
        $otpData = $otpService->generateAndSend($user, OtpPurpose::ACTIVATION);

        return $this->withSession(['activation_user_id' => $user->id])
            ->post(route('activation.verify'), ['otp' => $otpData['plain_otp']]);
    }

    /**
     * F02: Password display page requires valid activation session.
     * Without session, user is redirected to login with info message.
     */
    public function test_password_display_without_session_redirects_to_login(): void
    {
        $response = $this->get(route('activation.password_display'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('info');
    }

    /**
     * F02: Password is displayed exactly once. Refreshing the page
     * after the first read shows no password.
     */
    public function test_password_display_is_one_time_only(): void
    {
        $user = $this->createPendingUser();
        $response = $this->activateViaOtp($user);

        // First access — password should be visible
        $response->assertRedirect(route('activation.password_display'));
        $displayResponse = $this->get(route('activation.password_display'));
        $displayResponse->assertStatus(200);
        $displayResponse->assertViewHas('password');

        // Second access (refresh) — password should NOT be visible
        $refreshResponse = $this->get(route('activation.password_display'));
        $refreshResponse->assertRedirect(route('login'));
        $refreshResponse->assertSessionHas('info');
    }

    /**
     * F02: Password display page has Cache-Control: no-store header.
     */
    public function test_password_display_has_no_store_cache_control(): void
    {
        $user = $this->createPendingUser();
        $this->activateViaOtp($user);

        $response = $this->get(route('activation.password_display'));
        $cacheControl = $response->headers->get('Cache-Control', '');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
    }

    /**
     * F02: Password display page has Referrer-Policy: no-referrer header.
     */
    public function test_password_display_has_no_referrer_policy(): void
    {
        $user = $this->createPendingUser();
        $this->activateViaOtp($user);

        $response = $this->get(route('activation.password_display'));
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    /**
     * F02: Acknowledge button clears session and redirects to login.
     * After acknowledge, password display is no longer accessible.
     */
    public function test_acknowledge_clears_session_and_redirects_to_login(): void
    {
        $user = $this->createPendingUser();
        $this->activateViaOtp($user);

        // View the password first
        $this->get(route('activation.password_display'));

        // Acknowledge
        $response = $this->post(route('activation.password_acknowledge'));
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success');

        // Session should be cleared — cannot access display again
        $this->assertNull(session('activated_user_id'));
        $this->assertNull(session('otp_password_display'));
    }

    /**
     * F02: Password is not stored in plaintext in the session.
     * The session value should be encrypted, not plaintext.
     */
    public function test_password_not_stored_plaintext_in_session(): void
    {
        $user = $this->createPendingUser();
        $this->activateViaOtp($user);

        // After OTP verification, the session value must decrypt to the exact credential
        // held by the active account, while remaining ciphertext at rest.
        $encryptedPassword = session('otp_password_display');
        $this->assertNotNull($encryptedPassword);
        $password = Crypt::decryptString($encryptedPassword);
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->assertSame(19, strlen($password));
        $this->assertMatchesRegularExpression('/^[A-Za-z]{4}pwd\\d{8}[A-Za-z]{4}$/', $password);
        $this->assertNotSame($password, $encryptedPassword);
    }

    /**
     * F02: User with non-initial password (already changed) cannot access display.
     */
    public function test_password_display_rejected_if_user_has_non_initial_password(): void
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'password_is_initial' => false,
            'password' => Hash::make('UserChosen123!'),
        ]);

        // Simulate encrypted password in session
        $response = $this->withSession([
            'activated_user_id' => $user->id,
            'otp_password_display' => Crypt::encryptString('SomePassword'),
        ])->get(route('activation.password_display'));

        // Should redirect because user already has non-initial password
        $response->assertRedirect(route('login'));
    }

    /**
     * F03: Resend password without session redirects to login, not generating new password.
     */
    public function test_resend_without_session_redirects_to_otp_recovery(): void
    {
        $response = $this->post(route('activation.resend_password'));

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('info');
        $this->assertSame([], ArrayOtpDelivery::allPasswords());
    }

    /**
     * F03: Resend password with NIK in request body is ignored (no NIK lookup).
     */
    public function test_legacy_resend_ignores_nik_and_redirects_to_otp_recovery(): void
    {
        $nik = '3573010101190002';
        $user = User::factory()->create([
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'password_is_initial' => true,
            'password' => Hash::make('OldPassword123!'),
        ]);
        $originalHash = $user->password;

        $response = $this->post(route('activation.resend_password'), ['nik' => $nik]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('info');
        $this->assertSame([], ArrayOtpDelivery::allPasswords());
        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertTrue(Hash::check('OldPassword123!', $user->fresh()->password));
    }

    /**
     * F03: Resend with session but user already has non-initial password is rejected.
     */
    public function test_legacy_resend_never_changes_a_user_chosen_password(): void
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
            'account_type' => AccountType::APPLICANT,
            'password_is_initial' => false,
            'password' => Hash::make('UserChosen123!'),
        ]);
        $originalHash = $user->password;

        $response = $this->withSession(['activated_user_id' => $user->id])
            ->post(route('activation.resend_password'));

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('info');
        $this->assertSame([], ArrayOtpDelivery::allPasswords());
        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertTrue(Hash::check('UserChosen123!', $user->fresh()->password));
    }
}
