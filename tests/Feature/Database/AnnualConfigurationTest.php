<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AccountStatus;
use App\Models\AcademicYearConfiguration;
use App\Models\AdminConfigurationAuditLog;
use App\Models\AdmissionPeriod;
use App\Models\MasterOption;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Configuration\AnnualConfigurationService;
use Database\Seeders\MasterOptionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class AnnualConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, MasterOptionSeeder::class]);
        $this->actor = User::factory()->admin()->create();
        $this->actor->assignRole('superadmin');
    }

    private function service(): AnnualConfigurationService
    {
        return app(AnnualConfigurationService::class);
    }

    private function draft(): AcademicYearConfiguration
    {
        return $this->service()->create($this->actor, '2027/2028', 'Madrasah sintetis', 'MS');
    }

    public function test_create_draft_copies_only_config_and_preserves_existing_period(): void
    {
        $period = AdmissionPeriod::factory()->create();
        $before = $period->fresh()->getAttributes();
        $draft = $this->draft();
        $this->assertSame('2027/2028', $draft->academic_year);
        $this->assertSame('2027-07-01', $draft->age_reference_date->toDateString());
        $this->assertSame(1, $draft->version);
        $this->assertCount(102, $draft->options);
        $this->assertSame(['group_key', 'code', 'label', 'sort_order', 'is_active', 'requires_other_text'], array_keys($draft->options[0]));
        $this->assertEquals($before, $period->fresh()->getAttributes());
        $this->assertDatabaseCount('academic_year_config_revisions', 0);
    }

    public function test_sealed_revision_is_unchanged_after_draft_and_global_catalog_edit(): void
    {
        $draft = $this->draft();
        $snapshot = $this->service()->seal($this->actor, $draft->id, 1);
        $old = $snapshot->options;
        $this->service()->editOption($this->actor, $draft->id, 1, 'hobi', 'other', 'Lainnya (sintetis)', 90, false);
        MasterOption::query()->where('group_key', 'hobi')->where('code', 'other')->update(['label' => 'Global changed']);
        $draft->refresh();
        $this->assertSame(2, $draft->version);
        $this->assertSame($old, $snapshot->fresh()->options);
        $this->assertNotSame($old, $draft->options);
        $next = $this->service()->seal($this->actor, $draft->id, 2);
        $this->assertNotSame($snapshot->id, $next->id);
        $this->assertSame($draft->options, $next->options);
        $this->assertSame($next->id, $this->service()->seal($this->actor, $draft->id, 2)->id);
        $this->assertDatabaseCount('academic_year_config_revisions', 2);
    }

    public function test_clone_copies_frozen_configuration_and_resets_age_reference(): void
    {
        $draft = $this->draft();
        $this->service()->editDetails($this->actor, $draft->id, 1, 'Madrasah sintetis A', 'MSA', '2027-08-01');
        $snapshot = $this->service()->seal($this->actor, $draft->id, 2);
        $this->service()->editDetails($this->actor, $draft->id, 2, 'Madrasah sintetis B', 'MSB', '2027-09-01');
        $clone = $this->service()->cloneRevision($this->actor, $snapshot->id, '2028/2029');
        $this->assertSame('Madrasah sintetis A', $clone->institution_name);
        $this->assertSame('MSA', $clone->institution_abbreviation);
        $this->assertSame('2028-07-01', $clone->age_reference_date->toDateString());
        $this->assertSame($snapshot->options, $clone->options);
        $this->assertSame(1, $clone->version);
        $this->assertDatabaseCount('academic_year_config_revisions', 1);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('admission_periods', 0);
        $this->assertDatabaseCount('applicants', 0);
    }

    public function test_invalid_year_stale_version_and_unknown_or_fixed_choices_fail_closed(): void
    {
        $draft = $this->draft();
        $this->service()->editDetails($this->actor, $draft->id, 1, 'Madrasah sintetis A', 'MSA', '2027-07-01');
        $before = $draft->fresh()->getAttributes();
        $audit = AdminConfigurationAuditLog::count();
        $actions = [
            fn () => $this->service()->create($this->actor, '2027/2029', 'Synthetic', 'S'),
            fn () => $this->service()->create($this->actor, '2027/2028', 'Synthetic', 'S'),
            fn () => $this->service()->editDetails($this->actor, $draft->id, 1, 'Stale', 'S', '2027-07-01'),
            fn () => $this->service()->editDetails($this->actor, $draft->id, 2, 'Invalid date', 'S', '2027-02-30'),
            fn () => $this->service()->editOption($this->actor, $draft->id, 2, 'program', 'reguler', 'Renamed', 1, true),
            fn () => $this->service()->editOption($this->actor, $draft->id, 2, 'hobi', 'unregistered', 'New', 1, true),
            fn () => $this->service()->editOption($this->actor, $draft->id, 2, 'jumlah_saudara', '0', '99', 1, true),
            fn () => $this->service()->seal($this->actor, $draft->id, 1),
        ];
        foreach ($actions as $action) {
            try {
                $action();
                $this->fail('Invalid draft operation accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $this->assertEquals($before, $draft->fresh()->getAttributes());
        $this->assertSame($audit, AdminConfigurationAuditLog::count());
    }

    public function test_only_active_unambiguous_superadmin_can_mutate(): void
    {
        $draft = $this->draft();
        $snapshot = $this->service()->seal($this->actor, $draft->id, 1);
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $admin->givePermissionTo('manage_system_settings');
        $interviewer = User::factory()->admin()->create();
        $interviewer->assignRole('interviewer_stage_1');
        $mixed = User::factory()->admin()->create();
        $mixed->assignRole(['admin_ppdb', 'superadmin']);
        $inactive = User::factory()->admin()->create(['account_status' => AccountStatus::SUSPENDED]);
        $inactive->assignRole('superadmin');
        $applicant = User::factory()->applicant()->create();
        foreach ([$admin, $interviewer, $mixed, $inactive, $applicant] as $actor) {
            foreach ([
                fn () => $this->service()->create($actor, '2028/2029', 'Synthetic', 'S'),
                fn () => $this->service()->editDetails($actor, $draft->id, 1, 'Changed', 'S', '2027-07-01'),
                fn () => $this->service()->editOption($actor, $draft->id, 1, 'hobi', 'other', 'Changed', 9, false),
                fn () => $this->service()->seal($actor, $draft->id, 1),
                fn () => $this->service()->cloneRevision($actor, $snapshot->id, '2028/2029'),
            ] as $action) {
                try {
                    $action();
                    $this->fail('Unauthorized configuration change accepted.');
                } catch (AuthorizationException) {
                    $this->assertTrue(true);
                }
            }
        }
        $this->assertDatabaseCount('academic_year_configurations', 1);
        $this->assertDatabaseCount('academic_year_config_revisions', 1);
        $this->assertSame(1, $draft->fresh()->version);
    }

    public function test_noop_and_audit_failure_do_not_mutate_draft_or_snapshot(): void
    {
        $draft = $this->draft();
        $before = $draft->fresh()->getAttributes();
        $audit = AdminConfigurationAuditLog::count();
        $this->service()->editDetails($this->actor, $draft->id, 1, $draft->institution_name, $draft->institution_abbreviation, $draft->age_reference_date->toDateString());
        $this->assertEquals($before, $draft->fresh()->getAttributes());
        $this->assertSame($audit, AdminConfigurationAuditLog::count());
        $this->app->instance(AdminConfigurationAuditService::class, new class extends AdminConfigurationAuditService
        {
            public function record(string $entityType, int $entityId, string $action, ?User $actor, ?array $before = null, ?array $after = null): void
            {
                throw new RuntimeException('Synthetic audit failure.');
            }
        });
        foreach ([
            fn () => $this->service()->editDetails($this->actor, $draft->id, 1, 'Changed', 'C', '2027-07-02'),
            fn () => $this->service()->seal($this->actor, $draft->id, 1),
        ] as $action) {
            try {
                $action();
                $this->fail('Audit failure did not roll back.');
            } catch (RuntimeException $e) {
                $this->assertSame('Synthetic audit failure.', $e->getMessage());
            }
        }
        $this->assertEquals($before, $draft->fresh()->getAttributes());
        $this->assertDatabaseCount('academic_year_config_revisions', 0);
        $this->assertSame($audit, AdminConfigurationAuditLog::count());
    }

    public function test_sealed_revision_rejects_model_updates_and_deletion(): void
    {
        $draft = $this->draft();
        $revision = $this->service()->seal($this->actor, $draft->id, 1);
        $before = $revision->fresh()->getAttributes();
        foreach ([
            fn () => $revision->fresh()->update(['institution_name' => 'Changed']),
            fn () => $revision->fresh()->delete(),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Sealed snapshot mutated.');
            } catch (\LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->assertEquals($before, $revision->fresh()->getAttributes());
    }

    public function test_incomplete_catalog_cannot_create_annual_draft(): void
    {
        MasterOption::query()->where('group_key', 'hobi')->where('code', 'other')->delete();
        try {
            $this->draft();
            $this->fail('Incomplete catalog accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->assertDatabaseCount('academic_year_configurations', 0);
        $this->assertDatabaseCount('academic_year_config_revisions', 0);
        $this->assertDatabaseMissing('admin_configuration_audit_logs', ['entity_type' => 'academic_year_configuration']);
    }
}
