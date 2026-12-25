<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\AdminConfigurationAuditLog;
use App\Models\AnnualConfigPublication;
use App\Models\User;
use App\Services\Configuration\AnnualConfigurationService;
use App\Services\Configuration\AnnualPublicationService;
use Database\Seeders\MasterOptionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MySqlAnnualPublicationConcurrencyTest extends TestCase
{
    public function test_two_publishers_with_same_expected_slot_version_cannot_both_stage(): void
    {
        if (getenv('ANNUAL_PUBLICATION_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Requires the isolated MariaDB publication race runner.');
        }
        $connection = config('database.connections.mysql_test');
        $owned = getenv('PPDBM_LAB_DATADIR');
        $this->assertTrue(app()->environment('testing') && is_string($owned) && is_dir($owned)
            && ! file_exists(base_path('.env')) && ! file_exists(base_path('.env.testing'))
            && ! file_exists(base_path('bootstrap/cache/config.php'))
            && $connection['host'] === '127.0.0.1'
            && (int) $connection['port'] !== 3306
            && (string) $connection['port'] === getenv('DB_TEST_PORT')
            && $connection['database'] === 'ppdb_minsatama_cc_concurrency_test'
            && $connection['username'] === 'release_probe', 'Refusing to use an unverified database.');
        config(['database.default' => 'mysql_test']);
        DB::purge('mysql_test');
        $server = DB::selectOne('select @@datadir as datadir, @@port as port, database() as db');
        $this->assertSame(realpath($owned), realpath($server->datadir));
        $this->assertSame((int) $connection['port'], (int) $server->port);
        $this->assertSame($connection['database'], $server->db);

        $this->seed([RoleAndPermissionSeeder::class, MasterOptionSeeder::class]);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('superadmin');
        $annual = app(AnnualConfigurationService::class);
        $first = $annual->create($actor, '2027/2028', 'Synthetic A', 'SA');
        $second = $annual->create($actor, '2028/2029', 'Synthetic B', 'SB');
        $revisions = [$annual->seal($actor, $first->id, 1), $annual->seal($actor, $second->id, 1)];

        // Each round uses fresh windows, so neither worker can be a no-op.
        for ($round = 1; $round <= 6; $round++) {
            $slot = DB::table('annual_publication_slots')->where('slot', 'public')->first();
            $history = AnnualConfigPublication::count();
            $audit = AdminConfigurationAuditLog::where('action', 'publication_candidate_staged')->count();
            $targets = $round % 2 === 0 ? [$revisions[0], $revisions[1]] : [$revisions[0], $revisions[0]];
            $dir = storage_path('framework/annual-race-'.bin2hex(random_bytes(8)));
            mkdir($dir);
            $workers = [];
            try {
                foreach ($targets as $index => $revision) {
                    $year = $revision->id === $revisions[0]->id ? '2027' : '2028';
                    $windows = [
                        sprintf('%s-06-01 08:00:%02d', $year, $round),
                        $year.'-06-03 08:00:00', $year.'-06-04 08:00:00', $year.'-06-10 16:00:00',
                    ];
                    $payload = [$actor->id, $revision->id, (int) $slot->version, $windows, $dir, $index];
                    $process = new Process([PHP_BINARY, '-r', $this->workerScript(), '--', json_encode($payload, JSON_THROW_ON_ERROR)], base_path());
                    $process->setEnv([
                        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql_test',
                        'DB_TEST_URL' => '', 'DB_TEST_HOST' => '127.0.0.1',
                        'DB_TEST_PORT' => (string) $connection['port'], 'DB_TEST_DATABASE' => $connection['database'],
                        'DB_TEST_USERNAME' => $connection['username'], 'DB_TEST_PASSWORD' => $connection['password'],
                        'DB_TEST_SOCKET' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
                    ]);
                    $process->setTimeout(30);
                    $process->start();
                    $workers[] = $process;
                }

                $deadline = microtime(true) + 15;
                while (count(glob($dir.'/ready-*') ?: []) < 2 && microtime(true) < $deadline) {
                    usleep(20000);
                }
                $this->assertCount(2, glob($dir.'/ready-*') ?: [], 'Both workers must reach the release barrier.');
                touch($dir.'/release');
                $results = [];
                foreach ($workers as $worker) {
                    $worker->wait();
                    $this->assertSame(0, $worker->getExitCode(), 'Worker process failed.');
                    $results[] = json_decode(trim($worker->getOutput()), true, flags: JSON_THROW_ON_ERROR);
                }
                $outcomes = array_column($results, 'outcome');
                sort($outcomes);
                $this->assertSame(['staged', 'stale'], $outcomes, 'Expected one committed stage and one stale rejection.');
                $after = DB::table('annual_publication_slots')->where('slot', 'public')->first();
                $winner = collect($results)->firstWhere('outcome', 'staged');
                $this->assertSame((int) $slot->version + 1, (int) $after->version);
                $this->assertSame($winner['id'], (int) $after->publication_id);
                $this->assertSame($history + 1, AnnualConfigPublication::count());
                $this->assertSame($audit + 1, AdminConfigurationAuditLog::where('action', 'publication_candidate_staged')->count());
                $candidate = app(AnnualPublicationService::class)->currentCandidate();
                $this->assertSame($winner['revision_id'] === $revisions[0]->id ? '2027/2028' : '2028/2029', $candidate['academic_year']);
                $this->assertArrayNotHasKey('prestasi_start', $candidate);
            } finally {
                foreach ($workers as $worker) {
                    if ($worker->isRunning()) {
                        $worker->stop(1);
                    }
                }
                foreach (glob($dir.'/*') ?: [] as $path) {
                    unlink($path);
                }
                rmdir($dir);
            }
        }
    }

    private function workerScript(): string
    {
        return <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $owned = getenv('PPDBM_LAB_DATADIR');
    if (!app()->environment('testing') || getenv('ANNUAL_PUBLICATION_MYSQL_CONCURRENCY') !== '1'
        || config('database.default') !== 'mysql_test' || !is_string($owned) || !is_dir($owned)) {
        exit(3);
    }
    $server = Illuminate\Support\Facades\DB::selectOne('select @@datadir as datadir, @@port as port, database() as db');
    if (realpath($server->datadir) !== realpath($owned) || (string)$server->port !== getenv('DB_TEST_PORT')
        || $server->db !== 'ppdb_minsatama_cc_concurrency_test') exit(4);
    [$actor, $revision, $version, $windows, $dir, $index] = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
    file_put_contents($dir.'/ready-'.$index, 'ready');
    $deadline = microtime(true) + 20;
    while (!file_exists($dir.'/release')) {
        if (microtime(true) >= $deadline) exit(5);
        usleep(20000);
    }
    $result = app(App\Services\Configuration\AnnualPublicationService::class)->stage(
        App\Models\User::findOrFail($actor), $revision, $version, true, ...$windows
    );
    echo json_encode(['outcome' => 'staged', 'id' => $result->id, 'revision_id' => $revision], JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $error) {
    echo json_encode(['outcome' => $error->getMessage() === 'Kandidat publikasi sudah berubah. Buka ulang konfigurasi.' ? 'stale' : 'invalid'], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    echo json_encode(['outcome' => 'error', 'type' => get_class($error), 'code' => (string)$error->getCode()], JSON_THROW_ON_ERROR);
}
PHP;
    }
}
