<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Actions\Interview\AdminOverrideInterviewScoreAction;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdminConfigurationAuditLog;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\InterviewBatch;
use App\Models\InterviewScore;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Program;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\InterviewMasterSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InterviewRecapAndOverrideTest extends TestCase
{
    use RefreshDatabase;

    private AdmissionPeriod $period;

    private Program $programReguler;

    private Program $programUnggulan;

    private AdmissionPeriodProgram $periodProgramReguler;

    private AdmissionPeriodProgram $periodProgramUnggulan;

    private InterviewBatch $batch1;

    private User $superadmin;

    private User $adminPpdb;

    private User $interviewer1;

    private User $interviewer2;

    private User $interviewer3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->period = AdmissionPeriod::factory()->create([
            'is_active' => true,
            'status' => AdmissionPeriodStatus::ACTIVE,
            'academic_year' => '2026/2027',
        ]);

        $this->programReguler = Program::firstOrCreate(
            ['code' => 'REGULER'],
            ['name' => 'Program Reguler', 'description' => 'Reguler', 'is_active' => true]
        );

        $this->programUnggulan = Program::firstOrCreate(
            ['code' => 'UNGGULAN'],
            ['name' => 'Program Unggulan', 'description' => 'Unggulan', 'is_active' => true]
        );

        $this->periodProgramReguler = AdmissionPeriodProgram::firstOrCreate(
            ['admission_period_id' => $this->period->id, 'program_id' => $this->programReguler->id],
            ['is_active' => true]
        );

        $this->periodProgramUnggulan = AdmissionPeriodProgram::firstOrCreate(
            ['admission_period_id' => $this->period->id, 'program_id' => $this->programUnggulan->id],
            ['is_active' => true]
        );

        $this->batch1 = InterviewBatch::create([
            'admission_period_id' => $this->period->id,
            'batch_number' => 1,
            'title' => 'Hari 1 - Gelombang Pagi',
            'interview_date' => now()->addDays(5)->toDateString(),
            'start_time' => '07:30',
            'end_time' => '14:00',
            'quota' => 70,
            'sequence_start' => 1,
            'sequence_end' => 70,
            'is_active' => true,
        ]);

        $this->seed(InterviewMasterSeeder::class);

        $this->superadmin = $this->createStaff('superadmin', 'Superadmin', 'superadmin@test.sch.id');
        $this->adminPpdb = $this->createStaff('admin_ppdb', 'Admin PPDB', 'adminppdb@test.sch.id');
        $this->interviewer1 = $this->createStaff('interviewer_stage_1', 'Penguji 1', 'p1@test.sch.id');
        $this->interviewer2 = $this->createStaff('interviewer_stage_2', 'Penguji 2', 'p2@test.sch.id');
        $this->interviewer3 = $this->createStaff('interviewer_stage_3', 'Penguji 3', 'p3@test.sch.id');
    }

    private function createStaff(string $role, string $name, string $email): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password123'),
            'account_type' => AccountType::ADMIN,
            'account_status' => AccountStatus::ACTIVE,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function createCompletedStage1Session(Registration $registration, int $scorePerCriterion = 80): InterviewSession
    {
        $stage1 = InterviewStage::where('admission_period_id', $this->period->id)
            ->where('stage_order', 1)
            ->with('criteria')
            ->firstOrFail();

        $total = 0;
        $criteria = $stage1->criteria()->where('is_active', true)->get();

        $session = InterviewSession::create([
            'registration_id' => $registration->id,
            'interview_stage_id' => $stage1->id,
            'interviewer_id' => $this->interviewer1->id,
            'status' => 'COMPLETED',
            'started_at' => now()->subMinutes(15),
            'completed_at' => now(),
            'total_score' => $scorePerCriterion * $criteria->count(),
            'average_score' => (float) $scorePerCriterion,
        ]);

        foreach ($criteria as $criterion) {
            InterviewScore::create([
                'interview_session_id' => $session->id,
                'interview_criterion_id' => $criterion->id,
                'score' => $scorePerCriterion,
            ]);
            $total += $scorePerCriterion;
        }

        return $session;
    }

    public function test_all_interviewer_roles_and_applicants_get_403_forbidden_on_recap_override_and_export(): void
    {
        $registration = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramReguler->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270001',
            'verified_at' => now(),
            'verified_by' => $this->adminPpdb->id,
        ]);
        $session = $this->createCompletedStage1Session($registration);
        $applicantUser = User::factory()->applicant()->create();

        foreach ([$this->interviewer1, $this->interviewer2, $this->interviewer3, $applicantUser] as $unauthorizedUser) {
            $this->flushSession(); // Each simulated actor represents a separate login session.
            $this->actingAs($unauthorizedUser)
                ->get(route('admin.interview-recaps.index'))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->get(route('admin.interview-recaps.export'))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->put(route('admin.interview-recaps.override', $session), [
                    'scores' => [1 => 90],
                    'reason' => 'Percobaan ilegal mengubah nilai',
                ])
                ->assertForbidden();
        }
    }

    public function test_admin_cannot_access_scores_even_with_stale_or_direct_permissions(): void
    {
        $registration = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramReguler->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270030',
            'verified_at' => now(),
            'verified_by' => $this->adminPpdb->id,
        ]);
        $session = $this->createCompletedStage1Session($registration, 70);
        $scores = $session->scores()->pluck('score', 'interview_criterion_id')->all();
        $replacement = array_map(fn () => 95, $scores);

        foreach (['default', 'role', 'direct', 'mixed'] as $grant) {
            if ($grant === 'role') {
                Role::findByName('admin_ppdb')->givePermissionTo(['view_interview_recaps', 'override_interview_scores']);
            }
            if ($grant === 'direct') {
                foreach (['view_interview_recaps', 'override_interview_scores'] as $permission) {
                    Role::findByName('admin_ppdb')->revokePermissionTo($permission);
                }
                $this->adminPpdb->givePermissionTo(['view_interview_recaps', 'override_interview_scores']);
            }
            if ($grant === 'mixed') {
                $this->adminPpdb->assignRole('superadmin');
            }
            $this->actingAs($this->adminPpdb->fresh())
                ->get(route('admin.interview-recaps.index'))->assertForbidden();
            $this->get(route('admin.interview-recaps.export'))->assertForbidden();
            $this->put(route('admin.interview-recaps.override', $session), [
                'scores' => $replacement,
                'reason' => 'Percobaan perubahan tanpa kewenangan',
                'notes' => 'Forbidden synthetic note',
            ])->assertForbidden();
            $this->assertSame($scores, $session->scores()->pluck('score', 'interview_criterion_id')->all());
            $this->assertSame(70 * count($scores), $session->fresh()->total_score);
            $this->assertNull($session->fresh()->notes);
            $this->assertDatabaseMissing('admin_configuration_audit_logs', [
                'entity_type' => 'interview_session',
                'entity_id' => $session->id,
                'action' => 'score_overridden',
            ]);
        }
    }

    public function test_direct_action_cannot_override_as_admin(): void
    {
        $registration = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramReguler->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270031',
            'verified_at' => now(),
        ]);
        $session = $this->createCompletedStage1Session($registration, 70);
        $scores = $session->scores()->pluck('score', 'interview_criterion_id')->all();
        $this->expectException(AuthorizationException::class);
        app(AdminOverrideInterviewScoreAction::class)->execute(
            $this->adminPpdb, $session, array_map(fn () => 95, $scores), 'Percobaan perubahan tanpa kewenangan'
        );
    }

    public function test_default_admin_seed_does_not_grant_score_permissions(): void
    {
        $this->assertFalse($this->adminPpdb->hasPermissionTo('view_interview_recaps'));
        $this->assertFalse($this->adminPpdb->hasPermissionTo('override_interview_scores'));
        $this->assertTrue($this->adminPpdb->hasPermissionTo('verify_documents'));
        $this->assertTrue($this->adminPpdb->hasPermissionTo('approve_registration_queue'));
    }

    public function test_role_editor_rejects_score_grants_to_admin(): void
    {
        $role = Role::findByName('admin_ppdb');
        $before = $role->permissions()->pluck('id')->sort()->values()->all();

        foreach (['view_interview_recaps', 'override_interview_scores'] as $name) {
            $permission = Permission::findByName($name);
            $this->actingAs($this->superadmin)
                ->from(route('admin.roles.permissions.edit', $role))
                ->put(route('admin.roles.permissions.update', $role), [
                    'permissions' => [$permission->id],
                ])->assertSessionHasErrors('permissions');

            $this->assertSame($before, $role->fresh()->permissions()->pluck('id')->sort()->values()->all());
        }
    }

    public function test_sidebar_hides_score_link_with_stale_admin_grant(): void
    {
        $this->adminPpdb->givePermissionTo('view_interview_recaps');

        $this->actingAs($this->adminPpdb->fresh())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.interview-recaps.index'), false);

        $this->flushSession();
        $this->actingAs($this->superadmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.interview-recaps.index'), false);
    }

    public function test_targeted_permission_cleanup_rehearsal_preserves_other_grants(): void
    {
        $role = Role::findByName('admin_ppdb');
        $forbidden = ['view_interview_recaps', 'override_interview_scores'];
        $role->givePermissionTo($forbidden);
        $this->adminPpdb->givePermissionTo([...$forbidden, 'view_activity_logs']);
        $roleBefore = $role->getPermissionNames()->diff($forbidden)->sort()->values()->all();
        $directBefore = $this->adminPpdb->permissions()->pluck('name')->diff($forbidden)->sort()->values()->all();
        $superadminBefore = $this->superadmin->getAllPermissions()->pluck('name')->sort()->values()->all();

        // Warm permission cache, then rehearse the exact two-grant cleanup on synthetic data only.
        $this->assertTrue($this->adminPpdb->fresh()->hasPermissionTo('view_interview_recaps'));
        foreach ([1, 2] as $attempt) {
            DB::transaction(function () use ($role, $forbidden): void {
                foreach ($forbidden as $name) {
                    $role->revokePermissionTo($name);
                    $this->adminPpdb->revokePermissionTo($name);
                }
            });
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->assertSame($roleBefore, $role->fresh()->getPermissionNames()->sort()->values()->all());
            $this->assertSame($directBefore, $this->adminPpdb->fresh()->permissions()->pluck('name')->sort()->values()->all());
            $this->assertSame($superadminBefore, $this->superadmin->fresh()->getAllPermissions()->pluck('name')->sort()->values()->all());
            foreach ($forbidden as $name) {
                $this->assertFalse($this->adminPpdb->fresh()->hasPermissionTo($name));
            }
        }
    }

    public function test_superadmin_can_view_recap_and_filter_results(): void
    {
        $reg1 = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramReguler->id,
            'interview_batch_id' => $this->batch1->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270001',
            'queue_sequence' => 1,
            'verified_at' => now(),
            'verified_by' => $this->adminPpdb->id,
        ]);
        $reg1->applicant->update(['full_name' => 'Ahmad Fauzi']);

        $reg2 = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramUnggulan->id,
            'interview_batch_id' => $this->batch1->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270002',
            'queue_sequence' => 2,
            'verified_at' => now(),
            'verified_by' => $this->adminPpdb->id,
        ]);
        $reg2->applicant->update(['full_name' => 'Zahra Aulia']);

        $this->createCompletedStage1Session($reg1, 85);

        // Superadmin views unfiltered recap
        $this->actingAs($this->superadmin)
            ->get(route('admin.interview-recaps.index'))
            ->assertOk()
            ->assertSee('Rekap Nilai Wawancara')
            ->assertSee('Ahmad Fauzi')
            ->assertSee('Zahra Aulia')
            ->assertSee('85.00');

        // Filter by Program Unggulan
        $this->actingAs($this->superadmin)
            ->get(route('admin.interview-recaps.index', ['program_id' => $this->programUnggulan->id]))
            ->assertOk()
            ->assertSee('Zahra Aulia')
            ->assertDontSee('Ahmad Fauzi');

        // Filter by Search
        $this->actingAs($this->superadmin)
            ->get(route('admin.interview-recaps.index', ['search' => '270001']))
            ->assertOk()
            ->assertSee('Ahmad Fauzi')
            ->assertDontSee('Zahra Aulia');
    }

    public function test_legacy_direct_override_is_rejected_and_changes_nothing(): void
    {
        $registration = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramReguler->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270010',
            'verified_at' => now(),
            'verified_by' => $this->adminPpdb->id,
        ]);

        $session = $this->createCompletedStage1Session($registration, 70);
        $criteria = $session->stage->criteria()->where('is_active', true)->get();
        $before = $session->scores()->pluck('score', 'interview_criterion_id')->all();
        $newScores = [];
        foreach ($criteria as $index => $criterion) {
            $newScores[$criterion->id] = $index === 0 ? 90 : 80;
        }
        $auditBefore = AdminConfigurationAuditLog::query()->count();

        // Direct legacy correction is retired: it must be refused, never silently applied.
        $this->actingAs($this->superadmin)
            ->put(route('admin.interview-recaps.override', $session), [
                'scores' => $newScores,
                'reason' => 'Koreksi salah ketik penguji sesuai berita acara nomor 012.',
                'notes' => 'Synthetic legacy override attempt',
            ])
            ->assertStatus(409);

        $session->refresh();
        $this->assertSame($before, $session->scores()->pluck('score', 'interview_criterion_id')->all());
        $this->assertSame(70 * $criteria->count(), $session->total_score);
        $this->assertNull($session->last_edited_by);
        $this->assertNull($session->last_edit_reason);
        $this->assertSame($auditBefore, AdminConfigurationAuditLog::query()->count());
        $this->assertDatabaseMissing('admin_configuration_audit_logs', [
            'entity_type' => 'interview_session',
            'entity_id' => $session->id,
            'action' => 'score_overridden',
        ]);
    }

    public function test_csv_export_includes_dynamic_columns_and_sanitizes_formula_injection(): void
    {
        $registration = Registration::factory()->create([
            'admission_period_id' => $this->period->id,
            'admission_period_program_id' => $this->periodProgramReguler->id,
            'interview_batch_id' => $this->batch1->id,
            'status' => RegistrationStatus::SUBMITTED,
            'registration_number' => '270020',
            'verified_at' => now(),
            'verified_by' => $this->adminPpdb->id,
        ]);
        // Formula injection payload in student name
        $registration->applicant->update(['full_name' => '=CMD("calc")']);

        $this->createCompletedStage1Session($registration, 88);

        $response = $this->actingAs($this->superadmin)
            ->get(route('admin.interview-recaps.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('Nomor Urut', $content);
        $this->assertStringContainsString('T1 - Jumlah', $content);
        $this->assertStringContainsString('T1 - Rata-rata', $content);
        // Formula injection sanitized with leading single quote (fputcsv escapes quotes as "")
        $this->assertStringContainsString("'=CMD(\"\"calc\"\")", $content);
        $this->assertStringContainsString('88.00', $content);
        $this->assertStringContainsString(",'-,", $content, 'Placeholder cells must be sanitized against formula injection.');
    }
}
