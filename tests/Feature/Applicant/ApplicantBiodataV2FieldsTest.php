<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P04A v2 student-form delta contract (docs/ppdbm-v2/changes/NEXT-THREE-AGENT-SPRINT.md TASK-02).
 * Mapping source: docs/ppdbm-v2/changes/P00-field-mapping-reconciled.csv.
 */
class ApplicantBiodataV2FieldsTest extends TestCase
{
    use RefreshDatabase;

    private function createApplicantUser(array $applicantAttributes = []): array
    {
        $nik = '3573010101190001';
        $user = User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ]);

        if (! AdmissionPeriod::query()->where('is_active', true)->exists()) {
            AdmissionPeriod::factory()->active()->create();
        }

        $applicant = Applicant::factory()->create(array_merge([
            'user_id' => $user->id,
            'full_name' => 'Ahmad Dahlan',
            'gender' => 'L',
            'birth_place' => 'Madiun',
            'birth_date' => '2019-05-15',
        ], $applicantAttributes));

        return [$user, $applicant];
    }

    private function validPayload(Applicant $applicant, array $overrides = []): array
    {
        return array_merge([
            'full_name' => $applicant->full_name,
            'gender' => 'L',
            'birth_place' => $applicant->birth_place,
            'birth_date' => $applicant->birth_date->format('Y-m-d'),
            'height_cm' => '115',
            'weight_kg' => '21.5',
            'nisn' => '0123456789',
            'family_card_number' => '0123456789012345',
            'family_status' => 'anak_kandung',
            'religion' => 'Islam',
            'child_order' => 1,
            'siblings_count' => 2,
            'hobby' => 'Membaca',
            'aspiration' => 'Guru/Dosen',
            'residence_status' => 'Rumah orang tua',
            'travel_time' => '10 - 19 menit',
            'transportation' => 'Jalan Kaki',
            'nav_action' => 'save',
        ], $overrides);
    }

    public function test_height_and_weight_and_family_status_are_saved(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant))
            ->assertSessionHasNoErrors();

        $applicant->refresh();
        $this->assertSame('115.0', $applicant->height_cm);
        $this->assertSame('21.5', $applicant->weight_kg);
        $this->assertSame('anak_kandung', $applicant->family_status);
    }

    public function test_height_and_weight_accept_leading_zero_identifiers_for_nisn_and_kk(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant))
            ->assertSessionHasNoErrors();

        $applicant->refresh();
        $this->assertSame('0123456789', $applicant->nisn);
        $this->assertSame('0123456789012345', $applicant->family_card_number);
    }

    public function test_family_status_is_required_and_restricted_to_approved_options(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        // Missing value rejected.
        $payload = $this->validPayload($applicant);
        unset($payload['family_status']);
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $payload)
            ->assertSessionHasErrors('family_status');

        // Value outside the v2 master-data options rejected.
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['family_status' => 'anak_angkat']))
            ->assertSessionHasErrors('family_status');

        // Approved option accepted.
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['family_status' => 'anak_sambung']))
            ->assertSessionHasNoErrors();
        $this->assertSame('anak_sambung', $applicant->fresh()->family_status);
    }

    public function test_height_and_weight_are_required_with_sanity_bounds(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $payload = $this->validPayload($applicant);
        unset($payload['height_cm'], $payload['weight_kg']);
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $payload)
            ->assertSessionHasErrors(['height_cm', 'weight_kg']);

        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['height_cm' => '0', 'weight_kg' => '501']))
            ->assertSessionHasErrors(['height_cm', 'weight_kg']);

        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['height_cm' => '118.5', 'weight_kg' => '22.5']))
            ->assertSessionHasNoErrors();
        $applicant->refresh();
        $this->assertSame('118.5', $applicant->height_cm);
        $this->assertSame('22.5', $applicant->weight_kg);
    }

    public function test_siblings_count_accepts_v2_range_but_preserves_stored_historical_value(): void
    {
        [$user, $applicant] = $this->createApplicantUser(['siblings_count' => 15]);

        // Historical stored value 15 may be re-submitted unchanged (retain historical).
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['siblings_count' => 15]))
            ->assertSessionHasNoErrors();
        $this->assertSame(15, $applicant->fresh()->siblings_count);

        // New value above the v2 maximum of 12 is rejected.
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['siblings_count' => 13]))
            ->assertSessionHasErrors('siblings_count');

        // v2 range values are accepted.
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['siblings_count' => 12]))
            ->assertSessionHasNoErrors();
        $this->assertSame(12, $applicant->fresh()->siblings_count);
    }

    public function test_child_order_accepts_v2_maximum_twelve(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['child_order' => 12]))
            ->assertSessionHasNoErrors();
        $this->assertSame(12, $applicant->fresh()->child_order);

        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['child_order' => 13]))
            ->assertSessionHasErrors('child_order');
    }

    public function test_deprecated_student_phone_input_is_removed_and_legacy_value_preserved(): void
    {
        [$user, $applicant] = $this->createApplicantUser(['student_phone' => '081234567890']);

        // Update without student_phone: legacy value untouched.
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant))
            ->assertSessionHasNoErrors();
        $this->assertSame('081234567890', $applicant->fresh()->student_phone);

        // Tampered client-side student_phone must be ignored (no rule, no storage path).
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $this->validPayload($applicant, ['student_phone' => '089999999999']))
            ->assertSessionHasNoErrors();
        $this->assertSame('081234567890', $applicant->fresh()->student_phone);
    }

    public function test_social_assistance_number_is_nullable_under_v2(): void
    {
        [$user, $applicant] = $this->createApplicantUser(['social_assistance_number_encrypted' => null]);

        // Empty value accepted and stored as null (no invented number).
        $payload = $this->validPayload($applicant);
        $payload['social_assistance_number'] = '';
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertNull($applicant->fresh()->social_assistance_number);
        $this->assertNull($applicant->fresh()->getRawOriginal('social_assistance_number_encrypted'));

        // Value provided is encrypted and decryptable.
        $payload['social_assistance_number'] = '005123456789';
        $this->actingAs($user, 'web')
            ->post(route('applicant.biodata.update'), $payload)
            ->assertSessionHasNoErrors();
        $applicant->refresh();
        $this->assertNotNull($applicant->getRawOriginal('social_assistance_number_encrypted'));
        $this->assertSame('005123456789', $applicant->social_assistance_number);
    }

    public function test_biodata_form_renders_new_v2_fields_without_student_phone(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->get(route('applicant.biodata.edit'));

        $response->assertStatus(200);
        $response->assertSee('name="family_status"', false);
        $response->assertSee('name="height_cm"', false);
        $response->assertSee('name="weight_kg"', false);
        $response->assertDontSee('name="student_phone"', false);
    }
}
