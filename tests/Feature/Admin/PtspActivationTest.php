<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\OtpPurpose;
use App\Models\Applicant;
use App\Models\PtspActivationToken;
use App\Models\User;
use App\Models\UserOtpToken;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PtspActivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_admin_ppdb_can_issue_hash_only_ten_minute_single_use_activation_token(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);

        $response->assertOk()->assertJsonStructure(['activation_url', 'expires_at']);
        $url = (string) $response->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        $record = PtspActivationToken::query()->firstOrFail();

        $this->assertSame(64, strlen($plainToken));
        $this->assertSame(hash('sha256', $plainToken), $record->token_hash);
        $this->assertStringNotContainsString($plainToken, json_encode($record->getAttributes()));
        $this->assertTrue($record->expires_at->between(now()->addMinutes(9), now()->addMinutes(10)));
    }

    public function test_issue_requires_identity_verification_and_reissue_invalidates_old_token_and_otp(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();
        $user = $applicant->user;
        $otp = UserOtpToken::factory()->create([
            'user_id' => $user->id,
            'phone' => $user->phone,
            'purpose' => OtpPurpose::ACTIVATION,
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [])
            ->assertSessionHasErrors(['identity_verified']);

        $firstUrl = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $firstToken = parse_url($firstUrl, PHP_URL_FRAGMENT);
        $secondUrl = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');

        $this->assertNotSame($firstUrl, $secondUrl);
        $this->assertFalse($otp->fresh()->isValid());
        auth()->logout();
        $this->post(route('ptsp.activation.redeem'), [
            'token' => $firstToken,
            'password_choice' => 'custom',
            'password' => 'SudahTidakBerlaku2026!',
            'password_confirmation' => 'SudahTidakBerlaku2026!',
        ])->assertNotFound();
        $this->assertDatabaseCount('ptsp_activation_tokens', 2);
    }

    public function test_interviewer_cannot_issue_ptsp_activation_token(): void
    {
        $interviewer = $this->admin('interviewer_stage_1');
        $applicant = $this->applicant();

        $this->actingAs($interviewer)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->assertForbidden();
    }

    public function test_wali_can_redeem_token_once_and_choose_private_password_without_whatsapp(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();
        $url = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        auth()->logout();

        $this->get(route('ptsp.activation.form'))->assertOk()->assertSee('Buat Kata Sandi');
        $response = $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'RahasiaBaru2026!',
            'password_confirmation' => 'RahasiaBaru2026!',
        ]);

        $response->assertRedirect(route('login'));
        $user = $applicant->user->fresh();
        $this->assertSame(AccountStatus::ACTIVE, $user->account_status);
        $this->assertTrue(Hash::check('RahasiaBaru2026!', $user->password));
        $this->assertNotNull(PtspActivationToken::query()->firstOrFail()->consumed_at);
        $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'PasswordLain2026!',
            'password_confirmation' => 'PasswordLain2026!',
        ])->assertNotFound();
    }

    public function test_expired_ptsp_activation_token_is_rejected(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();
        $url = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        PtspActivationToken::query()->update(['expires_at' => now()->subSecond()]);
        auth()->logout();

        $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'KadaluarsaToken2026!',
            'password_confirmation' => 'KadaluarsaToken2026!',
        ])->assertNotFound();
    }

    public function test_token_cannot_activate_different_account(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicantA = $this->applicant();
        $applicantB = $this->applicant();

        $url = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicantA), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        auth()->logout();

        $tokenRecord = PtspActivationToken::query()->firstOrFail();
        $this->assertSame($applicantA->user_id, $tokenRecord->user_id);
        $this->assertNotSame($applicantB->user_id, $tokenRecord->user_id);

        $applicantB->user->update(['account_status' => AccountStatus::PENDING_ACTIVATION]);
        $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'UntukAkunB2026!',
            'password_confirmation' => 'UntukAkunB2026!',
        ]);

        $this->assertSame(
            AccountStatus::PENDING_ACTIVATION,
            $applicantB->user->fresh()->account_status,
            'Token milik akun A tidak boleh mengaktifkan akun B.'
        );
    }

    public function test_plaintext_token_not_in_database_or_response_beyond_url(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);

        $url = (string) $response->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        $responseBody = $response->getContent();

        $this->assertStringContainsString($plainToken, $responseBody, 'Plain token appears in activation_url by design.');

        $allRecords = PtspActivationToken::query()->get();
        foreach ($allRecords as $record) {
            $this->assertStringNotContainsString(
                $plainToken,
                json_encode($record->getAttributes()),
                'Plaintext token must not appear in any database record.'
            );
        }
    }

    public function test_expires_at_in_response_matches_token_record(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();

        $response = $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ]);

        $record = PtspActivationToken::query()->firstOrFail();
        $responseExpiresAt = (string) $response->json('expires_at');

        $this->assertNotEmpty($responseExpiresAt);
        $this->assertSame(
            $record->expires_at->toIso8601String(),
            $responseExpiresAt,
            'Response expires_at must match the actual token record, not a recalculated value.'
        );
    }

    public function test_redeem_password_shorter_than_12_rejected_by_form_request(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();
        $url = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        auth()->logout();

        $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'Pendek1!',
            'password_confirmation' => 'Pendek1!',
        ])->assertSessionHasErrors(['password']);

        $this->assertSame(
            AccountStatus::PENDING_ACTIVATION,
            $applicant->user->fresh()->account_status,
            'Account must remain pending when password validation fails.'
        );
    }

    public function test_ptsp_auto_password_sets_initial_flag_and_displays_once(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();
        $url = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        auth()->logout();

        // AUTH-15 option A: guardian chooses auto-generated password.
        $response = $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'auto',
        ]);

        // AUTH-06: redirect to one-time password display, not login.
        $response->assertRedirect(route('activation.password_display'));

        $user = $applicant->user->fresh();
        $this->assertSame(AccountStatus::ACTIVE, $user->account_status);
        // AUTH-04/05: auto-generated password is initial; dashboard reminder shows.
        $this->assertTrue($user->password_is_initial, 'Auto-generated password must set password_is_initial=true.');
        $this->assertNull($user->password_changed_at, 'Auto-generated password must not set password_changed_at.');
        $this->assertNotNull(PtspActivationToken::query()->firstOrFail()->consumed_at);

        // AUTH-06: password display page shows the generated password once.
        $displayResponse = $this->get(route('activation.password_display'));
        $displayResponse->assertOk();
        $displayResponse->assertViewHas('password');
        $this->assertTrue(preg_match('/^[A-Za-z]{2}\d{8}[A-Za-z]{2}$/', (string) $displayResponse->viewData('password')) === 1);

        // Refresh should NOT show the password again (one-time display).
        $this->get(route('activation.password_display'))
            ->assertRedirect(route('login'));
    }

    public function test_ptsp_custom_password_does_not_set_initial_flag(): void
    {
        $admin = $this->admin('admin_ppdb');
        $applicant = $this->applicant();
        $url = (string) $this->actingAs($admin)->post(route('admin.applicants.ptsp-activation.issue', $applicant), [
            'identity_verified' => '1',
        ])->json('activation_url');
        $plainToken = parse_url($url, PHP_URL_FRAGMENT);
        auth()->logout();

        // AUTH-15 option B: guardian chooses custom password.
        $this->post(route('ptsp.activation.redeem'), [
            'token' => $plainToken,
            'password_choice' => 'custom',
            'password' => 'RahasiaPribadi2026!',
            'password_confirmation' => 'RahasiaPribadi2026!',
        ])->assertRedirect(route('login'));

        $user = $applicant->user->fresh();
        $this->assertSame(AccountStatus::ACTIVE, $user->account_status);
        $this->assertFalse($user->password_is_initial, 'Custom password must not set password_is_initial.');
        $this->assertNotNull($user->password_changed_at, 'Custom password must set password_changed_at.');
        $this->assertTrue(Hash::check('RahasiaPribadi2026!', $user->password));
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

    private function applicant(): Applicant
    {
        $user = User::factory()->create([
            'phone' => '081111111111',
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::PENDING_ACTIVATION,
        ]);

        return Applicant::factory()->create(['user_id' => $user->id]);
    }
}
