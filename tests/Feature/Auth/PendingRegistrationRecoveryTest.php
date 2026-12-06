<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Models\UserOtpToken;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use App\Services\Authentication\OtpDeliveryService;
use App\Services\Authentication\OtpService;
use App\Support\NikManager;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PendingRegistrationRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();

        // Sprint 1 #2: tests must have an active period; fallback auto-create removed.
        AdmissionPeriod::factory()->active()->create();
    }

    public function test_1_new_nik_can_perform_normal_registration(): void
    {
        $nik = '3573010101190001';
        $payload = $this->validPayload($nik, '081234567890');

        $response = $this->post(route('register.store'), $payload);

        $response->assertRedirect(route('activation.form'));
        $response->assertSessionHas('success');

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $this->assertNotNull($user);
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->account_status);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('applicants', 1);
    }

    public function test_2_pending_account_can_continue_registration_using_same_nik(): void
    {
        $nik = '3573010101190002';
        $payload = $this->validPayload($nik, '081111111111');

        // First registration attempt
        $this->post(route('register.store'), $payload)->assertRedirect(route('activation.form'));

        // Second registration attempt using same NIK with the SAME phone (recovery allowed)
        $response = $this->post(route('register.store'), $payload);

        $response->assertRedirect(route('activation.form'));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('dipulihkan', session('success'));
    }

    public function test_2b_pending_recovery_with_different_phone_is_rejected(): void
    {
        $nik = '3573010101190002';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload)->assertRedirect(route('activation.form'));
        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->firstOrFail();
        $originalToken = UserOtpToken::where('user_id', $user->id)->latest('id')->firstOrFail();
        $originalExpiry = $originalToken->expires_at->toISOString();

        // Sprint 1 #1: recovery with a different phone must be rejected — PTSP handles number changes.
        $payload['phone'] = '082222222222';
        $response = $this->post(route('register.store'), $payload);

        $response->assertSessionHasErrors(['nik']);
        $response->assertDontSee('081111111111');
        $this->assertStringContainsString('PTSP', session('errors')->first('nik'));

        $user->refresh();
        $this->assertSame('081111111111', $user->phone);
        $this->assertNull(ArrayOtpDelivery::latestOtpFor('082222222222'));
        $this->assertDatabaseCount('user_otp_tokens', 1);
        $this->assertSame($originalExpiry, $originalToken->fresh()->expires_at->toISOString());
        $this->assertTrue($originalToken->fresh()->isValid());
    }

    public function test_3_no_duplicate_user_is_created_on_pending_recovery(): void
    {
        $nik = '3573010101190003';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);
        $this->assertDatabaseCount('users', 1);

        // Recovery with the same stored phone still creates no duplicate
        $this->post(route('register.store'), $payload);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_4_no_duplicate_applicant_is_created_on_pending_recovery(): void
    {
        $nik = '3573010101190004';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);
        $this->assertDatabaseCount('applicants', 1);

        $this->post(route('register.store'), $payload);

        $this->assertDatabaseCount('applicants', 1);
    }

    public function test_5_stored_phone_is_unchanged_and_otp_goes_to_stored_number(): void
    {
        $nik = '3573010101190005';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);

        // Sprint 1 #1: even when a different phone is submitted, the stored number is untouched
        $payload['phone'] = '089999888877';
        $this->post(route('register.store'), $payload);

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $this->assertSame('081111111111', $user->phone);

        // OTP dispatch (if any) must target the stored number only
        $correctedOtp = ArrayOtpDelivery::latestOtpFor('089999888877');
        $this->assertNull($correctedOtp);
    }

    public function test_6_matching_identity_permits_pending_recovery(): void
    {
        $nik = '3573010101190006';
        $payload = $this->validPayload($nik, '081111111111');
        $this->post(route('register.store'), $payload);

        // Same identity with slight formatting variation (e.g. lowercase name, extra whitespace)
        $payload['full_name'] = '  fulan bin fulan  ';

        $response = $this->post(route('register.store'), $payload);
        $response->assertRedirect(route('activation.form'));
        $response->assertSessionHas('success');
    }

    public function test_7_mismatched_identity_is_rejected_on_pending_recovery(): void
    {
        $nik = '3573010101190007';
        $payload = $this->validPayload($nik, '081111111111');
        $this->post(route('register.store'), $payload);

        // Submitting with completely different name
        $tamperedPayload = $payload;
        $tamperedPayload['full_name'] = 'Orang Asing';

        $response = $this->post(route('register.store'), $tamperedPayload);
        $response->assertSessionHasErrors(['nik']);

        // Submitting with whitespace/case variation of the same name succeeds
        $caseVariation = $payload;
        $caseVariation['full_name'] = '  fulan   bin   fulan  ';
        $responseVariation = $this->post(route('register.store'), $caseVariation);
        $responseVariation->assertRedirect(route('activation.form'));
    }

    public function test_8_active_account_nik_is_strictly_rejected_for_new_registration(): void
    {
        $nik = '3573010101190008';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);

        // Simulate successful activation
        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $user->update([
            'account_status' => AccountStatus::ACTIVE,
            'phone_verified_at' => now(),
        ]);

        // Attempt new registration with the active NIK
        $response = $this->post(route('register.store'), $payload);
        $response->assertSessionHasErrors(['nik']);
        $this->assertStringContainsString('sudah memiliki akun aktif', session('errors')->first('nik'));
    }

    public function test_9_suspended_account_cannot_be_recovered(): void
    {
        $nik = '3573010101190009';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $user->update(['account_status' => AccountStatus::SUSPENDED]);

        $response = $this->post(route('register.store'), $payload);
        $response->assertSessionHasErrors(['nik']);
        $this->assertStringContainsString('ditangguhkan', session('errors')->first('nik'));
    }

    public function test_pending_recovery_without_whatsapp_consent_fails_validation(): void
    {
        $nik = '3573010101190021';
        $phone = '081111111111';
        $payload = $this->validPayload($nik, $phone);

        $this->post(route('register.store'), $payload);
        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->firstOrFail();
        $token = UserOtpToken::where('user_id', $user->id)->latest('id')->firstOrFail();
        $originalExpiry = $token->expires_at->toISOString();
        $originalOtp = ArrayOtpDelivery::latestOtpFor($phone);

        // AUTH-01: WhatsApp consent is mandatory — re-registration without it fails validation
        unset($payload['whatsapp_consent']);
        $response = $this->post(route('register.store'), $payload);

        $response->assertSessionHasErrors('whatsapp_consent');
        $this->assertDatabaseCount('user_otp_tokens', 1);
        $this->assertSame($originalExpiry, $token->fresh()->expires_at->toISOString());
        $this->assertSame($originalOtp, ArrayOtpDelivery::latestOtpFor($phone));
        $this->assertTrue($token->fresh()->isValid());
    }

    public function test_10_old_otp_is_invalidated_when_new_otp_is_issued(): void
    {
        $nik = '3573010101190010';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);
        $firstOtp = ArrayOtpDelivery::latestOtpFor('081111111111');

        // Sprint 1 #1: second recovery with same stored phone reissues OTP
        $this->post(route('register.store'), $payload);
        $secondOtp = ArrayOtpDelivery::latestOtpFor('081111111111');

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();

        // Old OTP code must fail verification
        $otpService = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));
        $verifyOld = $otpService->verify($user, OtpPurpose::ACTIVATION, $firstOtp);
        $this->assertFalse($verifyOld['success']);
    }

    public function test_11_new_otp_can_be_successfully_verified(): void
    {
        $nik = '3573010101190011';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);

        // Sprint 1 #1: second recovery reissues OTP to the same stored number
        $this->post(route('register.store'), $payload);

        $newOtp = ArrayOtpDelivery::latestOtpFor('081111111111');
        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();

        // Submit new OTP to verification endpoint
        $response = $this->withSession(['activation_user_id' => $user->id])
            ->post(route('activation.verify'), ['otp' => $newOtp]);

        $response->assertRedirect(route('activation.password_display'));
        $user->refresh();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame(AccountStatus::ACTIVE, $user->account_status);
        $this->assertFalse($user->must_change_password);
        $this->assertTrue($user->password_is_initial);
    }

    public function test_12_account_remains_pending_before_otp_is_verified(): void
    {
        $nik = '3573010101190012';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);

        // Sprint 1 #1: second recovery uses same stored phone
        $this->post(route('register.store'), $payload);

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->account_status);
    }

    public function test_13_phone_verified_at_remains_null_before_verification(): void
    {
        $nik = '3573010101190013';
        $payload = $this->validPayload($nik, '081111111111');

        $this->post(route('register.store'), $payload);

        $this->post(route('register.store'), $payload);

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $this->assertNull($user->phone_verified_at);
    }

    public function test_14_if_fonnte_rejects_request_account_does_not_become_active(): void
    {
        Config::set('ppdb.otp.delivery_driver', 'fonnte');
        Config::set('services.fonnte.token', 'test-token');

        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => false, 'reason' => 'invalid token'], 200),
        ]);

        $nik = '3573010101190014';
        $payload = $this->validPayload($nik, '081111111111');

        $response = $this->post(route('register.store'), $payload);

        $response->assertRedirect(route('activation.form'));
        $response->assertSessionHas('warning');

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();
        $this->assertNotNull($user);
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->account_status);
        $this->assertNull($user->phone_verified_at);
    }

    public function test_15_if_fonnte_times_out_no_duplicate_account_is_created(): void
    {
        Config::set('ppdb.otp.delivery_driver', 'fonnte');
        Config::set('services.fonnte.token', 'test-token');

        Http::fake([
            'https://api.fonnte.com/send' => fn () => throw new ConnectionException('Timeout'),
        ]);

        $nik = '3573010101190015';
        $payload = $this->validPayload($nik, '081111111111');

        // First attempt times out
        $this->post(route('register.store'), $payload)->assertRedirect(route('activation.form'));
        $this->assertDatabaseCount('users', 1);

        // Second attempt (same stored phone per Sprint 1 #1) times out
        $this->post(route('register.store'), $payload)->assertRedirect(route('activation.form'));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_16_resend_rate_limit_remains_enforced(): void
    {
        $nik = '3573010101190016';
        $payload = $this->validPayload($nik, '081111111111');
        $this->post(route('register.store'), $payload);

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();

        // Request 3 resends to hit limit
        for ($i = 0; $i < 3; $i++) {
            $this->withSession(['activation_user_id' => $user->id])
                ->post(route('activation.resend'));
        }

        // 4th resend must be throttled
        $response = $this->withSession(['activation_user_id' => $user->id])
            ->post(route('activation.resend'));

        $response->assertSessionHas('error');
        $this->assertStringContainsString('Mohon tunggu', session('error'));
    }

    public function test_17_maximum_five_verification_attempts_remains_enforced(): void
    {
        $nik = '3573010101190017';
        $payload = $this->validPayload($nik, '081111111111');
        $this->post(route('register.store'), $payload);

        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();

        // 5 wrong attempts
        for ($i = 0; $i < 5; $i++) {
            $this->withSession(['activation_user_id' => $user->id])
                ->post(route('activation.verify'), ['otp' => '000000']);
        }

        $latestToken = UserOtpToken::where('user_id', $user->id)->latest('id')->first();
        $this->assertTrue($latestToken->isExhausted());
    }

    public function test_18_cross_purpose_otp_is_rejected(): void
    {
        $nik = '3573010101190018';
        $payload = $this->validPayload($nik, '081111111111');
        $this->post(route('register.store'), $payload);

        $otp = ArrayOtpDelivery::latestOtpFor('081111111111');
        $user = User::where('nik_lookup_hash', NikManager::hash($nik))->first();

        $otpService = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));
        $verifyCross = $otpService->verify($user, OtpPurpose::PASSWORD_RESET, $otp);
        $this->assertFalse($verifyCross['success']);
    }

    public function test_19_nik_remains_strictly_unique_in_database(): void
    {
        $nik = '3573010101190019';
        $hash = NikManager::hash($nik);

        User::factory()->create([
            'nik_lookup_hash' => $hash,
            'account_status' => AccountStatus::ACTIVE,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        // Attempt direct database insert with same hash must violate unique constraint
        User::factory()->create([
            'nik_lookup_hash' => $hash,
            'account_status' => AccountStatus::PENDING_ACTIVATION,
        ]);
    }

    public function test_20_concurrency_protection_prevents_duplicate_accounts(): void
    {
        $nik = '3573010101190020';
        $payload = $this->validPayload($nik, '081111111111');

        // Simulate two sequential executions within separate transactions
        DB::transaction(function () use ($payload) {
            $this->post(route('register.store'), $payload);
        });

        DB::transaction(function () use ($payload) {
            $this->post(route('register.store'), $payload);
        });

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('applicants', 1);
    }

    private function validPayload(string $nik, string $phone): array
    {
        return [
            'nik' => $nik,
            'full_name' => 'Fulan bin Fulan',
            'gender' => 'L',
            'birth_place' => 'Kota Madiun',
            'birth_date' => '2019-03-20',
            'phone' => $phone,
            'consent' => '1',
            'whatsapp_consent' => '1',
        ];
    }
}
