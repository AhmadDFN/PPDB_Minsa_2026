<?php

declare(strict_types=1);

namespace App\Data\Communication;

use Illuminate\Support\Facades\Log;

/**
 * Pure response normalizer for WatZap Legacy (WA Unofficial).
 *
 * Contracts (verified at api.watzap.id, WA Unofficial Legacy tab):
 * - HTTP status is always 200, including on error.
 * - Success: status === "200" AND ack === "successfully".
 * - Errors: status is a string code 1001..1005/3001, ack === "fatal_error".
 * - Rate limit: status === false (boolean), message contains "Limit Exceeded".
 * - No message_id field in any documented response.
 */
final class WatzapResponseMapper
{
    /**
     * Map a send_message HTTP response to SendMessageResult.
     *
     * @param  int  $httpStatus  HTTP status code
     * @param  array|string|int|bool|null  $body  Decoded JSON or null if parsing failed
     */
    public static function send(int $httpStatus, mixed $body): SendMessageResult
    {
        // HTTP-level errors
        if ($httpStatus >= 500) {
            return new SendMessageResult(false, 'ambiguous', null, 'http_'.$httpStatus);
        }

        if ($httpStatus >= 400) {
            return new SendMessageResult(false, 'error', null, 'http_'.$httpStatus);
        }

        // Not a known array: ambiguous
        if (! is_array($body)) {
            return new SendMessageResult(false, 'ambiguous', null, 'provider_response_invalid');
        }

        // Rate limit: boolean false + "Limit Exceeded" indicator
        if (($body['status'] ?? null) === false) {
            $message = is_string($body['message'] ?? null)
                ? strtolower($body['message'])
                : '';

            if (str_contains($message, 'limit exceeded')) {
                return new SendMessageResult(false, 'rejected', null, 'rate_limited', outboundAttempted: true);
            }

            // false without the known rate-limit indicator
            return new SendMessageResult(false, 'ambiguous', null, 'provider_response_invalid');
        }

        // Success: documented contract fields must both be present
        $status = $body['status'] ?? null;
        $ack = $body['ack'] ?? null;

        if ((string) $status === '200' && (string) $ack === 'successfully') {
            return new SendMessageResult(
                accepted: true,
                status: 'accepted',
                providerMessageId: null,   // Not provided by WatZap Legacy
                errorCode: null,
            );
        }

        // Contradictory payload (status says 200 but ack says failure): the outcome is
        // genuinely unknown, so report ambiguous and never auto-resend.
        // A non-success status code plus fatal_error ack is an explicit refusal.
        if ((string) $ack === 'fatal_error' && (string) $status !== '200') {
            Log::warning('WatZap rejected the message.', [
                'watzap_status' => is_string($status) ? $status : 'unknown',
            ]);

            return new SendMessageResult(false, 'rejected', null, 'watzap_'.(is_string($status) ? $status : 'unknown'));
        }

        // Ambiguous: HTTP 200 but not clearly success or error (e.g., 200 with missing ack,
        // or an unknown status string without fatal_error).
        return new SendMessageResult(false, 'ambiguous', null, 'provider_response_invalid');
    }

    /**
     * Map a /checking_key response to ConnectionResult.
     *
     * Returns every unofficial licence with its `is_connected` flag so the
     * caller can distinguish "the account owns no unofficial licence" from
     * "the licence exists but the device is offline". `connected_numbers`
     * carries the licence `number_key` and is therefore internal-only: it must
     * never be copied into persisted safe metadata.
     *
     * @param  array|null  $body  Decoded JSON or null
     */
    public static function checkingKey(?array $body): ?array
    {
        if (! is_array($body)) {
            return null;
        }

        if (($body['status'] ?? null) !== true) {
            return null;
        }

        $data = $body['data'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        $licenses = $data['licenses_key'] ?? [];

        if (! is_array($licenses)) {
            return null;
        }

        $unofficial = array_filter(
            $licenses,
            static fn (array $l): bool => ($l['type'] ?? '') === 'unofficial'
        );

        $connected = array_filter(
            $unofficial,
            static fn (array $l): bool => ($l['is_connected'] ?? false) === true
        );

        return [
            'valid' => count($connected) > 0,
            'has_unofficial' => count($unofficial) > 0,
            'connected_numbers' => array_values(
                array_map(
                    static fn (array $l): array => [
                        'number_key' => $l['key'] ?? $l['wa_number'] ?? '',
                        'wa_number' => $l['wa_number'] ?? '',
                        'plan' => $l['plan'] ?? '',
                        'expires' => $l['expires_on'] ?? '',
                    ],
                    $connected
                )
            ),
            'plan' => $data['plan'] ?? '',
            'total_licenses' => $data['total_legacy_licenses'] ?? 0,
        ];
    }
}
