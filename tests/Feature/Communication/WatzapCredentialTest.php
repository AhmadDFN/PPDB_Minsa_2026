<?php

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Data\Communication\WatzapCredential;
use Tests\TestCase;

class WatzapCredentialTest extends TestCase
{
    public function test_parses_valid_json_payload(): void
    {
        $credential = WatzapCredential::fromJson('{"api_key":"YOUR_API_KEY","number_key":"YOUR_ACCESS_TOKEN"}');

        $this->assertNotNull($credential);
        $this->assertSame('YOUR_API_KEY', $credential->apiKey);
        $this->assertSame('YOUR_ACCESS_TOKEN', $credential->numberKey);
    }

    public function test_fails_closed_on_invalid_json(): void
    {
        $this->assertNull(WatzapCredential::fromJson('not-json'));
    }

    public function test_fails_closed_on_missing_fields(): void
    {
        $this->assertNull(WatzapCredential::fromJson('{"api_key":"YOUR_API_KEY"}'));
        $this->assertNull(WatzapCredential::fromJson('{"number_key":"YOUR_ACCESS_TOKEN"}'));
        $this->assertNull(WatzapCredential::fromJson('{"api_key":"","number_key":"YOUR_ACCESS_TOKEN"}'));
        $this->assertNull(WatzapCredential::fromJson('{"api_key":"YOUR_API_KEY","number_key":""}'));
    }

    public function test_fails_closed_on_non_string_fields(): void
    {
        $this->assertNull(WatzapCredential::fromJson('{"api_key":123,"number_key":"x"}'));
    }

    public function test_fails_closed_on_null_and_empty(): void
    {
        $this->assertNull(WatzapCredential::fromJson(null));
        $this->assertNull(WatzapCredential::fromJson(''));
        $this->assertNull(WatzapCredential::fromJson('   '));
    }

    public function test_rejects_number_key_all(): void
    {
        $this->assertNull(WatzapCredential::fromJson('{"api_key":"YOUR_API_KEY","number_key":"ALL"}'));
        $this->assertNull(WatzapCredential::fromJson('{"api_key":"YOUR_API_KEY","number_key":"all"}'));
    }

    public function test_fingerprint_is_stable_and_not_the_raw_secret(): void
    {
        $credential = WatzapCredential::fromJson('{"api_key":"YOUR_API_KEY","number_key":"YOUR_ACCESS_TOKEN"}');

        $this->assertSame($credential->fingerprint(), $credential->fingerprint());
        $this->assertStringNotContainsString('YOUR_API_KEY', $credential->fingerprint());
        $this->assertStringNotContainsString('YOUR_ACCESS_TOKEN', $credential->fingerprint());
    }

    public function test_to_plaintext_round_trips(): void
    {
        $json = WatzapCredential::toPlaintext('YOUR_API_KEY', 'YOUR_ACCESS_TOKEN');
        $credential = WatzapCredential::fromJson($json);

        $this->assertNotNull($credential);
        $this->assertSame('YOUR_API_KEY', $credential->apiKey);
        $this->assertSame('YOUR_ACCESS_TOKEN', $credential->numberKey);
    }
}
