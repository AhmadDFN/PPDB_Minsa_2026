<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\OtpPurpose;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Models\UserOtpToken;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use App\Services\Authentication\OtpDeliveryService;
use App\Services\Authentication\OtpService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class OtpQueuePolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();
        RateLimiter::clear('otp-send:global');
    }

    /**
     * Sprint 1 #8: no OTP token row may exist when the delivery channel fails.
     */
    public function test_failed_dispatch_persists_no_token(): void
    {
        $user = User::factory()->create([
            'account_status' => 'pending_activation',
            'phone' => '081234567891',
        ]);

        $service = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));
        ArrayOtpDelivery::failNext();

        try {
            $service->generateAndSend($user, OtpPurpose::ACTIVATION);
            $this->fail('Expected dispatch failure to throw.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(0, UserOtpToken::query()->where('user_id', $user->id)->count());
    }

    /**
     * Sprint 1 #8: successful dispatch persists a token whose expiry starts at dispatch time.
     */
    public function test_successful_dispatch_persists_token_with_future_expiry(): void
    {
        $user = User::factory()->create([
            'account_status' => 'pending_activation',
            'phone' => '081234567892',
        ]);

        $service = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));
        $result = $service->generateAndSend($user, OtpPurpose::ACTIVATION);

        $this->assertNotNull($result['token']);
        $this->assertTrue($result['token']->expires_at->isFuture());
        $this->assertSame(1, UserOtpToken::query()->where('user_id', $user->id)->count());
        $this->assertNotNull(ArrayOtpDelivery::latestOtpFor('081234567892'));
    }

    /**
     * Sprint 1 #8: the global cross-sender limiter rejects OTP issuance beyond the configured budget.
     */
    public function test_global_rate_limiter_blocks_otp_when_budget_exhausted(): void
    {
        $user = User::factory()->create([
            'account_status' => 'pending_activation',
            'phone' => '081234567893',
        ]);

        config(['ppdb.otp.global_max_per_window' => 2, 'ppdb.otp.global_decay_seconds' => 3600]);

        $service = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));
        $service->generateAndSend($user, OtpPurpose::ACTIVATION);
        $service->generateAndSend($user, OtpPurpose::ACTIVATION);

        try {
            $service->generateAndSend($user, OtpPurpose::ACTIVATION);
            $this->fail('Expected global limiter to reject the third dispatch.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Kapasitas pengiriman OTP', $exception->getMessage());
        }

        $this->assertSame(2, UserOtpToken::query()->where('user_id', $user->id)->count());
    }

    /**
     * Sprint 1 #8: registration succeeds even when OTP dispatch fails — account exists,
     * no token stored, and the response flags the failure.
     */
    public function test_registration_completes_even_when_otp_dispatch_fails(): void
    {
        AdmissionPeriod::factory()->active()->create();
        ArrayOtpDelivery::failNext();

        $response = $this->post(route('register.store'), [
            'nik' => '3573010101390001',
            'full_name' => 'Fulan bin Fulan',
            'gender' => 'L',
            'birth_place' => 'Kota Madiun',
            'birth_date' => '2019-03-20',
            'phone' => '081234567894',
            'consent' => '1',
            'whatsapp_consent' => '1',
        ]);

        $response->assertRedirect(route('activation.form'));
        $response->assertSessionHas('warning');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_otp_tokens', 0);
    }

    /**
     * Regression: ArrayOtpDelivery::clear() must reset the $failNext static flag.
     * If clear() does not reset $failNext, a previous test that armed failNext()
     * without consuming it pollutes every subsequent test — send() returns false,
     * causing "Kode OTP belum dapat dikirim" failures in unrelated tests.
     */
    public function test_clear_resets_fail_next_so_subsequent_send_succeeds(): void
    {
        $user = User::factory()->create([
            'account_status' => 'pending_activation',
            'phone' => '081234567896',
        ]);

        ArrayOtpDelivery::failNext();
        ArrayOtpDelivery::clear();

        $service = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));
        $result = $service->generateAndSend($user, OtpPurpose::ACTIVATION);

        $this->assertNotNull($result['token']);
        $this->assertNotNull(ArrayOtpDelivery::latestOtpFor('081234567896'));
    }

    /**
     * Sprint 1 #8: the global limiter counter must not be incremented when dispatch fails.
     */
    public function test_failed_dispatch_does_not_consume_global_budget(): void
    {
        $user = User::factory()->create([
            'account_status' => 'pending_activation',
            'phone' => '081234567895',
        ]);

        config(['ppdb.otp.global_max_per_window' => 1, 'ppdb.otp.global_decay_seconds' => 3600]);
        $service = new OtpService(new OtpDeliveryService(new ArrayOtpDelivery));

        ArrayOtpDelivery::failNext();
        try {
            $service->generateAndSend($user, OtpPurpose::ACTIVATION);
            $this->fail('Expected dispatch failure.');
        } catch (\RuntimeException) {
            // expected
        }

        // Budget still available after the failed attempt
        $service->generateAndSend($user, OtpPurpose::ACTIVATION);
        $this->assertSame(1, UserOtpToken::query()->where('user_id', $user->id)->count());
    }
}
