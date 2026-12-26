<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Exceptions\OtpCapacityException;
use App\Exceptions\OtpDailyLimitException;
use App\Exceptions\OtpDeliveryUncertainException;
use App\Models\CommunicationChannel;
use App\Models\CommunicationSetting;
use App\Models\User;
use App\Services\Authentication\Delivery\FonnteOtpDelivery;
use App\Services\Authentication\Delivery\WatzapOtpDelivery;
use App\Services\Authentication\OtpDeliveryService;
use App\Services\Communication\CommunicationCredentialService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WatzapOtpDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api.watzap.id/v1/send_message';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        config([
            'services.watzap.base_url' => 'https://api.watzap.id/v1',
            'services.watzap.allowed_hosts' => ['api.watzap.id'],
            'services.watzap.total_per_minute' => 25,
            'services.watzap.bulk_per_minute' => 20,
        ]);
    }

    private function activeWatzapChannel(): CommunicationChannel
    {
        $channel = CommunicationChannel::query()->create([
            'provider_code' => 'watzap',
            'channel_name' => 'WatZap OTP',
            'sender_identifier' => '6281234567890',
            'connection_status' => 'connected',
        ]);

        app(CommunicationCredentialService::class)->store($channel, '{"api_key":"YOUR_API_KEY","number_key":"YOUR_ACCESS_TOKEN"}');

        CommunicationSetting::singleton()->forceFill([
            'active_channel_id' => $channel->id,
            'database_provider_mode_enabled' => true,
        ])->save();

        return $channel;
    }

    private function user(): User
    {
        return User::factory()->create(['name' => 'Calon Siswa']);
    }

    public function test_sends_otp_with_priority_through_database_channel(): void
    {
        $this->activeWatzapChannel();

        Http::fake([self::ENDPOINT => Http::response(['status' => '200', 'ack' => 'successfully'], 200)]);

        $delivery = app(WatzapOtpDelivery::class);
        $sent = $delivery->send('081234567890', '123456', 'account_activation', $this->user());

        $this->assertTrue($sent);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === self::ENDPOINT
                && str_starts_with($body['phone_no'], '62812')
                && str_contains($body['message'], '123456');
        });
    }

    public function test_fails_closed_when_no_database_channel_configured(): void
    {
        // WatZap credentials live only in the database: no env-only fallback.
        CommunicationSetting::singleton();
        Http::fake();

        $delivery = app(WatzapOtpDelivery::class);
        $sent = $delivery->send('081234567890', '123456', 'account_activation', $this->user());

        $this->assertFalse($sent);
        Http::assertNothingSent();
    }

    public function test_fails_closed_on_invalid_phone(): void
    {
        $this->activeWatzapChannel();
        Http::fake();

        $delivery = app(WatzapOtpDelivery::class);

        $this->assertFalse($delivery->send('12345', '123456', 'account_activation', $this->user()));
        Http::assertNothingSent();
    }

    public function test_connection_timeout_throws_uncertain(): void
    {
        $this->activeWatzapChannel();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Connection timed out');
        });

        $delivery = app(WatzapOtpDelivery::class);

        $this->expectException(OtpDeliveryUncertainException::class);
        $delivery->send('081234567890', '123456', 'account_activation', $this->user());
    }

    public function test_send_temporary_password_uses_separate_message(): void
    {
        $this->activeWatzapChannel();

        Http::fake([self::ENDPOINT => Http::response(['status' => '200', 'ack' => 'successfully'], 200)]);

        $delivery = app(WatzapOtpDelivery::class);
        $sent = $delivery->sendTemporaryPassword('081234567890', 'TempPass123', $this->user(), '260001', false);

        $this->assertTrue($sent);

        Http::assertSent(function ($request) {
            return str_contains($request->data()['message'], 'TempPass123');
        });
    }

    public function test_full_minute_and_daily_budgets_are_reported_separately(): void
    {
        $this->activeWatzapChannel();
        Http::fake();
        $delivery = app(WatzapOtpDelivery::class);

        foreach ([['capacity_total_per_minute', OtpCapacityException::class], ['daily_message_limit', OtpDailyLimitException::class]] as [$column, $expected]) {
            CommunicationSetting::singleton()->forceFill([$column => 0])->save();

            try {
                $delivery->send('081234567890', '123456', 'activation', $this->user());
                $this->fail("{$expected} tidak dilempar.");
            } catch (\RuntimeException $exception) {
                $this->assertInstanceOf($expected, $exception);
            }
        }

        Http::assertNothingSent();
    }

    public function test_rejected_by_provider_returns_false(): void
    {
        $this->activeWatzapChannel();

        Http::fake([self::ENDPOINT => Http::response([
            'status' => '1003',
            'message' => 'License Not Found',
            'ack' => 'fatal_error',
        ], 200)]);

        $delivery = app(WatzapOtpDelivery::class);

        $this->assertFalse($delivery->send('081234567890', '123456', 'account_activation', $this->user()));
    }

    public function test_same_instance_follows_active_channel_fonnte_watzap_fonnte(): void
    {
        $fonnte = CommunicationChannel::query()->create([
            'provider_code' => 'fonnte',
            'channel_name' => 'Fonnte OTP',
            'sender_identifier' => '6281234567890',
            'connection_status' => 'connected',
        ]);
        app(CommunicationCredentialService::class)->store($fonnte, 'fonnte-db-token');

        $watzap = $this->activeWatzapChannel();

        $settings = CommunicationSetting::singleton();
        $settings->forceFill([
            'active_channel_id' => $fonnte->id,
            'database_provider_mode_enabled' => true,
        ])->save();

        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true, 'process' => 'queued'], 200),
            self::ENDPOINT => Http::response(['status' => '200', 'ack' => 'successfully'], 200),
        ]);

        // One singleton service instance: the driver re-resolves on every call,
        // so an operator switch needs no restart (B10 / H01).
        $delivery = app(OtpDeliveryService::class);
        $user = $this->user();

        $this->assertInstanceOf(FonnteOtpDelivery::class, $delivery->getDriver());

        $this->assertTrue($delivery->send('081234567890', '111111', 'account_activation', $user));
        Http::assertSent(fn ($request) => $request->url() === 'https://api.fonnte.com/send');
        $this->assertTrue($delivery->sendTemporaryPassword('081234567890', 'TempPass123', $user, '260001', false));

        $settings->forceFill(['active_channel_id' => $watzap->id])->save();

        $this->assertInstanceOf(WatzapOtpDelivery::class, $delivery->getDriver(), 'same instance follows the new channel');

        $this->assertTrue($delivery->send('081234567890', '222222', 'account_activation', $user));
        Http::assertSent(fn ($request) => $request->url() === self::ENDPOINT
            && str_contains($request->data()['message'], '222222'));

        $this->assertTrue($delivery->sendTemporaryPassword('081234567890', 'TempPass456', $user, '260001', false));
        $settings->forceFill(['active_channel_id' => $fonnte->id])->save();

        $this->assertInstanceOf(FonnteOtpDelivery::class, $delivery->getDriver(), 'switch back is picked up too');

        $this->assertTrue($delivery->sendTemporaryPassword('081234567890', 'TempPass123', $user, '260001', false));

        $this->assertTrue($delivery->send('081234567890', '333333', 'account_activation', $user));
        $urls = array_map(static fn ($entry) => $entry[0]->url(), Http::recorded()->all());

        $this->assertSame([
            'https://api.fonnte.com/send',
            'https://api.fonnte.com/send',
            self::ENDPOINT,
            self::ENDPOINT,
            'https://api.fonnte.com/send',
            'https://api.fonnte.com/send',
        ], $urls);
    }

    public function test_active_watzap_failure_does_not_fall_back_to_fonnte(): void
    {
        $fonnte = CommunicationChannel::query()->create([
            'provider_code' => 'fonnte',
            'channel_name' => 'Fonnte OTP',
            'sender_identifier' => '6281234567890',
            'connection_status' => 'connected',
        ]);
        app(CommunicationCredentialService::class)->store($fonnte, 'fonnte-db-token');

        $watzap = $this->activeWatzapChannel();

        CommunicationSetting::singleton()->forceFill(['active_channel_id' => $watzap->id])->save();

        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
            self::ENDPOINT => Http::response(['status' => '1003', 'ack' => 'fatal_error'], 200),
        ]);

        $sent = app(OtpDeliveryService::class)->send('081234567890', '123456', 'account_activation', $this->user());

        $this->assertFalse($sent);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://api.fonnte.com/send');
        $this->assertSame(1, count(Http::recorded()->all()), 'accepted/unknown semantics: no automatic resend');
    }

    public function test_logs_use_real_masking_not_a_constant(): void
    {
        $this->activeWatzapChannel();
        Log::spy();

        Http::fake(['https://api.watzap.id/v1/send_message' => Http::response(['status' => '200', 'ack' => 'successfully'], 200)]);

        app(WatzapOtpDelivery::class)->send('081234567890', '123456', 'account_activation', $this->user());

        Log::shouldHaveReceived('info')->atLeast()->once()->withArgs(function (string $message, array $context = []) {
            $encoded = json_encode($context);

            // The masked value must be derived from the number (6281****7890 style),
            // never the literal placeholder 'masked'.
            $this->assertStringNotContainsString('"masked"', $encoded);
            $this->assertStringContainsString('****', $encoded);
            $this->assertStringNotContainsString('081234567890', $encoded);

            return true;
        });
    }

    public function test_logs_never_contain_otp_or_credentials(): void
    {
        $this->activeWatzapChannel();
        Log::spy();

        Http::fake([self::ENDPOINT => Http::response([
            'status' => '1002',
            'ack' => 'fatal_error',
        ], 200)]);

        app(WatzapOtpDelivery::class)->send('081234567890', '123456', 'account_activation', $this->user());

        Log::shouldHaveReceived('warning')->atLeast()->once()->withArgs(function (...$args) {
            $encoded = json_encode($args);

            $this->assertStringNotContainsString('123456', $encoded);
            $this->assertStringNotContainsString('YOUR_API_KEY', $encoded);
            $this->assertStringNotContainsString('YOUR_ACCESS_TOKEN', $encoded);
            $this->assertStringNotContainsString('081234567890', $encoded);

            return true;
        });
    }
}
