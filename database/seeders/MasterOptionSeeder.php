<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MasterOption;
use App\Support\MasterOptionRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MasterOptionSeeder extends Seeder
{
    public function run(MasterOptionRegistry $registry): void
    {
        // Validate the entire registry before any writes. Fixed groups remain definitions,
        // not a parallel source of truth for program, gender or interview domain entities.
        $groups = $registry->load();

        DB::transaction(function () use ($groups): void {
            foreach ($groups as $key => $group) {
                if (! $group['configurable']) {
                    continue;
                }

                foreach ($group['options'] as $index => $option) {
                    MasterOption::firstOrCreate([
                        'group_key' => $key,
                        'code' => $option['code'],
                    ], [
                        'label' => (string) $option['label'],
                        'sort_order' => $index + 1,
                        'is_active' => $option['active'],
                        'requires_other_text' => $option['requires_other_text'],
                    ]);
                }
            }
        });
    }
}
