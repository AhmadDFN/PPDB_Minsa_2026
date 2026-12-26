<?php

namespace Tests\Feature\Interview;

use App\Models\InterviewAssignment;
use App\Models\InterviewStage;
use App\Models\User;
use Database\Seeders\AdmissionPeriodSeeder;
use Database\Seeders\InterviewAccountSeeder;
use Database\Seeders\InterviewMasterSeeder;
use Database\Seeders\ProgramSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LivetestInterviewSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_interviewers_have_current_role_and_stage_labels_without_assignments(): void
    {
        putenv('DEFAULT_ADMIN_PASSWORD=synthetic-livetest-password');
        try {
            $this->seed([ProgramSeeder::class, RoleAndPermissionSeeder::class, AdmissionPeriodSeeder::class, InterviewAccountSeeder::class, InterviewMasterSeeder::class]);
            foreach ([1 => 'BTA', 2 => 'Calistung', 3 => 'Psikologi'] as $order => $label) {
                $user = User::where('email', 'penguji'.$order.'a@minsatama.sch.id')->sole();
                $this->assertSame(['interviewer'], $user->getRoleNames()->all());
                $this->assertTrue($user->hasDirectPermission('conduct_interview_stage_'.$order));
                $this->assertSame($label, InterviewStage::where('code', 'STAGE_'.$order)->sole()->title);
            }
            $this->assertSame(0, InterviewAssignment::count());
        } finally {
            putenv('DEFAULT_ADMIN_PASSWORD');
        }
    }
}
