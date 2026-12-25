<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Models\AdmissionPeriod;
use App\Models\InterviewAssessmentRevision;
use App\Models\InterviewAssignment;
use App\Models\InterviewBatch;
use App\Models\InterviewRubric;
use App\Models\InterviewSession;
use App\Models\InterviewStage;
use App\Models\Registration;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InterviewScoringService
{
    private const CALISTUNG = ['membaca', 'menulis', 'berhitung'];

    public function __construct(
        private readonly InterviewAccessService $access,
        private readonly InterviewAttendanceService $attendance,
        private readonly AdminConfigurationAuditService $audit,
    ) {}

    public function authorizeManager(User $actor, string $permission): void
    {
        $fresh = $actor->fresh();
        abort_unless($fresh && $fresh->canManageInterviewScores() && $fresh->can($permission), 403);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            $this->invalid('reason', 'Alasan wajib diisi, maksimal 500 karakter.');
        }

        return $reason;
    }

    private function stageCode(InterviewStage $stage): string
    {
        abort_unless(in_array([$stage->code, (int) $stage->stage_order], [
            ['STAGE_1', 1], ['STAGE_2', 2], ['STAGE_3', 3],
        ], true), 403);

        return $stage->code;
    }

    public function rubric(InterviewStage $stage): array
    {
        $code = $this->stageCode($stage);
        if ($code === 'STAGE_1') {
            return ['version' => 1, 'bounds' => ['jilid' => ['type' => 'text']]];
        }
        if ($code === 'STAGE_3') {
            return ['version' => 1, 'bounds' => ['kecerdasan' => ['min' => 1, 'max' => 5], 'kesiapan' => ['min' => 1, 'max' => 5]]];
        }
        $rubric = InterviewRubric::query()->where('interview_stage_id', $stage->id)->first();
        abort_unless($rubric, 409, 'Skala Calistung belum dikonfigurasi.');

        return ['version' => $rubric->version, 'bounds' => $rubric->bounds];
    }

    public function configure(User $actor, InterviewStage $stage, int $expectedVersion, array $bounds, string $reason): array
    {
        $this->authorizeManager($actor, 'interview.manage_master');
        $reason = $this->reason($reason);
        if (count($bounds) !== count(self::CALISTUNG) || array_diff(array_keys($bounds), self::CALISTUNG)) {
            $this->invalid('bounds', 'Konfigurasi tiga komponen Calistung wajib lengkap.');
        }
        $normalized = [];
        foreach (self::CALISTUNG as $key) {
            $range = $bounds[$key] ?? null;
            if (! is_array($range) || count($range) !== 2 || ! is_int($range['min'] ?? null) || ! is_int($range['max'] ?? null)
                || $range['min'] < 0 || $range['max'] <= $range['min'] || $range['max'] > 10000) {
                $this->invalid('bounds.'.$key, 'Batas skala bilangan bulat 0–10000, minimum lebih kecil dari maksimum.');
            }
            $normalized[$key] = ['min' => $range['min'], 'max' => $range['max']];
        }

        return DB::transaction(function () use ($actor, $stage, $expectedVersion, $normalized, $reason): array {
            $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($stage->admission_period_id);
            $stage = InterviewStage::query()->lockForUpdate()->findOrFail($stage->id);
            $this->authorizeManager($actor, 'interview.manage_master');
            abort_unless($period->is_active && $stage->is_active && $this->stageCode($stage) === 'STAGE_2'
                && (int) $stage->admission_period_id === (int) $period->id, 403);
            $rubric = InterviewRubric::query()->where('interview_stage_id', $stage->id)->lockForUpdate()->first();
            abort_if(($rubric?->version ?? 0) !== $expectedVersion, 409, 'Versi skala berubah.');
            $sessions = InterviewSession::query()->where('interview_stage_id', $stage->id);
            abort_if((clone $sessions)->where(fn ($query) => $query->whereHas('scores')->orWhereNotNull('notes')->orWhereNotNull('total_score')->orWhere('status', 'COMPLETED'))->exists()
                || InterviewAssessmentRevision::query()->whereIn('interview_session_id', (clone $sessions)->select('id'))->exists(), 409, 'Skala terkunci setelah data pertama.');
            $before = $rubric?->only(['version', 'bounds']);
            $rubric ??= new InterviewRubric(['interview_stage_id' => $stage->id]);
            $rubric->fill(['version' => $expectedVersion + 1, 'bounds' => $normalized])->save();
            $after = $rubric->only(['version', 'bounds']);
            $this->audit->record('interview_rubric', $rubric->id, 'configured', $actor, $before, $after + ['reason' => $reason]);

            return $after;
        });
    }

    private function latest(InterviewSession $session): ?InterviewAssessmentRevision
    {
        return InterviewAssessmentRevision::query()->where('interview_session_id', $session->id)->orderByDesc('revision')->first();
    }

    private function projection(InterviewAssessmentRevision $row): array
    {
        return $row->only(['revision', 'data_revision', 'schedule_revision', 'rubric_version', 'rubric_bounds',
            'status', 'values', 'notes', 'total', 'reason', 'actor_id', 'created_at']);
    }

    private function ownerScope(User $actor, InterviewSession $session): InterviewAssignment
    {
        abort_unless((int) $session->interviewer_id === (int) $actor->id
            && $session->interview_assignment_id && $session->registration && $session->stage, 403);
        $assignment = $this->access->assertRegistration($actor, $session->registration, $session->stage);
        abort_unless((int) $assignment->id === (int) $session->interview_assignment_id, 403);

        return $assignment;
    }

    // Every score mutation serializes with schedule, attendance and assignment changes.
    private function lockContext(User $owner, InterviewSession $session, int $periodId): array
    {
        $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($periodId);
        $reg = Registration::query()->lockForUpdate()->findOrFail($session->registration_id);
        $initial = $session->fresh();
        abort_unless($initial && (int) $initial->registration_id === (int) $reg->id, 403);
        abort_unless((int) $reg->admission_period_id === (int) $period->id, 403);
        $assignment = $this->ownerScope($owner, $initial);
        $batch = InterviewBatch::query()->lockForUpdate()->findOrFail($assignment->interview_batch_id);
        InterviewAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
        $locked = InterviewSession::query()->lockForUpdate()->findOrFail($session->id);
        $this->ownerScope($owner, $locked);
        $this->attendance->assertReady($reg, $batch);

        return [$reg, $locked];
    }

    private function validatedValues(array $values, array $bounds, bool $final): array
    {
        if (array_diff(array_keys($values), array_keys($bounds))) {
            $this->invalid('values', 'Komponen nilai tidak sesuai tahap.');
        }
        $normalized = [];
        foreach ($bounds as $key => $rule) {
            $value = $values[$key] ?? null;
            if ($value === null || $value === '') {
                if ($final) {
                    $this->invalid('values.'.$key, 'Komponen ini wajib diisi sebelum final.');
                }

                continue;
            }
            if (($rule['type'] ?? null) === 'text') {
                if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 100) {
                    $this->invalid('values.'.$key, 'Jilid wajib berupa teks maksimal 100 karakter.');
                }
                $normalized[$key] = trim($value);
            } else {
                if (is_string($value) && preg_match('/\A[0-9]{1,5}\z/', $value) === 1) {
                    $value = (int) $value;
                }
                if (! is_int($value) || $value < $rule['min'] || $value > $rule['max']) {
                    $this->invalid('values.'.$key, 'Nilai di luar skala yang ditetapkan.');
                }
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    public function save(User $actor, InterviewSession $session, int $dataRevision, int $scheduleRevision, int $expectedRevision, int $expectedRubricVersion, array $values, ?string $notes, bool $final): array
    {
        $periodId = (int) $session->registration?->admission_period_id;
        abort_unless($periodId, 403);

        return DB::transaction(function () use ($actor, $session, $periodId, $dataRevision, $scheduleRevision, $expectedRevision, $expectedRubricVersion, $values, $notes, $final): array {
            [$reg, $locked] = $this->lockContext($actor, $session, $periodId);
            abort_unless($locked->status === 'IN_PROGRESS', 403);
            $current = $this->latest($locked);
            abort_if(($current?->revision ?? 0) !== $expectedRevision || $reg->data_revision !== $dataRevision || $reg->schedule_revision !== $scheduleRevision, 409, 'Versi nilai, data atau jadwal berubah.');
            abort_if(! $current && ($locked->scores()->exists() || $locked->notes !== null || $locked->total_score !== null || $locked->average_score !== null), 409, 'Data legacy memerlukan rekonsiliasi.');
            $rubric = $this->rubric($locked->stage);
            abort_if($rubric['version'] !== $expectedRubricVersion, 409, 'Versi skala berubah.');
            $normalized = $this->validatedValues($values, $rubric['bounds'], $final);
            $notes = $notes !== null ? trim($notes) : null;
            if ($notes !== null && mb_strlen($notes) > 1000) {
                $this->invalid('notes', 'Catatan maksimal 1000 karakter.');
            }
            if (! $final && $normalized === [] && ($notes === null || $notes === '')) {
                $this->invalid('values', 'Draft kosong tidak dapat disimpan.');
            }
            $total = $locked->stage->code !== 'STAGE_1' && count($normalized) === count($rubric['bounds']) ? array_sum($normalized) : null;
            $row = InterviewAssessmentRevision::create([
                'interview_session_id' => $locked->id, 'actor_id' => $actor->id, 'revision' => $expectedRevision + 1,
                'data_revision' => $dataRevision, 'schedule_revision' => $scheduleRevision,
                'rubric_version' => $rubric['version'], 'rubric_bounds' => $rubric['bounds'],
                'status' => $final ? 'final' : 'draft', 'values' => $normalized, 'notes' => $notes, 'total' => $total,
            ]);
            if ($final) {
                $locked->update(['status' => 'COMPLETED', 'completed_at' => now()]);
            }
            $this->audit->record('interview_assessment', $locked->id, $final ? 'finalized' : 'draft_saved', $actor,
                ['revision' => $expectedRevision], ['revision' => $row->revision, 'status' => $row->status]);

            return $this->projection($row);
        });
    }

    public function reopen(User $actor, InterviewSession $session, int $expectedRevision, string $reason): array
    {
        $this->authorizeManager($actor, 'override_interview_scores');
        $reason = $this->reason($reason);

        $owner = $session->interviewer;
        $periodId = (int) $session->registration?->admission_period_id;
        abort_unless($owner && $periodId, 403);

        return DB::transaction(function () use ($actor, $session, $owner, $periodId, $expectedRevision, $reason): array {
            [$reg, $locked] = $this->lockContext($owner, $session, $periodId);
            $this->authorizeManager($actor, 'override_interview_scores');
            $current = $this->latest($locked);
            abort_unless($locked->status === 'COMPLETED' && $current && $current->status === 'final' && $current->revision === $expectedRevision, 409);
            abort_if(InterviewSession::query()->where('registration_id', $reg->id)->whereHas('stage', fn ($query) => $query
                ->where('stage_order', '>', $locked->stage->stage_order))->exists(), 409, 'Sesi tahap lanjutan sudah ada; rekonsiliasi diperlukan.');
            $row = InterviewAssessmentRevision::create([
                'interview_session_id' => $locked->id, 'actor_id' => $actor->id, 'revision' => $expectedRevision + 1,
                'data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision,
                'rubric_version' => $current->rubric_version, 'rubric_bounds' => $current->rubric_bounds,
                'status' => 'draft', 'values' => $current->values, 'notes' => $current->notes, 'total' => $current->total, 'reason' => $reason,
            ]);
            $locked->update(['status' => 'IN_PROGRESS', 'completed_at' => null]);
            $this->audit->record('interview_assessment', $locked->id, 'reopened', $actor,
                ['revision' => $expectedRevision], ['revision' => $row->revision, 'status' => 'draft']);

            return $this->projection($row);
        });
    }

    public function current(User $actor, InterviewSession $session): array
    {
        $fresh = $session->fresh();
        abort_unless($fresh, 403);
        $assignment = $this->ownerScope($actor, $fresh);
        $this->attendance->assertReady($fresh->registration, $assignment->batch);
        $row = $this->latest($fresh);

        return ['rubric' => $this->rubric($fresh->stage), 'data_revision' => $fresh->registration->data_revision,
            'schedule_revision' => $fresh->registration->schedule_revision, 'revision' => $row?->revision ?? 0,
            'assessment' => $row ? $this->projection($row) : null, 'session_status' => $fresh->status];
    }

    public function history(User $actor, InterviewSession $session): array
    {
        $this->authorizeManager($actor, 'view_interview_recaps');

        return InterviewAssessmentRevision::query()->where('interview_session_id', $session->id)->orderBy('revision')
            ->paginate(50)->through(fn (InterviewAssessmentRevision $row) => $this->projection($row))->toArray();
    }
}
