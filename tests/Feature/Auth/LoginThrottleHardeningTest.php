<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\User;
use App\Services\Authentication\AdminAuthenticationService;
use App\Services\Authentication\NikAuthService;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginThrottleHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_throttle_key_never_contains_plain_nik(): void
    {
        $service = app(NikAuthService::class);

        $this->assertStringNotContainsString('3573010101190001', $service->throttleKey('3573010101190001', '10.0.0.1'));
        $this->assertStringNotContainsString('35730101', $service->throttleKey('35730101', '10.0.0.1'));
    }

    public function test_applicant_account_is_limited_across_changing_ips(): void
    {
        $nik = '3573010101190001';
        $this->applicant($nik);
        $service = app(NikAuthService::class);

        for ($i = 1; $i <= 20; $i++) {
            $this->assertSame('INVALID_CREDENTIALS', $service->authenticate($nik, 'salah', "10.0.1.{$i}")['code']);
        }

        $this->assertSame('RATE_LIMITED', $service->authenticate($nik, 'benar-123', '10.0.2.1')['code']);
    }

    public function test_one_ip_is_limited_across_many_niks(): void
    {
        $service = app(NikAuthService::class);

        for ($i = 1; $i <= 30; $i++) {
            $nik = sprintf('357301010119%04d', $i);
            $this->assertSame('INVALID_CREDENTIALS', $service->authenticate($nik, 'salah', '10.0.0.9')['code']);
        }

        $this->assertSame('RATE_LIMITED', $service->authenticate('3573010101199999', 'salah', '10.0.0.9')['code']);
        $this->assertSame('INVALID_CREDENTIALS', $service->authenticate('3573010101199999', 'salah', '10.0.0.10')['code']);
    }

    public function test_successful_logins_do_not_consume_the_shared_ip_budget(): void
    {
        $nik = '3573010101190001';
        $this->applicant($nik);
        $service = app(NikAuthService::class);

        for ($i = 1; $i <= 35; $i++) {
            $this->assertSame('SUCCESS', $service->authenticate($nik, 'benar-123', '10.0.0.9')['code']);
        }
    }

    public function test_admin_account_is_limited_across_changing_ips(): void
    {
        $service = app(AdminAuthenticationService::class);

        for ($i = 1; $i <= 20; $i++) {
            $this->assertSame('INVALID_CREDENTIALS', $service->authenticate('admin@example.test', 'salah', "10.0.1.{$i}")['code']);
        }

        $this->assertSame('RATE_LIMITED', $service->authenticate('ADMIN@example.test ', 'salah', '10.0.2.1')['code']);
    }

    public function test_one_ip_is_limited_across_many_admin_emails(): void
    {
        $service = app(AdminAuthenticationService::class);

        for ($i = 1; $i <= 30; $i++) {
            $this->assertSame('INVALID_CREDENTIALS', $service->authenticate("admin{$i}@example.test", 'salah', '10.0.0.9')['code']);
        }

        $this->assertSame('RATE_LIMITED', $service->authenticate('admin99@example.test', 'salah', '10.0.0.9')['code']);
    }

    private function applicant(string $nik): User
    {
        return User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
            'password' => Hash::make('benar-123'),
        ]);
    }
}
