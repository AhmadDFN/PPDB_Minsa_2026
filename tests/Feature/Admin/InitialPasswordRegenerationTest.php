<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Models\AdminConfigurationAuditLog;
use App\Models\Applicant;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class InitialPasswordRegenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function staff(string $role = 'admin_ppdb'): User
    {
        $staff = User::factory()->admin()->create();
        $staff->assignRole($role);

        return $staff;
    }

    private function target(bool $initial = true): Applicant
    {
        $user = User::factory()->applicant()->create([
            'password_is_initial' => $initial,
            'password' => Hash::make(Str::random(24)),
        ]);

        return Applicant::factory()->create(['user_id' => $user->id]);
    }

    private function version(User $user): string
    {
        return hash_hmac('sha256', 'initial-rotation|'.$user->id.'|'.$user->password, (string) config('app.key'));
    }

    private function submit(Applicant $applicant, array $override = [])
    {
        return $this->post('/admin/pendaftar/'.$applicant->id.'/buat-ulang-password-awal', array_replace([
            'identity_verified' => '1',
            'credential_version' => $this->version($applicant->user->fresh()),
        ], $override));
    }

    public function test_authorized_staff_can_rotate_initial_password_and_show_new_value_once(): void
    {
        $staff = $this->staff();
        $applicant = $this->target();
        $before = $applicant->user->password;
        $version = $this->version($applicant->user);
        $this->actingAs($staff);
        $response = $this->submit($applicant);
        $response->assertRedirect('/admin/bantuan/password-awal/hasil');
        $user = $applicant->user->fresh();
        $this->assertTrue($user->password_is_initial);
        $this->assertTrue(! hash_equals($before, $user->password), 'Initial credential did not rotate.');
        $this->assertDatabaseCount('user_otp_tokens', 0);
        $display = $this->get('/admin/bantuan/password-awal/hasil');
        $display->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $display->headers->get('Cache-Control'));
        $plain = $display->viewData('password');
        $this->assertTrue(is_string($plain) && preg_match('/^[A-Za-z]{2}\d{8}[A-Za-z]{2}$/', $plain) === 1);
        $this->assertTrue(Hash::check($plain, $user->password), 'Handoff credential does not match stored hash.');
        $log = AdminConfigurationAuditLog::query()->where('action', 'initial_password_regenerated')->sole();
        $this->assertSame($staff->id, $log->user_id);
        $this->assertSame($applicant->id, $log->entity_id);
        $this->assertFalse(str_contains(json_encode($log->toArray(), JSON_THROW_ON_ERROR), $plain), 'Credential in audit.');
        $this->get('/admin/bantuan/password-awal/hasil')->assertRedirect(route('admin.applicants.index'));
        $this->submit($applicant, ['credential_version' => $version])->assertRedirect();
        $this->assertTrue(hash_equals($user->password, $applicant->user->fresh()->password), 'Duplicate stale submission changed credential.');
    }

    public function test_staff_cannot_rotate_user_chosen_password(): void
    {
        $applicant = $this->target(false);
        $before = $applicant->user->password;
        $this->actingAs($this->staff());
        $this->submit($applicant);
        $this->assertTrue(hash_equals($before, $applicant->user->fresh()->password));
        $this->assertDatabaseMissing('admin_configuration_audit_logs', ['action' => 'initial_password_regenerated']);
    }

    public function test_permission_and_identity_confirmation_are_required(): void
    {
        $applicant = $this->target();
        $before = $applicant->user->password;
        $staff = $this->staff();
        $this->actingAs($staff);
        $this->submit($applicant, ['identity_verified' => '0'])->assertSessionHasErrors('identity_verified');
        $interviewer = $this->staff('interviewer_stage_1');
        $this->actingAs($interviewer);
        $this->submit($applicant)->assertForbidden();
        $staff->update(['account_status' => AccountStatus::SUSPENDED]);
        $this->actingAs($staff->fresh());
        $this->submit($applicant);
        $this->assertTrue(hash_equals($before, $applicant->user->fresh()->password));
    }

    public function test_audit_failure_rolls_back_rotation(): void
    {
        $applicant = $this->target();
        $before = $applicant->user->password;
        $this->actingAs($this->staff());
        $this->app->instance(AdminConfigurationAuditService::class, new class extends AdminConfigurationAuditService
        {
            public function record(string $entityType, int $entityId, string $action, ?User $actor, ?array $before = null, ?array $after = null): void
            {
                throw new \RuntimeException('Synthetic audit failure.');
            }
        });
        $this->submit($applicant)->assertStatus(500);
        $this->assertTrue(hash_equals($before, $applicant->user->fresh()->password));
    }

    public function test_previous_authenticated_session_cannot_use_portal_after_rotation(): void
    {
        $applicant = $this->target();
        $oldStamp = Auth::guard('web')->hashPasswordForCookie($applicant->user->password);
        $this->actingAs($this->staff());
        $this->submit($applicant)->assertRedirect('/admin/bantuan/password-awal/hasil');

        $this->actingAs($applicant->user->fresh())->withSession(['password_hash_web' => $oldStamp])
            ->get(route('applicant.regions.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_handoff_is_unavailable_after_a_subsequent_credential_change(): void
    {
        $applicant = $this->target();
        $this->actingAs($this->staff());
        $this->submit($applicant)->assertRedirect('/admin/bantuan/password-awal/hasil');
        $applicant->user->update(['password' => Hash::make(Str::random(24)), 'password_is_initial' => true]);
        $this->get('/admin/bantuan/password-awal/hasil')->assertRedirect(route('admin.applicants.index'));
        $this->assertNull(session('ptsp_initial_password_handoff'));
    }

    public function test_direct_permission_does_not_authorize_interviewer_and_revoked_staff(): void
    {
        $applicant = $this->target();
        $before = $applicant->user->password;
        $interviewer = $this->staff('interviewer_stage_1');
        $interviewer->givePermissionTo(['regenerate_initial_password', 'view_applicants']);
        $this->actingAs($interviewer);
        $this->submit($applicant)->assertForbidden();

        $staff = $this->staff();
        $staff->removeRole('admin_ppdb');
        $staff->givePermissionTo(['regenerate_initial_password', 'view_applicants']);
        $this->actingAs($staff);
        $this->submit($applicant)->assertForbidden();
        $this->assertTrue(hash_equals($before, $applicant->user->fresh()->password));
    }

    public function test_target_rate_limit_blocks_fourth_rotation(): void
    {
        $applicant = $this->target();
        $this->actingAs($this->staff());
        for ($i = 0; $i < 3; $i++) {
            $this->submit($applicant)->assertRedirect('/admin/bantuan/password-awal/hasil');
        }
        $before = $applicant->user->fresh()->password;
        $this->submit($applicant)->assertSessionHasErrors('initial_password');
        $this->assertTrue(hash_equals($before, $applicant->user->fresh()->password));
    }
}
