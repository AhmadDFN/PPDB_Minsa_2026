<?php

declare(strict_types=1);

namespace App\Services\Communication\Providers;

use App\Contracts\WhatsAppProviderInterface;
use App\Data\Communication\ConnectionResult;
use App\Data\Communication\DeviceProfile;
use App\Data\Communication\SendMessageResult;
use App\Data\Communication\WatzapCredential;
use App\Data\Communication\WatzapRateLimitGate;
use App\Data\Communication\WatzapResponseMapper;
use App\Services\Communication\CommunicationCapacityService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * WatZap Legacy WA Unofficial provider.
 *
 * Contract (verified at api.watzap.id docs, WA Unofficial Legacy tab):
 * - POST {base}/send_message with JSON api_key, number_key, phone_no, message.
 * - HTTP is always 200; success = status "200" + ack "successfully".
 * - No provider message id exists; acceptance != delivery.
 * - POST {base}/checking_key exposes account + connected unofficial licences.
 *
 * Fails closed: invalid credential, disallowed host, or missing config never
 * reaches the network. Secrets never appear in logs.
 */
class WatzapProvider implements WhatsAppProviderInterface
{
    private const DEFAULT_BASE_URL = 'https://api.watzap.id/v1';

    private const DEFAULT_ALLOWED_HOSTS = ['api.watzap.id'];

    private const DEFAULT_TOTAL_PER_MINUTE = 25;

    private const DEFAULT_BULK_PER_MINUTE = 20;

    public function __construct(
        private readonly ?CommunicationCapacityService $capacity = null,
    ) {}

    public function code(): string
    {
        return 'watzap';
    }

    public function name(): string
    {
        return 'WatZap Legacy';
    }

    /**
     * Shared HTTP client: redirects are disabled so a 302 can never forward
     * api_key/number_key to a host outside the allowlist.
     */
    private function client(): PendingRequest
    {
        return Http::asJson()
            ->withOptions(['allow_redirects' => false])
            ->connectTimeout((int) config('services.watzap.connect_timeout', 5))
            ->timeout((int) config('services.watzap.timeout', 10));
    }

    public function sendMessage(string $deviceToken, string $target, string $message, bool $priority = false): SendMessageResult
    {
        $credential = WatzapCredential::fromJson($deviceToken);

        if ($credential === null) {
            return new SendMessageResult(false, 'error', null, 'credential_unavailable', outboundAttempted: false);
        }

        $baseUrl = $this->baseUrl();

        if ($baseUrl === null) {
            return new SendMessageResult(false, 'error', null, 'provider_not_configured', outboundAttempted: false);
        }

        $endpoint = $baseUrl.'/send_message';

        if (! $this->hostAllowed($endpoint)) {
            return new SendMessageResult(false, 'error', null, 'host_not_allowed', outboundAttempted: false);
        }

        if (trim($target) === '' || ! preg_match('/^\+?[1-9][0-9]{6,14}$/', trim($target))) {
            return new SendMessageResult(false, 'error', null, 'invalid_target', outboundAttempted: false);
        }

        if (trim($message) === '') {
            return new SendMessageResult(false, 'error', null, 'invalid_message', outboundAttempted: false);
        }

        // H03B-02: the single capacity claim for this logical attempt. The
        // budget is account-scoped and provider-independent, so switching
        // providers can never double-count or grant a second budget.
        $capacityReason = ($this->capacity ?? app(CommunicationCapacityService::class))->admit($priority);

        if ($capacityReason === CommunicationCapacityService::REASON_MINUTE_EXHAUSTED) {
            Log::warning('WatZap send blocked by internal rate limit.', [
                'phone_masked' => $this->maskPhone($target),
            ]);

            return new SendMessageResult(false, 'rejected', null, 'rate_limited', outboundAttempted: false);
        }

        if ($capacityReason !== null) {
            // Daily ceiling exhausted / unconfigured: zero HTTP, truthful reason.
            return new SendMessageResult(false, 'rejected', null, $capacityReason, outboundAttempted: false);
        }

        try {
            $response = $this->client()
                ->post($endpoint, [
                    'api_key' => $credential->apiKey,
                    'number_key' => $credential->numberKey,
                    'phone_no' => $target,
                    'message' => $message,
                ]);

            return WatzapResponseMapper::send($response->status(), $response->json());
        } catch (ConnectionException) {
            // The request may still have been delivered: ambiguous, never auto-retry.
            return new SendMessageResult(false, 'ambiguous', null, 'connection_timeout');
        } catch (Throwable $e) {
            Log::error('WatZap send failed unexpectedly.', [
                'phone_masked' => $this->maskPhone($target),
                'exception_class' => $e::class,
            ]);

            return new SendMessageResult(false, 'error', null, 'provider_error');
        }
    }

    public function validateConnection(string $deviceToken): ConnectionResult
    {
        $credential = WatzapCredential::fromJson($deviceToken);

        if ($credential === null) {
            return new ConnectionResult(false, false, null, 'credential_unavailable');
        }

        $baseUrl = $this->baseUrl();

        if ($baseUrl === null) {
            return new ConnectionResult(false, false, null, 'provider_not_configured');
        }

        $endpoint = $baseUrl.'/checking_key';

        if (! $this->hostAllowed($endpoint)) {
            return new ConnectionResult(false, false, null, 'host_not_allowed');
        }

        try {
            $response = $this->client()
                ->post($endpoint, ['api_key' => $credential->apiKey]);

            $mapped = WatzapResponseMapper::checkingKey($response->json());

            if ($mapped === null) {
                $status = $response->json('status');

                return new ConnectionResult(
                    false,
                    false,
                    null,
                    is_string($status) && $status !== '' && $status !== '200'
                        ? 'watzap_'.$status
                        : 'provider_response_invalid',
                );
            }

            if (! $mapped['valid'] || ! $mapped['has_unofficial']) {
                // No unofficial licence at all: the submitted number_key cannot
                // belong to any sender on this account. Fail closed.
                return new ConnectionResult(
                    $mapped['has_unofficial'],
                    false,
                    null,
                    $mapped['has_unofficial'] ? 'sender_disconnected' : 'sender_missing',
                );
            }

            // H02-1 exact sender binding: the sender is the one unofficial
            // licence whose number_key equals the submitted credential's
            // number_key. Never fall back to connected_numbers[0].
            $bound = array_values(array_filter(
                $mapped['connected_numbers'],
                static fn (array $l): bool => ($l['number_key'] ?? '') === $credential->numberKey,
            ));

            if (count($bound) > 1) {
                // Same number_key on multiple licences: the exact sender cannot
                // be proven, so sending could land on any of them. Fail closed.
                return new ConnectionResult(false, false, null, 'sender_binding_ambiguous');
            }

            if ($bound === []) {
                // Account authenticated but owns no licence with this number_key:
                // a credential/number_key mismatch, not a device outage.
                return new ConnectionResult(false, false, null, 'sender_key_mismatch');
            }

            $number = $bound[0];

            return new ConnectionResult(
                true,
                true,
                new DeviceProfile(
                    senderIdentifier: is_string($number['wa_number'] ?? null) ? $number['wa_number'] : null,
                    senderName: 'WatZap Legacy',
                    status: 'unofficial',
                    // Sanitized: no number_key/api_key may reach persisted metadata.
                    safeMetadata: [
                        'provider' => 'watzap',
                        'connected_numbers' => array_map(
                            static fn (array $l): array => [
                                'wa_number' => $l['wa_number'] ?? '',
                                'plan' => $l['plan'] ?? '',
                                'expires' => $l['expires'] ?? '',
                            ],
                            $mapped['connected_numbers'],
                        ),
                        'plan' => $mapped['plan'],
                    ],
                ),
                null,
            );
        } catch (ConnectionException) {
            return new ConnectionResult(false, false, null, 'connection_timeout');
        } catch (Throwable) {
            return new ConnectionResult(false, false, null, 'provider_response_invalid');
        }
    }

    public function getDeviceProfile(string $deviceToken): DeviceProfile
    {
        $result = $this->validateConnection($deviceToken);

        return $result->deviceProfile ?? new DeviceProfile(null, null, 'error', ['error_code' => $result->errorCode]);
    }

    private function baseUrl(): ?string
    {
        $raw = config('services.watzap.base_url', self::DEFAULT_BASE_URL);

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return rtrim($raw, '/');
    }

    private function hostAllowed(string $endpoint): bool
    {
        $allowed = (array) config('services.watzap.allowed_hosts', self::DEFAULT_ALLOWED_HOSTS);
        $host = (string) parse_url($endpoint, PHP_URL_HOST);

        return $host !== '' && in_array($host, $allowed, true);
    }

    /**
     * Mask a phone number for safe logging (no PII in logs).
     */
    private function maskPhone(string $phone): string
    {
        $clean = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($clean) <= 6) {
            return '****';
        }

        return substr($clean, 0, 4).'****'.substr($clean, -3);
    }
}
