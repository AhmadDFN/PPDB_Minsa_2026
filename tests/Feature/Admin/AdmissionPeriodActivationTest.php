<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AdmissionPeriodStatus;
use App\Models\AdmissionPeriod;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdmissionPeriodActivationTest extends TestCase
{
    use RefreshDatabase;

    private AdmissionPeriod $current;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('superadmin');
        $this->actingAs($admin);
        $this->current = AdmissionPeriod::factory()->create(['academic_year' => '2026/2027', 'status' => AdmissionPeriodStatus::ACTIVE, 'is_active' => true]);
    }

    private function payload(string $status): array
    {
        return ['name' => 'Periode Sintetis Baru', 'academic_year' => '2027/2028', 'start_date' => '2027-01-10', 'end_date' => '2027-02-10', 'age_reference_date' => '2027-07-01', 'status' => $status];
    }

    public function test_creating_an_active_period_explains_the_existing_active_period(): void
    {
        $this->post(route('admin.admission-periods.store'), $this->payload('active'))->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('admission_periods', ['academic_year' => '2027/2028']);
        $this->assertTrue($this->current->fresh()->is_active);
    }

    public function test_new_period_gets_the_three_interview_stages_and_activation_keeps_edits(): void
    {
        $this->post(route('admin.admission-periods.store'), $this->payload('draft'))->assertSessionHas('success');
        $period = AdmissionPeriod::query()->where('academic_year', '2027/2028')->firstOrFail();
        $this->assertSame(['STAGE_1', 'STAGE_2', 'STAGE_3'], $period->interviewStages()->pluck('code')->all());
        $this->assertSame(['ALL', 'ALL', 'UNGGULAN'], $period->interviewStages()->pluck('program_scope')->all());

        $period->interviewStages()->where('code', 'STAGE_1')->update(['title' => 'BTA Sintetis']);
        $this->post(route('admin.admission-periods.toggle', $period))->assertSessionHas('success');
        $this->assertSame(3, $period->interviewStages()->count());
        $this->assertSame('BTA Sintetis', $period->interviewStages()->where('code', 'STAGE_1')->value('title'));
    }

    public function test_activating_a_period_without_stages_adds_them(): void
    {
        $period = AdmissionPeriod::factory()->create(['academic_year' => '2028/2029', 'status' => AdmissionPeriodStatus::DRAFT, 'is_active' => false]);

        $this->post(route('admin.admission-periods.toggle', $period))->assertSessionHas('success');

        $this->assertSame(3, $period->interviewStages()->count());
    }

    public function test_updating_a_draft_to_active_replaces_the_active_period(): void
    {
        $this->post(route('admin.admission-periods.store'), $this->payload('draft'))->assertSessionHas('success');
        $draft = AdmissionPeriod::query()->where('academic_year', '2027/2028')->firstOrFail();

        $this->put(route('admin.admission-periods.update', $draft), $this->payload('active'))->assertSessionHas('success');

        $this->assertTrue($draft->fresh()->is_active);
        $this->assertFalse($this->current->fresh()->is_active);
    }
}
