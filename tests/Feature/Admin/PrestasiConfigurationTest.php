<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AdmissionPeriod;
use App\Models\DocumentRequirement;
use App\Models\Registration;
use App\Models\User;
use App\Services\Authentication\PrestasiInvitationService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PrestasiConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return [
            'name' => 'Synthetic admission', 'academic_year' => '2027/2028',
            'start_date' => '2027-04-01 08:00:00', 'end_date' => '2027-04-30 16:00:00',
            'age_reference_date' => '2027-07-01', 'status' => 'draft',
            'prestasi_start_date' => '2027-03-01 08:00:00', 'prestasi_end_date' => '2027-03-31 16:00:00',
        ];
    }

    public function test_private_calendar_requires_exact_superadmin_pair_and_order(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('superadmin');
        $mixed = User::factory()->admin()->create();
        $mixed->assignRole(['superadmin', 'admin_ppdb']);
        $data = $this->payload();
        $this->actingAs($mixed)->post(route('admin.admission-periods.store'), $data)->assertForbidden();
        $this->actingAs($actor)->post(route('admin.admission-periods.store'), array_replace($data, ['prestasi_end_date' => '2027-02-28 16:00:00']))->assertSessionHasErrors('prestasi_start_date');
        $this->post(route('admin.admission-periods.store'), array_diff_key($data, ['prestasi_end_date' => true]))->assertSessionHasErrors('prestasi_start_date');
        $this->post(route('admin.admission-periods.store'), $data)->assertSessionHas('success');
        $period = AdmissionPeriod::query()->where('name', $data['name'])->firstOrFail();
        $this->assertSame($data['prestasi_start_date'], $period->prestasi_start_date->format('Y-m-d H:i:s'));
        $this->assertArrayNotHasKey('prestasi_start_date', $period->toArray());
        $this->assertDatabaseHas('document_requirements', ['admission_period_id' => $period->id, 'code' => 'SURAT_REKOMENDASI_PRESTASI', 'is_required' => true, 'program_id' => null]);
        $this->assertDatabaseHas('document_requirements', ['admission_period_id' => $period->id, 'code' => 'PIAGAM_PRESTASI', 'is_required' => true, 'program_id' => null]);
        $certificate = $period->documentRequirements()->where('code', 'PIAGAM_PRESTASI')->firstOrFail();
        $this->post(route('admin.document-requirements.toggle', $certificate))->assertSessionHasErrors('code');
        $this->assertTrue($certificate->fresh()->is_required);
        Registration::factory()->create(['admission_period_id' => $period->id]);
        $this->put(route('admin.admission-periods.update', $period), array_diff_key($data, ['prestasi_start_date' => true, 'prestasi_end_date' => true]))->assertSessionHas('success');
        $this->assertSame($data['prestasi_end_date'], $period->fresh()->prestasi_end_date->format('Y-m-d H:i:s'));
        $this->assertSame(1, DocumentRequirement::query()->where('admission_period_id', $period->id)->where('code', 'SURAT_REKOMENDASI_PRESTASI')->count());
    }

    public function test_schedule_stays_editable_and_may_overlap_after_families_register(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('superadmin');
        $data = array_replace($this->payload(), ['status' => 'active']);
        $this->travelTo('2027-03-31 10:00:00');
        $this->actingAs($actor)->post(route('admin.admission-periods.store'), $data)->assertSessionHas('success');
        $period = AdmissionPeriod::query()->where('name', $data['name'])->firstOrFail();
        Registration::factory()->create(['admission_period_id' => $period->id]);
        $service = app(PrestasiInvitationService::class);
        $issue = fn (string $expiresAt) => $service->generateBatch($actor, $period, 'min_1_kota_madiun', 'MIN 1 Kota Madiun', 1, Carbon::parse($expiresAt));
        $untilEnd = $issue('2027-03-31 16:00:00');
        $shorter = $issue('2027-03-31 12:00:00');
        $revoked = $issue('2027-03-31 16:00:00');
        $service->revoke($revoked['batch']->invitations->first(), $actor);

        // The window has already closed when it is extended into the Umum window.
        $this->travelTo('2027-04-01 09:00:00');
        $this->assertNull($service->periodForHolder($untilEnd['codes'][0]));
        $longer = array_replace($data, ['prestasi_end_date' => '2027-04-02 16:00:00', 'end_date' => '2027-05-05 16:00:00']);
        $this->put(route('admin.admission-periods.update', $period), $longer)->assertSessionHasNoErrors()->assertSessionHas('success');

        $period->refresh();
        $this->assertSame('2027-05-05 16:00:00', $period->end_date->format('Y-m-d H:i:s'));
        $this->assertTrue($period->isOpenForPathway('umum'));
        $this->assertTrue($period->isOpenForPathway('prestasi'));
        $this->assertTrue($service->canIssueForPeriod($period));
        $this->assertSame($period->id, $service->periodForHolder($untilEnd['codes'][0])?->id);
        $this->assertSame('2027-04-02 16:00:00', $untilEnd['batch']->fresh()->expires_at->format('Y-m-d H:i:s'));
        $this->assertNull($service->periodForHolder($shorter['codes'][0]));
        $this->assertNull($service->periodForHolder($revoked['codes'][0]));

        // Issued registration numbers carry the academic year, so that one stays fixed.
        $this->put(route('admin.admission-periods.update', $period), array_replace($longer, ['academic_year' => '2028/2029']))->assertSessionHas('error');
        $this->assertSame('2027/2028', $period->fresh()->academic_year);
    }

    public function test_recommendation_is_not_optional_or_duplicated(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $actor = User::factory()->admin()->create();
        $actor->assignRole('superadmin');
        $period = AdmissionPeriod::factory()->create();
        $data = [
            'admission_period_id' => $period->id, 'program_id' => null,
            'code' => 'SURAT_REKOMENDASI_PRESTASI', 'name' => 'Synthetic recommendation',
            'allowed_mimes' => 'application/pdf', 'max_size_kb' => 1024, 'sort_order' => 10,
        ];
        $this->actingAs($actor)->post(route('admin.document-requirements.store'), $data + ['is_required' => '0'])->assertSessionHasErrors('code');
        $this->post(route('admin.document-requirements.store'), $data + ['is_required' => '1'])->assertSessionHas('success');
        $req = DocumentRequirement::query()->where('admission_period_id', $period->id)->firstOrFail();
        $this->post(route('admin.document-requirements.toggle', $req))->assertSessionHasErrors('code');
        $this->post(route('admin.document-requirements.store'), array_replace($data, ['code' => strtolower($data['code'])]) + ['is_required' => '1'])->assertSessionHasErrors('code');
        $this->assertTrue($req->fresh()->is_required);
        $this->assertDatabaseCount('document_requirements', 1);
    }
}
