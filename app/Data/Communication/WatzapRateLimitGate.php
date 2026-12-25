<?php

declare(strict_types=1);

namespace App\Data\Communication;

use Illuminate\Support\Facades\Cache;

/**
 * Shared account admission budget. Each atomic slot expires independently
 * after 60 seconds; calendar boundaries do not reset capacity.
 * Vendor quota scope remains unconfirmed. Internal ceilings are conservative.
 */
final class WatzapRateLimitGate
{
    private const WINDOW_SECONDS = 60;

    private const INTERNAL_TOTAL_MAX = 25;

    private const INTERNAL_BULK_MAX = 20;

    private readonly string $fingerprint;

    private readonly int $totalPerMinute;

    private readonly int $bulkPerMinute;

    public function __construct(
        int $totalPerMinute,
        int $bulkPerMinute,
        ?string $credentialFingerprint = null,
    ) {
        $this->totalPerMinute = max(0, min($totalPerMinute, self::INTERNAL_TOTAL_MAX));
        $this->bulkPerMinute = max(0, min($bulkPerMinute, self::INTERNAL_BULK_MAX, $this->totalPerMinute));
        $this->fingerprint = hash('sha256', $credentialFingerprint ?? 'default');
    }

    public function admit(bool $priority): bool
    {
        if (! $priority && ! $this->claim('bulk', $this->bulkPerMinute)) {
            return false;
        }

        // Retain a bulk claim if total admission fails. This is conservative:
        // it expires naturally and cannot delete another worker's renewed slot.
        return $this->claim('total', $this->totalPerMinute);
    }

    private function claim(string $pool, int $max): bool
    {
        for ($slot = 1; $slot <= $max; $slot++) {
            $key = sprintf('watzap:rate:%s:%s:%d', $this->fingerprint, $pool, $slot);
            if (Cache::add($key, true, self::WINDOW_SECONDS)) {
                return true;
            }
        }

        return false;
    }
}
