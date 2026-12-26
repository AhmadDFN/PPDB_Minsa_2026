<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use PHPUnit\Framework\AssertionFailedError;
use Tests\Support\RequiresOwnedMariaDbLab;
use Tests\TestCase;

/**
 * The guard must never let port reachability alone activate database mutation.
 * These cases only inspect config and env; none connects to MariaDB.
 */
class MariaDbIsolationGuardTest extends TestCase
{
    use RequiresOwnedMariaDbLab;

    private const DATABASE = 'ppdb_minsatama_cc_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.mysql_test.database' => self::DATABASE,
            'database.connections.mysql_test.url' => '',
            'database.connections.mysql.database' => 'ppdb_application_database',
        ]);
    }

    /**
     * Run the guard and report whether it skipped, without letting PHPUnit end
     * the test. A bare markTestSkipped() would show as SKIPPED, which is not
     * evidence that the guard behaved correctly.
     */
    private function guardSkipReason(string $optIn): ?string
    {
        try {
            $this->requireOwnedMariaDbLab($optIn, self::DATABASE);
        } catch (\Throwable $e) {
            if (str_contains(get_class($e), 'Skipped')) {
                return $e->getMessage();
            }

            throw $e;
        }

        return null;
    }

    public function test_missing_opt_in_skips_even_when_a_server_is_reachable(): void
    {
        putenv('PPDBM_LAB_DATADIR');
        putenv('GUARD_TEST_OPTIN');

        $reason = $this->guardSkipReason('GUARD_TEST_OPTIN');
        $this->assertNotNull($reason, 'Guard must refuse without explicit opt-in.');
        $this->assertStringContainsString('GUARD_TEST_OPTIN', (string) $reason);
    }

    public function test_opt_in_without_lab_datadir_skips(): void
    {
        putenv('GUARD_TEST_OPTIN=1');
        putenv('PPDBM_LAB_DATADIR');

        $reason = $this->guardSkipReason('GUARD_TEST_OPTIN');
        $this->assertNotNull($reason, 'A reachable server alone must not authorize mutation.');
        $this->assertStringContainsString('PPDBM_LAB_DATADIR', (string) $reason);
    }

    public function test_opt_in_with_nonexistent_lab_datadir_skips(): void
    {
        putenv('GUARD_TEST_OPTIN=1');
        putenv('PPDBM_LAB_DATADIR='.sys_get_temp_dir().DIRECTORY_SEPARATOR.'no-such-lab-'.bin2hex(random_bytes(4)));

        $this->assertNotNull($this->guardSkipReason('GUARD_TEST_OPTIN'), 'A missing lab directory must not authorize mutation.');
    }

    public function test_unexpected_database_name_fails_closed(): void
    {
        config(['database.connections.mysql_test.database' => 'some_other_database']);
        putenv('GUARD_TEST_OPTIN=1');

        $this->expectException(AssertionFailedError::class);
        $this->requireOwnedMariaDbLab('GUARD_TEST_OPTIN', self::DATABASE);
    }

    public function test_application_database_is_refused(): void
    {
        config(['database.connections.mysql.database' => self::DATABASE]);
        putenv('GUARD_TEST_OPTIN=1');

        $this->expectException(AssertionFailedError::class);
        $this->requireOwnedMariaDbLab('GUARD_TEST_OPTIN', self::DATABASE);
    }

    public function test_url_override_is_refused(): void
    {
        config(['database.connections.mysql_test.url' => 'mysql://root@127.0.0.1/other']);
        putenv('GUARD_TEST_OPTIN=1');

        $this->expectException(AssertionFailedError::class);
        $this->requireOwnedMariaDbLab('GUARD_TEST_OPTIN', self::DATABASE);
    }

    protected function tearDown(): void
    {
        putenv('GUARD_TEST_OPTIN');
        putenv('PPDBM_LAB_DATADIR');
        parent::tearDown();
    }
}
