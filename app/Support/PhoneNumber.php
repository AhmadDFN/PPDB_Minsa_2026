<?php

declare(strict_types=1);

namespace App\Support;

final class PhoneNumber
{
    /**
     * Canonical storage format for Indonesian mobile numbers: 08xxxxxxxxxx.
     */
    public static function canonical(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            return '0'.substr($digits, 2);
        }

        return str_starts_with($digits, '8') ? '0'.$digits : $digits;
    }

    /**
     * Same number grouped in fours for display: 0812 3456 7890.
     */
    public static function readable(?string $phone): string
    {
        return implode(' ', str_split(self::canonical((string) $phone), 4));
    }

    public static function same(?string $first, ?string $second): bool
    {
        return self::canonical((string) $first) === self::canonical((string) $second);
    }
}
