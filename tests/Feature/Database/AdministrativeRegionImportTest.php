<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Support\Regions\AdministrativeRegionImporter;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class AdministrativeRegionImportTest extends TestCase
{
    private string $directory;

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

        $this->directory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'ppdbm-region-import-'.bin2hex(random_bytes(8));
        if (! mkdir($this->directory, 0700, true)) {
            throw new RuntimeException('Unable to create synthetic region fixture directory.');
        }

        Schema::create('administrative_regions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('parent_code', 10)->nullable();
            $table->unsignedTinyInteger('level');
            $table->string('name', 100);
            $table->timestamps();
            $table->foreign('parent_code')->references('code')->on('administrative_regions')->restrictOnDelete();
        });

        $this->writeDataset();
    }

    protected function tearDown(): void
    {
        if (isset($this->directory) && is_dir($this->directory)) {
            foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function test_rejects_invalid_header_before_any_database_writes(): void
    {
        $this->writeDataset([
            'villages.csv' => "id,wrong_parent,name\n1234560001,123456,Desa Sintetis\n",
        ]);
        $writes = [];
        DB::listen(static function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertSame([], $writes);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_malformed_csv_records_without_writing_regions(): void
    {
        $this->writeDataset([
            'villages.csv' => "id,district_id,name\n1234560001,123456,\"unclosed\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_invalid_utf8_without_writing_regions(): void
    {
        $this->writeDataset([
            'villages.csv' => "id,district_id,name\n1234560001,123456,\xC3\x28\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_duplicate_codes_without_writing_regions(): void
    {
        $this->writeDataset([
            'provinces.csv' => "id,name\n12,Provinsi Sintetis\n12,Duplikat Sintetis\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_rows_with_missing_columns_without_writing_regions(): void
    {
        $this->writeDataset([
            'villages.csv' => "id,district_id,name\n1234560001,123456\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_codes_with_unexpected_length_without_writing_regions(): void
    {
        $this->writeDataset([
            'provinces.csv' => "id,name\n123,Provinsi Sintetis\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_names_longer_than_the_database_column_without_writing_regions(): void
    {
        $this->writeDataset([
            'villages.csv' => "id,district_id,name\n1234560001,123456,".str_repeat('a', 101)."\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_orphan_parent_without_writing_regions(): void
    {
        $this->writeDataset([
            'regencies.csv' => "id,province_id,name\n1234,99,Kabupaten Sintetis\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rejects_parent_prefix_mismatch_without_writing_regions(): void
    {
        $this->writeDataset([
            'regencies.csv' => "id,province_id,name\n2234,12,Kabupaten Sintetis\n",
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_rolls_back_all_inserted_levels_when_a_child_insert_fails(): void
    {
        DB::unprepared("CREATE TRIGGER reject_village_insert BEFORE INSERT ON administrative_regions WHEN NEW.level = 4 BEGIN SELECT RAISE(ABORT, 'synthetic rejected village'); END");

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(QueryException::class, $exception);
        $this->assertDatabaseCount('administrative_regions', 0);
    }

    public function test_identical_rerun_preserves_existing_ids_and_timestamps(): void
    {
        $this->importer()->import();
        DB::table('administrative_regions')->where('code', '12')->update([
            'created_at' => '2001-02-03 04:05:06',
            'updated_at' => '2002-03-04 05:06:07',
        ]);
        $before = $this->regionIdentitySnapshot();

        $this->importer()->import();

        $this->assertSame($before, $this->regionIdentitySnapshot());
        $this->assertDatabaseCount('administrative_regions', 4);
    }

    public function test_rejects_conflicting_existing_name_without_overwriting_or_importing(): void
    {
        DB::table('administrative_regions')->insert([
            'code' => '12',
            'parent_code' => null,
            'level' => 1,
            'name' => 'Nama Historis',
            'created_at' => '2001-02-03 04:05:06',
            'updated_at' => '2002-03-04 05:06:07',
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseHas('administrative_regions', [
            'code' => '12',
            'level' => 1,
            'name' => 'Nama Historis',
            'created_at' => '2001-02-03 04:05:06',
            'updated_at' => '2002-03-04 05:06:07',
        ]);
        $this->assertDatabaseCount('administrative_regions', 1);
    }

    public function test_rejects_conflicting_existing_parent_without_reparenting_or_partial_import(): void
    {
        DB::table('administrative_regions')->insert([
            ['code' => '12', 'parent_code' => null, 'level' => 1, 'name' => 'Provinsi Sintetis', 'created_at' => '2001-01-01', 'updated_at' => '2001-01-01'],
            ['code' => '99', 'parent_code' => null, 'level' => 1, 'name' => 'Provinsi Lama', 'created_at' => '2001-01-01', 'updated_at' => '2001-01-01'],
            ['code' => '1234', 'parent_code' => '99', 'level' => 2, 'name' => 'Kabupaten Sintetis', 'created_at' => '2001-01-01', 'updated_at' => '2001-01-01'],
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseHas('administrative_regions', [
            'code' => '1234',
            'parent_code' => '99',
            'level' => 2,
            'name' => 'Kabupaten Sintetis',
        ]);
        $this->assertDatabaseCount('administrative_regions', 3);
    }

    public function test_rejects_conflicting_existing_level_without_overwriting(): void
    {
        DB::table('administrative_regions')->insert([
            'code' => '12',
            'parent_code' => null,
            'level' => 2,
            'name' => 'Provinsi Sintetis',
            'created_at' => '2001-02-03 04:05:06',
            'updated_at' => '2002-03-04 05:06:07',
        ]);

        $exception = $this->importAndCaptureFailure();

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertDatabaseHas('administrative_regions', [
            'code' => '12',
            'parent_code' => null,
            'level' => 2,
            'name' => 'Provinsi Sintetis',
            'created_at' => '2001-02-03 04:05:06',
            'updated_at' => '2002-03-04 05:06:07',
        ]);
        $this->assertDatabaseCount('administrative_regions', 1);
    }

    public function test_preserves_existing_codes_not_present_in_the_dataset(): void
    {
        DB::table('administrative_regions')->insert([
            'code' => '99',
            'parent_code' => null,
            'level' => 1,
            'name' => 'Provinsi Lama',
            'created_at' => '2001-01-01',
            'updated_at' => '2001-01-01',
        ]);

        $this->importer()->import();

        $this->assertDatabaseHas('administrative_regions', [
            'code' => '99',
            'level' => 1,
            'name' => 'Provinsi Lama',
            'created_at' => '2001-01-01',
            'updated_at' => '2001-01-01',
        ]);
        $this->assertDatabaseCount('administrative_regions', 5);
    }

    private function importer(): AdministrativeRegionImporter
    {
        return new AdministrativeRegionImporter($this->directory);
    }

    private function importAndCaptureFailure(): Throwable
    {
        try {
            $this->importer()->import();
        } catch (Throwable $exception) {
            return $exception;
        }

        $this->fail('The region import was expected to fail.');
    }

    private function regionIdentitySnapshot(): array
    {
        return DB::table('administrative_regions')
            ->orderBy('code')
            ->get(['code', 'id', 'created_at', 'updated_at'])
            ->map(static fn (object $region): array => [
                $region->code,
                $region->id,
                $region->created_at,
                $region->updated_at,
            ])
            ->all();
    }

    /** @param array<string, string> $overrides */
    private function writeDataset(array $overrides = []): void
    {
        $files = array_merge([
            'provinces.csv' => "id,name\n12,Provinsi Sintetis\n",
            'regencies.csv' => "id,province_id,name\n1234,12,Kabupaten Sintetis\n",
            'districts.csv' => "id,regency_id,name\n123456,1234,Kecamatan Sintetis\n",
            'villages.csv' => "id,district_id,name\n1234560001,123456,Desa Sintetis\n",
        ], $overrides);

        foreach ($files as $file => $contents) {
            if (file_put_contents($this->directory.DIRECTORY_SEPARATOR.$file, $contents) === false) {
                throw new RuntimeException('Unable to write synthetic region CSV fixture.');
            }
        }
    }
}
