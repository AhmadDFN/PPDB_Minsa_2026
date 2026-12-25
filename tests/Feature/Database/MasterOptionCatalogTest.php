<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\MasterOption;
use App\Support\MasterOptionCatalog;
use App\Support\MasterOptionRegistry;
use Database\Seeders\MasterOptionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class MasterOptionCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_covers_all_approved_defaults_and_preserves_types(): void
    {
        $groups = (new MasterOptionRegistry)->load();
        $this->assertCount(21, $groups);
        $options = array_merge(...array_column($groups, 'options'));
        $this->assertCount(124, $options);
        $this->assertCount(7, array_filter($options, fn (array $option) => $option['requires_other_text']));
        $this->assertSame('0', $groups['jumlah_saudara']['options'][0]['code']);
        $this->assertSame(0, $groups['jumlah_saudara']['options'][0]['label']);
        $this->assertSame(
            file_get_contents(base_path('docs/ppdbm-v2/data/master-data.json')),
            file_get_contents(database_path('data/master-options.json'))
        );
    }

    public function test_seeder_creates_configurable_defaults_without_duplicating_fixed_domain_entities(): void
    {
        $this->seed(MasterOptionSeeder::class);
        $groups = (new MasterOptionRegistry)->load();
        $expected = [];
        foreach ($groups as $key => $group) {
            if (! $group['configurable']) {
                $this->assertDatabaseMissing('master_options', ['group_key' => $key]);

                continue;
            }
            foreach ($group['options'] as $index => $option) {
                $expected[] = $key.'|'.$option['code'];
                $this->assertDatabaseHas('master_options', [
                    'group_key' => $key, 'code' => $option['code'], 'label' => (string) $option['label'],
                    'is_active' => $option['active'], 'requires_other_text' => $option['requires_other_text'],
                    'sort_order' => $index + 1,
                ]);
            }
        }
        $this->assertCount(102, $expected);
        $this->assertDatabaseCount('master_options', 102);
        $this->assertDatabaseCount('programs', 0);
    }

    public function test_reseed_preserves_custom_disabled_and_reordered_choices(): void
    {
        $this->seed(MasterOptionSeeder::class);
        $first = MasterOption::query()->where('group_key', 'hobi')->orderBy('sort_order')->firstOrFail();
        $first->update(['label' => 'Pilihan khusus sintetis', 'is_active' => false, 'sort_order' => 99]);
        MasterOption::create([
            'group_key' => 'hobi', 'code' => 'synthetic_custom', 'label' => 'Tambahan sintetis',
            'sort_order' => 100, 'is_active' => true, 'requires_other_text' => false,
        ]);
        $before = DB::table('master_options')->orderBy('id')->get()->toArray();
        $this->travel(1)->day();
        $this->seed(MasterOptionSeeder::class);
        $this->seed(MasterOptionSeeder::class);
        $this->assertEquals($before, DB::table('master_options')->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('master_options', 103);
    }

    public function test_invalid_duplicate_and_malformed_registry_is_rejected(): void
    {
        $registry = new MasterOptionRegistry;
        $raw = json_decode(file_get_contents(database_path('data/master-options.json')), true, flags: JSON_THROW_ON_ERROR);
        $cases = [];
        $duplicate = $raw;
        $duplicate['groups']['hobi']['options'][] = $duplicate['groups']['hobi']['options'][0];
        $cases[] = $duplicate;
        $invalid = $raw;
        $invalid['groups']['hobi']['options'][0]['active'] = 'true';
        $cases[] = $invalid;
        $invalid = $raw;
        $invalid['groups']['hobi']['options'][0]['code'] = '';
        $cases[] = $invalid;
        $invalid = $raw;
        $invalid['groups']['hobi']['options'][0]['label'] = ' ';
        $cases[] = $invalid;
        $invalid = $raw;
        $invalid['groups']['hobi']['options'][0]['requires_other_text'] = true;
        $cases[] = $invalid;
        foreach ($cases as $candidate) {
            try {
                $registry->validate($candidate);
                $this->fail('Malformed registry accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $this->assertDatabaseCount('master_options', 0);
    }

    public function test_seed_failure_rolls_back_all_new_options(): void
    {
        $calls = 0;
        MasterOption::creating(function () use (&$calls): void {
            if (++$calls === 2) {
                throw new RuntimeException('Synthetic catalog insert failure.');
            }
        });
        try {
            $this->seed(MasterOptionSeeder::class);
            $this->fail('Expected rollback.');
        } catch (RuntimeException $error) {
            $this->assertSame('Synthetic catalog insert failure.', $error->getMessage());
        }
        $this->assertDatabaseCount('master_options', 0);
    }

    public function test_active_catalog_is_ordered_and_excludes_disabled_choices(): void
    {
        $this->seed(MasterOptionSeeder::class);
        $disabled = MasterOption::where('group_key', 'hobi')->orderBy('sort_order')->firstOrFail();
        $disabled->update(['is_active' => false]);
        $catalog = app(MasterOptionCatalog::class);
        $options = $catalog->choices('hobi');
        $this->assertCount(5, $options);
        $this->assertNotContains($disabled->code, array_column($options, 'code'));
        $this->assertSame(['code', 'label', 'requires_other_text'], array_keys($options[0]));
        $this->assertSame('0', $catalog->choices('jumlah_saudara')[0]['code']);
    }

    public function test_selection_rejects_inactive_unknown_and_fixed_group_choices(): void
    {
        $this->seed(MasterOptionSeeder::class);
        $disabled = MasterOption::where('group_key', 'hobi')->orderBy('sort_order')->firstOrFail();
        $disabled->update(['is_active' => false]);
        $catalog = app(MasterOptionCatalog::class);
        foreach ([['hobi', $disabled->code], ['hobi', 'not_a_code'], ['hobi', 'OTHER'], ['program', 'reguler'], ['missing_group', 'other']] as [$group, $code]) {
            try {
                $catalog->resolve($group, $code);
                $this->fail('Unavailable choice was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_other_text_is_required_and_never_creates_a_master_option(): void
    {
        $this->seed(MasterOptionSeeder::class);
        $catalog = app(MasterOptionCatalog::class);
        try {
            $catalog->resolve('hobi', 'other', '   ');
            $this->fail('Missing Other text was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->assertSame(['code' => 'other', 'other_text' => 'Hobi sintetis'], $catalog->resolve('hobi', 'other', ' Hobi sintetis '));
        $this->assertSame(['code' => '0', 'other_text' => null], $catalog->resolve('jumlah_saudara', '0', 'stale text'));
        $this->assertDatabaseCount('master_options', 102);
    }

    public function test_duplicate_catalog_key_is_rejected_by_database(): void
    {
        $this->seed(MasterOptionSeeder::class);
        $row = MasterOption::firstOrFail()->only(['group_key', 'code', 'label', 'sort_order', 'is_active', 'requires_other_text']);
        $this->expectException(QueryException::class);
        MasterOption::create($row);
    }
}
