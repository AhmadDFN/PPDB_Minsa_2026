<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\GuardianRelationship;
use App\Models\AdministrativeRegion;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\ApplicantGuardian;
use App\Models\Registration;
use App\Models\User;
use App\Support\NikManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicantParentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_rehearsal_missing_contacts_keep_draft_and_warn_before_next_step(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $period = AdmissionPeriod::where('is_active', true)->sole();
        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id, 'admission_period_id' => $period->id,
            'admission_period_program_id' => null, 'family_contact_required' => true,
        ]);
        $this->actingAs($user)->post(route('applicant.parents.update'), $this->completeParentPayload() + [
            'nav_action' => 'next', '_draft_registration_id' => $registration->id,
            '_draft_data_revision' => $registration->data_revision, '_draft_section_revision' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect(route('applicant.parents.edit'))->assertSessionHas('warning');
        $this->assertNotNull($applicant->fresh()->father);
        $this->get(route('applicant.parents.edit'))->assertSee('Penanggung jawab wajib dipilih.')->assertSee('Kontak utama wajib dipilih.');
    }

    private function completeParentPayload(): array
    {
        $parent = [
            'name' => 'Parent Test',
            'nik' => '3573010101800001',
            'birth_place' => 'Madiun',
            'birth_date' => '1980-01-01',
            'status_label' => 'Masih Hidup',
            'education' => 'D4/S1',
            'occupation' => 'PNS',
            'monthly_income' => '2.500.001 - 3.500.000',
            'phone' => '081234567890',
            'residence' => 'Kota Madiun',
            'address_line' => 'Jl. Sitinggil No. 1',
            'rt' => '001',
            'rw' => '002',
            'province' => 'Jawa Timur',
            'city' => 'Kota Madiun',
            'kecamatan' => 'Taman',
            'kelurahan' => 'Demangan',
            'postal_code' => '63136',
            'residence_status' => 'Rumah Orangtua',
        ];
        $payload = [];
        foreach (['father', 'mother'] as $prefix) {
            foreach ($parent as $field => $value) {
                $payload[$prefix.'_'.$field] = $value;
            }
        }
        $payload['has_guardian'] = '0';

        return $payload;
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

    public function test_contact_selection_is_owned_atomic_and_does_not_change_account_phone(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $phone = $user->phone;
        $payload = array_merge($this->completeParentPayload(), [
            'responsibility' => 'ayah_dan_ibu', 'primary_contact' => 'ayah',
            'alternative_contact' => 'ibu', 'mother_phone' => '081234567891',
        ]);
        $this->actingAs($user)->post(route('applicant.parents.update'), $payload)->assertSessionHas('success');
        $applicant->refresh();
        $this->assertSame('ayah_dan_ibu', $applicant->responsibility);
        $this->assertSame('ayah', $applicant->primary_contact);
        $this->assertSame('ibu', $applicant->alternative_contact);
        $this->assertSame($phone, $user->fresh()->phone);
        $invalid = array_replace($payload, ['father_status_label' => 'Sudah Meninggal', 'father_name' => 'Should roll back']);
        $this->actingAs($user)->post(route('applicant.parents.update'), $invalid)->assertSessionHasErrors('primary_contact');
        $this->assertTrue($applicant->father()->firstOrFail()->is_alive);
        $this->assertSame('Parent Test', $applicant->father()->firstOrFail()->name);
        $this->actingAs($user)->post(route('applicant.parents.update'), array_replace($payload, ['primary_contact' => 'wali']))->assertSessionHasErrors('primary_contact');
        $this->actingAs($user)->post(route('applicant.parents.update'), array_replace($payload, ['alternative_contact' => 'ayah']))->assertSessionHasErrors('alternative_contact');
        $this->actingAs($user)->post(route('applicant.parents.update'), array_replace($payload, ['primary_contact' => '99999']))->assertSessionHasErrors('primary_contact');
        $this->actingAs($user)->post(route('applicant.parents.update'), array_replace($payload, ['father_phone' => '']))->assertSessionHasErrors('primary_contact');
        $this->assertSame('ayah', $applicant->fresh()->primary_contact);
        $this->actingAs($user)->post(route('applicant.parents.update'), array_replace($payload, ['primary_contact' => 'ibu', 'alternative_contact' => '']))->assertSessionHas('success');
        $this->assertSame('ibu', $applicant->fresh()->primary_contact);
        $this->assertNull($applicant->fresh()->alternative_contact);
        $this->actingAs($user)->post(route('applicant.parents.update'), $this->completeParentPayload())->assertSessionHas('success');
        $this->assertSame('ibu', $applicant->fresh()->primary_contact);
    }

    public function test_guest_cannot_view_parents_form(): void
    {
        $response = $this->get(route('applicant.parents.edit'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_applicant_can_view_parents_form(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->get(route('applicant.parents.edit'));

        $response->assertStatus(200);
        $response->assertSee('Data Orang Tua');
        $response->assertSee('Data Ayah Kandung');
        $response->assertSee('Data Ibu Kandung');
        $response->assertSee('Data Wali');
    }

    public function test_applicant_can_save_father_and_mother_data(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), array_merge($this->completeParentPayload(), [
            // Father
            'father_name' => 'Bambang Sudibyo',
            'father_nik' => '3573010101800001',
            'father_education' => 'D4/S1',
            'father_occupation' => 'PNS',
            'father_monthly_income' => '2.500.001 - 3.500.000',
            'father_phone' => '081234567890',

            // Mother
            'mother_name' => 'Siti Aminah',
            'mother_nik' => '3573010101850002',
            'mother_education' => 'D4/S1',
            'mother_occupation' => 'Guru/Dosen',
            'mother_monthly_income' => '2.500.001 - 3.500.000',
            'mother_phone' => '081234567891',

            'has_guardian' => '0',
            'nav_action' => 'save',
        ]));

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::FATHER->value,
            'name' => 'Bambang Sudibyo',
            'occupation' => 'PNS',
        ]);

        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::MOTHER->value,
            'name' => 'Siti Aminah',
            'occupation' => 'Guru/Dosen',
        ]);

        $this->assertSame(2, ApplicantGuardian::where('applicant_id', $applicant->id)->count());

        $father = ApplicantGuardian::query()
            ->where('applicant_id', $applicant->id)
            ->where('relationship_type', GuardianRelationship::FATHER->value)
            ->firstOrFail();
        $this->assertSame('3573010101800001', $father->nik);
        $this->assertNull($father->getRawOriginal('nik'));
        $this->assertNotNull($father->getRawOriginal('nik_encrypted'));
        $this->assertArrayNotHasKey('nik_encrypted', $father->toArray());
    }

    public function test_applicant_can_save_optional_guardian(): void
    {
        [$user, $applicant] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), array_merge($this->completeParentPayload(), [
            'father_name' => 'Bambang Sudibyo',
            'father_nik' => '3573010101800001',
            'father_status_label' => 'Masih Hidup',
            'father_education' => 'D4/S1',
            'father_occupation' => 'Wiraswasta',
            'father_monthly_income' => '2.500.001 - 3.500.000',
            'father_phone' => '081234567890',
            'mother_name' => 'Siti Aminah',
            'mother_nik' => '3573010101850002',
            'mother_status_label' => 'Masih Hidup',
            'mother_education' => 'D4/S1',
            'mother_occupation' => 'Tidak bekerja',
            'mother_monthly_income' => '2.500.001 - 3.500.000',
            'mother_phone' => '081234567891',

            // Guardian
            'has_guardian' => '1',
            'guardian_name' => 'H. Abdul Qodir',
            'guardian_nik' => '3573010101600003',
            'guardian_status_label' => 'Masih Hidup',
            'guardian_birth_place' => 'Madiun',
            'guardian_birth_date' => '1960-01-01',
            'guardian_education' => 'SMA/Sederajat',
            'guardian_monthly_income' => '2.500.001 - 3.500.000',
            'guardian_phone' => '081299998888',
            'guardian_residence' => 'Kota Madiun',
            'guardian_address_line' => 'Jl. Merpati No. 2',
            'guardian_rt' => '003',
            'guardian_rw' => '004',
            'guardian_province' => 'Jawa Timur',
            'guardian_city' => 'Kota Madiun',
            'guardian_kecamatan' => 'Taman',
            'guardian_kelurahan' => 'Demangan',
            'guardian_postal_code' => '63136',
            'guardian_residence_status' => 'Rumah Saudara/Kerabat',
            'guardian_occupation' => 'Pensiunan',
            'nav_action' => 'next',
        ]));

        $response->assertRedirect(route('applicant.education.edit'));

        $this->assertSame(3, ApplicantGuardian::where('applicant_id', $applicant->id)->count());
        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::GUARDIAN->value,
            'name' => 'H. Abdul Qodir',
        ]);

        // When subsequently toggled off, guardian record is removed
        $payload = array_merge($this->completeParentPayload(), [
            'father_name' => 'Bambang Sudibyo',
            'father_nik' => '3573010101800001',
            'father_education' => 'D4/S1',
            'father_occupation' => 'Wiraswasta',
            'father_monthly_income' => '2.500.001 - 3.500.000',
            'father_phone' => '081234567890',
            'mother_name' => 'Siti Aminah',
            'mother_nik' => '3573010101850002',
            'mother_education' => 'D4/S1',
            'mother_occupation' => 'Tidak bekerja',
            'mother_monthly_income' => '2.500.001 - 3.500.000',
            'mother_phone' => '081234567891',
            'nav_action' => 'save',
        ]);
        unset($payload['has_guardian']);
        $user->unsetRelation('applicant');

        $this->actingAs($user, 'web')->post(route('applicant.parents.update'), $payload);

        $this->assertSame(2, ApplicantGuardian::where('applicant_id', $applicant->id)->count());
        $this->assertDatabaseMissing('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::GUARDIAN->value,
        ]);
    }

    public function test_living_parents_require_known_details(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), [
            'father_status_label' => 'Masih Hidup',
            'father_name' => '',
            'father_occupation' => '',
            'mother_status_label' => 'Masih Hidup',
            'mother_name' => '',
            'mother_occupation' => '',
        ]);

        $response->assertSessionHasErrors([
            'father_name',
            'father_nik',
            'father_education',
            'father_occupation',
            'father_monthly_income',
            'father_birth_place',
            'father_birth_date',
            'father_residence',
            'father_address_line',
            'mother_name',
            'mother_nik',
            'mother_education',
            'mother_occupation',
            'mother_monthly_income',
            'mother_birth_place',
            'mother_birth_date',
            'mother_residence',
            'mother_address_line',
        ]);
    }

    public function test_alive_guardian_name_is_required_if_guardian_is_checked(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), [
            'father_name' => 'Ayah',
            'father_nik' => '3573010101800001',
            'father_status_label' => 'Masih Hidup',
            'father_education' => 'SMA/SMK',
            'father_occupation' => 'Swasta',
            'father_monthly_income' => '3.000.000 - 5.000.000',
            'father_phone' => '081234567890',
            'mother_name' => 'Ibu',
            'mother_nik' => '3573010101850002',
            'mother_status_label' => 'Masih Hidup',
            'mother_education' => 'SMA/SMK',
            'mother_occupation' => 'Swasta',
            'mother_monthly_income' => '3.000.000 - 5.000.000',
            'mother_phone' => '081234567891',
            'has_guardian' => '1',
            'guardian_status_label' => 'Masih Hidup',
            'guardian_name' => '', // Empty
        ]);

        $response->assertSessionHasErrors(['guardian_name']);
    }

    public function test_deceased_parent_and_unknown_guardian_can_be_saved_without_unavailable_details(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $payload = $this->completeParentPayload();

        foreach (array_keys($payload) as $key) {
            if (str_starts_with($key, 'father_')) {
                unset($payload[$key]);
            }
        }

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), array_merge($payload, [
            'father_status_label' => 'Sudah Meninggal',
            'mother_name' => 'Siti Aminah',
            'mother_nik' => '3573010101850002',
            'mother_status_label' => 'Masih Hidup',
            'mother_education' => 'D4/S1',
            'mother_occupation' => 'Guru/Dosen',
            'mother_monthly_income' => '2.500.001 - 3.500.000',
            'mother_phone' => '081234567891',
            'has_guardian' => '1',
            'guardian_status_label' => 'Tidak di ketahui',
            'nav_action' => 'save',
        ]));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::FATHER->value,
            'name' => null,
            'nik' => null,
            'nik_encrypted' => null,
            'nik_lookup_hash' => null,
            'status_label' => 'Sudah Meninggal',
            'birth_place' => null,
        ]);
        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::GUARDIAN->value,
            'name' => null,
            'status_label' => 'Tidak di ketahui',
            'nik_encrypted' => null,
        ]);
    }

    public function test_known_partial_parent_names_are_accepted(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $payload = $this->completeParentPayload();

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), array_merge($payload, [
            'father_name' => 'A',
            'mother_name' => 'S',
            'nav_action' => 'save',
        ]));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::FATHER->value,
            'name' => 'A',
        ]);
        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::MOTHER->value,
            'name' => 'S',
        ]);
    }

    public function test_omitted_existing_parent_values_are_preserved_when_status_changes(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $payload = $this->completeParentPayload();
        $payload['father_name'] = 'Nama Ayah Tersimpan';
        $payload['father_nik'] = '3573010101800001';

        $this->actingAs($user, 'web')->post(route('applicant.parents.update'), $payload)
            ->assertSessionHas('success');

        foreach (array_keys($payload) as $key) {
            if (str_starts_with($key, 'father_') && $key !== 'father_status_label') {
                unset($payload[$key]);
            }
        }
        $payload['father_status_label'] = 'Sudah Meninggal';
        $payload['nav_action'] = 'save';
        $user->unsetRelation('applicant');

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), $payload);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('applicant_guardians', [
            'applicant_id' => $applicant->id,
            'relationship_type' => GuardianRelationship::FATHER->value,
            'name' => 'Nama Ayah Tersimpan',
            'nik' => null,
            'status_label' => 'Sudah Meninggal',
        ]);
    }

    public function test_omitted_birth_dates_are_preserved_for_all_family_members(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        $payload = $this->completeParentPayload();
        foreach (['father', 'mother', 'guardian'] as $prefix) {
            $payload[$prefix.'_status_label'] = 'Sudah Meninggal';
        }
        $payload['has_guardian'] = '1';
        $payload['father_birth_date'] = '1980-01-01';
        $payload['mother_birth_date'] = '1982-02-02';
        $payload['guardian_birth_date'] = '1965-03-03';
        $this->actingAs($user)->post(route('applicant.parents.update'), $payload)->assertSessionHas('success');

        $expectedDates = ['father' => '1980-01-01', 'mother' => '1982-02-02', 'guardian' => '1965-03-03'];
        foreach ($expectedDates as $relationship => $date) {
            $this->assertSame($date, $applicant->{$relationship}()->firstOrFail()->birth_date?->format('Y-m-d'));
            unset($payload[$relationship.'_birth_date']);
        }
        $user->unsetRelation('applicant');
        $this->post(route('applicant.parents.update'), $payload)->assertSessionHas('success');

        foreach ($expectedDates as $relationship => $date) {
            $this->assertSame($date, $applicant->{$relationship}()->firstOrFail()->birth_date?->format('Y-m-d'), 'Omitted '.$relationship.' birth date must remain stored.');
        }

        // An explicitly cleared optional value is distinct from an omitted field.
        $user->unsetRelation('applicant');
        $payload['father_birth_date'] = '';
        $payload['mother_birth_date'] = '1983-04-04';
        $this->post(route('applicant.parents.update'), $payload)->assertSessionHas('success');
        $this->assertNull($applicant->father()->firstOrFail()->birth_date);
        $this->assertSame('1983-04-04', $applicant->mother()->firstOrFail()->birth_date?->format('Y-m-d'));
        $this->assertSame('1965-03-03', $applicant->guardian()->firstOrFail()->birth_date?->format('Y-m-d'));
    }

    public function test_parent_form_preserves_legacy_status_and_explicit_unknown_status(): void
    {
        [$user, $applicant] = $this->createApplicantUser();
        ApplicantGuardian::factory()->father()->create([
            'applicant_id' => $applicant->id, 'is_alive' => false, 'status_label' => null,
        ]);
        ApplicantGuardian::factory()->mother()->create([
            'applicant_id' => $applicant->id, 'is_alive' => false, 'status_label' => 'Tidak di ketahui',
        ]);
        ApplicantGuardian::factory()->create([
            'applicant_id' => $applicant->id, 'relationship_type' => GuardianRelationship::GUARDIAN,
            'is_alive' => false, 'status_label' => null,
        ]);

        $response = $this->actingAs($user)->get(route('applicant.parents.edit'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        foreach (['father' => 'Sudah Meninggal', 'mother' => 'Tidak di ketahui', 'guardian' => 'Sudah Meninggal'] as $prefix => $expected) {
            $selected = $xpath->query('//select[@name="'.$prefix.'_status_label"]/option[@selected]');
            $this->assertSame(1, $selected->length);
            $this->assertSame($expected, $selected->item(0)->getAttribute('value'));
        }

        // A legacy living record must not be converted to deceased, and explicit status wins.
        $applicant->father()->update(['is_alive' => true]);
        $applicant->guardian()->update(['status_label' => 'Tidak di ketahui']);
        $user->unsetRelation('applicant');
        $response = $this->get(route('applicant.parents.edit'))->assertOk();
        @$document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame('Masih Hidup', $xpath->query('//select[@name="father_status_label"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame('Tidak di ketahui', $xpath->query('//select[@name="guardian_status_label"]/option[@selected]')->item(0)->getAttribute('value'));
    }

    public function test_unrecorded_parents_have_no_preselected_answers(): void
    {
        [$user] = $this->createApplicantUser();

        $response = $this->actingAs($user)->get(route('applicant.parents.edit'))->assertOk();

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        foreach (['father', 'mother', 'guardian'] as $prefix) {
            foreach (['status_label', 'education', 'occupation', 'monthly_income', 'residence_status'] as $field) {
                $selected = $xpath->query('//select[@name="'.$prefix.'_'.$field.'"]/option[@selected]');
                $this->assertSame(1, $selected->length, $prefix.'_'.$field);
                $this->assertSame('', $selected->item(0)->getAttribute('value'), $prefix.'_'.$field);
            }
        }
    }

    public function test_parent_region_codes_must_match_the_selected_parent_region(): void
    {
        [$user] = $this->createApplicantUser();
        AdministrativeRegion::query()->create([
            'code' => '35',
            'level' => 1,
            'name' => 'Jawa Timur',
        ]);
        AdministrativeRegion::query()->create([
            'code' => '33',
            'level' => 1,
            'name' => 'Jawa Tengah',
        ]);
        AdministrativeRegion::query()->create([
            'code' => '3375',
            'parent_code' => '33',
            'level' => 2,
            'name' => 'Kota Surakarta',
        ]);

        $response = $this->actingAs($user, 'web')->post(route('applicant.parents.update'), array_merge($this->completeParentPayload(), [
            'father_province_code' => '35',
            'father_city_code' => '3375',
        ]));

        $response->assertSessionHasErrors(['father_city_code']);
    }
}
