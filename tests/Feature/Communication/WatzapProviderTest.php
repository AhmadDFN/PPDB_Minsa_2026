<?php

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Data\Communication\WatzapCredential;
use App\Services\Communication\Providers\WatzapProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WatzapProviderTest extends TestCase
{
    private const ENDPOINT = 'https://api.watzap.id/v1/send_message';

    private const CHECK_ENDPOINT = 'https://api.watzap.id/v1/checking_key';

    private const CREDENTIAL_JSON = '{"api_key":"YOUR_API_KEY","number_key":"YOUR_ACCESS_TOKEN"}';

    private WatzapProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.watzap.base_url' => 'https://api.watzap.id/v1',
            'services.watzap.connect_timeout' => 5,
            'services.watzap.timeout' => 10,
            'services.watzap.allowed_hosts' => ['api.watzap.id'],
            'services.watzap.total_per_minute' => 25,
            'services.watzap.bulk_per_minute' => 20,
        ]);

        $this->provider = new WatzapProvider;
    }

    public function test_six_distinct_sender_credentials_share_account_budget(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::ENDPOINT => Http::response(['status' => '200', 'ack' => 'successfully'], 200)]);
        $this->freezeTime();

        for ($i = 0; $i < 30; $i++) {
            $credential = WatzapCredential::toPlaintext('synthetic-account', 'sender-'.($i % 6));
            $result = (new WatzapProvider)->sendMessage($credential, '6281234567890', 'Synthetic', true);
            $this->assertSame($i < 25, $result->accepted);
        }

        Http::assertSentCount(25);
    }

    public function test_code_and_name(): void
    {
        $this->assertSame('watzap', $this->provider->code());
        $this->assertSame('WatZap Legacy', $this->provider->name());
    }

    public function test_send_message_payload_matches_verified_contract(): void
    {
        Http::fake([
            self::ENDPOINT => Http::response([
                'status' => '200',
                'message' => 'sent',
                'number_key' => 'YOUR_ACCESS_TOKEN',
                'sender_number' => '6281234567890',
                'ack' => 'successfully',
            ], 200),
        ]);

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'Synthetic test message');

        $this->assertTrue($result->accepted);
        $this->assertSame('accepted', $result->status);
        $this->assertNull($result->providerMessageId);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === self::ENDPOINT
                && $request->method() === 'POST'
                && $body['api_key'] === 'YOUR_API_KEY'
                && $body['number_key'] === 'YOUR_ACCESS_TOKEN'
                && $body['phone_no'] === '6281234567890'
                && $body['message'] === 'Synthetic test message'
                && str_contains((string) $request->header('Content-Type')[0], 'json');
        });
    }

    public function test_documented_error_codes_map_to_result(): void
    {
        $sequence = [];

        foreach (['1001', '1002', '1003', '1004', '1005', '3001'] as $code) {
            $sequence[] = Http::response(['status' => $code, 'message' => 'Server message', 'ack' => 'fatal_error'], 200);
        }

        Http::fake([self::ENDPOINT => Http::sequence($sequence)->dontFailWhenEmpty()]);

        foreach (['1001', '1002', '1003', '1004', '1005', '3001'] as $code) {
            $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');

            $this->assertFalse($result->accepted, $code);
            $this->assertSame('watzap_'.$code, $result->errorCode, $code);
        }
    }

    public function test_rate_limited_response_maps_to_rate_limited(): void
    {
        Http::fake([self::ENDPOINT => Http::response([
            'status' => false,
            'message' => 'Limit Exceeded Please Try Again, in 1 Minutes',
        ], 200)]);

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');

        $this->assertFalse($result->accepted);
        $this->assertSame('rate_limited', $result->errorCode);
    }

    public function test_timeout_is_ambiguous_and_is_not_retried_here(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Connection timed out');
        });

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');

        $this->assertFalse($result->accepted);
        $this->assertSame('ambiguous', $result->status);
        $this->assertSame('connection_timeout', $result->errorCode);
    }

    public function test_invalid_json_is_ambiguous(): void
    {
        Http::fake([self::ENDPOINT => Http::response('<html>gateway error</html>', 200)]);

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');

        $this->assertFalse($result->accepted);
        $this->assertSame('ambiguous', $result->status);
    }

    public function test_http_5xx_is_ambiguous_4xx_is_error(): void
    {
        Http::fake([self::ENDPOINT => Http::sequence([
            Http::response(null, 502),
            Http::response(null, 401),
        ])]);

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');
        $this->assertSame('ambiguous', $result->status);

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');
        $this->assertSame('error', $result->status);
        $this->assertSame('http_401', $result->errorCode);
    }

    public function test_fails_closed_when_credential_is_not_valid(): void
    {
        Http::fake();

        foreach (['garbage', '{"api_key":"x"}', '{"api_key":"x","number_key":"ALL"}', '', '   '] as $credential) {
            $result = $this->provider->sendMessage($credential, '6281234567890', 'msg');

            $this->assertFalse($result->accepted, $credential);
            $this->assertSame('credential_unavailable', $result->errorCode, $credential);
        }

        Http::assertNothingSent();
    }

    public function test_fails_closed_on_target_outside_allowlisted_host(): void
    {
        config(['services.watzap.base_url' => 'https://api.pingmoji.com/v1']);
        Http::fake();

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');

        $this->assertFalse($result->accepted);
        $this->assertSame('host_not_allowed', $result->errorCode);
        Http::assertNothingSent();
    }

    public function test_fails_closed_when_config_missing(): void
    {
        config(['services.watzap.base_url' => null]);
        Http::fake();

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg');

        $this->assertFalse($result->accepted);
        $this->assertSame('provider_not_configured', $result->errorCode);
        Http::assertNothingSent();
    }

    public function test_fails_closed_on_invalid_target_and_message(): void
    {
        Http::fake();

        $badTarget = $this->provider->sendMessage(self::CREDENTIAL_JSON, '123', 'msg');
        $this->assertSame('invalid_target', $badTarget->errorCode);

        $badMessage = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', '  ');
        $this->assertSame('invalid_message', $badMessage->errorCode);

        Http::assertNothingSent();
    }

    public function test_validate_connection_reads_connected_unofficial_license(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'message' => 'Successfully',
            'data' => [
                'id' => 'encrypted_member_id',
                'name' => 'John Doe',
                'plan' => 'WatZap Premium',
                'total_legacy_licenses' => 1,
                'licenses_key' => [
                    [
                        'id' => 'encrypted_license_id',
                        'key' => 'YOUR_ACCESS_TOKEN',
                        'wa_number' => '6281234567890',
                        'is_connected' => true,
                        'type' => 'unofficial',
                    ],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertTrue($result->valid);
        $this->assertTrue($result->connected);
        $this->assertNotNull($result->deviceProfile);
        $this->assertSame('6281234567890', $result->deviceProfile->senderIdentifier);
        $this->assertSame('unofficial', $result->deviceProfile->status);
    }

    public function test_validate_connection_fails_when_no_connected_license(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'message' => 'Successfully',
            'data' => [
                'licenses_key' => [
                    ['key' => 'YOUR_ACCESS_TOKEN', 'wa_number' => '6281234567890', 'is_connected' => false, 'type' => 'unofficial'],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertTrue($result->valid);
        $this->assertFalse($result->connected);
        $this->assertSame('sender_disconnected', $result->errorCode);
    }

    public function test_validate_connection_fails_closed_on_rejection(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => '1002',
            'message' => 'Invalid Secret Key',
            'ack' => 'fatal_error',
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertFalse($result->valid);
        $this->assertFalse($result->connected);
        $this->assertSame('watzap_1002', $result->errorCode);
    }

    public function test_validate_connection_fails_closed_on_bad_credential(): void
    {
        Http::fake();

        $result = $this->provider->validateConnection('garbage');

        $this->assertFalse($result->valid);
        $this->assertSame('credential_unavailable', $result->errorCode);
        Http::assertNothingSent();
    }

    public function test_validate_connection_binds_the_exact_licence_matching_the_credential_number_key(): void
    {
        // Two connected unofficial licences; the credential belongs to the SECOND.
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'data' => [
                'plan' => 'WatZap Premium',
                'licenses_key' => [
                    ['key' => 'FIRST_TOKEN', 'wa_number' => '6281110000001', 'is_connected' => true, 'type' => 'unofficial'],
                    ['key' => 'YOUR_ACCESS_TOKEN', 'wa_number' => '6281234567890', 'is_connected' => true, 'type' => 'unofficial'],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertTrue($result->valid);
        $this->assertTrue($result->connected);
        $this->assertSame('6281234567890', $result->deviceProfile?->senderIdentifier);
    }

    public function test_validate_connection_fails_closed_when_credential_number_key_matches_no_licence(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'data' => [
                'licenses_key' => [
                    ['key' => 'FIRST_TOKEN', 'wa_number' => '6281110000001', 'is_connected' => true, 'type' => 'unofficial'],
                    ['key' => 'SECOND_TOKEN', 'wa_number' => '6281110000002', 'is_connected' => true, 'type' => 'unofficial'],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertFalse($result->valid, 'a number_key the account does not own must not validate');
        $this->assertFalse($result->connected);
        $this->assertSame('sender_key_mismatch', $result->errorCode);
        $this->assertNull($result->deviceProfile);
    }

    public function test_validate_connection_fails_closed_on_ambiguous_binding(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'data' => [
                'licenses_key' => [
                    ['key' => 'YOUR_ACCESS_TOKEN', 'wa_number' => '6281110000001', 'is_connected' => true, 'type' => 'unofficial'],
                    ['key' => 'YOUR_ACCESS_TOKEN', 'wa_number' => '6281110000002', 'is_connected' => true, 'type' => 'unofficial'],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertFalse($result->valid, 'an ambiguous binding must fail closed, not pick the first');
        $this->assertFalse($result->connected);
        $this->assertSame('sender_binding_ambiguous', $result->errorCode);
    }

    public function test_validate_connection_fails_closed_when_the_account_has_no_unofficial_licence(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'data' => [
                'licenses_key' => [
                    ['key' => 'OFFICIAL_TOKEN', 'wa_number' => '6281110000001', 'is_connected' => true, 'type' => 'official'],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $this->assertFalse($result->valid);
        $this->assertFalse($result->connected);
        $this->assertSame('sender_missing', $result->errorCode);
    }

    public function test_safe_metadata_never_contains_the_number_key_secret(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'data' => [
                'plan' => 'WatZap Premium',
                'licenses_key' => [
                    ['key' => 'YOUR_ACCESS_TOKEN', 'wa_number' => '6281234567890', 'is_connected' => true, 'type' => 'unofficial'],
                ],
            ],
        ], 200)]);

        $result = $this->provider->validateConnection(self::CREDENTIAL_JSON);

        $encoded = json_encode($result->deviceProfile?->safeMetadata ?? []);

        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('YOUR_ACCESS_TOKEN', $encoded, 'safe metadata must never carry the number_key secret');
        $this->assertStringNotContainsString('YOUR_API_KEY', $encoded);
    }

    public function test_get_device_profile_delegates_to_validate(): void
    {
        Http::fake([self::CHECK_ENDPOINT => Http::response([
            'status' => true,
            'data' => [
                'licenses_key' => [
                    ['key' => 'YOUR_ACCESS_TOKEN', 'wa_number' => '6281234567890', 'is_connected' => true, 'type' => 'unofficial'],
                ],
            ],
        ], 200)]);

        $profile = $this->provider->getDeviceProfile(self::CREDENTIAL_JSON);

        $this->assertSame('6281234567890', $profile->senderIdentifier);
    }

    public function test_otp_send_uses_priority_budget(): void
    {
        Http::fake([self::ENDPOINT => Http::response([
            'status' => '200',
            'ack' => 'successfully',
        ], 200)]);

        config(['services.watzap.bulk_per_minute' => 0]);

        $result = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'msg', priority: true);

        $this->assertTrue($result->accepted);
    }

    public function test_bulk_send_blocked_when_internal_limit_reached(): void
    {
        Http::fake([self::ENDPOINT => Http::response([
            'status' => '200',
            'ack' => 'successfully',
        ], 200)]);

        config(['services.watzap.bulk_per_minute' => 2]);

        $this->assertTrue($this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'm1')->accepted);
        $this->assertTrue($this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'm2')->accepted);

        $third = $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'm3');

        $this->assertFalse($third->accepted);
        $this->assertSame('rate_limited', $third->errorCode);
        Http::assertSentCount(2);
    }

    public function test_error_logs_never_contain_secrets(): void
    {
        Log::spy();

        Http::fake([self::ENDPOINT => Http::response([
            'status' => '1002',
            'message' => 'Invalid Secret Key',
            'ack' => 'fatal_error',
        ], 200)]);

        $this->provider->sendMessage(self::CREDENTIAL_JSON, '6281234567890', 'Synthetic test message');

        Log::shouldHaveReceived('warning')->atLeast()->once()->withArgs(function (string $message, array $context = []) {
            $encoded = json_encode($context).$message;

            $this->assertStringNotContainsString('YOUR_API_KEY', $encoded);
            $this->assertStringNotContainsString('YOUR_ACCESS_TOKEN', $encoded);
            $this->assertStringNotContainsString('Synthetic test message', $encoded);

            return true;
        });
    }

    public function test_credential_object_round_trips_to_provider(): void
    {
        $credential = WatzapCredential::fromJson(self::CREDENTIAL_JSON);

        $this->assertNotNull($credential);
        $this->assertSame('YOUR_API_KEY', $credential->apiKey);
        $this->assertSame('YOUR_ACCESS_TOKEN', $credential->numberKey);
        $this->assertStringNotContainsString('YOUR_API_KEY', $credential->fingerprint());
    }
}
