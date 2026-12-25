<?php

namespace Tests\Feature\Applicant;

use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\DocumentRequirement;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use App\Services\Authentication\PrestasiInvitationService;
use App\Services\Document\DocumentRequirementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class D12DocumentScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_prestasi_sees_both_required_additional_documents(): void
    {
        config(['ppdb.otp.delivery_driver' => 'array']);
        $this->seed(RoleAndPermissionSeeder::class);
        $period = AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(5), 'end_date' => now()->addDays(35),
            'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDays(3),
        ]);
        $general = Registration::factory()->create(['pathway' => 'umum', 'admission_period_id' => $period->id]);
        $issuer = User::factory()->admin()->create();
        $issuer->assignRole('superadmin');
        $invite = app(PrestasiInvitationService::class)->generateBatch($issuer, $period, 'tk_ra_paud_asal', 'TK Sintetis', 1, now()->addDay());
        $this->post(route('invitation.register.store'), [
            'nik' => '3573010101190091', 'full_name' => 'Pendaftar Sintetis', 'phone' => '081234567890',
            'consent' => '1', 'whatsapp_consent' => '1', 'invitation_code' => $invite['codes'][0],
        ])->assertRedirect(route('activation.form'));
        $prestasi = Registration::where('pathway', 'prestasi')->sole();
        $codes = ['D12_BASE', 'SURAT_REKOMENDASI_PRESTASI', 'PIAGAM_PRESTASI'];
        foreach ($codes as $code) {
            DocumentRequirement::factory()->create([
                'admission_period_id' => $general->admission_period_id,
                'program_id' => null,
                'code' => $code,
                'is_required' => true,
            ]);
        }
        $service = app(DocumentRequirementService::class);
        $this->assertSame(['D12_BASE'], $service->requiredForRegistration($general)->pluck('code')->sort()->values()->all());
        sort($codes);
        $this->assertSame($codes, $service->requiredForRegistration($prestasi)->pluck('code')->sort()->values()->all());

        $disk = Storage::fake((string) config('ppdb.documents.disk'));
        $prestasi->forceFill(['recommendation_source' => 'tk_ra_paud_asal'])->save();
        $approved = DocumentVerificationStatus::APPROVED->value;
        $documents = [];
        foreach ($service->requiredForRegistration($prestasi) as $requirement) {
            $document = RegistrationDocument::factory()->create([
                'registration_id' => $prestasi->id, 'document_requirement_id' => $requirement->id,
                'verification_status' => $approved,
            ]);
            $disk->put($document->file_path, 'synthetic');
            $documents[$requirement->code] = $document;
        }
        $this->assertTrue($service->hasAllRequiredApproved($prestasi));
        foreach (['SURAT_REKOMENDASI_PRESTASI', 'PIAGAM_PRESTASI'] as $code) {
            $document = $documents[$code];
            $document->update(['verification_status' => DocumentVerificationStatus::PENDING->value]);
            $this->assertFalse($service->hasAllRequiredApproved($prestasi));
            $document->update(['verification_status' => $approved]);
        }
    }
}
