<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Regions\AdministrativeRegionImporter;
use Illuminate\Database\Seeder;

class AdministrativeRegionSeeder extends Seeder
{
    public function run(): void
    {
        $directory = database_path('data/indonesia-regions');
        (new AdministrativeRegionImporter($directory))->import();
    }
}
