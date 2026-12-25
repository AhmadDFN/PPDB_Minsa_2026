<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Models\AdmissionPeriod;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Initial data for the official school site: master data, one superadmin and a draft period.
 *
 * Creates no sample staff accounts or batches and never opens registration.
 * Safe to run again: an existing period or superadmin is left as it is.
 */
class ProductionSeeder extends Seeder
{
    private const ACADEMIC_YEAR = '2027/2028';

    private const MINIMUM_PASSWORD_LENGTH = 12;

    public function run(): void
    {
        [$email, $password] = $this->superadminCredentials();

        $this->call([
            ProgramSeeder::class,
            RoleAndPermissionSeeder::class,
            AdministrativeRegionSeeder::class,
            MasterOptionSeeder::class,
        ]);

        DB::transaction(function () use ($email, $password): void {
            $this->createSuperadmin($email, $password);
            $this->createDraftPeriod();
        });
    }

    /** @return array{string, string} */
    private function superadminCredentials(): array
    {
        $email = env('SUPERADMIN_EMAIL');
        $password = env('SUPERADMIN_PASSWORD');

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('SUPERADMIN_EMAIL wajib berisi alamat email yang sah.');
        }
        if (! is_string($password) || mb_strlen($password) < self::MINIMUM_PASSWORD_LENGTH) {
            throw new RuntimeException('SUPERADMIN_PASSWORD wajib berisi minimal '.self::MINIMUM_PASSWORD_LENGTH.' karakter.');
        }

        return [$email, $password];
    }

    private function createSuperadmin(string $email, string $password): void
    {
        $superadmin = User::firstOrCreate(['email' => $email], [
            'name' => 'Super Administrator PPDBM',
            'password' => Hash::make($password),
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
            'email_verified_at' => now(),
        ]);

        if ($superadmin->wasRecentlyCreated) {
            $superadmin->assignRole('superadmin');
        }
    }

    /** The dates are placeholders until the Superadmin enters the real ones; a draft is never public. */
    private function createDraftPeriod(): void
    {
        $period = AdmissionPeriod::firstOrCreate(['academic_year' => self::ACADEMIC_YEAR], [
            'name' => 'PPDBM MIN 1 Kota Madiun TP '.self::ACADEMIC_YEAR,
            'start_date' => '2027-06-01 00:00:00',
            'end_date' => '2027-06-30 23:59:59',
            'age_reference_date' => '2027-07-01',
            'status' => AdmissionPeriodStatus::DRAFT,
            'is_active' => false,
            'description' => 'Penerimaan Peserta Didik Baru Madrasah MIN 1 Kota Madiun Tahun Pelajaran '.self::ACADEMIC_YEAR,
        ]);

        if (! $period->wasRecentlyCreated) {
            return;
        }

        (new AdmissionPeriodSeeder)->seedProgramsAndDocuments($period);
        (new InterviewMasterSeeder)->seedStages($period);
    }
}
