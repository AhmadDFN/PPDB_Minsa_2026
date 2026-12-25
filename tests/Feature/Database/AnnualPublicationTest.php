<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\AccountStatus;
use App\Models\AcademicYearConfigRevision;
use App\Models\AcademicYearConfiguration;
use App\Models\AdminConfigurationAuditLog;
use App\Models\AnnualConfigPublication;
use App\Models\Registration;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Configuration\AnnualConfigurationService;
use App\Services\Configuration\AnnualPublicationService;
use Database\Seeders\MasterOptionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class AnnualPublicationTest extends TestCase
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

    private function publication(): AnnualPublicationService
    {
        return app(AnnualPublicationService::class);
    }

    private function revision(string $year = '2027/2028'): AcademicYearConfigRevision
    {
        $draft = app(AnnualConfigurationService::class)->create($this->actor, $year, 'Madrasah sintetis', 'MS');

        return app(AnnualConfigurationService::class)->seal($this->actor, $draft->id, 1);
    }

    private function windows(string $year = '2027'): array
    {
        return [
            $year.'-06-01 08:00:00', $year.'-06-03 08:00:00',
            $year.'-06-04 08:00:00', $year.'-06-10 16:00:00',
        ];
    }

    private function stage(AcademicYearConfigRevision $revision, int $version = 0, bool $reviewed = true, ?array $windows = null): AnnualConfigPublication
    {
        return $this->publication()->stage($this->actor, $revision->id, $version, $reviewed, ...($windows ?? $this->windows()));
    }

    public function test_empty_slot_does_not_fall_back_to_sealed_or_draft_config(): void
    {
        $this->revision();
        $this->assertNull($this->publication()->currentCandidate());
        $this->assertDatabaseCount('annual_config_publications', 0);
        $this->assertDatabaseHas('annual_publication_slots', ['slot' => 'public', 'version' => 0, 'publication_id' => null]);
    }

    public function test_stage_preserves_history_and_exposes_only_public_projection(): void
    {
        $first = $this->stage($this->revision());
        $public = $this->publication()->currentCandidate();
        $this->assertSame(['academic_year', 'institution_name', 'institution_abbreviation', 'age_reference_date', 'umum_start', 'umum_end'], array_keys($public));
        $this->assertSame('2027/2028', $public['academic_year']);
        $this->assertSame('2027-06-04 08:00:00', $public['umum_start']);
        $before = $first->fresh()->getAttributes();
        $second = $this->stage($this->revision('2028/2029'), 1, true, $this->windows('2028'));
        $this->assertNotSame($first->id, $second->id);
        $this->assertEquals($before, $first->fresh()->getAttributes());
        $this->assertSame('2028/2029', $this->publication()->currentCandidate()['academic_year']);
        $this->assertDatabaseCount('annual_publication_slots', 1);
        $this->assertDatabaseCount('annual_config_publications', 2);
        $this->assertDatabaseCount('admission_periods', 0);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_invalid_dates_review_and_stale_slot_or_revision_are_rejected(): void
    {
        $revision = $this->revision();
        $cases = [
            fn () => $this->stage($revision, 0, false),
            fn () => $this->stage($revision, 1),
            fn () => $this->stage($revision, 0, true, ['2027-02-30 08:00:00', ...array_slice($this->windows(), 1)]),
            fn () => $this->stage($revision, 0, true, ['2027-06-03 08:00:00', '2027-06-01 08:00:00', ...array_slice($this->windows(), 2)]),
            fn () => $this->stage($revision, 0, true, ['2027-06-01 08:00:00', '2027-06-05 08:00:00', ...array_slice($this->windows(), 2)]),
            fn () => $this->stage($revision, 0, true, [...array_slice($this->windows(), 0, 3), '2027-06-04 08:00:00']),
        ];
        foreach ($cases as $case) {
            try {
                $case();
                $this->fail('Invalid publication accepted.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        app(AnnualConfigurationService::class)->editDetails($this->actor, $revision->academic_year_configuration_id, 1, 'New draft', 'ND', '2027-07-01');
        try {
            $this->stage($revision);
            $this->fail('Stale revision accepted.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->assertNull($this->publication()->currentCandidate());
        $this->assertDatabaseCount('annual_config_publications', 0);
    }

    public function test_draft_changes_do_not_change_current_candidate_and_noop_is_idempotent(): void
    {
        $revision = $this->revision();
        $first = $this->stage($revision);
        $audit = AdminConfigurationAuditLog::count();
        $this->assertSame($first->id, $this->stage($revision, 1)->id);
        $this->assertSame($audit, AdminConfigurationAuditLog::count());
        $before = $this->publication()->currentCandidate();
        app(AnnualConfigurationService::class)->editDetails($this->actor, $revision->academic_year_configuration_id, 1, 'New draft', 'ND', '2027-07-01');
        $this->assertSame($before, $this->publication()->currentCandidate());
        $this->assertDatabaseCount('annual_config_publications', 1);
    }

    public function test_unauthorized_stage_does_not_change_pointer(): void
    {
        $revision = $this->revision();
        foreach (['admin_ppdb', 'interviewer_stage_1'] as $role) {
            $user = User::factory()->admin()->create();
            $user->assignRole($role);
            $user->givePermissionTo('manage_system_settings');
            try {
                $this->publication()->stage($user, $revision->id, 0, true, ...$this->windows());
                $this->fail('Unauthorized publication accepted.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertNull($this->publication()->currentCandidate());
        $this->assertDatabaseCount('annual_config_publications', 0);
    }

    public function test_audit_failure_rolls_back_new_history_and_slot_change(): void
    {
        $first = $this->stage($this->revision());
        $second = $this->revision('2028/2029');
        $before = $this->publication()->currentCandidate();
        $audit = AdminConfigurationAuditLog::count();
        $this->app->instance(AdminConfigurationAuditService::class, new class extends AdminConfigurationAuditService
        {
            public function record(string $entityType, int $entityId, string $action, ?User $actor, ?array $before = null, ?array $after = null): void
            {
                throw new RuntimeException('Synthetic audit failure.');
            }
        });
        try {
            $this->stage($second, 1, true, $this->windows('2028'));
            $this->fail('Audit failure did not roll back.');
        } catch (RuntimeException $error) {
            $this->assertSame('Synthetic audit failure.', $error->getMessage());
        }
        $this->assertSame($before, $this->publication()->currentCandidate());
        $this->assertDatabaseHas('annual_publication_slots', ['slot' => 'public', 'version' => 1, 'publication_id' => $first->id]);
        $this->assertDatabaseCount('annual_config_publications', 1);
        $this->assertSame($audit, AdminConfigurationAuditLog::count());
    }

    public function test_empty_active_group_cannot_be_staged(): void
    {
        $revision = $this->revision();
        $service = app(AnnualConfigurationService::class);
        $version = 1;
        foreach ($revision->options as $option) {
            if ($option['group_key'] === 'hobi') {
                $draft = $service->editOption($this->actor, $revision->academic_year_configuration_id, $version, 'hobi', $option['code'], $option['label'], $option['sort_order'], false);
                $version = $draft->version;
            }
        }
        $revision = $service->seal($this->actor, $revision->academic_year_configuration_id, $version);
        $this->expectException(InvalidArgumentException::class);
        $this->stage($revision);
    }

    public function test_mixed_inactive_and_revoked_superadmin_cannot_stage(): void
    {
        $revision = $this->revision();
        $mixed = User::factory()->admin()->create();
        $mixed->assignRole(['superadmin', 'admin_ppdb']);
        $inactive = User::factory()->admin()->create(['account_status' => AccountStatus::SUSPENDED]);
        $inactive->assignRole('superadmin');
        $revoked = User::factory()->admin()->create();
        $revoked->assignRole('superadmin');
        $stale = $revoked->fresh();
        $stale->getRoleNames();
        $revoked->removeRole('superadmin');
        foreach ([$mixed, $inactive, $stale] as $actor) {
            try {
                $this->publication()->stage($actor, $revision->id, 0, true, ...$this->windows());
                $this->fail('Unauthorized publication accepted.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertDatabaseCount('annual_config_publications', 0);
    }

    public function test_single_slot_and_history_integrity(): void
    {
        $publication = $this->stage($this->revision());
        $before = $publication->fresh()->getAttributes();
        foreach ([
            fn () => $publication->fresh()->update(['umum_end' => '2027-06-11 16:00:00']),
            fn () => $publication->fresh()->delete(),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Publication history mutated.');
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        foreach ([
            fn () => DB::table('annual_publication_slots')->insert(['slot' => 'public', 'version' => 0]),
            fn () => DB::table('annual_publication_slots')->insert(['slot' => 'another', 'version' => 0]),
            fn () => DB::table('annual_config_publications')->where('id', $publication->id)->delete(),
            fn () => DB::table('academic_year_config_revisions')->where('id', $publication->academic_year_config_revision_id)->delete(),
        ] as $operation) {
            try {
                DB::transaction($operation);
                $this->fail('Database accepted invalid slot/history operation.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
        $this->assertEquals($before, $publication->fresh()->getAttributes());
        $this->assertDatabaseCount('annual_publication_slots', 1);
        $this->assertDatabaseCount('annual_config_publications', 1);
    }

    public function test_annual_identity_cannot_be_renamed_after_creation(): void
    {
        $revision = $this->revision();
        $this->stage($revision);
        $before = $this->publication()->currentCandidate();
        $draft = AcademicYearConfiguration::findOrFail($revision->academic_year_configuration_id);
        try {
            $draft->update(['academic_year' => '2028/2029']);
            $this->fail('Annual identity mutated.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        $this->assertSame('2027/2028', $draft->fresh()->academic_year);
        $this->assertSame($before, $this->publication()->currentCandidate());
    }

    public function test_incomplete_sealed_option_snapshot_is_rejected_before_staging(): void
    {
        $revision = $this->revision();
        $options = array_values(array_filter($revision->options, fn (array $option): bool => $option['group_key'] !== 'hobi'));
        // Synthetic corruption bypassing model events; the publication boundary must fail closed.
        DB::table('academic_year_config_revisions')->where('id', $revision->id)->update(['options' => json_encode($options, JSON_THROW_ON_ERROR)]);
        try {
            $this->stage($revision);
            $this->fail('Incomplete revision was staged.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseCount('annual_config_publications', 0);
            $this->assertDatabaseHas('annual_publication_slots', ['slot' => 'public', 'version' => 0, 'publication_id' => null]);
        }
    }

    public function test_readiness_is_explicit_revision_scoped_and_never_activates_registration(): void
    {
        $revision = $this->revision();
        $before = $this->publication()->inspectReadiness($this->actor, $revision->id);
        $this->assertTrue($before['checks']['sealed_revision_current']);
        $this->assertTrue($before['checks']['option_integrity']);
        $this->assertFalse($before['checks']['reviewed_windows_staged']);
        $this->assertFalse($before['activation_ready']);
        $this->stage($revision);
        $audit = AdminConfigurationAuditLog::count();
        $after = $this->publication()->inspectReadiness($this->actor, $revision->id);
        $this->assertTrue($after['candidate_ready']);
        $this->assertFalse($after['activation_ready']);
        $this->assertContains('pathway_authorization_and_binding', $after['blockers']);
        $this->assertContains('noncore_field_configuration', $after['blockers']);
        $this->assertDatabaseCount('admission_periods', 0);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertSame($audit, AdminConfigurationAuditLog::count());
        app(AnnualConfigurationService::class)->editDetails($this->actor, $revision->academic_year_configuration_id, 1, 'New draft', 'ND', '2027-07-01');
        $this->assertFalse($this->publication()->inspectReadiness($this->actor, $revision->id)['candidate_ready']);
    }

    public function test_registration_binding_foundation_never_uses_staged_candidate_as_fallback(): void
    {
        $revision = $this->revision('2026/2027');
        $this->stage($revision, windows: $this->windows('2026'));
        $registration = Registration::factory()->create();
        $this->assertNull($registration->boundAnnualRevision());
        $registration->forceFill(['academic_year_config_revision_id' => $revision->id])->save();
        $this->assertSame($revision->id, $registration->fresh()->boundAnnualRevision()->id);
        $other = $this->revision('2027/2028');
        $unbound = Registration::factory()->create();
        try {
            $unbound->forceFill(['academic_year_config_revision_id' => $other->id])->save();
            $this->fail('Cross-year binding accepted.');
        } catch (LogicException) {
            $this->assertNull($unbound->fresh()->academic_year_config_revision_id);
        }
        $this->expectException(LogicException::class);
        $registration->forceFill(['academic_year_config_revision_id' => null])->save();
    }

    public function test_readiness_denies_admin_even_with_direct_configuration_permission(): void
    {
        $revision = $this->revision();
        $actor = User::factory()->admin()->create();
        $actor->assignRole('admin_ppdb');
        $actor->givePermissionTo('manage_system_settings');
        $this->expectException(AuthorizationException::class);
        $this->publication()->inspectReadiness($actor, $revision->id);
    }
}
