<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SectionDraftTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::factory()->applicant()->create(['password_is_initial' => false]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);
        $period = AdmissionPeriod::factory()->active()->create();
        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id, 'admission_period_id' => $period->id,
            'admission_period_program_id' => null, 'data_revision' => 1,
        ]);

        return [$user, $applicant, $registration];
    }

    public function test_incomplete_draft_is_encrypted_restorable_and_does_not_change_official_data(): void
    {
        [$user,$applicant,$registration] = $this->fixture();
        $url = '/pendaftar/draf/'.$registration->id.'/biodata';
        $original = $applicant->full_name;
        $this->actingAs($user)->getJson($url)->assertOk()->assertJsonPath('section_revision', 0);
        $data = ['data_revision' => 1, 'section_revision' => 0, 'fields' => ['full_name' => 'Synthetic incomplete']];
        $this->putJson($url, $data)->assertOk()->assertJsonPath('section_revision', 1);
        $this->assertSame($original, $applicant->fresh()->full_name);
        $this->assertStringNotContainsString('Synthetic incomplete', (string) DB::table('registration_section_drafts')->value('payload'));
        $this->getJson($url)->assertOk()->assertJsonPath('fields.full_name', 'Synthetic incomplete')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->putJson($url, $data)->assertStatus(409);
        $this->putJson($url, ['data_revision' => 1, 'section_revision' => 1, 'fields' => ['account_phone' => 'forbidden']])->assertUnprocessable();
        $registration->update(['status' => RegistrationStatus::SUBMITTED, 'submitted_at' => now()]);
        $this->putJson($url, ['data_revision' => 1, 'section_revision' => 1, 'fields' => ['full_name' => 'Late write']])->assertStatus(409);
    }

    public function test_other_applicant_cannot_read_or_write_owned_draft(): void
    {
        [$user,$applicant,$registration] = $this->fixture();
        $url = '/pendaftar/draf/'.$registration->id.'/parents';
        $other = User::factory()->applicant()->create(['password_is_initial' => false]);
        Applicant::factory()->create(['user_id' => $other->id]);
        $this->actingAs($other)->getJson($url)->assertNotFound();
        $this->putJson($url, ['data_revision' => 1, 'section_revision' => 0, 'fields' => ['father_name' => 'Synthetic']])->assertNotFound();
        $this->assertDatabaseCount('registration_section_drafts', 0);
    }

    public function test_manual_save_clears_only_reviewed_draft_and_rejects_late_autosave(): void
    {
        [$user,$applicant,$registration] = $this->fixture();
        $url = '/pendaftar/draf/'.$registration->id.'/education';
        $this->actingAs($user)->putJson($url, ['data_revision' => 1, 'section_revision' => 0, 'fields' => ['school_name' => 'Synthetic school']])->assertOk();
        $payload = ['education_level' => 'tk', 'school_name' => 'Synthetic school', 'npsn' => '12345678', 'city' => 'Synthetic city'];
        $this->post(route('applicant.education.update'), $payload)->assertSessionHasErrors('registration');
        $tokens = ['_draft_registration_id' => $registration->id, '_draft_data_revision' => 1, '_draft_section_revision' => 1];
        $this->post(route('applicant.education.update'), $payload + $tokens)->assertSessionHas('success');
        $this->assertSame('Synthetic school', $applicant->education()->firstOrFail()->school_name);
        $this->getJson($url)->assertOk()->assertJsonPath('pending', false)->assertJsonPath('section_revision', 2);
        $this->putJson($url, ['data_revision' => 1, 'section_revision' => 1, 'fields' => ['school_name' => 'Late']])->assertStatus(409);
    }

    public function test_pending_draft_blocks_submit_and_discard_preserves_canonical(): void
    {
        [$user,$applicant,$registration] = $this->fixture();
        $url = '/pendaftar/draf/'.$registration->id.'/biodata';
        $this->actingAs($user)->putJson($url, ['data_revision' => 1, 'section_revision' => 0, 'fields' => ['full_name' => 'Pending']])->assertOk();
        $this->post(route('applicant.registration.submit'), ['registration_id' => $registration->id, 'expected_data_revision' => $registration->fresh()->data_revision, 'consent' => '1', 'consent_name' => 'Synthetic parent'])
            ->assertSessionHasErrors(['registration' => 'Masih ada draf otomatis. Pulihkan dan simpan atau buang draf sebelum mengirim pendaftaran.']);
        $this->assertTrue($registration->fresh()->isDraft());
        $this->deleteJson($url, ['data_revision' => 1, 'section_revision' => 1])->assertOk()->assertJsonPath('pending', false)->assertJsonPath('section_revision', 2);
        $this->assertNotSame('Pending', $applicant->fresh()->full_name);
        $this->putJson($url, ['data_revision' => 1, 'section_revision' => 1, 'fields' => ['full_name' => 'Late']])->assertStatus(409);
    }

    public function test_manual_noop_invalidates_old_autosave_even_without_existing_overlay(): void
    {
        [$user,$applicant,$registration] = $this->fixture();
        $payload = ['education_level' => 'tk', 'school_name' => 'Synthetic school', 'npsn' => '12345678', 'city' => 'Synthetic city'];
        $this->actingAs($user)->post(route('applicant.education.update'), $payload)->assertSessionHas('success');
        $revision = $registration->fresh()->data_revision;
        $url = '/pendaftar/draf/'.$registration->id.'/education';
        $state = $this->getJson($url)->assertOk()->json();
        $this->post(route('applicant.education.update'), $payload)->assertSessionHas('success');
        $this->putJson($url, ['data_revision' => $revision, 'section_revision' => $state['section_revision'], 'fields' => ['school_name' => 'Stale']])->assertStatus(409);
    }
}
