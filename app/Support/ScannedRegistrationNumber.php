<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The QR on a printed proof holds the verification link, not the bare number.
 * Interviewers scan it into the same field where the number is typed.
 */
final class ScannedRegistrationNumber
{
    public static function normalize(mixed $input): mixed
    {
        if (! is_string($input)) {
            return $input;
        }

        $input = trim($input);
        if (preg_match('~\Ahttps?://[^/\s]+/verifikasi/bukti-pendaftaran/[a-f0-9]{64}\?~i', $input) !== 1) {
            return $input;
        }

        parse_str((string) parse_url($input, PHP_URL_QUERY), $query);
        $number = $query['registration_number'] ?? null;

        return is_string($number) && preg_match('/\A[0-9]{1,12}\z/', $number) === 1 ? $number : $input;
    }
}
