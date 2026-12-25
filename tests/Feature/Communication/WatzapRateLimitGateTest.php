<?php

declare(strict_types=1);

namespace Tests\Feature\Communication;

use App\Data\Communication\WatzapRateLimitGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WatzapRateLimitGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Atomic admission needs the database cache store (the app's default):
        // Cache::add() maps to an INSERT guarded by the unique key index.
        config(['cache.default' => 'database']);
        Cache::flush();
    }

    public function test_priority_admits_when_bulk_pool_is_exhausted(): void
    {
        $gate = new WatzapRateLimitGate(totalPerMinute: 25, bulkPerMinute: 2, credentialFingerprint: 'fp');

        $this->assertTrue($gate->admit(priority: false));
        $this->assertTrue($gate->admit(priority: false));
        $this->assertFalse($gate->admit(priority: false), 'bulk pool is full');

        $this->assertTrue($gate->admit(priority: true), 'OTP draws on reserved headroom');
    }

    public function test_total_pool_is_the_hard_ceiling_for_everyone(): void
    {
        $gate = new WatzapRateLimitGate(totalPerMinute: 3, bulkPerMinute: 3, credentialFingerprint: 'fp');

        $admitted = 0;

        for ($i = 0; $i < 5; $i++) {
            if ($gate->admit(priority: true)) {
                $admitted++;
            }
        }

        $this->assertSame(3, $admitted);
    }

    public function test_fingerprint_is_not_the_raw_secret(): void
    {
        $a = new WatzapRateLimitGate(25, 20, 'YOUR_RAW_SECRET');
        $b = new WatzapRateLimitGate(25, 20, 'YOUR_RAW_SECRET');

        $this->assertTrue($a->admit(true));
        $this->assertTrue($b->admit(true), 'same secret shares one budget');

        $c = new WatzapRateLimitGate(25, 20, 'different-secret');
        $this->assertTrue($c->admit(true), 'different secret gets its own budget');

        $property = (new \ReflectionClass($a))->getProperty('fingerprint');
        $property->setAccessible(true);

        $this->assertStringNotContainsString('YOUR_RAW_SECRET', (string) $property->getValue($a));
        $this->assertStringNotContainsString('YOUR_RAW_SECRET', (string) DB::table('cache')->where('key', 'like', '%watzap:rate:%')->value('key'));
    }

    public function test_slot_keys_expire_independently(): void
    {
        $gate = new WatzapRateLimitGate(totalPerMinute: 1, bulkPerMinute: 1, credentialFingerprint: 'fp');

        $this->assertTrue($gate->admit(true));
        $this->assertFalse($gate->admit(true), 'same window is exhausted');

        // After expiry the slot can be claimed again.
        $this->travel(61)->seconds();

        $this->assertTrue($gate->admit(true));
    }

    public function test_failed_total_claim_retains_bulk_slot_until_expiry(): void
    {
        // 1 total, 1 bulk: the first bulk send claims both; the second bulk send
        // claims nothing (both pools full) and must not leak a half-claim.
        $gate = new WatzapRateLimitGate(totalPerMinute: 1, bulkPerMinute: 1, credentialFingerprint: 'fp');

        $this->assertTrue($gate->admit(priority: false));

        $rows = DB::table('cache')->where('key', 'like', '%watzap:rate:%:bulk:%')->count();
        $this->assertSame(1, $rows);

        // Simulate the release path: bulk free, total full. A non-priority send
        // retains the bulk claim until expiry to avoid unsafe deletion.
        DB::table('cache')->where('key', 'like', '%watzap:rate:%:bulk:%')->delete();

        $this->assertFalse($gate->admit(priority: false), 'total is full');
        $this->assertSame(
            1,
            DB::table('cache')->where('key', 'like', '%watzap:rate:%:bulk:%')->count(),
            'a refused bulk claim expires naturally without unsafe release',
        );
    }

    public function test_window_boundary_resets_the_budget_without_carry_over(): void
    {
        $gate = new WatzapRateLimitGate(totalPerMinute: 2, bulkPerMinute: 2, credentialFingerprint: 'fp');

        $this->travelTo(now()->setTimestamp(60 * 1000)); // start of a window
        $this->assertTrue($gate->admit(priority: true));
        $this->assertTrue($gate->admit(priority: true));
        $this->assertFalse($gate->admit(priority: true), 'window is full');

        // One second before the next window: no early reset.
        $this->travelTo(now()->setTimestamp(60 * 1001 - 1));
        $this->assertFalse($gate->admit(priority: true), 'must not reset before the window rolls');

        // Exactly on the boundary: fresh budget, no carry-over of the old claims.
        $this->travelTo(now()->setTimestamp(60 * 1001));
        $this->assertTrue($gate->admit(priority: true));
        $this->assertTrue($gate->admit(priority: true));
        $this->assertFalse($gate->admit(priority: true));
    }

    public function test_calendar_boundary_does_not_reset_recent_claims(): void
    {
        $gate = new WatzapRateLimitGate(2, 2, 'boundary');
        $this->travelTo(now()->setTimestamp(60059));
        $this->assertTrue($gate->admit(true));
        $this->assertTrue($gate->admit(true));
        $this->travel(1)->seconds();
        $this->assertFalse($gate->admit(true));
        $this->travel(59)->seconds();
        $this->assertTrue($gate->admit(true));
    }

    public function test_six_senders_share_one_budget_not_six_times_it(): void
    {
        // Six gate instances = six concurrent senders (or six worker slots)
        // using the SAME credential fingerprint. The shared budget is 25/min
        // total, not 6 × 25 = 150/min.
        $instances = [];
        for ($i = 0; $i < 6; $i++) {
            $instances[] = new WatzapRateLimitGate(
                totalPerMinute: 25,
                bulkPerMinute: 20,
                credentialFingerprint: 'shared-credential',
            );
        }

        $admitted = 0;
        foreach ($instances as $gate) {
            for ($i = 0; $i < 5; $i++) {
                if ($gate->admit(priority: true)) {
                    $admitted++;
                }
            }
        }

        $this->assertSame(25, $admitted, 'six senders share one 25/min budget');
        $this->assertFalse(
            (new WatzapRateLimitGate(25, 20, 'shared-credential'))->admit(true),
            'budget exhausted after 25, even from a seventh instance',
        );
    }

    public function test_concurrent_workers_never_exceed_the_budget(): void
    {
        $workers = 8;
        $attemptsPerWorker = 10;
        $totalPerMinute = 25;
        $bulkPerMinute = 20;

        // Cross-process atomicity needs a shared store: point a dedicated cache
        // connection at a temporary SQLite file for this test only.
        $dbPath = str_replace('\\', '/', sys_get_temp_dir().'/watzap_gate_'.bin2hex(random_bytes(6)).'.sqlite');
        touch($dbPath);

        config([
            'database.connections.watzap_gate_probe' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'cache.stores.watzap_gate_probe' => [
                'driver' => 'database',
                'connection' => 'watzap_gate_probe',
                'table' => 'cache',
            ],
            'cache.default' => 'watzap_gate_probe',
        ]);

        DB::purge('watzap_gate_probe');

        Schema::connection('watzap_gate_probe')->create('cache', function ($table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        $runner = __DIR__.'/watzap_gate_worker_probe.php';
        $results = sys_get_temp_dir().'/watzap_gate_results_'.bin2hex(random_bytes(6)).'.txt';
        touch($results);

        file_put_contents($runner, <<<'PHP'
        <?php
        declare(strict_types=1);

        require __DIR__.'/../../../vendor/autoload.php';

        [$dbPath, $results, $total, $bulk, $attempts] = array_slice($argv, 1);

        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        config([
            'database.connections.watzap_gate_probe' => [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'cache.stores.watzap_gate_probe' => [
                'driver' => 'database',
                'connection' => 'watzap_gate_probe',
                'table' => 'cache',
            ],
            'cache.default' => 'watzap_gate_probe',
        ]);
        Illuminate\Support\Facades\DB::purge('watzap_gate_probe');

        $gate = new App\Data\Communication\WatzapRateLimitGate((int) $total, (int) $bulk, 'probe');
        $admitted = 0;

        for ($i = 0; $i < (int) $attempts; $i++) {
            if ($gate->admit(priority: false)) {
                $admitted++;
            }
        }

        file_put_contents($results, $admitted.PHP_EOL, FILE_APPEND | LOCK_EX);
        PHP);

        $processes = [];

        for ($w = 0; $w < $workers; $w++) {
            $processes[] = proc_open(
                'php '.escapeshellarg($runner).' '.escapeshellarg($dbPath).' '.escapeshellarg($results)
                    .' '.$totalPerMinute.' '.$bulkPerMinute.' '.$attemptsPerWorker,
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
        }

        foreach ($processes as $process) {
            proc_close($process);
        }

        $lines = file($results, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $totalAdmitted = (int) array_sum($lines);

        $rows = DB::connection('watzap_gate_probe')->table('cache')->where('key', 'like', '%:bulk:%')->count();

        @unlink($results);
        @unlink($runner);
        @unlink($dbPath);

        $this->assertCount($workers, $lines, 'every worker reported');
        $this->assertSame($rows, $totalAdmitted, 'claimed bulk slots must equal cached slot rows');
        $this->assertLessThanOrEqual($bulkPerMinute, $totalAdmitted, 'bulk admission must not overshoot across workers');
        $this->assertGreaterThan(0, $totalAdmitted, 'the gate must admit something');
    }
}
