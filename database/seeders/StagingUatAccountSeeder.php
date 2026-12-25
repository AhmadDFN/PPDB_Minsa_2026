<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Seven fixed staging/UAT staff accounts (1 superadmin, 3 admin PPDB, 3 interviewers).
 *
 * Guardrail: requires the explicit UAT flag plus the exact staging domain and DB name.
 * The initial password comes from env STAGING_UAT_PASSWORD and is never hardcoded.
 * Idempotent: accounts are keyed by email and re-used if they already exist.
 */
class StagingUatAccountSeeder extends Seeder
{
    public function run(): void
    {
        if (! (bool) env('STAGING_UAT_ACCOUNTS', false)) {
            return;
        }

        $configuredDomain = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $stagingDomain = strtolower((string) env('STAGING_UAT_DOMAIN', ''));
        $configuredDatabase = (string) config('database.connections.'.config('database.default').'.database');
        $stagingDatabase = (string) env('STAGING_UAT_DATABASE', '');

        if ($configuredDomain !== 'ahmaddanyfn.biz.id' || $stagingDomain !== $configuredDomain) {
            throw new RuntimeException('StagingUatAccountSeeder hanya boleh berjalan pada domain staging yang telah diverifikasi.');
        }
        if ($stagingDatabase === '' || $configuredDatabase !== $stagingDatabase) {
            throw new RuntimeException('STAGING_UAT_DATABASE wajib cocok dengan database staging yang dikonfigurasi.');
        }

        $password = env('STAGING_UAT_PASSWORD');
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('STAGING_UAT_PASSWORD wajib ditetapkan sebelum menjalankan StagingUatAccountSeeder.');
        }
        $hashedPassword = Hash::make($password);

        $accounts = [
            ['name' => 'Super Admin PPDB (UAT)', 'email' => 'superadmin@min1kotamadiun.sch.id', 'phone' => '0895352882228', 'role' => 'superadmin'],
            ['name' => 'Admin PPDB 1 (UAT)', 'email' => 'admin1@min1kotamadiun.sch.id', 'phone' => '081234567811', 'role' => 'admin_ppdb'],
            ['name' => 'Admin PPDB 2 (UAT)', 'email' => 'admin2@min1kotamadiun.sch.id', 'phone' => '081234567812', 'role' => 'admin_ppdb'],
            ['name' => 'Admin PPDB 3 (UAT)', 'email' => 'admin3@min1kotamadiun.sch.id', 'phone' => '081234567813', 'role' => 'admin_ppdb'],
            ['name' => 'Pewawancara 1 (UAT)', 'email' => 'pewawancara1@min1kotamadiun.sch.id', 'phone' => '081234567821', 'role' => 'interviewer_stage_1'],
            ['name' => 'Pewawancara 2 (UAT)', 'email' => 'pewawancara2@min1kotamadiun.sch.id', 'phone' => '081234567822', 'role' => 'interviewer_stage_2'],
            ['name' => 'Pewawancara 3 (UAT)', 'email' => 'pewawancara3@min1kotamadiun.sch.id', 'phone' => '081234567823', 'role' => 'interviewer_stage_3'],
        ];

        foreach ($accounts as $data) {
            $role = Role::where('name', $data['role'])->where('guard_name', 'web')->first();
            if (! $role) {
                throw new RuntimeException('Role tidak ditemukan untuk seeder UAT: '.$data['role']);
            }

            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'password' => $hashedPassword,
                    'account_type' => AccountType::ADMIN,
                    'account_status' => AccountStatus::ACTIVE,
                    'email_verified_at' => now(),
                    'phone_verified_at' => now(),
                    'must_change_password' => false,
                ]
            );

            $user->syncRoles([$data['role']]);
        }
    }
}
