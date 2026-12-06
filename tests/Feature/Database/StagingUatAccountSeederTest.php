<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\StagingUatAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class StagingUatAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    private function setEnv(string $key, string $value): void
    {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    private function clearEnv(string $key): void
    {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }

    private function setValidTarget(): void
    {
        config(['app.url' => 'https://ahmaddanyfn.biz.id']);
        config(['database.connections.sqlite.database' => ':memory:']);
        $this->setEnv('STAGING_UAT_DOMAIN', 'ahmaddanyfn.biz.id');
        $this->setEnv('STAGING_UAT_DATABASE', ':memory:');
    }

    protected function tearDown(): void
    {
        foreach (['STAGING_UAT_ACCOUNTS', 'STAGING_UAT_PASSWORD', 'STAGING_UAT_DOMAIN', 'STAGING_UAT_DATABASE', 'APP_URL'] as $key) {
            $this->clearEnv($key);
        }

        parent::tearDown();
    }

    public function test_creates_seven_staff_accounts_with_expected_roles_when_enabled(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->setValidTarget();
        $this->setEnv('STAGING_UAT_ACCOUNTS', 'true');
        $this->setEnv('STAGING_UAT_PASSWORD', 'test-only-staging-password');

        (new StagingUatAccountSeeder)->run();

        $expected = [
            'superadmin@min1kotamadiun.sch.id' => 'superadmin',
            'admin1@min1kotamadiun.sch.id' => 'admin_ppdb',
            'admin2@min1kotamadiun.sch.id' => 'admin_ppdb',
            'admin3@min1kotamadiun.sch.id' => 'admin_ppdb',
            'pewawancara1@min1kotamadiun.sch.id' => 'interviewer_stage_1',
            'pewawancara2@min1kotamadiun.sch.id' => 'interviewer_stage_2',
            'pewawancara3@min1kotamadiun.sch.id' => 'interviewer_stage_3',
        ];

        $this->assertSame(7, User::where('account_type', 'admin')->count());

        foreach ($expected as $email => $role) {
            $user = User::where('email', $email)->first();
            $this->assertNotNull($user, "Akun {$email} tidak dibuat.");
            $this->assertTrue($user->hasRole($role), "Akun {$email} tidak memiliki role {$role}.");
        }
    }

    public function test_is_idempotent_and_does_not_duplicate_accounts(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->setValidTarget();
        $this->setEnv('STAGING_UAT_ACCOUNTS', 'true');
        $this->setEnv('STAGING_UAT_PASSWORD', 'test-only-staging-password');

        (new StagingUatAccountSeeder)->run();
        (new StagingUatAccountSeeder)->run();

        $this->assertSame(7, User::where('account_type', 'admin')->count());
    }

    public function test_does_nothing_when_flag_disabled(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->clearEnv('STAGING_UAT_ACCOUNTS');

        (new StagingUatAccountSeeder)->run();

        $this->assertSame(0, User::where('account_type', 'admin')->count());
    }

    public function test_refuses_to_run_for_non_staging_domain_or_database(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->setValidTarget();
        config(['app.url' => 'https://official-school.example']);
        $this->setEnv('STAGING_UAT_ACCOUNTS', 'true');
        $this->setEnv('STAGING_UAT_PASSWORD', 'test-only-staging-password');

        $this->expectException(RuntimeException::class);

        (new StagingUatAccountSeeder)->run();
    }

    public function test_refuses_to_run_when_database_does_not_match_staging_target(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->setValidTarget();
        $this->setEnv('STAGING_UAT_ACCOUNTS', 'true');
        $this->setEnv('STAGING_UAT_PASSWORD', 'test-only-staging-password');
        $this->setEnv('STAGING_UAT_DATABASE', 'unrelated_database');

        $this->expectException(RuntimeException::class);

        (new StagingUatAccountSeeder)->run();
    }

    public function test_requires_password_when_enabled(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->setEnv('STAGING_UAT_ACCOUNTS', 'true');
        $this->clearEnv('STAGING_UAT_PASSWORD');

        $this->expectException(RuntimeException::class);

        (new StagingUatAccountSeeder)->run();
    }
}
