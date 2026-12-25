<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use RuntimeException;

class NikManager
{
    /**
     * Normalize NIK by trimming and stripping non-numeric characters.
     * Validates that NIK contains exactly 16 numeric digits.
     *
     * @throws InvalidArgumentException
     */
    public static function normalize(string $nik): string
    {
        $normalized = preg_replace('/\D/', '', trim($nik));

        if (strlen($normalized) !== 16) {
            throw new InvalidArgumentException('NIK harus terdiri dari tepat 16 digit angka.');
        }

        return $normalized;
    }

    /**
     * Compute deterministic HMAC-SHA256 lookup hash using dedicated secret key.
     * Requires NIK_HMAC_KEY to be configured and distinct from APP_KEY.
     *
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public static function hash(string $nik): string
    {
        $normalized = self::normalize($nik);

        $key = config('ppdb.nik_hmac_key');
        if (empty($key) || ! is_string($key)) {
            throw new RuntimeException('Kunci rahasia NIK_HMAC_KEY belum dikonfigurasi. Harap tentukan pada berkas .env.');
        }

        $appKey = config('app.key');
        if (! empty($appKey) && $key === $appKey) {
            throw new RuntimeException('NIK_HMAC_KEY tidak boleh identik dengan APP_KEY. Gunakan kunci rahasia terpisah.');
        }

        $otpKey = config('ppdb.otp.hmac_key');
        if (! empty($otpKey) && $key === $otpKey) {
            throw new RuntimeException('NIK_HMAC_KEY tidak boleh identik dengan OTP_HMAC_KEY. Gunakan kunci rahasia terpisah.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }

    /**
     * Encrypt normalized NIK using Laravel Crypt (AES-256-CBC).
     *
     * @throws InvalidArgumentException
     */
    public static function encrypt(string $nik): string
    {
        $normalized = self::normalize($nik);

        return Crypt::encryptString($normalized);
    }

    /**
     * Decrypt encrypted NIK string.
     */
    public static function decrypt(string $encryptedNik): string
    {
        return Crypt::decryptString($encryptedNik);
    }

    /**
     * Mask NIK for privacy in user interfaces (e.g. 3573********0001).
     * Format: first 4 digits, 8 asterisks, last 4 digits.
     */
    public static function mask(string $nik): string
    {
        $clean = preg_replace('/\D/', '', $nik);

        if (strlen($clean) !== 16) {
            return '****************';
        }

        return substr($clean, 0, 4).'********'.substr($clean, 12, 4);
    }

    /**
     * Space a masked NIK in groups of four so it is easy to read on screen.
     */
    public static function readableMask(string $masked): string
    {
        return str_replace('*', '•', implode(' ', str_split($masked, 4)));
    }

    /**
     * Extract birth date from a 16-digit NIK.
     *
     * NIK encodes the birth date in digits 7-12 (1-indexed): DDMMYY.
     * For females, the day is offset by 40 (day = day - 40).
     * The year 2-digit value maps to 19yy if > 30, 20yy if <= 30.
     *
     * @return array{day: int, month: int, year: int}|null
     */
    public static function extractBirthDateFromNik(string $nik): ?array
    {
        $clean = preg_replace('/\D/', '', $nik);
        if (strlen($clean) !== 16) {
            return null;
        }

        $dayRaw = (int) substr($clean, 6, 2);
        $month = (int) substr($clean, 8, 2);
        $year2 = (int) substr($clean, 10, 2);

        // Female: day offset by 40
        $day = $dayRaw > 40 ? $dayRaw - 40 : $dayRaw;

        // Year disambiguation: PPDB cohort born ~2019-2020, so yy <= 30 → 20yy
        $year = $year2 <= 30 ? 2000 + $year2 : 1900 + $year2;

        if ($day < 1 || $day > 31 || $month < 1 || $month > 12) {
            return null;
        }

        return ['day' => $day, 'month' => $month, 'year' => $year];
    }

    /**
     * Generate an initial password using AUTH-03 format.
     *
     * Format: xxxxpwd[ddmmyyyy]xxxx (19 chars total)
     * - 4 random letters (A-Z, a-z) using random_int()
     * - Literal "pwd"
     * - Birth date: ddmmYYYY
     * - 4 random letters (A-Z, a-z)
     *
     * Birth date priority:
     * 1. Canonical birth_date from registration data (if provided)
     * 2. Birth date encoded in NIK
     * 3. Throws RuntimeException if neither is valid (no silent fallback)
     *
     * @param  string  $nik  Normalized 16-digit NIK
     * @param  ?string  $birthDate  Canonical birth date (Y-m-d format from applicant record)
     *
     * @throws RuntimeException If no valid birth date can be determined
     */
    public static function generateInitialPassword(string $nik, ?string $birthDate = null): string
    {
        $birthDatePart = self::resolveBirthDatePart($nik, $birthDate);

        $charset = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $charsetLen = strlen($charset);

        $prefix = '';
        for ($i = 0; $i < 4; $i++) {
            $prefix .= $charset[random_int(0, $charsetLen - 1)];
        }

        $suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $suffix .= $charset[random_int(0, $charsetLen - 1)];
        }

        return $prefix.'pwd'.$birthDatePart.$suffix;
    }

    /**
     * Resolve birth date to ddmmYYYY string for password generation.
     *
     * Priority: canonical birth_date > NIK-parsed date.
     * Throws if neither source yields a valid date.
     *
     * @throws RuntimeException If no valid birth date found
     */
    private static function resolveBirthDatePart(string $nik, ?string $birthDate): string
    {
        // Priority 1: Canonical birth_date from registration data
        if ($birthDate !== null) {
            try {
                $date = new \DateTime($birthDate);
                $day = $date->format('d');
                $month = $date->format('m');
                $year = $date->format('Y');

                return $day.$month.$year;
            } catch (\Throwable) {
                // Invalid date string — fall through to NIK parsing
            }
        }

        // Priority 2: Birth date encoded in NIK
        $birth = self::extractBirthDateFromNik($nik);

        if ($birth !== null) {
            $day = str_pad((string) $birth['day'], 2, '0', STR_PAD_LEFT);
            $month = str_pad((string) $birth['month'], 2, '0', STR_PAD_LEFT);
            $year = (string) $birth['year'];

            return $day.$month.$year;
        }

        // No valid birth date from any source — do NOT silently use a default
        throw new RuntimeException(
            'Tidak dapat menentukan tanggal lahir yang valid untuk pembuatan kata sandi. '
            .'Data tanggal lahir calon siswa tidak tersedia dan NIK tidak mengkodekan tanggal yang valid.'
        );
    }

    /**
     * Generate a deterministic password from a NIK's embedded birth date.
     *
     * Format: "password{dd}{monthNameIndonesian}{yyyy}"
     * Example: password20Maret2019
     *
     * Falls back to a random secure password if NIK does not encode a valid date.
     *
     * @deprecated Use generateInitialPassword() instead (AUTH-03 format).
     */
    public static function generatePasswordFromNik(string $nik): string
    {
        $birth = self::extractBirthDateFromNik($nik);

        if ($birth === null) {
            // Fallback: random secure password if NIK doesn't encode a valid date
            $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';

            return 'password'.substr(str_shuffle($chars), 0, 10);
        }

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $day = str_pad((string) $birth['day'], 2, '0', STR_PAD_LEFT);
        $monthName = $monthNames[$birth['month']] ?? 'Januari';
        $year = (string) $birth['year'];

        return 'password'.$day.$monthName.$year;
    }
}
