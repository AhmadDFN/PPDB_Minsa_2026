<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\AdministrativeRegion;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressPocTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_guest_cannot_view_poc_address(): void
    {
        $response = $this->get(route('applicant.address_v2.edit'));
        $response->assertRedirect(route('login'));
    }

    public function test_flag_off_redirects_to_blade(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => false]);
        $response = $this->actingAs($user, 'web')->get(route('applicant.address_v2.edit'));

        $response->assertRedirect(route('applicant.address.edit'));
    }

    public function test_flag_on_renders_inertia_page(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => true]);
        $response = $this->actingAs($user, 'web')->get(route('applicant.address_v2.edit'));

        $response->assertStatus(200);
        $response->assertSee('data-page', false);
        $response->assertSee('Applicant\\/Address', false);
    }

    public function test_page_props_match_exact_allowlist_and_no_store_header(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => true]);
        $response = $this->actingAs($user, 'web')->get(route('applicant.address_v2.edit'));

        $response->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        preg_match('/<script data-page="[^"]*" type="application\/json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $this->assertArrayHasKey(1, $matches, 'Inertia page payload script must be present.');
        $page = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Applicant/Address', $page['component']);
        $this->assertSame(
            ['errors', 'address', 'regionEndpoint', 'mapUrl', 'registrationId', 'expectedDataRevision', 'campus', 'success'],
            array_keys($page['props']),
            'Page props must match the exact allowlist (vendor shared `errors` + page allowlist, no auth, no PII).'
        );
        $this->assertSame(
            ['address_line', 'rt', 'rw', 'kelurahan', 'kecamatan', 'city', 'province', 'postal_code', 'distance_to_school_km', 'latitude', 'longitude', 'province_code', 'city_code', 'district_code', 'village_code'],
            array_keys($page['props']['address']),
        );
        $this->assertArrayNotHasKey('auth', $page['props']);
    }

    public function test_flag_on_saves_address_and_persists(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => true]);

        AdministrativeRegion::query()->create(['code' => '35', 'level' => 1, 'name' => 'Jawa Timur']);
        AdministrativeRegion::query()->create(['code' => '3577', 'parent_code' => '35', 'level' => 2, 'name' => 'Kota Madiun']);
        AdministrativeRegion::query()->create(['code' => '357703', 'parent_code' => '3577', 'level' => 3, 'name' => 'Taman']);
        AdministrativeRegion::query()->create(['code' => '3577031008', 'parent_code' => '357703', 'level' => 4, 'name' => 'Demangan']);

        $response = $this->actingAs($user, 'web')->post(route('applicant.address_v2.update'), [
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Kartoharjo',
            'kecamatan' => 'Kartoharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63117',
            'distance_to_school_km' => 1.5,
            'province_code' => '35',
            'city_code' => '3577',
            'district_code' => '357703',
            'village_code' => '3577031008',
        ]);

        $response->assertRedirect(route('applicant.address_v2.edit'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('applicant_addresses', [
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'postal_code' => '63117',
        ]);
    }

    public function test_nav_next_redirects_to_blade_parents_via_non_inertia_redirect(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => true]);
        AdministrativeRegion::query()->create(['code' => '35', 'level' => 1, 'name' => 'Jawa Timur']);
        AdministrativeRegion::query()->create(['code' => '3577', 'parent_code' => '35', 'level' => 2, 'name' => 'Kota Madiun']);
        AdministrativeRegion::query()->create(['code' => '357703', 'parent_code' => '3577', 'level' => 3, 'name' => 'Taman']);
        AdministrativeRegion::query()->create(['code' => '3577031008', 'parent_code' => '357703', 'level' => 4, 'name' => 'Demangan']);

        // Plain (non-Inertia) request: official fallback is a normal 302.
        $response = $this->actingAs($user, 'web')->post(route('applicant.address_v2.update'), [
            'address_line' => 'Jl. Pahlawan No. 12',
            'rt' => '003',
            'rw' => '002',
            'kelurahan' => 'Kartoharjo',
            'kecamatan' => 'Kartoharjo',
            'city' => 'Kota Madiun',
            'province' => 'Jawa Timur',
            'postal_code' => '63117',
            'distance_to_school_km' => 1.5,
            'province_code' => '35',
            'city_code' => '3577',
            'district_code' => '357703',
            'village_code' => '3577031008',
            'nav_action' => 'next',
        ]);

        $response->assertRedirect(route('applicant.parents.edit'));
        $response->assertSessionHas('success', 'Alamat domisili berhasil disimpan. Silakan lengkapi data orang tua.');
    }

    public function test_nav_next_for_inertia_request_sends_location_response(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => true]);
        AdministrativeRegion::query()->create(['code' => '35', 'level' => 1, 'name' => 'Jawa Timur']);
        AdministrativeRegion::query()->create(['code' => '3577', 'parent_code' => '35', 'level' => 2, 'name' => 'Kota Madiun']);
        AdministrativeRegion::query()->create(['code' => '357703', 'parent_code' => '3577', 'level' => 3, 'name' => 'Taman']);
        AdministrativeRegion::query()->create(['code' => '3577031008', 'parent_code' => '357703', 'level' => 4, 'name' => 'Demangan']);

        // Inertia request: 409 + X-Inertia-Location => client does a full page
        // visit to the Blade parents step (official non-Inertia redirect).
        $response = $this->actingAs($user, 'web')
            ->withHeaders(['X-Inertia' => 'true'])
            ->post(route('applicant.address_v2.update'), [
                'address_line' => 'Jl. Pahlawan No. 12',
                'rt' => '003',
                'rw' => '002',
                'kelurahan' => 'Kartoharjo',
                'kecamatan' => 'Kartoharjo',
                'city' => 'Kota Madiun',
                'province' => 'Jawa Timur',
                'postal_code' => '63117',
                'distance_to_school_km' => 1.5,
                'province_code' => '35',
                'city_code' => '3577',
                'district_code' => '357703',
                'village_code' => '3577031008',
                'nav_action' => 'next',
            ]);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', route('applicant.parents.edit'));
    }

    public function test_validation_errors_return_back(): void
    {
        [$user] = $this->createApplicantUser();

        config(['ppdb.features.inertia_poc_address' => true]);
        $response = $this->actingAs($user, 'web')->post(route('applicant.address_v2.update'), [
            'address_line' => '',
            'rt' => '',
            'rw' => '',
            'postal_code' => '12',
        ]);

        $response->assertSessionHasErrors(['address_line', 'rt', 'rw', 'postal_code']);
    }
}
