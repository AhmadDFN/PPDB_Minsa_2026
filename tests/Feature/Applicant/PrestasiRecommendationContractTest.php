<?php

declare(strict_types=1);

namespace Tests\Feature\Applicant;

use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\Registration;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Prestasi recommendation contract: exactly one configuration, global scope
 * (program_id null), and is_required. The request-scoped memo must never
 * short-circuit those conditions.
 */
class PrestasiRecommendationContractTest extends TestCase
{
    use RefreshDatabase;

    private function period(): AdmissionPeriod
    {
        return AdmissionPeriod::factory()->active()->create([
            'start_date' => now()->addDays(2), 'end_date' => now()->addDays(5),
            'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDay(),
        ]);
    }

    private function registration(AdmissionPeriod $period, string $pathway = 'prestasi', ?AdmissionPeriodProgram $periodProgram = null): Registration
    {
        $user = User::factory()->applicant()->create(['password_is_initial' => false]);
        $applicant = Applicant::factory()->create(['user_id' => $user->id]);

        $registration = Registration::factory()->create([
            'applicant_id' => $applicant->id,
            'admission_period_id' => $period->id,
            'pathway' => $pathway,
        ]);

        if ($periodProgram !== null) {
            // admission_period_program_id is not fillable by design.
            $registration->forceFill(['admission_period_program_id' => $periodProgram->id])->save();
        }

        return $registration->fresh();
    }

    /** @param array<string, mixed> $attributes */
    private function recommendation(AdmissionPeriod $period, array $attributes = []): DocumentRequirement
    {
        return DocumentRequirement::factory()->create(array_merge([
            'admission_period_id' => $period->id,
            'program_id' => null,
            'code' => 'SURAT_REKOMENDASI_PRESTASI',
            'is_required' => true,
            'name' => 'Surat rekomendasi sintetis',
            'allowed_mimes' => 'application/pdf',
        ], $attributes));
    }

    /**
     * Insert a row bypassing the model's saving guard, to simulate legacy or
     * corrupt configuration that the service must still reject fail-closed.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function rawRecommendation(AdmissionPeriod $period, array $attributes = []): DocumentRequirement
    {
        $row = DocumentRequirement::factory()->make(array_merge([
            'admission_period_id' => $period->id,
            'program_id' => null,
            'code' => 'SURAT_REKOMENDASI_PRESTASI',
            'is_required' => true,
            'name' => 'Surat rekomendasi sintetis',
            'allowed_mimes' => 'application/pdf',
        ], $attributes));

        DB::table('document_requirements')->insert($row->getAttributes());

        return DocumentRequirement::query()->where('name', $row->name)->orderByDesc('id')->firstOrFail();
    }

    public function test_single_global_required_configuration_satisfies_the_contract(): void
    {
        $period = $this->period();
        $registration = $this->registration($period);
        $registration->forceFill(['recommendation_source' => 'min_1_kota_madiun'])->save();
        DocumentRequirement::factory()->create(['admission_period_id' => $period->id, 'program_id' => null, 'code' => 'PIAGAM_PRESTASI', 'is_required' => true]);
        $requirement = $this->recommendation($period);

        $service = app(DocumentRequirementService::class);
        $this->assertSame($requirement->id, $service->recommendationRequirement($registration)?->id);
        $this->assertSame([], $service->recommendationIssues($registration));
    }

    public function test_missing_configuration_fails_closed(): void
    {
        $period = $this->period();
        $registration = $this->registration($period);

        $service = app(DocumentRequirementService::class);
        $this->assertNull($service->recommendationRequirement($registration));
        $this->assertNotEmpty($service->recommendationIssues($registration));
    }

    public function test_memoized_program_scoped_row_cannot_satisfy_the_global_contract(): void
    {
        $period = $this->period();
        $program = Program::factory()->create(['is_active' => true]);
        $periodProgram = AdmissionPeriodProgram::factory()->create([
            'admission_period_id' => $period->id,
            'program_id' => $program->id,
            'is_active' => true,
        ]);
        $registration = $this->registration($period, 'prestasi', $periodProgram);

        // Only a program-scoped configuration exists: it enters the memo through
        // forRegistration(), but it does NOT satisfy the global-scope contract.
        $this->rawRecommendation($period, ['program_id' => $program->id]);

        $service = app(DocumentRequirementService::class);
        $service->forRegistration($registration->fresh());

        $this->assertNull($service->recommendationRequirement($registration->fresh()));
        $this->assertNotEmpty($service->recommendationIssues($registration->fresh()));
    }

    public function test_duplicate_configuration_fails_closed(): void
    {
        $period = $this->period();
        $registration = $this->registration($period);
        $this->recommendation($period);
        $this->rawRecommendation($period, ['name' => 'Duplikat sintetis']);

        $service = app(DocumentRequirementService::class);
        $service->forRegistration($registration);

        $this->assertNull($service->recommendationRequirement($registration));
        $this->assertNotEmpty($service->recommendationIssues($registration));
    }

    public function test_program_specific_configuration_fails_closed(): void
    {
        $period = $this->period();
        $registration = $this->registration($period);
        $program = Program::factory()->create(['is_active' => true]);
        $this->rawRecommendation($period, ['program_id' => $program->id]);

        $service = app(DocumentRequirementService::class);
        $this->assertNull($service->recommendationRequirement($registration));
        $this->assertNotEmpty($service->recommendationIssues($registration));
    }

    public function test_non_required_configuration_fails_closed(): void
    {
        $period = $this->period();
        $registration = $this->registration($period);
        $this->rawRecommendation($period, ['is_required' => false]);

        $service = app(DocumentRequirementService::class);
        $this->assertNull($service->recommendationRequirement($registration));
        $this->assertNotEmpty($service->recommendationIssues($registration));
    }

    public function test_memo_does_not_leak_across_registrations_of_different_periods(): void
    {
        $firstPeriod = $this->period();
        $firstRegistration = $this->registration($firstPeriod);
        $this->recommendation($firstPeriod);

        // Only one period may be active (partial unique index); the memo must be
        // keyed by period id, so an inactive second period is the right probe.
        $secondPeriod = AdmissionPeriod::factory()->create([
            'is_active' => false,
            'start_date' => now()->addDays(2), 'end_date' => now()->addDays(5),
            'prestasi_start_date' => now()->subDay(), 'prestasi_end_date' => now()->addDay(),
        ]);
        $secondRegistration = $this->registration($secondPeriod);

        $service = app(DocumentRequirementService::class);
        $this->assertNotNull($service->recommendationRequirement($firstRegistration));
        // Second period has no configuration: must not inherit the first one.
        $this->assertNull($service->recommendationRequirement($secondRegistration));
    }

    public function test_configuration_created_after_an_earlier_lookup_is_seen_immediately(): void
    {
        $period = $this->period();
        $registration = $this->registration($period);

        $service = app(DocumentRequirementService::class);
        // No configuration yet: the gate must fail closed.
        $this->assertNull($service->recommendationRequirement($registration));

        // The requirement is configured later in the same request/instance.
        $requirement = $this->recommendation($period);

        // A stale memo here would keep returning null and block a valid applicant.
        $this->assertSame($requirement->id, $service->recommendationRequirement($registration)?->id);
    }

    public function test_non_prestasi_pathway_has_no_recommendation_requirement(): void
    {
        $period = $this->period();
        // The pathway is immutable after creation by design, so build it directly.
        $umum = $this->registration($period, 'umum');
        $this->recommendation($period);

        $service = app(DocumentRequirementService::class);
        $this->assertSame('umum', $umum->fresh()->pathway);
        $this->assertNull($service->recommendationRequirement($umum->fresh()));
        $this->assertSame([], $service->recommendationIssues($umum->fresh()));
    }
}
