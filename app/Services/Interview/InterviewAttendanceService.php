<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Models\AdmissionPeriod;
use App\Models\InterviewAttendance;
use App\Models\InterviewBatch;
use App\Models\Registration;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InterviewAttendanceService
{
    public function __construct(
        private readonly InterviewScheduleService $schedule,
        private readonly InterviewAccessService $access,
        private readonly AdminConfigurationAuditService $audit
    ) {}

    private function scope(Registration $reg, InterviewBatch $batch): void
    {
        $program = $reg->admissionPeriodProgram?->program?->code;
        $kind = $batch->schedule_kind;
        abort_unless($reg->admissionPeriod?->is_active && $batch->is_active
            && (int) $batch->admission_period_id === (int) $reg->admission_period_id
            && in_array($program, ['REGULER', 'UNGGULAN'], true)
            && in_array($kind, ['common', 'psychology'], true)
            && ($kind !== 'psychology' || $program === 'UNGGULAN')
            && (int) ($this->schedule->publishedSchedule($reg)[$kind]['batch_id'] ?? 0) === (int) $batch->id, 403);
    }

    private function authorizeActor(User $actor, InterviewBatch $batch): void
    {
        if (InterviewScheduleService::operator($actor)) {
            return;
        }
        abort_unless(collect($this->access->assignmentsFor($actor))->contains('batch_id', $batch->id), 403);
    }

    private function rows(Registration $reg, InterviewBatch $batch): Builder
    {
        return InterviewAttendance::query()->where([
            'registration_id' => $reg->id, 'interview_batch_id' => $batch->id,
            'data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision,
        ]);
    }

    private function projection(Registration $reg, InterviewBatch $batch, ?InterviewAttendance $row): array
    {
        return [
            'registration_id' => $reg->id, 'batch_id' => $batch->id,
            'data_revision' => $reg->data_revision, 'schedule_revision' => $reg->schedule_revision,
            'attendance' => $row ? 'checked_in' : 'not_checked_in',
            'physical' => $row?->physical ?? 'pending',
            'revision' => $row?->revision,
            'checked_in_at' => $row?->checked_in_at?->toIso8601String(),
        ];
    }

    public function status(User $actor, Registration $registration, InterviewBatch $batch): array
    {
        $reg = $registration->fresh();
        $batch = $batch->fresh();
        abort_unless($reg && $batch, 403);
        $this->authorizeActor($actor, $batch);
        $this->scope($reg, $batch);

        return $this->projection($reg, $batch, $this->rows($reg, $batch)->first());
    }

    private function locked(User $actor, Registration $registration, InterviewBatch $batch, int $dataRevision, int $scheduleRevision): array
    {
        AdmissionPeriod::query()->lockForUpdate()->findOrFail($registration->admission_period_id);
        $reg = Registration::query()->lockForUpdate()->findOrFail($registration->id);
        $batch = InterviewBatch::query()->lockForUpdate()->findOrFail($batch->id);
        abort_unless((int) $reg->admission_period_id === (int) $registration->admission_period_id, 403);
        $this->authorizeActor($actor, $batch);
        $this->scope($reg, $batch);
        abort_if($reg->data_revision !== $dataRevision || $reg->schedule_revision !== $scheduleRevision, 409, 'Data atau jadwal berubah. Muat ulang.');

        return [$reg, $batch];
    }

    public function checkIn(User $actor, Registration $registration, InterviewBatch $batch, int $dataRevision, int $scheduleRevision): array
    {
        return DB::transaction(function () use ($actor, $registration, $batch, $dataRevision, $scheduleRevision): array {
            [$reg, $batch] = $this->locked($actor, $registration, $batch, $dataRevision, $scheduleRevision);
            $this->authorizeActor($actor, $batch);
            $row = $this->rows($reg, $batch)->lockForUpdate()->first();
            if (! $row) {
                $row = InterviewAttendance::create([
                    'registration_id' => $reg->id, 'interview_batch_id' => $batch->id,
                    'data_revision' => $dataRevision, 'schedule_revision' => $scheduleRevision,
                    'checked_in_by' => $actor->id, 'checked_in_at' => now(), 'physical' => 'pending', 'revision' => 0,
                ]);
                $this->audit->record('interview_attendance', $row->id, 'checked_in', $actor, null, $this->projection($reg, $batch, $row));
            }

            return $this->projection($reg, $batch, $row);
        });
    }

    public function recordPhysical(User $actor, Registration $registration, InterviewBatch $batch, int $dataRevision, int $scheduleRevision, int $expectedRevision, string $physical, string $reason): array
    {
        abort_unless(InterviewScheduleService::operator($actor), 403);
        $reason = trim($reason);
        if (! in_array($physical, ['matched', 'mismatch'], true) || $reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['physical' => 'Status dan alasan pemeriksaan wajib valid.']);
        }

        return DB::transaction(function () use ($actor, $registration, $batch, $dataRevision, $scheduleRevision, $expectedRevision, $physical, $reason): array {
            [$reg, $batch] = $this->locked($actor, $registration, $batch, $dataRevision, $scheduleRevision);
            abort_unless(InterviewScheduleService::operator($actor), 403);
            $row = $this->rows($reg, $batch)->lockForUpdate()->first();
            abort_unless($row && $row->revision === $expectedRevision, 409, 'Check-in atau versi pemeriksaan tidak sesuai.');
            abort_if($physical === 'matched' && ! $reg->hasAllRequiredDocumentsApproved(), 409, 'Dokumen digital belum disetujui.');
            $before = $this->projection($reg, $batch, $row);
            $row->update([
                'physical' => $physical, 'physical_checked_by' => $actor->id,
                'physical_checked_at' => now(), 'revision' => $row->revision + 1,
            ]);
            $after = $this->projection($reg, $batch, $row);
            $this->audit->record('interview_attendance', $row->id, 'physical_'.$physical, $actor, $before, $after + ['reason' => $reason]);

            return $after;
        });
    }

    // Call under period/registration/batch locks immediately before any assessment mutation.
    public function assertReady(Registration $registration, InterviewBatch $batch): void
    {
        $reg = $registration->fresh();
        $batch = $batch->fresh();
        abort_unless($reg && $batch, 403);
        $this->scope($reg, $batch);
        $row = $this->rows($reg, $batch)->first();
        abort_unless($row && $row->physical === 'matched' && $row->physical_checked_at
            && $reg->hasAllRequiredDocumentsApproved(), 409, 'Check-in dan pemeriksaan seluruh dokumen asli wajib selesai.');
    }
}
