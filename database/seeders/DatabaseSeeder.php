<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            ProgramSeeder::class,
            RoleAndPermissionSeeder::class,
            AdministrativeRegionSeeder::class,
            MasterOptionSeeder::class,
        ]);

        if ((bool) env('STAGING_UAT_ACCOUNTS', false)) {
            $this->call(StagingUatAccountSeeder::class);

            return;
        }

        // Preserve the existing local/demo setup; it is never mixed with clean UAT accounts.
        $this->call([
            SuperAdminSeeder::class,
            AdmissionPeriodSeeder::class,
            InterviewAccountSeeder::class,
            InterviewMasterSeeder::class,
        ]);
    }
}
