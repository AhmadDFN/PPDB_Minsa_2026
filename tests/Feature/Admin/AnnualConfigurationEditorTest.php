<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Models\AcademicYearConfiguration;
use App\Models\AdminConfigurationAuditLog;
use App\Models\User;
use App\Services\Configuration\AnnualConfigurationService;
use Database\Seeders\MasterOptionSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Synthetic SQLite :memory: feature tests for the Superadmin annual config
 * DRAFT editor (no public publication, no applicant data).
 */
class AnnualConfigurationEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleAndPermissionSeeder::class, MasterOptionSeeder::class]);
        $this->superadmin = User::factory()->admin()->create();
        $this->superadmin->assignRole('superadmin');
    }

    public function test_route_and_action_deny_everyone_but_fresh_active_single_role_superadmin(): void
    {
        $config = $this->createDraftViaService();

        $this->get(route('admin.annual-config.index'))->assertRedirect();

        $applicant = User::factory()->applicant()->create();
        $adminPpdb = $this->adminWithRoles(['admin_ppdb']);
        $adminPpdb->givePermissionTo('manage_system_settings');
        $interviewer = $this->adminWithRoles(['interviewer_stage_1']);
        $mixed = $this->adminWithRoles(['admin_ppdb', 'superadmin']);
        $suspended = $this->adminWithRoles(['superadmin'], AccountStatus::SUSPENDED);

        // Applicant and non-superadmin admins are forbidden; a suspended account is
        // bounced by the existing 'active' middleware before authorization (302).
        foreach ([$applicant, $adminPpdb, $interviewer, $mixed] as $actor) {
            $this->actingAs($actor)->get(route('admin.annual-config.index'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.annual-config.show', $config))->assertForbidden();
            $this->actingAs($actor)->post(route('admin.annual-config.store'), $this->storePayload())->assertForbidden();
            $this->actingAs($actor)->post(route('admin.annual-config.seal', $config), ['id' => $config->id, 'version' => $config->version])->assertForbidden();
        }

        $this->actingAs($suspended)->get(route('admin.annual-config.index'))->assertRedirect();
        $this->actingAs($suspended)->post(route('admin.annual-config.store'), $this->storePayload())->assertRedirect();

        // Direct permission without the exact role is not sufficient.
        $this->assertDatabaseCount('academic_year_configurations', 1);
    }

    public function test_superadmin_can_open_index_and_editor_read_actions(): void
    {
        $config = $this->createDraftViaService();

        $this->actingAs($this->superadmin)->get(route('admin.annual-config.index'))
            ->assertOk()
            ->assertSee($config->academic_year)
            ->assertSee('Buat draft baru');
        $this->actingAs($this->superadmin)->get(route('admin.annual-config.show', $config))
            ->assertOk()
            ->assertSee($config->institution_name)
            ->assertSee('Bekukan sebagai riwayat');
    }

    public function test_store_creates_draft_through_service_and_rejects_invalid_year(): void
    {
        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.store'), $this->storePayload())
            ->assertRedirect();

        $config = AcademicYearConfiguration::query()->sole();
        $this->assertSame('2027/2028', $config->academic_year);
        $this->assertSame(1, $config->version);
        $this->assertSame(102, count($config->options));

        $this->actingAs($this->superadmin)
            ->from(route('admin.annual-config.index'))
            ->post(route('admin.annual-config.store'), $this->storePayload())
            ->assertRedirect(route('admin.annual-config.index'))
            ->assertSessionHas('error', 'Tahun ajaran sudah memiliki konfigurasi.');

        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.store'), $this->storePayload(year: '2027/2030'))
            ->assertRedirect(route('admin.annual-config.index'))
            ->assertSessionHas('error', 'Tahun ajaran harus terdiri dari dua tahun berurutan.');
    }

    public function test_details_and_option_edits_bump_version_and_are_audited(): void
    {
        $config = $this->createDraftViaService();
        $option = collect($config->options)->firstWhere(fn (array $o): bool => $o['group_key'] === 'hobi' && $o['code'] === 'other');

        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.details', $config), [
                'id' => $config->id,
                'version' => $config->version,
                'institution_name' => 'Madrasah Sintetis Baru',
                'institution_abbreviation' => 'MSB',
                'age_reference_date' => '2027-07-15',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Detail draft tersimpan pada versi 2.');

        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.option', $config), [
                'id' => $config->id,
                'version' => 2,
                'group_key' => 'hobi',
                'code' => 'other',
                'label' => 'Lainnya (sintetis)',
                'sort_order' => 90,
                'is_active' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Pilihan tersimpan pada versi 3.');

        $config->refresh();
        $this->assertSame(3, $config->version);
        $edited = collect($config->options)->firstWhere(fn (array $o): bool => $o['group_key'] === 'hobi' && $o['code'] === 'other');
        $this->assertSame('Lainnya (sintetis)', $edited['label']);
        $this->assertSame(90, $edited['sort_order']);
        $this->assertFalse($edited['is_active']);
        $this->assertSame(2, AdminConfigurationAuditLog::query()
            ->where('entity_type', 'academic_year_configuration')
            ->where('entity_id', $config->id)
            ->whereIn('action', ['draft_details_updated', 'draft_option_updated'])
            ->count());
        $this->assertSame('other', $option['code']);
    }

    public function test_numeric_group_label_is_read_only_via_editor(): void
    {
        $config = $this->createDraftViaService();
        $current = collect($config->options)->firstWhere(fn (array $o): bool => $o['group_key'] === 'jumlah_saudara' && $o['code'] === '1');

        // Attempt to relabel a numeric choice: controller freezes the stored label (no-op).
        $this->actingAs($this->superadmin)
            ->from(route('admin.annual-config.show', $config))
            ->post(route('admin.annual-config.option', $config), [
                'id' => $config->id,
                'version' => $config->version,
                'group_key' => 'jumlah_saudara',
                'code' => '1',
                'label' => 'Makna baru',
                'sort_order' => $current['sort_order'],
                'is_active' => $current['is_active'] ? '1' : '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Pilihan tersimpan pada versi 1.');

        $this->assertSame(1, $config->fresh()->version);
        $this->assertSame($current['label'], collect($config->fresh()->options)
            ->firstWhere(fn (array $o): bool => $o['group_key'] === 'jumlah_saudara' && $o['code'] === '1')['label']);

        // Order/active still editable for numeric groups with the frozen label.
        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.option', $config), [
                'id' => $config->id,
                'version' => $config->version,
                'group_key' => 'jumlah_saudara',
                'code' => '1',
                'label' => '',
                'sort_order' => 5,
                'is_active' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Pilihan tersimpan pada versi 2.');

        $edited = collect($config->fresh()->options)->firstWhere(fn (array $o): bool => $o['group_key'] === 'jumlah_saudara' && $o['code'] === '1');
        $this->assertSame($current['label'], $edited['label']);
        $this->assertSame(5, $edited['sort_order']);
        $this->assertFalse($edited['is_active']);
    }

    public function test_stale_version_rejected_with_friendly_message_and_no_mutation(): void
    {
        $config = $this->createDraftViaService();

        $this->actingAs($this->superadmin)
            ->from(route('admin.annual-config.show', $config))
            ->post(route('admin.annual-config.details', $config), [
                'id' => $config->id,
                'version' => 99,
                'institution_name' => 'Telat',
                'institution_abbreviation' => 'TLT',
                'age_reference_date' => '2027-07-01',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Konfigurasi sudah berubah. Buka ulang draft sebelum menyimpan.');

        $this->assertSame(1, $config->fresh()->version);
        $this->assertSame('Madrasah sintetis', $config->fresh()->institution_name);
    }

    public function test_mismatched_body_id_is_rejected_before_service_call(): void
    {
        $config = $this->createDraftViaService();

        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.details', $config), [
                'id' => $config->id + 1,
                'version' => $config->version,
                'institution_name' => 'Salah target',
                'institution_abbreviation' => 'SLH',
                'age_reference_date' => '2027-07-01',
            ])
            ->assertNotFound();
    }

    public function test_seal_freezes_internal_revision_and_clone_starts_new_draft(): void
    {
        $config = $this->createDraftViaService();
        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.details', $config), [
                'id' => $config->id,
                'version' => 1,
                'institution_name' => 'Madrasah sintetis A',
                'institution_abbreviation' => 'MSA',
                'age_reference_date' => '2027-08-01',
            ])->assertRedirect();
        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.seal', $config), ['id' => $config->id, 'version' => 2])
            ->assertRedirect()
            ->assertSessionHas('success', 'Versi 2 dibekukan sebagai riwayat internal.');

        $this->actingAs($this->superadmin)->get(route('admin.annual-config.show', $config))
            ->assertOk()
            ->assertSee('Riwayat dibekukan')
            ->assertSee('dibekukan');

        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.clone', ['annualConfig' => null]), ['revision_id' => 1, 'academic_year' => '2028/2029'])
            ->assertRedirect();

        $clone = AcademicYearConfiguration::query()->where('academic_year', '2028/2029')->sole();
        $this->assertSame('Madrasah sintetis A', $clone->institution_name);
        $this->assertSame('2028-07-01', $clone->age_reference_date->toDateString());
        $this->assertSame(1, $clone->version);

        // Stale seal on an old version fails closed (re-seal of current version is idempotent).
        $this->actingAs($this->superadmin)
            ->from(route('admin.annual-config.show', $config))
            ->post(route('admin.annual-config.seal', $config), ['id' => $config->id, 'version' => 1])
            ->assertRedirect()
            ->assertSessionHas('error', 'Konfigurasi sudah berubah. Buka ulang draft sebelum menyimpan.');
    }

    public function test_noop_edit_writes_no_audit_row(): void
    {
        $config = $this->createDraftViaService();
        $before = AdminConfigurationAuditLog::count();

        $this->actingAs($this->superadmin)
            ->post(route('admin.annual-config.details', $config), [
                'id' => $config->id,
                'version' => $config->version,
                'institution_name' => $config->institution_name,
                'institution_abbreviation' => $config->institution_abbreviation,
                'age_reference_date' => $config->age_reference_date->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($before, AdminConfigurationAuditLog::count());
        $this->assertSame(1, $config->fresh()->version);
    }

    public function test_group_filter_only_accepts_known_configurable_groups(): void
    {
        $config = $this->createDraftViaService();

        $this->actingAs($this->superadmin)
            ->get(route('admin.annual-config.show', ['annualConfig' => $config, 'group' => 'hobi']))
            ->assertOk()
            ->assertSee('hobi');

        $this->actingAs($this->superadmin)
            ->get(route('admin.annual-config.show', ['annualConfig' => $config, 'group' => 'jenis_kelamin']))
            ->assertNotFound();

        $this->actingAs($this->superadmin)
            ->get(route('admin.annual-config.show', ['annualConfig' => $config, 'group' => 'unregistered_group']))
            ->assertNotFound();
    }

    private function adminWithRoles(array $roles, AccountStatus $status = AccountStatus::ACTIVE): User
    {
        $user = User::factory()->admin()->create(['account_status' => $status]);
        $user->assignRole($roles);

        return $user;
    }

    private function storePayload(string $year = '2027/2028'): array
    {
        return [
            'academic_year' => $year,
            'institution_name' => 'Madrasah sintetis',
            'institution_abbreviation' => 'MS',
        ];
    }

    private function createDraftViaService(): AcademicYearConfiguration
    {
        return app(AnnualConfigurationService::class)
            ->create($this->superadmin, '2027/2028', 'Madrasah sintetis', 'MS');
    }
}
