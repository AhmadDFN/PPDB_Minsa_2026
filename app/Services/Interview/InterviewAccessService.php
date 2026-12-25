<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Enums\AccountStatus;
use App\Models\InterviewAssignment;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Registration;
use App\Models\User;

class InterviewAccessService
{
    public function __construct(private readonly InterviewScheduleService $schedule) {}

    private function actor(User $user): User
    {
        $fresh = User::query()->find($user->id);
        abort_unless($fresh && $fresh->isAdmin() && $fresh->account_status === AccountStatus::ACTIVE
            && $fresh->getRoleNames()->all() === ['interviewer'], 403);

        return $fresh;
    }

    private function kind(InterviewStage $stage): ?string
    {
        return match ([$stage->code, (int) $stage->stage_order]) {
            ['STAGE_1', 1], ['STAGE_2', 2] => 'common',
            ['STAGE_3', 3] => 'psychology',
            default => null,
        };
    }

    private function validScope(InterviewAssignment $assignment): bool
    {
        $stage = $assignment->stage;
        $batch = $assignment->batch;
        $kind = $stage ? $this->kind($stage) : null;

        return $assignment->is_active && $stage && $batch && $stage->is_active && $batch->is_active
            && $kind !== null && $batch->schedule_kind === $kind
            && (int) $stage->admission_period_id === (int) $batch->admission_period_id
            && $stage->admissionPeriod?->is_active;
    }

    public function assignmentsFor(User $user): array
    {
        $actor = $this->actor($user);

        return InterviewAssignment::query()->where('user_id', $actor->id)->where('is_active', true)
            ->with(['stage.admissionPeriod', 'batch'])->orderBy('id')->get()
            ->filter(fn (InterviewAssignment $assignment): bool => $this->validScope($assignment))
            ->map(fn (InterviewAssignment $assignment): array => [
                'id' => $assignment->id,
                'stage_id' => $assignment->interview_stage_id,
                'batch_id' => $assignment->interview_batch_id,
                'stage' => $assignment->stage->title,
                'batch' => $assignment->batch->title,
                'can_import' => $this->kind($assignment->stage) === 'psychology' && $assignment->can_import,
            ])->values()->all();
    }

    public function assertRegistration(User $user, Registration $registration, InterviewStage $stage, string $ability = 'conduct'): InterviewAssignment
    {
        $actor = $this->actor($user);
        $reg = Registration::query()->find($registration->id);
        $stage = InterviewStage::query()->find($stage->id);
        abort_unless($reg && $stage && in_array($ability, ['conduct', 'import'], true), 403);
        $kind = $this->kind($stage);
        $program = $reg->admissionPeriodProgram?->program?->code;
        abort_unless($kind && (int) $reg->admission_period_id === (int) $stage->admission_period_id
            && in_array($program, ['REGULER', 'UNGGULAN'], true)
            && ($kind !== 'psychology' || $program === 'UNGGULAN')
            && ($ability !== 'import' || $kind === 'psychology')
            && $reg->hasAllRequiredDocumentsApproved(), 403);

        $published = $this->schedule->publishedSchedule($reg)[$kind] ?? null;
        abort_unless($published, 403);

        $assignment = InterviewAssignment::query()->where('user_id', $actor->id)
            ->where('interview_stage_id', $stage->id)->where('interview_batch_id', $published['batch_id'])
            ->with(['stage.admissionPeriod', 'batch'])->first();
        abort_unless($assignment && $this->validScope($assignment)
            && ($ability !== 'import' || $assignment->can_import), 403);

        // Require a current versioned final for every preceding stage; historical or legacy completion is not sufficient.
        for ($order = 1; $order < (int) $stage->stage_order; $order++) {
            abort_unless(InterviewSession::query()->where('registration_id', $reg->id)
                ->where('status', 'COMPLETED')->whereHas('stage', fn ($query) => $query
                ->where('admission_period_id', $reg->admission_period_id)
                ->where('stage_order', $order)->where('code', 'STAGE_'.$order))
                ->whereHas('latestAssessment', fn ($revision) => $revision->where('status', 'final')
                    ->where('data_revision', $reg->data_revision)->whereBetween('schedule_revision', [$reg->common_schedule_revision, $reg->schedule_revision]))->exists(), 403, 'Nilai tahap sebelumnya belum final. Selesaikan tahap itu lebih dulu.');
        }

        return $assignment;
    }

    public function assertSession(User $user, InterviewSession $session, string $ability = 'conduct'): InterviewAssignment
    {
        $fresh = InterviewSession::query()->find($session->id);
        abort_unless($fresh && (int) $fresh->interviewer_id === (int) $user->id
            && $fresh->interview_assignment_id && $fresh->status === 'IN_PROGRESS'
            && $fresh->registration && $fresh->stage, 403);
        $assignment = $this->assertRegistration($user, $fresh->registration, $fresh->stage, $ability);
        abort_unless((int) $fresh->interview_assignment_id === (int) $assignment->id, 403);

        return $assignment;
    }
}
