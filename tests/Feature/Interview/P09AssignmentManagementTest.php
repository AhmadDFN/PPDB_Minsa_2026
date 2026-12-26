<?php

declare(strict_types=1);

namespace Tests\Feature\Interview;

use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Interview\InterviewAssignmentService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class P09AssignmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function scenario(): array
    {
        $this->seed(RoleAndPermissionSeeder::class);
        $period = AdmissionPeriod::factory()->active()->create();
        $stage = InterviewStage::factory()->create([
            'admission_period_id' => $period->id, 'code' => 'STAGE_1', 'stage_order' => 1,
        ]);
        $batch = InterviewBatch::factory()->create([
            'admission_period_id' => $period->id, 'schedule_kind' => 'common',
        ]);
        $super = User::factory()->admin()->create();
        $super->assignRole('superadmin');
        $actor = User::factory()->admin()->create();
        $actor->assignRole('interviewer');

        return [$period, $stage, $batch, $super, $actor];
    }

    public function test_grant_revoke_and_reactivate_preserve_one_assignment_and_audit(): void
    {
        [$period, $stage, $batch, $super, $actor] = $this->scenario();
        $service = app(InterviewAssignmentService::class);
        $assignment = $service->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic grant');
        $this->assertTrue($assignment->is_active);
        $service->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic no-op');
        $service->setAssignment($super, $actor, $stage, $batch, false, false, 'Synthetic revoke');
        $this->assertFalse($assignment->fresh()->is_active);
        $this->assertSame($assignment->id, $service->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic restore')->id);
        $this->assertDatabaseCount('interview_assignments', 1);
        $this->assertSame(3, DB::table('admin_configuration_audit_logs')->where('entity_type', 'interview_assignment')->count());
    }

    public function test_admin_with_direct_permission_cannot_grant(): void
    {
        [$period, $stage, $batch, $super, $actor] = $this->scenario();
        $admin = User::factory()->admin()->create();
        $admin->assignRole('admin_ppdb');
        $admin->givePermissionTo('interview.manage_master');
        try {
            app(InterviewAssignmentService::class)->setAssignment($admin, $actor, $stage, $batch, true, false, 'Synthetic deny');
            $this->fail('Expected denial');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertDatabaseCount('interview_assignments', 0);
    }

    public function test_cross_period_and_non_psychology_import_are_denied(): void
    {
        [$period, $stage, $batch, $super, $actor] = $this->scenario();
        $foreign = AdmissionPeriod::factory()->create(['is_active' => false]);
        $other = InterviewBatch::factory()->create(['admission_period_id' => $foreign->id, 'schedule_kind' => 'common']);
        foreach ([[$other, false], [$batch, true]] as [$target, $import]) {
            try {
                app(InterviewAssignmentService::class)->setAssignment($super, $actor, $stage, $target, true, $import, 'Synthetic deny');
                $this->fail('Expected denial');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('interview_assignments', 0);
    }

    public function test_audit_failure_rolls_back_assignment(): void
    {
        [$period, $stage, $batch, $super, $actor] = $this->scenario();
        $audit = \Mockery::mock(AdminConfigurationAuditService::class);
        $audit->shouldReceive('record')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        $service = new InterviewAssignmentService($audit);
        try {
            $service->setAssignment($super, $actor, $stage, $batch, true, false, 'Synthetic grant');
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('interview_assignments', 0);
    }
}
