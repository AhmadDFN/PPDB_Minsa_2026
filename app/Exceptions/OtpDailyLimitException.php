<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Never waitlisted: a code sent after midnight would expire before it is read. */
class OtpDailyLimitException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Kuota pengiriman OTP hari ini sudah habis. Silakan coba lagi besok atau hubungi panitia di loket PTSP.');
    }
}
