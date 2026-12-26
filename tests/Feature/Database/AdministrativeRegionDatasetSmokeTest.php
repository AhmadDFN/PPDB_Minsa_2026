<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Database\Seeders\AdministrativeRegionSeeder;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class AdministrativeRegionDatasetSmokeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('testing', app()->environment());

        // These tests own a private in-memory SQLite database, whatever the suite's default connection is.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', DB::connection('sqlite')->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME));

        $migration = require database_path('migrations/2026_11_26_140000_create_administrative_regions_table.php');
        $migration->up();
    }

    // Isolate the large reference dataset from memory accumulated by the full suite.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_existing_snapshot_imports_to_the_expected_row_count(): void
    {
        (new AdministrativeRegionSeeder)->run();

        $this->assertDatabaseCount('administrative_regions', 91599);
        $this->assertDatabaseHas('administrative_regions', [
            'code' => '3577',
            'parent_code' => '35',
            'level' => 2,
            'name' => 'Kota Madiun',
        ]);
    }
}
