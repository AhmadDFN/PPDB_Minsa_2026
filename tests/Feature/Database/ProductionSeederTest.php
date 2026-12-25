<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AdmissionPeriodStatus;
use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use App\Models\User;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProductionSeederTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'kepala@example.test';

    private const PASSWORD = 'Contoh-Sandi-Panjang-1';

    private ?string $originalEmail = null;

    private ?string $originalPassword = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalEmail = env('SUPERADMIN_EMAIL');
        $this->originalPassword = env('SUPERADMIN_PASSWORD');
    }

    protected function tearDown(): void
    {
        $this->setCredentials($this->originalEmail, $this->originalPassword);

        parent::tearDown();
    }

    public function test_it_prepares_the_school_site_without_opening_registration(): void
    {
        $this->setCredentials(self::EMAIL, self::PASSWORD);

        $this->seed(ProductionSeeder::class);

        $period = AdmissionPeriod::query()->sole();
        $this->assertSame('2027/2028', $period->academic_year);
        $this->assertSame(AdmissionPeriodStatus::DRAFT, $period->status);
        $this->assertFalse($period->is_active);
        $this->assertSame('2027-07-01', $period->age_reference_date->toDateString());
        $this->assertSame(2, $period->periodPrograms()->count());
        $this->assertEqualsCanonicalizing(
            ['KK', 'AKTA', 'FOTO', 'SURAT_AKTIF_TK', 'NISN', 'PIAGAM'],
            $period->documentRequirements()->pluck('code')->all(),
        );
        $this->assertSame(['BTA', 'Calistung', 'Psikologi'], $period->interviewStages()->pluck('title')->all());
        $this->assertSame(0, InterviewBatch::query()->count());
        $this->get(route('home'))->assertOk()->assertSee('Pendaftaran belum dibuka');

        $superadmin = User::query()->sole();
        $this->assertSame(self::EMAIL, $superadmin->email);
        $this->assertNull($superadmin->phone);
        $this->assertSame(['superadmin'], $superadmin->getRoleNames()->all());
        $this->post(route('admin.login'), ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($superadmin);
    }

    public function test_running_it_again_keeps_changes_made_by_the_superadmin(): void
    {
        $this->setCredentials(self::EMAIL, self::PASSWORD);
        $this->seed(ProductionSeeder::class);

        $period = AdmissionPeriod::query()->sole();
        $period->update(['start_date' => '2027-03-01', 'end_date' => '2027-03-20', 'status' => AdmissionPeriodStatus::CLOSED]);
        $period->documentRequirements()->where('code', 'PIAGAM')->delete();
        $period->interviewStages()->where('stage_order', 1)->update(['title' => 'BTA Pagi']);
        $passwordHash = User::query()->sole()->password;

        $this->setCredentials(self::EMAIL, 'Sandi-Lain-Yang-Panjang-2');
        $this->seed(ProductionSeeder::class);

        $period = AdmissionPeriod::query()->sole();
        $this->assertSame('2027-03-01', $period->start_date->toDateString());
        $this->assertSame(AdmissionPeriodStatus::CLOSED, $period->status);
        $this->assertSame(5, $period->documentRequirements()->count());
        $this->assertSame('BTA Pagi', $period->interviewStages()->first()->title);
        $this->assertSame($passwordHash, User::query()->sole()->password);
    }

    #[DataProvider('invalidCredentials')]
    public function test_it_refuses_missing_or_weak_superadmin_credentials(?string $email, ?string $password): void
    {
        $this->setCredentials($email, $password);

        try {
            $this->seed(ProductionSeeder::class);
            $this->fail('Seeder harus menolak kredensial ini.');
        } catch (RuntimeException) {
            $this->assertSame(0, User::query()->count());
            $this->assertSame(0, AdmissionPeriod::query()->count());
        }
    }

    /** @return array<string, array{?string, ?string}> */
    public static function invalidCredentials(): array
    {
        return [
            'email kosong' => [null, self::PASSWORD],
            'email tidak sah' => ['bukan-email', self::PASSWORD],
            'sandi kosong' => [self::EMAIL, null],
            'sandi kurang dari 12 karakter' => [self::EMAIL, 'Pendek-1234'],
        ];
    }

    private function setCredentials(?string $email, ?string $password): void
    {
        foreach (['SUPERADMIN_EMAIL' => $email, 'SUPERADMIN_PASSWORD' => $password] as $key => $value) {
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv("{$key}={$value}");
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }
    }
}
