<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\AdminConfigurationAuditLog;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Rehearsal only: synthetic RBAC metadata, never an operational command.
 */
class PermissionRolloutRehearsalTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;

    private Role $superRole;

    private User $operator;

    private User $staff;

    private User $mixed;

    private array $forbidden = ['view_interview_recaps', 'override_interview_scores'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->adminRole = Role::findByName('admin_ppdb', 'web');
        $this->superRole = Role::findByName('superadmin', 'web');
        // Model the old deployment, including unrelated customized grants.
        $this->adminRole->givePermissionTo([...$this->forbidden, 'view_activity_logs']);
        $this->adminRole->revokePermissionTo('regenerate_initial_password');
        $this->superRole->revokePermissionTo('regenerate_initial_password');
        Permission::findByName('regenerate_initial_password', 'web')->delete();
        $this->operator = User::factory()->admin()->create();
        $this->operator->assignRole($this->superRole);
        $this->staff = User::factory()->admin()->create();
        $this->staff->assignRole($this->adminRole);
        $this->staff->givePermissionTo([...$this->forbidden, 'manage_programs']);
        $this->mixed = User::factory()->admin()->create();
        $this->mixed->assignRole([$this->adminRole, $this->superRole]);
        $this->mixed->givePermissionTo($this->forbidden);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function names(Role|User $model): array
    {
        return $model->permissions()->pluck('name')->sort()->values()->all();
    }

    private function metadata(): array
    {
        return [
            'role' => $this->names($this->adminRole),
            'super' => $this->names($this->superRole),
            'direct' => $this->names($this->staff),
            'mixed' => $this->names($this->mixed),
            'assignments' => DB::table('model_has_roles')->orderBy('model_id')->orderBy('role_id')->get()->toArray(),
            'definition' => Permission::query()->where('name', 'regenerate_initial_password')->where('guard_name', 'web')->exists(),
        ];
    }

    public function test_rbac_reseed_preserves_existing_custom_admin_grants(): void
    {
        $before = $this->names($this->adminRole);
        $before[] = 'regenerate_initial_password';
        sort($before);
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(RoleAndPermissionSeeder::class);
        $this->assertSame($before, $this->names($this->adminRole->refresh()));
    }

    private function rehearse(bool $fail = false): void
    {
        try {
            DB::transaction(function () use ($fail): void {
                $permission = Permission::findOrCreate('regenerate_initial_password', 'web');
                $audit = app(AdminConfigurationAuditService::class);
                foreach ([$this->adminRole, $this->superRole, $this->staff] as $model) {
                    $before = $this->names($model);
                    if ($model instanceof Role) {
                        $model->givePermissionTo($permission);
                    }
                    if ($model !== $this->superRole) {
                        foreach ($this->forbidden as $name) {
                            $model->revokePermissionTo($name);
                        }
                    }
                    $after = $this->names($model);
                    if ($before !== $after) {
                        $audit->record($model instanceof Role ? 'role' : 'user', $model->id, 'v2_permission_rehearsal', $this->operator, ['permissions' => $before], ['permissions' => $after]);
                    }
                }
                if ($fail) {
                    throw new RuntimeException('Synthetic rollback checkpoint');
                }
            });
        } finally {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function test_delta_rollout_preserves_unrelated_grants_and_is_idempotent(): void
    {
        $before = $this->metadata();
        $this->assertTrue($this->staff->fresh()->hasPermissionTo('view_interview_recaps'));
        $this->assertFalse($before['definition']);

        $this->rehearse();
        $after = $this->metadata();
        $this->assertTrue($after['definition']);
        $expectedAdmin = array_diff($before['role'], $this->forbidden);
        $expectedAdmin[] = 'regenerate_initial_password';
        sort($expectedAdmin);
        $expectedSuper = [...$before['super'], 'regenerate_initial_password'];
        sort($expectedSuper);
        $this->assertSame($expectedAdmin, $after['role']);
        $this->assertSame($expectedSuper, $after['super']);
        $this->assertSame(array_values(array_diff($before['direct'], $this->forbidden)), $after['direct']);
        $this->assertSame($before['mixed'], $after['mixed']);
        $this->assertEquals($before['assignments'], $after['assignments']);
        $this->assertTrue($this->staff->fresh()->canRegenerateInitialPassword());
        $this->assertFalse($this->staff->fresh()->canManageInterviewScores());
        $this->assertTrue($this->operator->fresh()->canManageInterviewScores());
        $this->assertFalse($this->mixed->fresh()->canRegenerateInitialPassword());
        $this->assertFalse($this->mixed->fresh()->canManageInterviewScores());
        $this->assertSame(3, AdminConfigurationAuditLog::where('action', 'v2_permission_rehearsal')->count());

        $this->rehearse();
        $this->assertEquals($after, $this->metadata());
        $this->assertSame(3, AdminConfigurationAuditLog::where('action', 'v2_permission_rehearsal')->count());
    }

    public function test_rollback_preserves_metadata_and_does_not_leave_audit_entries(): void
    {
        $before = $this->metadata();
        try {
            $this->rehearse(true);
            $this->fail('Expected synthetic rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic rollback checkpoint', $exception->getMessage());
        }
        $this->assertEquals($before, $this->metadata());
        $this->assertSame(0, AdminConfigurationAuditLog::where('action', 'v2_permission_rehearsal')->count());
        $this->assertTrue($this->staff->fresh()->hasPermissionTo('view_interview_recaps'));
    }
}
