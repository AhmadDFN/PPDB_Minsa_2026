<?php

declare(strict_types=1);

namespace App\Data\Communication;

/**
 * WatZap Legacy credential: api_key (account) + number_key (sender licence).
 *
 * Stored as one encrypted JSON string in the existing credential column.
 * Parsing fails closed: anything unexpected yields null, never a partial credential.
 */
final readonly class WatzapCredential
{
    private const FORBIDDEN_NUMBER_KEY = 'ALL';

    public function __construct(
        public string $apiKey,
        public string $numberKey,
    ) {}

    public static function fromJson(?string $json): ?self
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $data = json_decode($json, true);

        if (! is_array($data)) {
            return null;
        }

        $apiKey = $data['api_key'] ?? null;
        $numberKey = $data['number_key'] ?? null;

        if (! is_string($apiKey) || ! is_string($numberKey)) {
            return null;
        }

        if (trim($apiKey) === '' || trim($numberKey) === '') {
            return null;
        }

        // 'ALL' would spread sends across arbitrary numbers: never allowed.
        if (strtoupper(trim($numberKey)) === self::FORBIDDEN_NUMBER_KEY) {
            return null;
        }

        return new self($apiKey, $numberKey);
    }

    public static function toPlaintext(string $apiKey, string $numberKey): string
    {
        return json_encode(['api_key' => $apiKey, 'number_key' => $numberKey], JSON_THROW_ON_ERROR);
    }

    /**
     * Credential as the stored JSON shape (used when validating and persisting).
     */
    public function toJson(): string
    {
        return self::toPlaintext($this->apiKey, $this->numberKey);
    }

    /** Account-wide budget identity, independent of the selected sender. */
    public function accountFingerprint(): string
    {
        return hash('sha256', $this->apiKey);
    }

    /** Sender-specific identity, not the shared rate-limit scope. */
    public function fingerprint(): string
    {
        return substr(hash('sha256', $this->apiKey.'|'.$this->numberKey), 0, 32);
    }
}
