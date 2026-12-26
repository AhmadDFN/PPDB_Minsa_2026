<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\LiveTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class LiveTestSeederGuardTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function blockedEnvironments(): array
    {
        return ['production' => ['production'], 'staging' => ['staging']];
    }

    #[DataProvider('blockedEnvironments')]
    public function test_seeder_refuses_to_run_outside_local_and_testing(string $environment): void
    {
        Storage::fake('ppdb_private');
        $this->app['env'] = $environment;

        try {
            (new LiveTestSeeder)->run();
            $this->fail('Seeder akun uji seharusnya menolak berjalan.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('local atau testing', $exception->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(0, User::query()->count());
    }
}
