<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Nothing was sent: the shared WhatsApp channel has no capacity right now. */
class OtpCapacityException extends RuntimeException
{
    public function __construct(public readonly int $waitSeconds)
    {
        parent::__construct("Kapasitas pengiriman OTP sedang penuh. Silakan coba lagi dalam {$waitSeconds} detik.");
    }
}
