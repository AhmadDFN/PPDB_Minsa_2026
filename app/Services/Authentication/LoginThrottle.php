<?php

declare(strict_types=1);

namespace App\Services\Authentication;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Failed-login budgets: per account+IP, per account across IPs, and per IP
 * across accounts. Identifiers are hashed so no NIK or email reaches the cache.
 */
class LoginThrottle
{
    private const ACCOUNT_IP = [5, 60];

    private const ACCOUNT = [20, 3600];

    private const IP = [30, 600];

    /** Seconds until another attempt is allowed, or null when not limited. */
    public function blockedFor(string $guard, string $identifier, string $ipAddress): ?int
    {
        $waits = [];
        foreach ($this->budgets($guard, $identifier, $ipAddress) as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $waits[] = RateLimiter::availableIn($key);
            }
        }

        return $waits === [] ? null : max($waits);
    }

    public function recordFailure(string $guard, string $identifier, string $ipAddress): void
    {
        foreach ($this->budgets($guard, $identifier, $ipAddress) as $key => [, $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    /** The IP budget is kept: one valid login must not reset guessing on other accounts. */
    public function clearAccount(string $guard, string $identifier, string $ipAddress): void
    {
        RateLimiter::clear($this->accountIpKey($guard, $identifier, $ipAddress));
        RateLimiter::clear($this->accountKey($guard, $identifier));
    }

    public function accountIpKey(string $guard, string $identifier, string $ipAddress): string
    {
        return "login:{$guard}:".$this->digest($identifier).'|'.$ipAddress;
    }

    /** @return array<string, array{int, int}> */
    private function budgets(string $guard, string $identifier, string $ipAddress): array
    {
        return [
            $this->accountIpKey($guard, $identifier, $ipAddress) => self::ACCOUNT_IP,
            $this->accountKey($guard, $identifier) => self::ACCOUNT,
            "login:{$guard}:ip:{$ipAddress}" => self::IP,
        ];
    }

    private function accountKey(string $guard, string $identifier): string
    {
        return "login:{$guard}:account:".$this->digest($identifier);
    }

    private function digest(string $identifier): string
    {
        return hash_hmac('sha256', $identifier, (string) config('app.key'));
    }
}
