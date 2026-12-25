<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Gate for any test that mutates a real MariaDB server.
 *
 * Availability of a server on port 3306 is NOT permission to touch it. Such a
 * server may be a development instance, another lab run, or a leftover with
 * unrelated databases. Three conditions must all hold before a test proceeds:
 *
 *  1. Explicit opt-in through the test's own env flag.
 *  2. The test database name is the dedicated one, never the application DB.
 *  3. The server identifies itself as the owned disposable lab: its live
 *
 *     @@datadir must be the directory named by PPDBM_LAB_DATADIR, and its
 *
 *     @@port must match DB_TEST_PORT.
 *
 * Anything else fails closed (or skips when the lab is simply absent).
 */
trait RequiresOwnedMariaDbLab
{
    private static function ownedLabSkipReason(): string
    {
        return 'Requires the owned disposable MariaDB lab (PPDBM_LAB_DATADIR); port reachability alone is not consent.';
    }

    /**
     * @return bool true when the caller may proceed; otherwise the test is already skipped
     */
    protected function requireOwnedMariaDbLab(string $optInEnv, string $expectedDatabase): bool
    {
        if (getenv($optInEnv) !== '1') {
            $this->markTestSkipped("MariaDB tests require {$optInEnv}=1.");

            return false;
        }

        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('Ekstensi pdo_mysql belum aktif di lingkungan PHP.');

            return false;
        }

        $configured = (string) config('database.connections.mysql_test.database');
        $application = (string) config('database.connections.mysql.database');

        // Fail closed: a misconfigured name is a refusal, not a skip.
        $this->assertSame($expectedDatabase, $configured, 'MariaDB tests must target the dedicated test database.');
        $this->assertNotSame($application, $configured, 'MariaDB tests must never target the application database.');
        $this->assertSame('', (string) config('database.connections.mysql_test.url'), 'A database URL must not override the isolated connection.');

        $lab = getenv('PPDBM_LAB_DATADIR');
        if ($lab === false || $lab === '' || ! is_dir($lab)) {
            $this->markTestSkipped(self::ownedLabSkipReason());

            return false;
        }

        config(['database.default' => 'mysql_test']);
        DB::purge('mysql_test');

        try {
            $identity = DB::selectOne('SELECT @@datadir AS datadir, @@port AS port, DATABASE() AS db');
        } catch (Throwable) {
            $this->markTestSkipped('Owned MariaDB lab is not reachable.');

            return false;
        }

        // Fail closed: identity mismatch means this is NOT our lab.
        $this->assertSame(
            realpath($lab),
            realpath((string) $identity->datadir),
            'Refusing to mutate a MariaDB server that is not the owned disposable lab.',
        );
        $this->assertSame($expectedDatabase, (string) $identity->db, 'Refusing to mutate an unexpected database.');
        $this->assertSame((string) getenv('DB_TEST_PORT'), (string) $identity->port, 'Refusing to mutate a server on an unexpected port.');

        return true;
    }
}
