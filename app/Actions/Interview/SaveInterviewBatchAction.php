<?php

declare(strict_types=1);

namespace App\Actions\Interview;

use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use App\Models\InterviewRescheduleRequest;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use App\Services\Interview\InterviewScheduleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveInterviewBatchAction
{
    public function __construct(
        private AdminConfigurationAuditService $auditService
    ) {}

    /**
     * Create or update an InterviewBatch, ensuring no sequence overlaps and logging audit.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?InterviewBatch $batch = null, ?User $actor = null): InterviewBatch
    {
        return DB::transaction(function () use ($data, $batch, $actor): InterviewBatch {
            abort_unless($actor && InterviewScheduleService::operator($actor, true), 403);
            $periodId = (int) ($data['admission_period_id'] ?? $batch?->admission_period_id);
            AdmissionPeriod::query()->lockForUpdate()->findOrFail($periodId);
            if ($batch) {
                $batch = InterviewBatch::query()->lockForUpdate()->findOrFail($batch->id);
                if ($batch->admission_period_id !== $periodId) {
                    throw ValidationException::withMessages(['admission_period_id' => 'Periode gelombang tidak dapat dipindahkan.']);
                }
            }
            $data['schedule_kind'] = $data['schedule_kind'] ?? $batch?->schedule_kind ?? 'common';
            $data['reserved_slots'] = (int) ($data['reserved_slots'] ?? $batch?->reserved_slots ?? 0);
            validator($data, [
                'schedule_kind' => ['required', 'in:common,psychology'],
                'reserved_slots' => ['required', 'integer', 'min:0', 'lte:quota'],
                'quota' => ['required', 'integer', 'min:1', 'max:500'],
                'interview_date' => ['required', 'date'],
                'start_time' => ['required', 'date_format:H:i'],
                'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
                'sequence_start' => ['required', 'integer', 'min:1'],
                'sequence_end' => ['required', 'integer', 'gte:sequence_start'],
            ])->validate();
            if ($batch && ($batch->assignedCount() > 0 || InterviewRescheduleRequest::query()->where('target_batch_id', $batch->id)->orWhere('old_batch_id', $batch->id)->exists())) {
                foreach (['schedule_kind', 'sequence_start', 'sequence_end', 'quota', 'reserved_slots', 'is_active', 'title', 'batch_number', 'interview_date'] as $field) {
                    if (! array_key_exists($field, $data)) {
                        continue;
                    }
                    $old = $field === 'interview_date' ? $batch->interview_date->toDateString() : $batch->{$field};
                    if ((string) $old !== (string) $data[$field] && ! ($field === 'batch_number' && empty($data[$field]))) {
                        throw ValidationException::withMessages(['batch' => 'Sesi yang sudah berisi peserta hanya dapat diubah jam mulai dan selesainya. Untuk perubahan lain, pindahkan peserta lewat Operasi Penjadwalan.']);
                    }
                }
                $this->assertHoursFitOtherSessions($batch, $data);
            }
            $start = (int) $data['sequence_start'];
            $end = (int) $data['sequence_end'];
            $batchId = $batch?->id;

            // 1. Double-check overlap inside transaction
            $overlap = InterviewBatch::query()
                ->where('admission_period_id', $periodId)
                ->where('schedule_kind', $data['schedule_kind'])
                ->when($batchId, fn ($q) => $q->where('id', '!=', $batchId))
                ->where(function ($query) use ($start, $end): void {
                    $query->where('sequence_start', '<=', $end)
                        ->where('sequence_end', '>=', $start);
                })
                ->lockForUpdate()
                ->first();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'sequence_start' => "Rentang nomor urut ({$start}–{$end}) bertabrakan dengan jadwal '{$overlap->title}' ({$overlap->sequence_start}–{$overlap->sequence_end}).",
                ]);
            }

            if (($data['is_active'] ?? true) && InterviewBatch::query()->where('admission_period_id', $periodId)
                ->where('schedule_kind', $data['schedule_kind'])->where('is_active', true)
                ->when($batchId, fn ($q) => $q->whereKeyNot($batchId))
                ->whereDate('interview_date', $data['interview_date'])
                ->where('start_time', '<', $data['end_time'])->where('end_time', '>', $data['start_time'])->exists()) {
                throw ValidationException::withMessages(['start_time' => 'Waktu gelombang bertabrakan.']);
            }

            // 2. Determine batch_number if not provided
            if (empty($data['batch_number'])) {
                if ($batch) {
                    $data['batch_number'] = $batch->batch_number;
                } else {
                    $maxBatch = (int) InterviewBatch::query()
                        ->where('admission_period_id', $periodId)
                        ->max('batch_number');
                    $data['batch_number'] = $maxBatch + 1;
                }
            }

            $before = $batch ? $batch->toArray() : null;

            if ($batch) {
                $batch->update($data);
                $savedBatch = $batch->fresh();
                $action = 'updated';
            } else {
                $savedBatch = InterviewBatch::query()->create($data);
                $action = 'created';
            }

            // 3. Record Audit Log
            $this->auditService->record(
                'interview_batch',
                $savedBatch->id,
                $action,
                $actor,
                $before,
                $savedBatch->toArray()
            );

            return $savedBatch;
        });
    }

    /**
     * A child's Unggulan session must start after BTA and Calistung end on the same day;
     * otherwise their published schedule would silently disappear.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertHoursFitOtherSessions(InterviewBatch $batch, array $data): void
    {
        $isCommon = $batch->schedule_kind === 'common';
        $conflict = InterviewBatch::query()
            ->whereIn('id', $batch->scheduledRegistrations()->select($isCommon ? 'psychology_batch_id' : 'interview_batch_id'))
            ->whereDate('interview_date', $batch->interview_date->toDateString())->get()
            ->first(fn (InterviewBatch $other): bool => $isCommon
                ? substr((string) $other->start_time, 0, 5) < $data['end_time']
                : $data['start_time'] < substr((string) $other->end_time, 0, 5));

        if ($conflict !== null) {
            $hour = fn (mixed $time): string => str_replace(':', '.', substr((string) $time, 0, 5));
            throw ValidationException::withMessages(['end_time' => "Jam ini bertabrakan dengan sesi '{$conflict->title}' ({$hour($conflict->start_time)} sampai {$hour($conflict->end_time)}) yang diikuti anak yang sama. Ubah jam sesi itu lebih dulu."]);
        }
    }
}
