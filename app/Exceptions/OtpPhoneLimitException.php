<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class OtpPhoneLimitException extends RuntimeException
{
    public function __construct(int $waitSeconds)
    {
        $minutes = max(1, (int) ceil($waitSeconds / 60));
        parent::__construct("Nomor WhatsApp ini sudah mencapai batas permintaan OTP. Mohon tunggu {$minutes} menit sebelum meminta kode baru.");
    }
}
