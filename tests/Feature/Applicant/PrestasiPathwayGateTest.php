<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Actions\Applicant\SelectAdmissionProgramAction;
use App\Actions\Registration\ApproveAndAssignQueueNumberAction;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\ApplicantAddress;
use App\Models\ApplicantEducation;
use App\Models\ApplicantGuardian;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Document\DocumentCompletenessService;
use App\Services\Document\DocumentRequirementService;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\RegistrationReadinessService;
use App\Services\Registration\RegistrationReviewLeaseService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PrestasiPathwayGateTest extends TestCase
{
    use RefreshDatabase;

    private function period(): AdmissionPeriod
    {
        return AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(2), 'end_date' => now()->addDays(5),
            'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDay(),
        ]);
    }

    private function registration(AdmissionPeriod $period, string $pathway): Registration
    {
        $user = User::factory()->applicant()->create(['password_is_initial' => false]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);

        return Registration::factory()->create([
            'applicant_id' => $applicant->id, 'admission_period_id' => $period->id,
            'admission_period_program_id' => null, 'pathway' => $pathway,
        ]);
    }

    private function recommendation(AdmissionPeriod $period): DocumentRequirement
    {
        return DocumentRequirement::factory()->create([
            'admission_period_id' => $period->id, 'program_id' => null,
            'code' => 'SURAT_REKOMENDASI_PRESTASI', 'is_required' => true,
            'name' => 'Surat rekomendasi sintetis', 'allowed_mimes' => 'application/pdf',
        ]);
    }

    public function test_private_open_only_for_owned_prestasi_registration_and_autosave(): void
    {
        $period = $this->period();
        $private = $this->registration($period, 'prestasi');
        $public = $this->registration($period, 'umum');
        $service = app(RegistrationEditService::class);
        $this->assertTrue($service->canEdit($private));
        $this->assertFalse($service->canEdit($public));
        $this->assertFalse($service->canEdit(null));
        $url = '/pendaftar/draf/'.$private->id.'/education';
        $this->actingAs($private->applicant->user)->getJson($url)->assertOk();
        $this->actingAs($public->applicant->user)->getJson($url)->assertNotFound();
        $this->getJson('/pendaftar/draf/'.$public->id.'/education')->assertStatus(409);
    }

    public function test_private_program_selection_cannot_create_public_draft_or_use_public_window(): void
    {
        $period = $this->period();
        $private = $this->registration($period, 'prestasi');
        $public = $this->registration($period, 'umum');
        $program = AdmissionPeriodProgram::factory()->create(['admission_period_id' => $period->id, 'is_active' => true]);
        $action = app(SelectAdmissionProgramAction::class);
        $this->assertSame($program->id, $action->execute($private->applicant, $program->id, $period)->admission_period_program_id);
        try {
            $action->execute($public->applicant, $program->id, $period);
            $this->fail('Public path accepted in private window');
        } catch (\InvalidArgumentException) {
            $this->assertNull($public->fresh()->admission_period_program_id);
        }
        $this->travel(3)->days();
        $this->assertFalse(app(RegistrationEditService::class)->canEdit($private->fresh()));
        $this->assertTrue(app(RegistrationEditService::class)->canEdit($public->fresh()));
        $this->expectException(ValidationException::class);
        app(RegistrationEditService::class)->run($private->applicant, $private->applicant->user, null, null, fn () => true);
    }

    public function test_missing_recommendation_config_and_source_fail_closed_and_umum_does_not_see_it(): void
    {
        Storage::fake('ppdb_private');
        $period = $this->period();
        $private = $this->registration($period, 'prestasi');
        $public = $this->registration($period, 'umum');
        $ordinary = DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'code' => 'SYNTHETIC_OPTIONAL', 'is_required' => false]);
        $summary = app(DocumentCompletenessService::class);
        $requirements = app(DocumentRequirementService::class);
        $this->assertFalse($summary->summarize($private)['is_complete']);
        $this->assertFalse($private->hasAllRequiredDocumentsApproved());
        $req = $this->recommendation($period);
        $this->assertNotContains($req->id, $requirements->forRegistration($public)->modelKeys());
        $this->assertContains($req->id, $requirements->requiredForRegistration($private)->modelKeys());
        $doc = RegistrationDocument::factory()->create(['registration_id' => $private->id, 'document_requirement_id' => $req->id, 'verification_status' => DocumentVerificationStatus::APPROVED]);
        Storage::disk('ppdb_private')->put($doc->file_path, 'synthetic');
        $this->assertFalse($summary->summarize($private)['is_complete']);
        $this->assertFalse($private->hasAllRequiredDocumentsApproved());
        $certificate = DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'code' => 'PIAGAM_PRESTASI', 'is_required' => true]);
        $proof = RegistrationDocument::factory()->create(['registration_id' => $private->id, 'document_requirement_id' => $certificate->id, 'verification_status' => DocumentVerificationStatus::APPROVED]);
        Storage::disk('ppdb_private')->put($proof->file_path, 'synthetic');
        $private->forceFill(['recommendation_source' => 'tk_ra_paud_asal'])->save();
        $this->assertTrue($summary->summarize($private)['is_complete']);
        $this->assertTrue($private->hasAllRequiredDocumentsApproved());
        Storage::disk('ppdb_private')->delete($doc->file_path);
        $this->assertFalse($private->hasAllRequiredDocumentsApproved());
    }

    public function test_recommendation_source_is_validated_and_saved_with_upload_only(): void
    {
        Storage::fake('ppdb_private');
        $period = $this->period();
        $private = $this->registration($period, 'prestasi');
        $req = $this->recommendation($period);
        $url = route('applicant.documents.upload', $req->id);
        $this->actingAs($private->applicant->user)
            ->post($url, ['file' => $this->pdf(), 'recommendation_source' => 'forged'])
            ->assertSessionHasErrors('recommendation_source');
        $this->post($url, ['file' => $this->pdf()])->assertSessionHasErrors('recommendation_source');
        $this->assertDatabaseCount('registration_documents', 0);
        $this->post($url, ['file' => $this->pdf(), 'recommendation_source' => 'min_1_kota_madiun'])->assertSessionHas('success');
        $this->assertSame('min_1_kota_madiun', $private->fresh()->recommendation_source);
        $this->assertDatabaseCount('registration_documents', 1);
        $this->assertGreaterThan(1, $private->fresh()->data_revision);

        $page = $this->get(route('applicant.documents.index'))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $selection = $xpath->query('//select[@name="recommendation_source"]/option[@selected]');
        $this->assertSame(1, $selection->length);
        $this->assertSame('min_1_kota_madiun', $selection->item(0)->getAttribute('value'));

        $review = $this->get(route('applicant.registration.review'))->assertOk();
        $review->assertSee($period->prestasi_start_date->translatedFormat('d F Y').' s.d. '.$period->prestasi_end_date->translatedFormat('d F Y'));
        $review->assertDontSee($period->start_date->translatedFormat('d F Y').' s.d. '.$period->end_date->translatedFormat('d F Y'));
    }

    public function test_private_full_submit_requires_recommendation_then_approval_issues_number(): void
    {
        Storage::fake('ppdb_private');
        $period = $this->period();
        $registration = $this->registration($period, 'prestasi');
        $applicant = $registration->applicant;
        $registration->forceFill(['family_contact_required' => true])->save();
        ApplicantAddress::factory()->create(['applicant_id' => $applicant->id, 'latitude' => -7.65, 'longitude' => 111.51]);
        ApplicantGuardian::factory()->father()->create(['applicant_id' => $applicant->id]);
        ApplicantGuardian::factory()->mother()->create(['applicant_id' => $applicant->id]);
        ApplicantEducation::factory()->create(['applicant_id' => $applicant->id]);
        $applicant->update(['responsibility' => 'ayah_dan_ibu', 'primary_contact' => 'ayah']);
        $program = Program::factory()->create(['code' => 'REGULER', 'is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::factory()->create(['admission_period_id' => $period->id, 'program_id' => $program->id, 'is_active' => true]);
        $this->actingAs($applicant->user)->post(route('applicant.program.update'), ['admission_period_program_id' => $periodProgram->id])->assertSessionHas('success');
        $payload = ['registration_id' => $registration->id, 'expected_data_revision' => $registration->fresh()->data_revision, 'consent' => '1', 'consent_name' => 'Synthetic guardian'];
        $this->post(route('applicant.registration.submit'), $payload)->assertSessionHasErrors('registration');
        $this->assertTrue($registration->fresh()->isDraft());
        $req = $this->recommendation($period);
        $this->post(route('applicant.registration.submit'), $payload)->assertSessionHasErrors('registration');
        $this->post(route('applicant.documents.upload', $req->id), ['file' => $this->pdf(), 'recommendation_source' => 'tk_ra_paud_asal'])->assertSessionHas('success');
        $certificate = DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'code' => 'PIAGAM_PRESTASI', 'is_required' => true]);
        $this->post(route('applicant.documents.upload', $certificate->id), ['file' => $this->pdf()])->assertSessionHas('success');
        $readiness = app(RegistrationReadinessService::class)->assess($applicant->fresh(), $registration->fresh(), true);
        $this->assertTrue($readiness['is_complete'], implode('; ', $readiness['blocking_messages']));
        $payload['expected_data_revision'] = $registration->fresh()->data_revision;
        $this->post(route('applicant.registration.submit'), $payload)->assertSessionHas('success');
        $registration->refresh();
        $this->assertTrue($registration->isSubmitted());
        $this->assertNull($registration->registration_number);
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $lease = app(RegistrationReviewLeaseService::class)->acquire($registration, $admin);
        $approval = app(ApproveAndAssignQueueNumberAction::class);
        try {
            $approval->execute($registration, $admin, null, null, $lease->generation);
            $this->fail('Unapproved recommendation bypass');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('documents', $e->errors());
        }
        $registration->documents()->whereIn('document_requirement_id', [$req->id, $certificate->id])->update(['verification_status' => DocumentVerificationStatus::APPROVED->value]);
        $verified = $approval->execute($registration, $admin, null, null, $lease->generation);
        $this->assertTrue($verified->isVerified());
        $this->assertMatchesRegularExpression('/^\d+$/', $verified->registration_number);
        $this->assertSame($verified->registration_number, $approval->execute($verified, $admin)->registration_number);
    }

    public function test_public_upload_cannot_use_recommendation_and_invalid_config_blocks_private(): void
    {
        Storage::fake('ppdb_private');
        $period = $this->period();
        $private = $this->registration($period, 'prestasi');
        $public = $this->registration($period, 'umum');
        $req = $this->recommendation($period);
        $other = DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'code' => 'OTHER_TEST', 'is_required' => false]);
        $this->actingAs($private->applicant->user)->post(route('applicant.documents.upload', $other->id), ['file' => $this->pdf(), 'recommendation_source' => 'min_1_kota_madiun'])->assertSessionHasErrors('recommendation_source');
        $this->assertNull($private->fresh()->recommendation_source);
        $this->travel(3)->days();
        $this->actingAs($public->applicant->user)->post(route('applicant.documents.upload', $req->id), ['file' => $this->pdf()])->assertNotFound();
        $this->assertDatabaseCount('registration_documents', 0);
        DB::table('document_requirements')->where('id', $req->id)->update(['is_required' => false]);
        $this->assertFalse(app(DocumentCompletenessService::class)->summarize($private->fresh())['is_complete']);
        $this->assertFalse($private->fresh()->hasAllRequiredDocumentsApproved());
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('synthetic.pdf', \Tests\Support\UploadPdfFixture::bytes());
    }
}
