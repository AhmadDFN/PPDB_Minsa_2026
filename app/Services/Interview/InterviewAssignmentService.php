<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Enums\AccountStatus;
use App\Models\AdmissionPeriod;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewStage;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InterviewAssignmentService
{
    public function __construct(private readonly AdminConfigurationAuditService $audit) {}

    public function setAssignment(User $actor, User $interviewer, InterviewStage $stage, InterviewBatch $batch, bool $active, bool $canImport, string $reason): InterviewAssignment
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi, maksimal 500 karakter.']);
        }

        return DB::transaction(function () use ($actor, $interviewer, $stage, $batch, $active, $canImport, $reason): InterviewAssignment {
            $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($stage->admission_period_id);
            $stage = InterviewStage::query()->lockForUpdate()->findOrFail($stage->id);
            $batch = InterviewBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $actor = User::query()->findOrFail($actor->id);
            $target = User::query()->findOrFail($interviewer->id);

            abort_unless($actor->canManageInterviewScores() && $actor->can('interview.manage_master')
                && (int) $period->id === (int) $stage->admission_period_id
                && (int) $period->id === (int) $batch->admission_period_id, 403);

            $kind = match ([$stage->code, (int) $stage->stage_order]) {
                ['STAGE_1', 1], ['STAGE_2', 2] => 'common',
                ['STAGE_3', 3] => 'psychology',
                default => null,
            };

            $assignment = InterviewAssignment::query()->where('user_id', $target->id)
                ->where('interview_stage_id', $stage->id)->where('interview_batch_id', $batch->id)
                ->lockForUpdate()->first();

            if ($active) {
                abort_unless($period->is_active && $stage->is_active && $batch->is_active
                    && $kind && $batch->schedule_kind === $kind && (! $canImport || $kind === 'psychology')
                    && $target->isAdmin() && $target->account_status === AccountStatus::ACTIVE
                    && $target->getRoleNames()->all() === ['interviewer'], 403);
            } else {
                abort_unless($assignment !== null && ! $canImport, 403);
            }

            $before = $assignment ? $assignment->only(['is_active', 'can_import']) : null;
            if ($assignment && $assignment->is_active === $active && $assignment->can_import === $canImport) {
                return $assignment;
            }

            $assignment ??= new InterviewAssignment([
                'user_id' => $target->id,
                'interview_stage_id' => $stage->id,
                'interview_batch_id' => $batch->id,
            ]);
            $assignment->fill(['is_active' => $active, 'can_import' => $canImport])->save();

            $this->audit->record('interview_assignment', $assignment->id, $active ? 'granted' : 'revoked', $actor, $before, [
                ...$assignment->only(['user_id', 'interview_stage_id', 'interview_batch_id', 'is_active', 'can_import']),
                'reason' => $reason,
            ]);

            return $assignment;
        });
    }
}
