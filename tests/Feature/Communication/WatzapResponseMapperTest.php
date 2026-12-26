<?php

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Data\Communication\WatzapResponseMapper;
use Tests\TestCase;

class WatzapResponseMapperTest extends TestCase
{
    public function test_success_payload_is_accepted_without_message_id(): void
    {
        $result = WatzapResponseMapper::send(200, [
            'status' => '200',
            'message' => '{pesan dari server pengirim}',
            'number_key' => 'kM3pQ8vXz2LtR7aB',
            'sender_number' => '6281234567890',
            'ack' => 'successfully',
        ]);

        $this->assertTrue($result->accepted);
        $this->assertSame('accepted', $result->status);
        $this->assertNull($result->providerMessageId);
        $this->assertNull($result->errorCode);
    }

    public function test_status_200_without_ack_is_not_accepted(): void
    {
        $result = WatzapResponseMapper::send(200, ['status' => '200', 'message' => 'ok']);

        $this->assertFalse($result->accepted);
        $this->assertSame('ambiguous', $result->status);
    }

    public function test_wrong_ack_is_not_accepted(): void
    {
        $result = WatzapResponseMapper::send(200, ['status' => '200', 'ack' => 'fatal_error']);

        $this->assertFalse($result->accepted);
        $this->assertSame('ambiguous', $result->status);
    }

    public function test_documented_error_codes_map_to_watzap_error_code(): void
    {
        foreach (['1001', '1002', '1003', '1004', '1005', '3001'] as $code) {
            $result = WatzapResponseMapper::send(200, [
                'status' => $code,
                'message' => 'Server message',
                'ack' => 'fatal_error',
            ]);

            $this->assertFalse($result->accepted, $code);
            $this->assertSame('rejected', $result->status, $code);
            $this->assertSame('watzap_'.$code, $result->errorCode, $code);
        }
    }

    public function test_status_false_with_limit_exceeded_maps_to_rate_limited(): void
    {
        $result = WatzapResponseMapper::send(200, [
            'status' => false,
            'message' => 'Limit Exceeded Please Try Again, in 1 Minutes',
        ]);

        $this->assertFalse($result->accepted);
        $this->assertSame('rejected', $result->status);
        $this->assertSame('rate_limited', $result->errorCode);
    }

    public function test_status_false_without_rate_limit_indicator_is_ambiguous(): void
    {
        $result = WatzapResponseMapper::send(200, ['status' => false, 'message' => 'Unknown failure']);

        $this->assertFalse($result->accepted);
        $this->assertSame('ambiguous', $result->status);
    }

    public function test_malformed_body_is_ambiguous(): void
    {
        foreach ([null, 'plain text', 42, ['unexpected' => ['shape' => true]]] as $body) {
            $result = WatzapResponseMapper::send(200, $body);

            $this->assertFalse($result->accepted);
            $this->assertSame('ambiguous', $result->status);
        }
    }

    public function test_http_5xx_is_ambiguous_and_4xx_is_error(): void
    {
        $serverError = WatzapResponseMapper::send(502, null);
        $this->assertSame('ambiguous', $serverError->status);
        $this->assertSame('http_502', $serverError->errorCode);

        $clientError = WatzapResponseMapper::send(401, null);
        $this->assertSame('error', $clientError->status);
        $this->assertSame('http_401', $clientError->errorCode);
    }

    public function test_unknown_status_with_fatal_error_ack_is_rejected(): void
    {
        $result = WatzapResponseMapper::send(200, ['status' => '9999', 'ack' => 'fatal_error']);

        $this->assertFalse($result->accepted);
        $this->assertSame('rejected', $result->status);
        $this->assertSame('watzap_9999', $result->errorCode);
    }

    public function test_unknown_status_without_ack_is_ambiguous(): void
    {
        $result = WatzapResponseMapper::send(200, ['status' => '9999']);

        $this->assertFalse($result->accepted);
        $this->assertSame('ambiguous', $result->status);
    }
}
