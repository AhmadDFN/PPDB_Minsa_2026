<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Support\LegacyMasterOptionMapper;
use App\Support\MasterOptionRegistry;
use InvalidArgumentException;
use Tests\TestCase;

class LegacyMasterOptionMapperTest extends TestCase
{
    public function test_reviewed_mapping_covers_registry_and_preserves_all_safe_legacy_values(): void
    {
        $mapper = app(LegacyMasterOptionMapper::class);
        $rows = $mapper->load();
        $this->assertCount(124, $rows);
        $this->assertSame(file_get_contents(base_path('docs/ppdbm-v2/changes/P02-master-option-mapping.csv')), file_get_contents(database_path('data/master-option-legacy.csv')));
        $count = 0;
        foreach ($rows as $row) {
            if (! in_array($row['disposition'], ['EXACT_VALIDATOR', 'ALIAS', 'ENUM', 'SEEDED_ENTITY'], true)) {
                continue;
            }
            $result = $mapper->map($row['group_key'], $row['legacy_value']);
            $this->assertSame(['code' => $row['code'], 'legacy_value' => $row['legacy_value'], 'status' => 'mapped'], $result);
            $count++;
        }
        $this->assertSame(98, $count);
    }

    public function test_ambiguous_ranges_are_not_guessed(): void
    {
        $mapper = app(LegacyMasterOptionMapper::class);
        foreach ([
            ['penghasilan', 'dibawah 800.000'],
            ['penghasilan', 'diatas 20.000.001'],
            ['waktu_tempuh', '1 - 10 menit'],
            ['waktu_tempuh', '10 - 19 menit'],
        ] as [$group, $value]) {
            $this->assertSame(['code' => null, 'legacy_value' => $value, 'status' => 'ambiguous'], $mapper->map($group, $value));
        }
    }

    public function test_unmapped_and_unverified_semantics_remain_historical(): void
    {
        $mapper = app(LegacyMasterOptionMapper::class);
        foreach ([
            ['agama', 'Kristen'],
            ['jumlah_saudara', '20'],
            ['hobi', 'olahraga'],
            ['jenis_wawancara', 'STAGE_1'],
            ['jenis_wawancara', 'STAGE_2'],
            ['jenis_wawancara', 'STAGE_3'],
        ] as [$group, $value]) {
            $result = $mapper->map($group, $value);
            $this->assertNull($result['code']);
            $this->assertSame($value, $result['legacy_value']);
        }
        $this->assertSame('unverified', $mapper->map('jenis_wawancara', 'STAGE_1')['status']);
        $this->assertSame('unmapped', $mapper->map('jenis_wawancara', 'STAGE_3')['status']);
        $this->assertSame(['code' => null, 'legacy_value' => null, 'status' => 'empty'], $mapper->map('hobi', null));
        $this->assertSame(['code' => '0', 'legacy_value' => '0', 'status' => 'mapped'], $mapper->map('jumlah_saudara', '0'));
    }

    public function test_invalid_mapping_definitions_fail_closed(): void
    {
        $mapper = app(LegacyMasterOptionMapper::class);
        $rows = $mapper->load();
        $variants = [];
        $duplicate = $rows;
        $duplicate[] = $rows[0];
        $variants[] = $duplicate;
        $missing = $rows;
        array_pop($missing);
        $variants[] = $missing;
        $invalid = $rows;
        $invalid[0]['code'] = 'unknown_code';
        $variants[] = $invalid;
        $invalid = $rows;
        $invalid[0]['disposition'] = 'UNREVIEWED';
        $variants[] = $invalid;
        $invalid = $rows;
        $invalid[1]['legacy_value'] = $invalid[0]['legacy_value'];
        $variants[] = $invalid;
        foreach ($variants as $candidate) {
            try {
                $mapper->validate($candidate, app(MasterOptionRegistry::class)->load());
                $this->fail('Invalid compatibility mapping accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }
}
