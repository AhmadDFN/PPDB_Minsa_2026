<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\Registration;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicantAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_rehearsal_pin_guidance(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $period = AdmissionPeriod::where('is_active', true)->sole();
        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id, 'admission_period_id' => $period->id,
            'admission_period_program_id' => null, 'family_contact_required' => true,
        ]);
        $this->actingAs($user)->get(route('applicant.address.edit'))->assertOk()->assertSee('Titik lokasi wajib');
    }

    public function test_rehearsal_location_message(): void
    {
        [$user] = $this->createApplicantUser();
        $this->actingAs($user)->post(route('applicant.address.update'), [])
            ->assertSessionHasErrors(['distance_to_school_km' => 'Pilih titik lokasi pada peta atau isi lintang dan bujur.']);
    }

    private function createApplicantUser(array $userAttributes = [], array $applicantAttributes = []): array
    {
        $nik = $userAttributes['nik'] ?? '3573010101190001';
        $user = User::factory()->create(array_merge([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ], $userAttributes));

        AdmissionPeriod::factory()->active()->create();

        $applicant = Applicant::factory()->create(array_merge([
            'user_id' => $user->id,
            'full_name' => 'Calon Siswa Tes',
        ], $applicantAttributes));

        return [$user, $applicant];
    }

    public function test_guest_cannot_view_address_form(): void
    {
        $response = $this->get(route('applicant.address.edit'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_applicant_can_view_address_form(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->get(route('applicant.address.edit'));

        $response->assertStatus(200);
        $response->assertSee('Alamat Domisili Tempat Tinggal');
        $response->assertSee('Kota Madiun');
        $response->assertSee('offline-campus-map');
        $response->assertSee('Pakai titik ini');
        $response->assertSee('pakai lokasi HP ini');
        $response->assertSee('OpenStreetMap contributors');
        $this->assertFileExists(public_path('maps/min1-madiun-campus.json'));
    }

    public function test_applicant_can_create_and_update_address(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Kartoharjo',
            'kecamatan' => 'Kartoharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63117',
            'distance_to_school_km' => 1.5,
            'nav_action' => 'save',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('applicant_addresses', [
            'applicant_id' => $applicant->id,
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Kartoharjo',
            'kecamatan' => 'Kartoharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63117',
        ]);

        $address = $applicant->fresh()->address;
        $this->assertSame('003', $address->rt); // preserves leading zero
        $this->assertSame('002', $address->rw); // preserves leading zero

        // Second update does not duplicate rows
        $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Pahlawan No. 99',
            'rt' => '005',
            'rw' => '001',
            'kelurahan' => 'Madiun Lor',
            'kecamatan' => 'Manguharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63122',
            'distance_to_school_km' => 2.0,
            'nav_action' => 'save',
        ]);

        $this->assertSame(1, ApplicantAddress::where('applicant_id', $applicant->id)->count());
        $this->assertSame('Jl. Pahlawan No. 99', $applicant->fresh()->address->address_line);
        $this->assertSame('1.50', $applicant->fresh()->address->distance_to_school_km);
    }

    public function test_applicant_can_save_address_and_continue_to_parents_step(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Panglima Sudirman No. 8',
            'rt' => '01',
            'rw' => '04',
            'kelurahan' => 'Pangongangan',
            'kecamatan' => 'Manguharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'distance_to_school_km' => 2.5,
            'nav_action' => 'next',
        ]);

        $response->assertRedirect(route('applicant.parents.edit'));
        $response->assertSessionHas('success');
    }

    public function test_applicant_location_coordinates_persist_and_calculate_distance(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $campus = config('ppdb.school.campus_one');

        $response = $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Sitinggil No. 3',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'latitude' => $campus['latitude'],
            'longitude' => $campus['longitude'],
            'nav_action' => 'save',
        ]);

        $response->assertRedirect()->assertSessionHas('success');
        $address = $applicant->fresh()->address;
        $this->assertSame('0.00', $address->distance_to_school_km);
        $this->assertEqualsWithDelta((float) $address->latitude, (float) $campus['latitude'], 0.000001);
        $this->assertEqualsWithDelta((float) $address->longitude, (float) $campus['longitude'], 0.000001);
    }

    public function test_location_pin_is_persisted_with_server_side_distance(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $campus = config('ppdb.school.campus_one');

        $response = $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Sitinggil No. 3',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'latitude' => $campus['latitude'],
            'longitude' => $campus['longitude'],
            'distance_to_school_km' => 99.99, // forged client distance must be ignored
            'nav_action' => 'save',
        ]);
        $response->assertRedirect()->assertSessionHas('success');

        $address = $applicant->fresh()->address;
        $this->assertEqualsWithDelta((float) $address->latitude, (float) $campus['latitude'], 0.000001);
        $this->assertEqualsWithDelta((float) $address->longitude, (float) $campus['longitude'], 0.000001);
        // Server Haversine wins over the forged manual value.
        $this->assertSame('0.00', $address->distance_to_school_km);
    }

    public function test_omitted_or_blank_pin_preserves_stored_pair_and_ignores_forged_distance(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $campus = config('ppdb.school.campus_one');
        $base = [
            'address_line' => 'Jl. Sitinggil No. 3',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'nav_action' => 'save',
        ];

        $this->actingAs($user, 'web')->post(route('applicant.address.update'), $base + [
            'latitude' => $campus['latitude'],
            'longitude' => $campus['longitude'],
        ])->assertRedirect()->assertSessionHas('success');

        // Coordinates omitted entirely: stored pair preserved, forged distance ignored.
        $this->actingAs($user, 'web')->post(route('applicant.address.update'), $base + [
            'distance_to_school_km' => 55.5,
        ])->assertRedirect()->assertSessionHas('success');

        $address = $applicant->fresh()->address;
        $this->assertEqualsWithDelta((float) $address->latitude, (float) $campus['latitude'], 0.000001);
        $this->assertEqualsWithDelta((float) $address->longitude, (float) $campus['longitude'], 0.000001);
        $this->assertSame('0.00', $address->distance_to_school_km);

        // Explicit blank cannot remove the pin nor forge the distance.
        $this->actingAs($user, 'web')->post(route('applicant.address.update'), $base + [
            'latitude' => '',
            'longitude' => '',
            'distance_to_school_km' => 77.7,
        ])->assertRedirect()->assertSessionHas('success');

        $address = $applicant->fresh()->address;
        $this->assertEqualsWithDelta((float) $address->latitude, (float) $campus['latitude'], 0.000001);
        $this->assertEqualsWithDelta((float) $address->longitude, (float) $campus['longitude'], 0.000001);
        $this->assertSame('0.00', $address->distance_to_school_km);
    }

    public function test_pin_requires_a_complete_valid_pair(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $base = [
            'address_line' => 'Jl. Sitinggil No. 3',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'nav_action' => 'save',
        ];

        $this->actingAs($user, 'web')->post(route('applicant.address.update'), $base + [
            'longitude' => '111.5146',
        ])->assertSessionHasErrors('latitude');

        $this->actingAs($user, 'web')->post(route('applicant.address.update'), $base + [
            'latitude' => '-7.6591',
            'longitude' => '299.9',
        ])->assertSessionHasErrors('longitude');

        $this->assertNull($applicant->fresh()->address);
    }

    public function test_missing_campus_config_fails_safe_not_500(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        config(['ppdb.school.campus_one.latitude' => null]);

        $response = $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Sitinggil No. 3',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'latitude' => '-7.6591',
            'longitude' => '111.5146',
            'nav_action' => 'save',
        ]);

        $this->assertLessThan(500, $response->getStatusCode());
        $response->assertSessionHasErrors();
    }

    public function test_legacy_manual_distance_without_pin_is_preserved(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Kartoharjo',
            'kecamatan' => 'Kartoharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63117',
            'distance_to_school_km' => 1.5,
            'nav_action' => 'save',
        ])->assertRedirect()->assertSessionHas('success');

        $address = $applicant->fresh()->address;
        $this->assertSame('1.50', $address->distance_to_school_km);
        $this->assertNull($address->getRawOriginal('latitude'));
        $this->assertNull($address->getRawOriginal('longitude'));
    }

    public function test_address_rejects_a_pin_without_both_coordinates(): void
    {
        [$user] = $this->createApplicantUser();

        $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => 'Jl. Sitinggil No. 3',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63136',
            'latitude' => '-7.6591',
            'distance_to_school_km' => '1.5',
            'nav_action' => 'save',
        ])->assertSessionHasErrors('longitude');
    }

    public function test_address_validation_rejects_missing_mandatory_fields(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.address.update'), [
            'address_line' => '',
            'kelurahan' => '',
            'kecamatan' => '',
            'city' => '',
            'province' => '',
        ]);

        $response->assertSessionHasErrors([
            'address_line',
            'kelurahan',
            'kecamatan',
            'city',
            'province',
        ]);
    }
}
