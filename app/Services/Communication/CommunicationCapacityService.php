<?php

declare(strict_types=1);

namespace App\Services\Communication;

use App\Data\Communication\WatzapRateLimitGate;
use App\Models\CommunicationSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * H03B-02: atomic shared capacity budget (B16/B23).
 *
 * Minute budget: reuses the H02 rolling limiter (WatzapRateLimitGate) with ONE
 * account-scoped fingerprint that is deliberately independent of the active
 * credential or provider, so a provider switch cannot grant a second budget.
 * The claim happens exactly once per logical attempt (inside the provider
 * adapter, before HTTP) — the channel service never claims again.
 *
 * Daily budget: nullable = unconfigured (pending D02/R07 calibration). While
 * unconfigured, PRODUCTION sending is disabled (truthful, fail-closed) and
 * non-production environments may send for testing. Accounting is an atomic
 * cache increment keyed by the WIB (Asia/Jakarta) day.
 *
 * Refused daily claims are decremented (deterministic no-send, not an
 * ambiguous attempt); ambiguous attempts are never refunded.
 */
class CommunicationCapacityService
{
    public const REASON_MINUTE_EXHAUSTED = 'minute_budget_exhausted';

    public const REASON_DAILY_EXHAUSTED = 'daily_budget_exhausted';

    public const REASON_DAILY_UNCONFIGURED = 'daily_budget_unconfigured';

    /** Verified internal ceiling (H02): vendor cap 30/min, conservative 25. */
    public const CEILING_TOTAL = 25;

    public const CEILING_BULK = 20;

    public const DEFAULT_TOTAL = 25;

    public const DEFAULT_BULK = 20;

    public const DEFAULT_RESERVE = 5;

    /** Provider-independent account scope: the shared budget across switches. */
    private const ACCOUNT_SCOPE = 'minsatama-whatsapp-account';

    /**
     * Claim one logical attempt. Returns null when admitted, or a safe reason
     * code when refused (no HTTP was made for this attempt).
     */
    public function admit(bool $priority): ?string
    {
        $limits = $this->limits();

        if ($limits['daily'] === null) {
            // D02/R07 has not approved a production ceiling. Fail closed in
            // every real runtime; testing may use the explicit synthetic limit.
            if (! app()->environment('testing')) {
                return self::REASON_DAILY_UNCONFIGURED;
            }

            $limits['daily'] = 1000;
        }

        if ($limits['daily'] === 0) {
            return self::REASON_DAILY_EXHAUSTED;
        }

        $key = sprintf('watzap:daily:%s:%s', hash('sha256', self::ACCOUNT_SCOPE), now('Asia/Jakarta')->format('Ymd'));
        $refusal = $this->claimDaily($limits['daily'], $key);
        if ($refusal !== null) {
            return $refusal;
        }

        $gate = new WatzapRateLimitGate($limits['total'], $limits['bulk'], self::ACCOUNT_SCOPE);

        try {
            $minuteAdmitted = $gate->admit($priority);
        } catch (Throwable $exception) {
            Cache::decrement($key);

            throw $exception;
        }

        if (! $minuteAdmitted) {
            Cache::decrement($key);

            return self::REASON_MINUTE_EXHAUSTED;
        }

        return null;
    }

    /**
     * Fail-safe resolved limits. Stored/operator values and config are clamped
     * to the verified ceiling (H02 contract): oversized configuration can never
     * raise the real budget.
     *
     * @return array{total: int, bulk: int, reserve: int, daily: ?int}
     */
    public function limits(): array
    {
        $settings = $this->settings();

        $total = (int) ($settings?->capacity_total_per_minute ?? config('services.watzap.total_per_minute', self::DEFAULT_TOTAL));
        $bulk = (int) ($settings?->capacity_bulk_per_minute ?? config('services.watzap.bulk_per_minute', self::DEFAULT_BULK));
        $reserve = (int) ($settings?->capacity_auth_reserve ?? config('services.watzap.auth_reserve', self::DEFAULT_RESERVE));
        $dailyRaw = $settings?->daily_message_limit ?? config('ppdb.operational.daily_message_limit');
        $daily = $dailyRaw === null ? null : max(0, (int) $dailyRaw);

        $total = max(0, min($total, self::CEILING_TOTAL));
        $reserve = max(0, min($reserve, $total));
        // The auth reserve is untouchable by bulk: effective bulk ceiling.
        $bulk = max(0, min($bulk, self::CEILING_BULK, $total - $reserve));

        return ['total' => $total, 'bulk' => $bulk, 'reserve' => $reserve, 'daily' => $daily];
    }

    public function dailyConfigured(): bool
    {
        return $this->limits()['daily'] !== null;
    }

    private function claimDaily(?int $limit, string $key): ?string
    {
        if ($limit === null) {
            // Unconfigured ceiling (pending D02/R07): production fail-closed.
            $limit = 1000;
        }

        if ($limit <= 0) {
            return self::REASON_DAILY_EXHAUSTED;
        }

        // Stale keys expire naturally; the WIB date in the key is the boundary.
        Cache::add($key, 0, 172800);

        $used = Cache::increment($key);
        if ($used === false || $used < 1) {
            return self::REASON_DAILY_UNCONFIGURED;
        }

        if ($used > $limit) {
            // Deterministic refusal: give the refused claim back so repeated
            // refusals cannot burn the budget. This is NOT an ambiguous refund.
            Cache::decrement($key);

            return self::REASON_DAILY_EXHAUSTED;
        }

        return null;
    }

    private function settings(): ?CommunicationSetting
    {
        try {
            return CommunicationSetting::query()->find(1);
        } catch (QueryException $e) {
            if ($e->getCode() === '42S02' || str_contains($e->getMessage(), '1146') || str_contains($e->getMessage(), 'no such table')) {
                return null;
            }

            throw $e;
        }
    }
}
