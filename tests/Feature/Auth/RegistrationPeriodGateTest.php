<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Services\Authentication\Delivery\ArrayOtpDelivery;
use App\Support\NikManager;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationPeriodGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        ArrayOtpDelivery::clear();
    }

    /**
     * Sprint 1 #2: registration must fail clearly when no active period exists,
     * and must never auto-create configuration data.
     */
    public function test_registration_is_rejected_when_no_active_period_exists(): void
    {
        AdmissionPeriod::query()->delete();

        $response = $this->post(route('register.store'), [
            'nik' => '3573010101290001',
            'full_name' => 'Fulan bin Fulan',
            'gender' => 'L',
            'birth_place' => 'Kota Madiun',
            'birth_date' => '2019-03-20',
            'phone' => '081234567890',
            'consent' => '1',
            'whatsapp_consent' => '1',
        ]);

        $response->assertSessionHasErrors(['nik']);
        $this->assertStringContainsString('Periode pendaftaran belum dibuka', session('errors')->first('nik'));

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('applicants', 0);
        $this->assertDatabaseCount('admission_periods', 0);
    }

    /**
     * Sprint 1 #2: a closed period must not be reused as a fallback target.
     */
    public function test_registration_is_rejected_when_only_closed_period_exists(): void
    {
        AdmissionPeriod::factory()->closed()->create();

        $response = $this->post(route('register.store'), [
            'nik' => '3573010101290002',
            'full_name' => 'Fulan bin Fulan',
            'gender' => 'L',
            'birth_place' => 'Kota Madiun',
            'birth_date' => '2019-03-20',
            'phone' => '081234567890',
            'consent' => '1',
            'whatsapp_consent' => '1',
        ]);

        $response->assertSessionHasErrors(['nik']);
        $this->assertStringContainsString('Periode pendaftaran belum dibuka', session('errors')->first('nik'));

        $this->assertDatabaseCount('admission_periods', 1);
        $this->assertSame(0, AdmissionPeriod::query()->where('is_active', true)->count());
    }

    /**
     * Sprint 1 #2: recovery of a pending account is likewise gated by the active period.
     */
    public function test_pending_recovery_is_rejected_when_no_active_period_exists(): void
    {
        $period = AdmissionPeriod::factory()->active()->create();
        $nik = '3573010101290003';

        $this->post(route('register.store'), $this->payload($nik));

        $period->update(['status' => 'closed', 'is_active' => false]);
        $this->post(route('register.store'), $this->payload($nik));

        $user = User::query()->where('nik_lookup_hash', NikManager::hash($nik))->first();
        $this->assertNotNull($user);
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->account_status);
        $this->assertDatabaseCount('users', 1);
    }

    private function payload(string $nik): array
    {
        return [
            'nik' => $nik,
            'full_name' => 'Fulan bin Fulan',
            'gender' => 'L',
            'birth_place' => 'Kota Madiun',
            'birth_date' => '2019-03-20',
            'phone' => '081234567890',
            'consent' => '1',
            'whatsapp_consent' => '1',
        ];
    }

    public function test_registration_after_the_end_date_says_the_period_is_closed(): void
    {
        AdmissionPeriod::factory()->active()->create(['start_date' => now()->subDays(30), 'end_date' => now()->subDay()]);

        $this->post(route('register.store'), $this->payload('3573010101290004'))->assertSessionHasErrors(['nik']);

        $this->assertStringContainsString('Umum sudah ditutup', session('errors')->first('nik'));
        $this->assertDatabaseCount('users', 0);
    }
}
