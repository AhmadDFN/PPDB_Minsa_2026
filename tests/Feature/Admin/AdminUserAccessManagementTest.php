<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\AdminConfigurationAuditLog;
use App\Models\User;
use App\Notifications\AdminAccountPasswordNotification;
use App\Services\AdminConfigurationAuditService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminUserAccessManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_only_superadmin_can_manage_admin_accounts_and_applicants_are_hidden(): void
    {
        $superadmin = $this->admin('superadmin');
        $admin = $this->admin('admin_ppdb');
        User::factory()->applicant()->create(['email' => 'applicant@example.test']);
        $this->actingAs($superadmin)->get(route('admin.admin-users.index'))->assertOk()->assertDontSee('applicant@example.test');
        $this->actingAs($admin)->get(route('admin.admin-users.index'))->assertForbidden();
        $this->app['auth']->logout();
        $this->get(route('admin.admin-users.index'))->assertRedirect(route('admin.login'));
    }

    public function test_superadmin_can_create_pending_admin_with_fixed_role(): void
    {
        Notification::fake();
        $actor = $this->admin('superadmin');
        $this->actingAs($actor)->post(route('admin.admin-users.store'), ['name' => 'Admin Baru', 'email' => 'new-admin@example.test', 'phone' => '0812000000'])->assertRedirect();
        $user = User::where('email', 'new-admin@example.test')->firstOrFail();
        $this->assertSame(AccountType::ADMIN, $user->account_type);
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->account_status);
        $this->assertTrue($user->hasRole('admin_ppdb'));
        $this->assertFalse($user->hasRole('superadmin'));
        Notification::assertSentTo($user, AdminAccountPasswordNotification::class);
        $notification = Notification::sent($user, AdminAccountPasswordNotification::class)->first();
        $mail = $notification->toMail($user);
        $this->assertStringContainsString('/admin/password/reset/', (string) $mail->actionUrl);
        $this->assertStringContainsString('email='.urlencode($user->email), (string) $mail->actionUrl);
    }

    public function test_admin_invitation_token_can_activate_pending_account_and_login(): void
    {
        Notification::fake();
        $actor = $this->admin('superadmin');
        $this->actingAs($actor)->post(route('admin.admin-users.store'), ['name' => 'Aktivasi Admin', 'email' => 'activate@example.test'])->assertRedirect();
        $user = User::where('email', 'activate@example.test')->firstOrFail();
        $notification = Notification::sent($user, AdminAccountPasswordNotification::class)->first();
        $reflection = new \ReflectionProperty($notification, 'token');
        $reflection->setAccessible(true);
        $token = $reflection->getValue($notification);

        $this->app['auth']->logout();
        $this->get(route('admin.password.reset', ['token' => $token, 'email' => $user->email]))->assertOk();
        $this->post(route('admin.password.reset.store'), ['token' => $token, 'email' => $user->email, 'password' => 'NewSecurePassword123!', 'password_confirmation' => 'NewSecurePassword123!'])->assertRedirect(route('admin.login'));
        $this->assertSame(AccountStatus::ACTIVE, $user->fresh()->account_status);
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertDatabaseHas('admin_configuration_audit_logs', ['entity_type' => 'admin_user', 'entity_id' => $user->id, 'action' => 'password_reset_completed']);
    }

    public function test_invalid_admin_password_token_is_rejected_and_applicant_is_not_eligible(): void
    {
        $this->get(route('admin.password.reset', ['token' => 'invalid', 'email' => 'missing@example.test']))->assertRedirect(route('admin.login'));
        $applicant = User::factory()->applicant()->create(['email' => 'applicant-reset@example.test']);
        $this->post(route('admin.password.reset.store'), ['token' => 'invalid', 'email' => $applicant->email, 'password' => 'NewSecurePassword123!', 'password_confirmation' => 'NewSecurePassword123!'])->assertSessionHasErrors('email');
    }

    public function test_admin_can_be_toggled_but_self_and_last_superadmin_are_protected(): void
    {
        $superadmin = $this->admin('superadmin');
        $target = $this->admin('admin_ppdb');
        $this->actingAs($superadmin)->post(route('admin.admin-users.toggle', $target))->assertSessionHas('success');
        $this->assertSame(AccountStatus::SUSPENDED, $target->fresh()->account_status);
        $this->actingAs($target->fresh())->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($superadmin)->post(route('admin.admin-users.toggle', $superadmin))->assertSessionHas('error');
        $this->actingAs($superadmin)->post(route('admin.admin-users.toggle', $superadmin))->assertSessionHas('error');
    }

    public function test_permission_update_is_allowlisted_and_superadmin_role_is_protected(): void
    {
        $superadmin = $this->admin('superadmin');
        $role = Role::findByName('admin_ppdb', 'web');
        $permission = Permission::findByName('view_dashboard', 'web');
        $this->actingAs($superadmin)->put(route('admin.roles.permissions.update', $role), ['permissions' => [$permission->id]])->assertRedirect();
        $this->assertSame(['approve_registration_queue', 'verify_applicant_identity', 'view_dashboard'], $role->fresh()->getPermissionNames()->sort()->values()->all());
        $root = Role::findByName('superadmin', 'web');
        $this->actingAs($superadmin)->get(route('admin.roles.permissions.edit', $root))->assertForbidden();
    }

    public function test_role_editor_preserves_hidden_operational_and_custom_grants_on_save(): void
    {
        $actor = $this->admin('superadmin');
        $role = Role::findByName('admin_ppdb', 'web');
        $role->givePermissionTo('view_activity_logs');
        $before = $role->fresh()->getPermissionNames()->sort()->values()->all();
        $visible = $this->actingAs($actor)->get(route('admin.roles.permissions.edit', $role))->assertOk()->viewData('permissions');
        $selected = $visible->whereIn('name', $before)->pluck('id')->all();

        $this->put(route('admin.roles.permissions.update', $role), ['permissions' => $selected])->assertRedirect();
        $this->assertSame($before, $role->fresh()->getPermissionNames()->sort()->values()->all());
        $this->assertDatabaseMissing('admin_configuration_audit_logs', ['entity_type' => 'role', 'entity_id' => $role->id, 'action' => 'permissions_updated']);

        $removed = Permission::findByName('regenerate_initial_password', 'web');
        $selected = array_values(array_diff($selected, [$removed->id]));
        $this->put(route('admin.roles.permissions.update', $role), ['permissions' => $selected])->assertRedirect();
        $expected = array_values(array_diff($before, [$removed->name]));
        $this->assertSame($expected, $role->fresh()->getPermissionNames()->sort()->values()->all());
        $audit = AdminConfigurationAuditLog::where('entity_type', 'role')->where('entity_id', $role->id)->where('action', 'permissions_updated')->sole();
        $this->assertSame($before, $audit->before['permissions']);
        $this->assertSame($expected, $audit->after['permissions']);
    }

    public function test_role_editor_shows_rejected_permission_feedback(): void
    {
        $actor = $this->admin('superadmin');
        $role = Role::findByName('admin_ppdb', 'web');
        $before = $role->fresh()->getPermissionNames()->sort()->values()->all();
        $forbidden = Permission::findByName('view_interview_recaps', 'web');

        $this->actingAs($actor)->from(route('admin.roles.permissions.edit', $role))
            ->put(route('admin.roles.permissions.update', $role), ['permissions' => [$forbidden->id]])
            ->assertRedirect(route('admin.roles.permissions.edit', $role))
            ->assertSessionHasErrors('permissions');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get(route('admin.roles.permissions.edit', $role))
            ->assertOk()
            ->assertSee('Terdapat permission yang tidak diizinkan.');
        $this->assertSame($before, $role->fresh()->getPermissionNames()->sort()->values()->all());
    }

    public function test_role_editor_empty_selection_preserves_noneditable_grants(): void
    {
        $actor = $this->admin('superadmin');
        $role = Role::findByName('admin_ppdb', 'web');
        $this->actingAs($actor)->put(route('admin.roles.permissions.update', $role), [])->assertRedirect();
        $this->assertSame(['approve_registration_queue', 'verify_applicant_identity'], $role->fresh()->getPermissionNames()->sort()->values()->all());
    }

    public function test_role_permission_audit_failure_rolls_back_edit(): void
    {
        $actor = $this->admin('superadmin');
        $role = Role::findByName('admin_ppdb', 'web');
        $before = $role->fresh()->getPermissionNames()->sort()->values()->all();
        $this->app->instance(AdminConfigurationAuditService::class, new class extends AdminConfigurationAuditService
        {
            public function record(string $entityType, int $entityId, string $action, ?User $actor, ?array $before = null, ?array $after = null): void
            {
                throw new \RuntimeException('Synthetic audit failure.');
            }
        });
        $this->actingAs($actor)->put(route('admin.roles.permissions.update', $role), [])->assertSessionHas('error');
        $this->assertSame($before, $role->fresh()->getPermissionNames()->sort()->values()->all());
    }

    public function test_saving_permission_form_unchanged_keeps_every_admin_permission(): void
    {
        $superadmin = $this->admin('superadmin');
        $role = Role::findByName('admin_ppdb', 'web');
        $before = $role->getPermissionNames()->sort()->values()->all();

        $shown = $this->actingAs($superadmin)
            ->get(route('admin.roles.permissions.edit', $role))
            ->assertOk()
            ->viewData('permissions');
        $checked = $shown->filter(fn ($permission): bool => $role->hasPermissionTo($permission))->pluck('id')->all();

        $this->actingAs($superadmin)
            ->put(route('admin.roles.permissions.update', $role), ['permissions' => $checked])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertSame($before, $role->fresh()->getPermissionNames()->sort()->values()->all());
    }

    public function test_password_reset_uses_notification_without_exposing_token(): void
    {
        Notification::fake();
        $superadmin = $this->admin('superadmin');
        $target = $this->admin('admin_ppdb');
        $this->actingAs($superadmin)->post(route('admin.admin-users.password-reset', $target))->assertSessionHas('success');
        $this->assertDatabaseHas('admin_configuration_audit_logs', ['entity_type' => 'admin_user', 'action' => 'password_reset_requested']);
    }

    public function test_password_reset_request_respects_broker_throttle(): void
    {
        Notification::fake();
        $superadmin = $this->admin('superadmin');
        $target = $this->admin('admin_ppdb');
        $this->actingAs($superadmin)->post(route('admin.admin-users.password-reset', $target))->assertSessionHas('success');
        $this->actingAs($superadmin)->post(route('admin.admin-users.password-reset', $target))->assertSessionHas('error');
        $this->assertCount(1, Notification::sent($target, AdminAccountPasswordNotification::class));
    }

    public function test_duplicate_email_and_profile_idor_are_rejected_and_updates_are_audited(): void
    {
        $superadmin = $this->admin('superadmin');
        $target = $this->admin('admin_ppdb');
        $other = $this->admin('admin_ppdb');
        $this->actingAs($superadmin)->post(route('admin.admin-users.store'), ['name' => 'Duplicate', 'email' => $target->email])->assertSessionHasErrors('email');
        $this->actingAs($superadmin)->put(route('admin.admin-users.update', $other), ['name' => 'Updated Admin', 'email' => $other->email])->assertRedirect();
        $this->assertDatabaseHas('admin_configuration_audit_logs', ['entity_type' => 'admin_user', 'entity_id' => $other->id, 'action' => 'updated']);
        $applicant = User::factory()->applicant()->create(['email' => 'id-or@example.test']);
        $this->actingAs($superadmin)->get(route('admin.admin-users.edit', $applicant))->assertNotFound();
    }

    public function test_invitation_resend_is_pending_only_and_rate_limited(): void
    {
        Notification::fake();
        $superadmin = $this->admin('superadmin');
        $pending = User::factory()->admin()->pendingActivation()->create(['email' => 'pending-resend@example.test']);
        $pending->assignRole('admin_ppdb');
        $active = $this->admin('admin_ppdb');
        $this->actingAs($superadmin)->post(route('admin.admin-users.invitation-resend', $pending))->assertSessionHas('success');
        $this->actingAs($superadmin)->post(route('admin.admin-users.invitation-resend', $pending))->assertSessionHas('error');
        $this->actingAs($superadmin)->post(route('admin.admin-users.invitation-resend', $active))->assertSessionHas('error');
    }

    public function test_audit_failure_rolls_back_profile_update(): void
    {
        $superadmin = $this->admin('superadmin');
        $target = $this->admin('admin_ppdb');
        $this->mock(AdminConfigurationAuditService::class, function ($mock): void {
            $mock->shouldReceive('record')->andThrow(new \RuntimeException('audit unavailable'));
        });
        $this->actingAs($superadmin)->put(route('admin.admin-users.update', $target), ['name' => 'Should Rollback', 'email' => $target->email])->assertSessionHas('error');
        $this->assertSame($target->name, $target->fresh()->name);
    }

    private function admin(string $role): User
    {
        $user = User::factory()->admin()->create(['email' => $role.'-access-'.(User::query()->count() + 1).'@example.test']);
        $user->assignRole($role);

        return $user;
    }

    public function test_interviewer_provisioning_requires_exact_superadmin_and_grants_no_assignment(): void
    {
        Notification::fake();
        $super = $this->admin('superadmin');
        $admin = $this->admin('admin_ppdb');
        $data = ['name' => 'Synthetic Interviewer', 'email' => 'synthetic-interviewer@example.test', 'role' => 'interviewer'];
        $admin->givePermissionTo('manage_admin_users');
        $this->actingAs($admin)->post(route('admin.admin-users.store'), $data)->assertForbidden();
        $this->actingAs($super)->post(route('admin.admin-users.store'), array_replace($data, ['role' => 'superadmin']))->assertSessionHasErrors('role');
        $this->post(route('admin.admin-users.store'), $data)->assertRedirect(route('admin.admin-users.index'));
        $user = User::where('email', $data['email'])->sole();
        $this->assertSame(['interviewer'], $user->getRoleNames()->all());
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->account_status);
        $this->assertCount(0, $user->getAllPermissions());
        $this->assertDatabaseCount('interview_assignments', 0);
        Notification::assertSentTo($user, AdminAccountPasswordNotification::class);
        $this->get(route('admin.admin-users.index'))->assertOk()->assertSee($data['email']);
        $this->post(route('admin.admin-users.toggle', $user))->assertSessionHas('error');
        $this->assertSame(AccountStatus::PENDING_ACTIVATION, $user->fresh()->account_status);
    }
}
