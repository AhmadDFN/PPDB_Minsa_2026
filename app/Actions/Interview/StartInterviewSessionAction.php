<?php

declare(strict_types=1);

namespace App\Actions\Interview;

use App\Models\AdmissionPeriod;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Registration;
use App\Models\User;
use App\Services\Interview\InterviewAccessService;
use App\Services\Interview\InterviewAttendanceService;
use Illuminate\Support\Facades\DB;

class StartInterviewSessionAction
{
    public function __construct(private readonly InterviewAccessService $access) {}

    public function execute(User $interviewer, Registration $registration, InterviewStage $stage, int $assignmentId): InterviewSession
    {
        return DB::transaction(function () use ($interviewer, $registration, $stage, $assignmentId): InterviewSession {
            AdmissionPeriod::query()->lockForUpdate()->findOrFail($registration->admission_period_id);
            $reg = Registration::query()->lockForUpdate()->findOrFail($registration->id);
            abort_unless((int) $reg->admission_period_id === (int) $registration->admission_period_id, 403);
            $authorized = $this->access->assertRegistration($interviewer, $reg, $stage);
            abort_unless($authorized->id === $assignmentId, 403);
            InterviewBatch::query()->lockForUpdate()->findOrFail($authorized->interview_batch_id);
            InterviewAssignment::query()->lockForUpdate()->findOrFail($assignmentId);
            app(InterviewAttendanceService::class)->assertReady($reg, $authorized->batch);
            $session = InterviewSession::query()->where('registration_id', $reg->id)
                ->where('interview_stage_id', $stage->id)->lockForUpdate()->first();
            if ($session) {
                $this->access->assertSession($interviewer, $session);

                return $session;
            }
            $session = new InterviewSession([
                'registration_id' => $reg->id, 'interview_stage_id' => $stage->id,
                'interviewer_id' => $interviewer->id, 'status' => 'IN_PROGRESS', 'started_at' => now(),
            ]);
            $session->forceFill(['interview_assignment_id' => $assignmentId])->save();

            return $session;
        });
    }
}
