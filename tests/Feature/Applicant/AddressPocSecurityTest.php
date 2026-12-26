<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\RegistrationStatus;
use App\Models\AdministrativeRegion;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\Registration;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P01 closure (ChatGPT temuan #3): authorization + policy + validation edge
 * cases for the Inertia POC address endpoint.
 */
class AddressPocSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function createApplicantUser(array $userAttributes = [], array $applicantAttributes = []): array
    {
        $nik = $userAttributes['nik'] ?? '3573010101190001';
        unset($userAttributes['nik']);
        $user = User::factory()->create(array_merge([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ], $userAttributes));

        if (! AdmissionPeriod::query()->where('is_active', true)->exists()) {
            AdmissionPeriod::factory()->active()->create();
        }

        $applicant = Applicant::factory()->create(array_merge([
            'user_id' => $user->id,
            'full_name' => 'Calon Siswa Tes',
        ], $applicantAttributes));

        return [$user, $applicant];
    }

    private function seedRegionChain(): void
    {
        AdministrativeRegion::query()->create(['code' => '35', 'level' => 1, 'name' => 'Jawa Timur']);
        AdministrativeRegion::query()->create(['code' => '3577', 'parent_code' => '35', 'level' => 2, 'name' => 'Kota Madiun']);
        AdministrativeRegion::query()->create(['code' => '357703', 'parent_code' => '3577', 'level' => 3, 'name' => 'Taman']);
        AdministrativeRegion::query()->create(['code' => '3577031008', 'parent_code' => '357703', 'level' => 4, 'name' => 'Demangan']);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Demangan',
            'kecamatan' => 'Taman',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63117',
            'distance_to_school_km' => 1.5,
            'province_code' => '35',
            'city_code' => '3577',
            'district_code' => '357703',
            'village_code' => '3577031008',
        ], $overrides);
    }

    public function test_non_applicant_account_is_forbidden(): void
    {
        [$user] = $this->createApplicantUser([
            'account_type' => AccountType::ADMIN,
        ]);

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->get(route('applicant.address_v2.edit'))
            ->assertForbidden();
    }

    public function test_suspended_account_is_logged_out_and_redirected(): void
    {
        [$user] = $this->createApplicantUser([
            'account_status' => AccountStatus::SUSPENDED,
        ]);

        config(['ppdb.features.inertia_poc_address' => true]);

        $response = $this->actingAs($user, 'web')
            ->get(route('applicant.address_v2.edit'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_store_only_touches_the_owning_applicant(): void
    {
        [$userA, $applicantA] = $this->createApplicantUser(['nik' => '3573010101190001'], ['full_name' => 'A']);
        [$userB, $applicantB] = $this->createApplicantUser(['nik' => '3573010101190002'], ['full_name' => 'B']);
        $this->seedRegionChain();

        config(['ppdb.features.inertia_poc_address' => true]);

        // A saves; B does nothing. No applicant id is ever accepted as input,
        // so a "tampered id" cannot exist — the write target is always
        // $request->user()->applicant.
        $this->actingAs($userA, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload())
            ->assertRedirect(route('applicant.address_v2.edit'));

        $this->assertDatabaseHas('applicant_addresses', [
            'applicant_id' => $applicantA->id,
            'address_line' => 'Jl. Pahlawan No. 12',
        ]);
        $this->assertDatabaseMissing('applicant_addresses', [
            'applicant_id' => $applicantB->id,
        ]);

        // B cannot write into A's row by passing A's identifiers.
        $this->actingAs($userB, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'applicant_id' => $applicantA->id,
            ]))
            ->assertRedirect(route('applicant.address_v2.edit'));

        $this->assertDatabaseHas('applicant_addresses', [
            'applicant_id' => $applicantB->id,
            'address_line' => 'Jl. Pahlawan No. 12',
        ]);
        $this->assertSame(
            1,
            ApplicantAddress::query()->where('applicant_id', $applicantA->id)->count(),
        );
    }

    public function test_verified_registration_is_locked_without_reopen_window(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $this->seedRegionChain();
        $period = AdmissionPeriod::query()->where('is_active', true)->firstOrFail();

        Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'registration_number' => '270001',
            'status' => RegistrationStatus::SUBMITTED,
            'verified_at' => now(),
            'submitted_at' => now(),
        ]);

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload())
            ->assertSessionHasErrors('registration');

        $this->assertDatabaseMissing('applicant_addresses', ['applicant_id' => $applicant->id]);
    }

    public function test_verified_registration_with_active_reopen_window_is_editable(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $this->seedRegionChain();
        $period = AdmissionPeriod::query()->where('is_active', true)->firstOrFail();

        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'registration_number' => '270002',
            'status' => RegistrationStatus::SUBMITTED,
            'verified_at' => now(),
            'submitted_at' => now(),
        ]);
        $registration->reopenWindows()->create([
            'opened_by' => $user->id,
            'reason' => 'Koreksi alamat',
            'expires_at' => now()->addMinutes(30),
            'opened_at' => now(),
            'sections' => ['address'],
        ]);

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'registration_id' => $registration->id,
                'expected_data_revision' => $registration->fresh()->data_revision,
            ]))
            ->assertRedirect(route('applicant.address_v2.edit'))
            ->assertSessionHas('success');
    }

    public function test_submitted_unverified_registration_is_locked_without_reopen_window(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $this->seedRegionChain();
        $period = AdmissionPeriod::query()->where('is_active', true)->firstOrFail();

        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'registration_number' => '270003',
            'status' => RegistrationStatus::SUBMITTED,
            'verified_at' => null,
            'submitted_at' => now(),
        ]);

        config(['ppdb.features.inertia_poc_address' => true]);

        // P07 contract: a submitted registration is only editable through an
        // explicit reopen window scope, never merely because the period is open.
        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'registration_id' => $registration->id,
                'expected_data_revision' => $registration->fresh()->data_revision,
            ]))
            ->assertSessionHasErrors('registration');

        $this->assertDatabaseMissing('applicant_addresses', ['applicant_id' => $applicant->id]);
    }

    public function test_wrong_region_parent_chain_is_rejected(): void
    {
        [$user] = $this->createApplicantUser();
        $this->seedRegionChain();
        // City code from another province.
        AdministrativeRegion::query()->create(['code' => '11', 'level' => 1, 'name' => 'Aceh']);

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'city_code' => '11',
            ]))
            ->assertSessionHasErrors('city_code');
    }

    public function test_partial_coordinates_are_rejected(): void
    {
        [$user] = $this->createApplicantUser();
        $this->seedRegionChain();

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'latitude' => '-7.6591',
            ]))
            ->assertSessionHasErrors('longitude');
    }

    public function test_invalid_coordinates_are_rejected(): void
    {
        [$user] = $this->createApplicantUser();
        $this->seedRegionChain();

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'latitude' => '999',
                'longitude' => '9999',
            ]))
            ->assertSessionHasErrors(['latitude', 'longitude']);
    }

    public function test_coordinates_recompute_distance_and_are_persisted(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $this->seedRegionChain();
        $campus = config('ppdb.school.campus_one');

        config(['ppdb.features.inertia_poc_address' => true]);

        $this->actingAs($user, 'web')
            ->post(route('applicant.address_v2.update'), $this->validPayload([
                'latitude' => $campus['latitude'],
                'longitude' => $campus['longitude'],
            ]))
            ->assertRedirect(route('applicant.address_v2.edit'));

        $address = $applicant->fresh()->address;
        $this->assertSame('0.00', $address->distance_to_school_km);
        // P05A: the validated pin is persisted (previously it was only computed).
        $this->assertEqualsWithDelta((float) $address->latitude, (float) $campus['latitude'], 0.000001);
        $this->assertEqualsWithDelta((float) $address->longitude, (float) $campus['longitude'], 0.000001);
    }
}
