<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Actions\Applicant\SelectAdmissionProgramAction;
use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\DocumentVerificationStatus;
use App\Enums\Gender;
use App\Enums\PreviousEducationLevel;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\ApplicantEducation;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationConsent;
use App\Models\RegistrationDocument;
use App\Models\RegistrationLog;
use App\Models\User;
use App\Services\Applicant\ApplicantProfileService;
use App\Services\Registration\RegistrationReadinessService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Support\NikManager;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\UploadPdfFixture;
use Tests\TestCase;

class RegistrationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Open a reopen window scoped to the given sections, as the admin flow does.
     *
     * @param  list<string>  $sections
     */
    private function reopenFor(Registration $registration, array $sections): void
    {
        $registration->reopenWindows()->create([
            'opened_by' => User::factory()->admin()->create()->id,
            'reason' => 'Koreksi pasca-pengajuan',
            'expires_at' => now()->addMinutes(30),
            'opened_at' => now(),
            'sections' => $sections,
        ]);
    }

    /**
     * The revision contract every post-submission write must carry.
     *
     * @return array{registration_id: int, expected_data_revision: int}
     */
    private function revisionFields(Registration $registration): array
    {
        $fresh = $registration->fresh();

        return ['registration_id' => $fresh->id, 'expected_data_revision' => $fresh->data_revision];
    }

    private function createRegistration(
        bool $complete = true,
        ?AdmissionPeriod $period = null,
        ?AdmissionPeriodProgram $periodProgram = null,
        ?DocumentRequirement $requirement = null
    ): array {
        $this->travelTo(Carbon::parse('2026-11-18 10:00:00'));

        $index = User::query()->count() + 1;
        $nik = sprintf('3573%012d', $index);
        $user = User::factory()->create([
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'nik_lookup_hash' => NikManager::hash($nik),
            'nik_encrypted' => NikManager::encrypt($nik),
        ]);
        $applicant = Applicant::factory()->create([
            'user_id' => $user->id,
            'full_name' => 'Calon Siswa Lengkap',
            'gender' => Gender::MALE,
            'birth_place' => 'Kota Madiun',
            'birth_date' => '2020-01-15',
            'child_order' => $complete ? 1 : null,
            'siblings_count' => $complete ? 1 : null,
        ]);

        $period ??= AdmissionPeriod::factory()->create([
            'name' => 'PPDB MIN 1 Kota Madiun 2026/2027',
            'academic_year' => '2026/2027',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
        ]);

        if ($periodProgram === null) {
            $program = Program::factory()->create([
                'code' => $index % 2 === 1 ? 'REGULER' : 'UNGGULAN',
                'name' => $index % 2 === 1 ? 'Program Reguler' : 'Program Unggulan',
                'is_active' => true,
            ]);
            $periodProgram = AdmissionPeriodProgram::factory()->create([
                'admission_period_id' => $period->id,
                'program_id' => $program->id,
                'is_active' => true,
            ]);
        }

        $registration = Registration::query()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'admission_period_program_id' => $periodProgram->id,
            'status' => RegistrationStatus::DRAFT,
            'data_revision' => 1,
        ]);

        $requirement ??= DocumentRequirement::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => $periodProgram->program_id,
            'name' => 'Akta Kelahiran',
            'is_required' => true,
        ]);

        if ($complete) {
            ApplicantAddress::factory()->create([
                'applicant_id' => $applicant->id,
                'address_line' => 'Jalan Merpati Nomor 10',
                'kelurahan' => 'Kejuron',
                'kecamatan' => 'Taman',
                'city' => 'Kota Madiun',
                'province' => 'Jawa Timur',
                'postal_code' => '63136',
                'distance_to_school_km' => 1.5,
            ]);
            ApplicantGuardian::factory()->father()->create([
                'applicant_id' => $applicant->id,
                'name' => 'Budi Santoso',
                'nik' => '3573010101750001',
                'education' => 'SMA/Sederajat',
                'occupation' => 'Wiraswasta',
                'monthly_income' => '2.500.001 - 3.500.000',
                'phone' => '081234567890',
                'is_alive' => true,
                'status_label' => 'Masih Hidup',
                'birth_place' => 'Madiun',
                'birth_date' => '1975-01-01',
                'residence' => 'Kota Madiun',
                'address_line' => 'Jalan Merpati Nomor 10',
                'rt' => '001',
                'rw' => '002',
                'postal_code' => '63136',
                'residence_status' => 'Rumah Orangtua',
            ]);
            ApplicantGuardian::factory()->mother()->create([
                'applicant_id' => $applicant->id,
                'name' => 'Siti Aminah',
                'nik' => '3573010101850002',
                'education' => 'SMA/Sederajat',
                'occupation' => 'Guru',
                'monthly_income' => '2.500.001 - 3.500.000',
                'phone' => '081234567891',
                'is_alive' => true,
                'status_label' => 'Masih Hidup',
                'birth_place' => 'Madiun',
                'birth_date' => '1980-01-01',
                'residence' => 'Kota Madiun',
                'address_line' => 'Jalan Merpati Nomor 10',
                'rt' => '001',
                'rw' => '002',
                'postal_code' => '63136',
                'residence_status' => 'Rumah Orangtua',
            ]);
            ApplicantEducation::factory()->create([
                'applicant_id' => $applicant->id,
                'education_level' => PreviousEducationLevel::NONE,
                'school_name' => 'TK Contoh',
                'npsn' => '12345678',
            ]);

            $path = 'ppdb/documents/registration-'.$registration->id.'.pdf';
            Storage::disk('ppdb_private')->put($path, "%PDF-1.4\ncomplete document");
            RegistrationDocument::factory()->create([
                'registration_id' => $registration->id,
                'document_requirement_id' => $requirement->id,
                'file_path' => $path,
                'original_name' => 'akta.pdf',
            ]);
        }

        return [
            'user' => $user,
            'applicant' => $applicant,
            'period' => $period,
            'periodProgram' => $periodProgram,
            'registration' => $registration,
            'requirement' => $requirement,
        ];
    }

    public function test_guest_is_redirected_from_registration_review(): void
    {
        $this->get(route('applicant.registration.review'))
            ->assertRedirect(route('login'));
    }

    public function test_review_masks_student_and_parent_nik_and_omits_private_paths(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $father = $data['applicant']->father;
        $fatherNik = '3573010101750001';
        $father->update(['nik' => $fatherNik]);

        $this->actingAs($data['user'])
            ->get(route('applicant.registration.review'))
            ->assertOk()
            ->assertSee($data['user']->getMaskedNik())
            ->assertSee(NikManager::mask($fatherNik))
            ->assertDontSee($data['user']->getDecryptedNik())
            ->assertDontSee($fatherNik)
            ->assertDontSee('storage/app/private')
            ->assertSee('Akta Kelahiran');
    }

    public function test_incomplete_registration_shows_missing_sections_and_cannot_be_submitted(): void
    {
        $data = $this->createRegistration(complete: false);

        $this->actingAs($data['user'])
            ->get(route('applicant.registration.review'))
            ->assertOk()
            ->assertSee('Data ayah')
            ->assertSee('Data ibu')
            ->assertSee('Alamat domisili')
            ->assertSee('Pendidikan sebelumnya')
            ->assertSee('Dokumen wajib')
            ->assertDontSee('name="consent"');

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
        $this->assertNull($data['registration']->fresh()->registration_number);
        $this->assertDatabaseCount('registration_consents', 0);
    }

    public function test_new_registration_requires_family_contacts_but_legacy_is_preserved(): void
    {
        $data = $this->createRegistration();
        $applicant = $data['applicant'];
        $data['registration']->delete();
        $registration = app(SelectAdmissionProgramAction::class)->execute($applicant, $data['periodProgram']->id, $data['period']);
        $this->assertTrue($registration->family_contact_required);
        $this->assertNull($registration->academic_year_config_revision_id);
        $service = app(RegistrationReadinessService::class);
        $missing = $service->profileMissing($applicant->fresh(), $registration);
        $this->assertContains('Kontak utama', $missing['contacts']);
        $this->assertContains('Penanggung jawab', $missing['contacts']);
        $summary = app(ApplicantProfileService::class)->getCompletionSummary($applicant->fresh(), $data['period']);
        $this->assertFalse($summary['contacts']['is_complete']);
        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $registration->fresh()->id, 'expected_data_revision' => $registration->fresh()->data_revision, 'consent' => '1', 'consent_name' => 'Synthetic'])->assertSessionHasErrors('registration');
        $applicant->update(['responsibility' => 'ayah_dan_ibu', 'primary_contact' => 'ayah']);
        $this->assertSame([], $service->profileMissing($applicant->fresh(), $registration)['contacts']);
        $registration->delete();
        $legacy = Registration::query()->create(['applicant_id' => $applicant->id, 'admission_period_id' => $data['period']->id, 'admission_period_program_id' => $data['periodProgram']->id, 'status' => RegistrationStatus::DRAFT, 'data_revision' => 1]);
        $applicant->update(['responsibility' => null, 'primary_contact' => null]);
        $this->assertSame([], $service->profileMissing($applicant->fresh(), $legacy->fresh())['contacts']);
    }

    public function test_v2_readiness_matches_dashboard_for_conditional_family_and_new_biodata(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $applicant = $data['applicant'];
        $applicant->update([
            'student_phone' => null,
            'social_assistance_number_encrypted' => null,
            'height_cm' => '115.0',
            'weight_kg' => '22.0',
            'family_status' => 'anak_kandung',
        ]);
        $applicant->father->update([
            'status_label' => 'Sudah Meninggal', 'is_alive' => false,
            'nik' => null, 'nik_encrypted' => null, 'nik_lookup_hash' => null,
            'birth_place' => null, 'birth_date' => null, 'phone' => null,
        ]);
        $applicant->mother->update(['phone' => null]);
        $readiness = app(RegistrationReadinessService::class);
        $profile = app(ApplicantProfileService::class);
        $sections = $readiness->assess($applicant->fresh(), $data['registration'], true)['sections'];
        $summary = $profile->getCompletionSummary($applicant->fresh(), $data['period']);
        foreach (['biodata', 'father', 'mother', 'guardian'] as $section) {
            $this->assertTrue($sections[$section]['is_complete'], $section);
            $this->assertTrue($summary[$section]['is_complete'], $section);
        }

        $applicant->update(['height_cm' => null]);
        $sections = $readiness->assess($applicant->fresh(), $data['registration'], true)['sections'];
        $this->assertContains('Tinggi badan', $sections['biodata']['missing']);
        $this->assertFalse($profile->getCompletionSummary($applicant->fresh(), $data['period'])['biodata']['is_complete']);
        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
            'consent' => '1', 'consent_name' => 'Ibu Sintetis',
        ])->assertSessionHasErrors('registration');
        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
    }

    public function test_historical_biodata_edit_can_omit_new_fields_without_overwriting_existing_values(): void
    {
        $data = $this->createRegistration();
        $data['registration']->update(['status' => RegistrationStatus::SUBMITTED, 'submitted_at' => now()]);
        $data['applicant']->update(['height_cm' => '115.0', 'weight_kg' => null, 'family_status' => null]);

        $this->reopenFor($data['registration'], ['biodata']);

        $payload = [
            'full_name' => 'Nama Sintetis Diperbarui', 'gender' => 'L',
            'birth_place' => 'Kota Madiun', 'birth_date' => '2020-01-15',
            'child_order' => 1, 'siblings_count' => 1,
            'height_cm' => '', 'weight_kg' => '', 'family_status' => '',
        ] + $this->revisionFields($data['registration']);
        $this->actingAs($data['user'])->post(route('applicant.biodata.update'), $payload)
            ->assertSessionHas('success');
        $applicant = $data['applicant']->fresh();
        $this->assertSame('115.0', $applicant->height_cm);
        $this->assertNull($applicant->weight_kg);
        $this->assertNull($applicant->family_status);
        $this->assertSame('Nama Sintetis Diperbarui', $applicant->full_name);

        $payload['height_cm'] = '116.0';
        $payload = array_merge($payload, $this->revisionFields($data['registration']));
        $this->actingAs($data['user'])->post(route('applicant.biodata.update'), $payload)
            ->assertSessionHas('success');
        $this->assertSame('116.0', $applicant->fresh()->height_cm);
        $log = $data['registration']->logs()->latest('id')->firstOrFail();
        $this->assertSame(['fields' => ['biodata.height_cm']], $log->changes);
    }

    public function test_missing_required_parent_fields_block_submission(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $data['applicant']->father->update(['birth_place' => null]);

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
        $this->assertNull($data['registration']->fresh()->registration_number);
    }

    public function test_submission_fails_closed_when_consent_configuration_is_missing(): void
    {
        $data = $this->createRegistration();
        config([
            'ppdb.registration.consent_statement' => '',
            'ppdb.registration.consent_version' => '',
        ]);

        $this->actingAs($data['user'])
            ->get(route('applicant.registration.review'))
            ->assertOk()
            ->assertDontSee('name="consent"')
            ->assertSee('Pernyataan persetujuan belum dikonfigurasi oleh madrasah');

        $this->withoutExceptionHandling();
        $this->expectException(ValidationException::class);

        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Orang Tua Siswa',
        ]);
    }

    public function test_successful_submission_records_consent_number_and_audit_log(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Budi Santoso',
                'registration_number' => 'ATTACKER-CONTROLLED',
                'status' => RegistrationStatus::DRAFT->value,
            ])
            ->assertRedirect(route('applicant.registration.review'))
            ->assertSessionHas('success');

        $registration = $data['registration']->fresh();
        $this->assertSame(RegistrationStatus::SUBMITTED, $registration->status);
        $this->assertNull($registration->registration_number);
        $this->assertNull($registration->queue_sequence);
        $this->assertNotNull($registration->submitted_at);
        $this->assertSame(1, $registration->data_revision);

        $consent = RegistrationConsent::query()->where('registration_id', $registration->id)->firstOrFail();
        $this->assertSame('Budi Santoso', $consent->accepted_by_name);
        $this->assertSame('v1.0', $consent->consent_version);
        $this->assertSame((string) config('ppdb.registration.consent_statement'), $consent->statement_text);
        $this->assertTrue($consent->is_agreed);

        $this->assertDatabaseHas('registration_logs', [
            'registration_id' => $registration->id,
            'action' => 'submitted',
            'from_revision' => 1,
            'to_revision' => 1,
        ]);
        $this->assertDatabaseCount('registration_pdf_versions', 0);

        $this->actingAs($data['user'])
            ->get(route('applicant.dashboard'))
            ->assertOk()
            ->assertSee('Anda tinggal menunggu')
            ->assertSee('Nomor pendaftaran muncul di sini setelah berkas diterima panitia.')
            ->assertSee('Sudah dikirim');
    }

    public function test_repeated_submission_is_idempotent_and_does_not_issue_another_number(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $payload = ['registration_id' => $data['registration']->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision, 'consent' => '1', 'consent_name' => 'Budi Santoso'];

        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), $payload);
        $firstRegistration = $data['registration']->fresh();
        $submittedAt = $firstRegistration->submitted_at?->toISOString();

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), $payload)
            ->assertRedirect(route('applicant.registration.review'));

        $registration = $data['registration']->fresh();
        $this->assertSame($firstRegistration->registration_number, $registration->registration_number);
        $this->assertSame($submittedAt, $registration->submitted_at?->toISOString());
        $this->assertDatabaseCount('registration_consents', 1);
        $this->assertDatabaseCount('registration_logs', 1);
        $this->assertDatabaseCount('yearly_registration_sequences', 0);
    }

    public function test_sequence_is_unique_and_increments_within_the_same_period_program(): void
    {
        Storage::fake('ppdb_private');
        $first = $this->createRegistration();
        $second = $this->createRegistration(
            period: $first['period'],
            periodProgram: $first['periodProgram'],
            requirement: $first['requirement'],
        );

        foreach ([$first, $second] as $data) {
            $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])->assertRedirect(route('applicant.registration.review'));
        }

        RegistrationDocument::query()->whereIn('registration_id', [$first['registration']->id, $second['registration']->id])->update([
            'verification_status' => DocumentVerificationStatus::APPROVED,
        ]);
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $action = app(ApproveAndAssignQueueNumberAction::class);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($first['registration']->fresh(), $admin);
        $action->execute($first['registration']->fresh(), $admin, null, null, $lease->generation);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($second['registration']->fresh(), $admin);
        $action->execute($second['registration']->fresh(), $admin, null, null, $lease->generation);

        $this->assertSame('270101', $first['registration']->fresh()->registration_number);
        $this->assertSame('270102', $second['registration']->fresh()->registration_number);
        $this->assertDatabaseCount('yearly_registration_sequences', 1);
    }

    public function test_registration_number_sequence_is_scoped_to_each_program(): void
    {
        Storage::fake('ppdb_private');
        $first = $this->createRegistration();
        $second = $this->createRegistration(period: $first['period']);

        foreach ([$first, $second] as $data) {
            $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])->assertRedirect(route('applicant.registration.review'));
        }

        RegistrationDocument::query()->whereIn('registration_id', [$first['registration']->id, $second['registration']->id])->update([
            'verification_status' => DocumentVerificationStatus::APPROVED,
        ]);
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $action = app(ApproveAndAssignQueueNumberAction::class);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($first['registration']->fresh(), $admin);
        $action->execute($first['registration']->fresh(), $admin, null, null, $lease->generation);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($second['registration']->fresh(), $admin);
        $action->execute($second['registration']->fresh(), $admin, null, null, $lease->generation);

        $this->assertSame('270101', $first['registration']->fresh()->registration_number);
        $this->assertSame('270102', $second['registration']->fresh()->registration_number);
        $this->assertDatabaseCount('yearly_registration_sequences', 1);
    }

    public function test_registration_number_sequence_does_not_reset_across_periods_in_the_same_academic_year(): void
    {
        Storage::fake('ppdb_private');
        $first = $this->createRegistration();
        $this->actingAs($first['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $first['registration']->fresh()->id, 'expected_data_revision' => $first['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Orang Tua Siswa',
        ])->assertRedirect(route('applicant.registration.review'));
        $first['period']->update(['status' => AdmissionPeriodStatus::CLOSED, 'is_active' => false]);
        $secondPeriod = AdmissionPeriod::factory()->create([
            'name' => 'PPDB MIN 1 Kota Madiun 2026/2027 - Periode Kedua',
            'academic_year' => '2026/2027',
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
        ]);
        $secondPeriodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $secondPeriod->id,
            'program_id' => $first['periodProgram']->program_id,
            'is_active' => true,
        ]);
        $secondRequirement = DocumentRequirement::factory()->create([
            'admission_period_id' => $secondPeriod->id,
            'program_id' => $first['periodProgram']->program_id,
            'is_required' => true,
        ]);
        $second = $this->createRegistration(
            period: $secondPeriod,
            periodProgram: $secondPeriodProgram,
            requirement: $secondRequirement,
        );

        $this->actingAs($second['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $second['registration']->fresh()->id, 'expected_data_revision' => $second['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Orang Tua Siswa',
        ])->assertRedirect(route('applicant.registration.review'));

        RegistrationDocument::query()->whereIn('registration_id', [$first['registration']->id, $second['registration']->id])->update([
            'verification_status' => DocumentVerificationStatus::APPROVED,
        ]);
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $action = app(ApproveAndAssignQueueNumberAction::class);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($first['registration']->fresh(), $admin);
        $action->execute($first['registration']->fresh(), $admin, null, null, $lease->generation);
        $lease = app(RegistrationReviewLeaseService::class)->acquire($second['registration']->fresh(), $admin);
        $action->execute($second['registration']->fresh(), $admin, null, null, $lease->generation);

        $this->assertSame('270101', $first['registration']->fresh()->registration_number);
        $this->assertSame('270102', $second['registration']->fresh()->registration_number);
        $this->assertDatabaseCount('yearly_registration_sequences', 1);
    }

    public function test_migration_backfills_the_highest_legacy_sequence_per_academic_year_and_program(): void
    {
        $first = $this->createRegistration();
        $secondPeriod = AdmissionPeriod::factory()->create([
            'name' => 'PPDB MIN 1 Kota Madiun 2026/2027 - Periode Kedua',
            'academic_year' => str_replace('/', '-', $first['period']->academic_year),
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'status' => AdmissionPeriodStatus::DRAFT,
            'is_active' => false,
        ]);
        $secondPeriodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $secondPeriod->id,
            'program_id' => $first['periodProgram']->program_id,
            'is_active' => true,
        ]);

        DB::table('registration_sequences')->insert([
            [
                'admission_period_program_id' => $first['periodProgram']->id,
                'last_sequence' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'admission_period_program_id' => $secondPeriodProgram->id,
                'last_sequence' => 7,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        Schema::drop('registration_number_sequences');

        $migration = require database_path('migrations/2026_11_18_151640_create_registration_number_sequences_table.php');
        $migration->up();

        $this->assertDatabaseCount('registration_number_sequences', 1);
        $this->assertDatabaseHas('registration_number_sequences', [
            'academic_year' => str_replace('/', '-', $first['period']->academic_year),
            'program_id' => $first['periodProgram']->program_id,
            'last_sequence' => 7,
        ]);
    }

    public function test_program_code_outside_the_approved_set_blocks_submission(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $data['periodProgram']->program->update(['code' => 'REGULER2']);

        $this->actingAs($data['user'])
            ->from(route('applicant.registration.review'))
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
        $this->assertNull($data['registration']->fresh()->registration_number);
        $this->assertDatabaseCount('registration_number_sequences', 0);
    }

    public function test_unconfigured_required_documents_block_submission_but_optional_documents_do_not(): void
    {
        Storage::fake('ppdb_private');
        $required = $this->createRegistration();
        $required['registration']->documents()->delete();

        $this->from(route('applicant.registration.review'))
            ->actingAs($required['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $required['registration']->fresh()->id, 'expected_data_revision' => $required['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $required['registration']->fresh()->status);
        $required['period']->update([
            'status' => AdmissionPeriodStatus::CLOSED,
            'is_active' => false,
            'end_date' => now()->subDay(),
        ]);

        $optionalPeriod = AdmissionPeriod::factory()->create([
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'status' => AdmissionPeriodStatus::ACTIVE,
            'is_active' => true,
        ]);
        $optional = $this->createRegistration(period: $optionalPeriod);
        $optional['requirement']->update(['is_required' => false]);

        $this->actingAs($optional['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $optional['registration']->fresh()->id, 'expected_data_revision' => $optional['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertRedirect(route('applicant.registration.review'));

        $this->assertSame(RegistrationStatus::SUBMITTED, $optional['registration']->fresh()->status);
    }

    public function test_closed_period_blocks_submission(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $data['period']->update([
            'status' => AdmissionPeriodStatus::CLOSED,
            'is_active' => false,
            'end_date' => now()->subDay(),
        ]);

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
        $this->assertNull($data['registration']->fresh()->registration_number);
        $this->assertDatabaseCount('registration_number_sequences', 0);
    }

    public function test_inactive_program_blocks_submission(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $data['periodProgram']->update(['is_active' => false]);

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
        $this->assertNull($data['registration']->fresh()->registration_number);
    }

    public function test_inactive_program_record_blocks_submission(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $data['periodProgram']->program->update(['is_active' => false]);

        $this->actingAs($data['user'])
            ->post(route('applicant.registration.submit'), [
                'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $data['registration']->fresh()->status);
        $this->assertNull($data['registration']->fresh()->registration_number);
    }

    public function test_applicant_cannot_submit_another_applicants_registration(): void
    {
        Storage::fake('ppdb_private');
        $owner = $this->createRegistration();
        $other = $this->createRegistration(
            complete: false,
            period: $owner['period'],
            periodProgram: $owner['periodProgram'],
            requirement: $owner['requirement'],
        );

        $this->actingAs($other['user'])
            ->post(route('applicant.registration.submit'), [
                'expected_data_revision' => $other['registration']->fresh()->data_revision,
                'registration_id' => $owner['registration']->id,
                'registration_number' => 'ATTACKER-CONTROLLED',
                'status' => RegistrationStatus::SUBMITTED->value,
                'consent' => '1',
                'consent_name' => 'Orang Tua Siswa',
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame(RegistrationStatus::DRAFT, $owner['registration']->fresh()->status);
        $this->assertNull($owner['registration']->fresh()->registration_number);
        $this->assertSame(RegistrationStatus::DRAFT, $other['registration']->fresh()->status);
    }

    public function test_post_submission_profile_edit_increments_revision_and_records_redacted_fields(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Budi Santoso',
        ]);
        $registration = $data['registration']->fresh();
        $registrationNumber = $registration->registration_number;
        $submittedAt = $registration->submitted_at?->toISOString();
        $nik = $data['user']->getDecryptedNik();

        $this->reopenFor($registration, ['biodata']);

        $this->actingAs($data['user'])
            ->post(route('applicant.biodata.update'), [
                'full_name' => 'Nama Diperbarui',
                'gender' => 'L',
                'birth_place' => 'Kota Madiun',
                'birth_date' => '2020-01-15',
                'nisn' => $data['applicant']->nisn,
                'child_order' => 1,
                'siblings_count' => 1,
            ] + $this->revisionFields($registration))
            ->assertSessionHas('success');

        $registration->refresh();
        $this->assertSame(RegistrationStatus::SUBMITTED, $registration->status);
        $this->assertSame($registrationNumber, $registration->registration_number);
        $this->assertSame($submittedAt, $registration->submitted_at?->toISOString());
        $this->assertSame(2, $registration->data_revision);
        $this->assertSame('Nama Diperbarui', $data['applicant']->fresh()->full_name);

        $log = RegistrationLog::query()
            ->where('registration_id', $registration->id)
            ->where('action', 'updated_after_submission')
            ->firstOrFail();
        $this->assertSame(['fields' => ['biodata.full_name']], $log->changes);
        $this->assertStringNotContainsString($nik, json_encode($log->changes, JSON_THROW_ON_ERROR));
    }

    public function test_no_op_profile_edit_does_not_increment_revision(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Budi Santoso',
        ]);

        $this->actingAs($data['user'])
            ->post(route('applicant.biodata.update'), [
                'full_name' => $data['applicant']->full_name,
                'gender' => 'L',
                'birth_place' => 'Kota Madiun',
                'birth_date' => '2020-01-15',
                'nisn' => $data['applicant']->nisn,
                'child_order' => 1,
                'siblings_count' => 1,
            ]);

        $this->assertSame(1, $data['registration']->fresh()->data_revision);
        $this->assertDatabaseCount('registration_logs', 1);
    }

    public function test_applicant_cannot_edit_submitted_registration_after_period_closes(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Budi Santoso',
        ]);
        $data['period']->update([
            'status' => AdmissionPeriodStatus::CLOSED,
            'is_active' => false,
            'end_date' => now()->subDay(),
        ]);

        $this->actingAs($data['user'])
            ->post(route('applicant.biodata.update'), [
                'full_name' => 'Nama Tidak Boleh Berubah',
                'gender' => 'L',
                'birth_place' => 'Kota Madiun',
                'birth_date' => '2020-01-15',
                'nisn' => $data['applicant']->nisn,
                'child_order' => 1,
                'siblings_count' => 1,
            ])
            ->assertSessionHasErrors('registration');

        $this->assertSame('Calon Siswa Lengkap', $data['applicant']->fresh()->full_name);
        $this->assertSame(RegistrationStatus::SUBMITTED, $data['registration']->fresh()->status);
        $this->assertSame(1, $data['registration']->fresh()->data_revision);
        $this->assertDatabaseCount('registration_logs', 1);
    }

    public function test_submitted_document_replacement_is_audited_and_keeps_the_historical_file(): void
    {
        Storage::fake('ppdb_private');
        $data = $this->createRegistration();
        $this->actingAs($data['user'])->post(route('applicant.registration.submit'), [
            'registration_id' => $data['registration']->fresh()->id, 'expected_data_revision' => $data['registration']->fresh()->data_revision,
            'consent' => '1',
            'consent_name' => 'Budi Santoso',
        ]);

        $document = RegistrationDocument::query()
            ->where('registration_id', $data['registration']->id)
            ->firstOrFail();
        $oldPath = $document->file_path;

        $this->reopenFor($data['registration'], ['documents']);

        $this->actingAs($data['user'])
            ->post(route('applicant.documents.upload', $data['requirement']->id), [
                'file' => UploadedFile::fake()->createWithContent('akta-baru.pdf', UploadPdfFixture::bytes()),
                'reason' => 'Memperbarui hasil pindai',
            ] + $this->revisionFields($data['registration']))
            ->assertRedirect(route('applicant.documents.index'));

        $document->refresh();
        $this->assertNotSame($oldPath, $document->file_path);
        Storage::disk('ppdb_private')->assertExists($oldPath);
        Storage::disk('ppdb_private')->assertExists($document->file_path);
        $this->assertDatabaseHas('registration_document_revisions', [
            'registration_document_id' => $document->id,
            'file_path' => $oldPath,
        ]);
        $this->assertSame(2, $data['registration']->fresh()->data_revision);
        $this->assertSame(
            ['fields' => ['documents']],
            RegistrationLog::query()->where('action', 'updated_after_submission')->firstOrFail()->changes,
        );
    }
}
