<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_can_view_admin_login_page(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertStatus(200);
        $response->assertSee('Portal Administrator');
        $response->assertSee('Alamat Email Administrator');
    }

    public function test_admin_with_valid_credentials_and_role_can_login(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create([
            'email' => 'admin@minsatama.sch.id',
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
            'password' => Hash::make('AdminPPDB2026!'),
        ]);
        $admin->assignRole('admin_ppdb');

        $response = $this->post(route('admin.login.store'), [
            'email' => 'admin@minsatama.sch.id',
            'password' => 'AdminPPDB2026!',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_legacy_interviewer_gets_migration_guidance_without_a_session(): void
    {
        $staff = User::factory()->admin()->create(['password' => Hash::make('Synthetic-rock-2026!')]);
        $staff->assignRole('interviewer_stage_1');

        $this->post(route('admin.login.store'), ['email' => $staff->email, 'password' => 'Synthetic-rock-2026!'])
            ->assertSessionHasErrors(['email' => 'Akun pewawancara belum dimigrasikan. Hubungi Superadmin.']);
        $this->assertGuest();
    }

    public function test_applicant_cannot_login_through_admin_login(): void
    {
        User::factory()->create([
            'email' => 'applicant@gmail.com',
            'account_type' => AccountType::APPLICANT,
            'account_status' => AccountStatus::ACTIVE,
            'password' => Hash::make('Applicant2026!'),
        ]);

        $response = $this->post(route('admin.login.store'), [
            'email' => 'applicant@gmail.com',
            'password' => 'Applicant2026!',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest('web');
    }

    public function test_admin_without_required_role_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'norole@minsatama.sch.id',
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
            'password' => Hash::make('NoRole2026!'),
        ]);
        // Do NOT assign any role

        $response = $this->post(route('admin.login.store'), [
            'email' => 'norole@minsatama.sch.id',
            'password' => 'NoRole2026!',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest('web');
    }

    public function test_inactive_admin_cannot_login(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create([
            'email' => 'suspended@minsatama.sch.id',
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::SUSPENDED,
            'password' => Hash::make('Suspended2026!'),
        ]);
        $admin->assignRole('admin_ppdb');

        $response = $this->post(route('admin.login.store'), [
            'email' => 'suspended@minsatama.sch.id',
            'password' => 'Suspended2026!',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest('web');
    }

    public function test_admin_with_wrong_password_is_rejected(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create([
            'email' => 'admin@minsatama.sch.id',
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
            'password' => Hash::make('Benar12345'),
        ]);
        $admin->assignRole('admin_ppdb');

        $response = $this->post(route('admin.login.store'), [
            'email' => 'admin@minsatama.sch.id',
            'password' => 'SalahPassword',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest('web');
    }

    public function test_admin_logout_terminates_session(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create([
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $admin->assignRole('superadmin');

        $response = $this->actingAs($admin, 'web')->post(route('admin.logout'));

        $response->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
    }

    public function test_staff_login_stamps_current_credential(): void
    {
        $candidate = Str::random(24);
        $staff = User::factory()->admin()->create(['password' => Hash::make($candidate)]);
        $staff->assignRole('admin_ppdb');

        $this->post(route('admin.login.store'), ['email' => $staff->email, 'password' => $candidate])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertTrue(session('password_hash_web') === Auth::guard('web')->hashPasswordForCookie($staff->password));
    }

    public function test_old_admin_session_is_rejected_after_credential_rotation(): void
    {
        $this->assertStaleStaffSessionRejected('admin_ppdb', 'admin.dashboard');
    }

    public function test_old_interviewer_session_is_rejected_after_credential_rotation(): void
    {
        $this->assertStaleStaffSessionRejected('interviewer_stage_1', 'interview.index');
    }

    private function assertStaleStaffSessionRejected(string $role, string $portal): void
    {
        $staff = User::factory()->admin()->create();
        $staff->assignRole($role);
        $stamp = Auth::guard('web')->hashPasswordForCookie($staff->password);
        $staff->update(['password' => Hash::make(Str::random(24))]);

        $this->actingAs($staff->fresh())->withSession(['password_hash_web' => $stamp])
            ->get(route($portal))->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
    }
}
