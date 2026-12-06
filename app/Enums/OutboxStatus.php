<?php

declare(strict_types=1);

namespace App\Enums;

enum OutboxStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SENT = 'sent';
    case FAILED = 'failed';
    case UNKNOWN = 'unknown';

    public static function canRetry(): array
    {
        return [self::FAILED->value];
    }
}
