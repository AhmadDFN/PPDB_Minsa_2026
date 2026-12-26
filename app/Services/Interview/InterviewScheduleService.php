<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Enums\AccountStatus;
use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\InterviewBatch;
use App\Models\InterviewRescheduleRequest;
use App\Models\Registration;
use App\Models\User;
use App\Services\AdminConfigurationAuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class InterviewScheduleService
{
    public function __construct(private readonly AdminConfigurationAuditService $audit) {}

    public static function operator(User $actor, bool $master = false): bool
    {
        $user = $actor->fresh();

        return $user && $user->isAdmin() && $user->account_status === AccountStatus::ACTIVE
            && count($user->getRoleNames()) === 1
            && ($master ? $user->hasRole('superadmin') && $user->can('interview.manage_master')
                : in_array($user->getRoleNames()->first(), ['superadmin', 'admin_ppdb'], true) && $user->can('verify_documents'));
    }

    private function assertOwner(Registration $registration, User $actor): void
    {
        $user = $actor->fresh();
        abort_unless($user && $user->isApplicant() && $user->account_status === AccountStatus::ACTIVE
            && $registration->applicant()->where('user_id', $user->id)->exists(), 404);
    }

    private function assertReason(string $reason): void
    {
        if (trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi (maksimal 1000 karakter).']);
        }
    }

    /** Caller may already hold period+registration locks (approval integration). */
    public function autoAssign(Registration $registration, User $actor): void
    {
        DB::transaction(function () use ($registration, $actor): void {
            $period = AdmissionPeriod::query()->whereKey($registration->admission_period_id)->lockForUpdate()->firstOrFail();
            $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::operator($actor), 403);
            $this->autoAssignLocked($period, $locked, $actor);
        });
    }

    public function onProgramChanged(Registration $registration, User $actor, string $previousProgramCode): void
    {
        DB::transaction(function () use ($registration, $actor, $previousProgramCode): void {
            AdmissionPeriod::query()->whereKey($registration->admission_period_id)->lockForUpdate()->firstOrFail();
            $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();
            if ($actor->isApplicant()) {
                $this->assertOwner($locked, $actor);
            } else {
                abort_unless(self::operator($actor), 403);
            }
            $newProgram = (string) $locked->admissionPeriodProgram?->program?->code;
            if ($previousProgramCode !== 'UNGGULAN' || $newProgram === 'UNGGULAN') {
                return;
            }
            $before = ['psychology_batch_id' => $locked->psychology_batch_id, 'psychology_published_at' => $locked->psychology_published_at];
            if ($locked->psychology_batch_id !== null || $locked->psychology_published_at !== null) {
                DB::table('registrations')->where('id', $locked->id)->update([
                    'psychology_batch_id' => null,
                    'psychology_published_at' => null,
                    'schedule_revision' => DB::raw('schedule_revision + 1'),
                    'updated_at' => now(),
                ]);
            }
            InterviewRescheduleRequest::query()->where('registration_id', $locked->id)->where('kind', 'psychology')->where('status', 'pending')->update([
                'status' => 'cancelled', 'decision_reason' => 'Program tidak lagi memerlukan jadwal psikologi.', 'decided_by' => $actor->id, 'decided_at' => now(),
            ]);
            $this->audit->record('registration_schedule', $locked->id, 'psychology_cleared_program_change', $actor, $before, ['psychology_batch_id' => null]);
        });
    }

    /** @return array{common:?array,psychology:?array} */
    public function publishedSchedule(Registration $registration): array
    {
        // Deliberately NOT memoized. The answer depends on mutable state (clock,
        // batch activation, publication timestamps, verification, reopen window)
        // and any memo key would be built from the caller's possibly stale model,
        // so a cached entry could answer for state that no longer exists. The
        // query below is a single eager-loaded read; callers that need it more
        // than once per request should hold the returned array themselves.
        $fresh = Registration::query()->with(['interviewBatch', 'admissionPeriodProgram.program'])->find($registration->id);
        if (! $fresh || ! $fresh->isVerified() || ! $fresh->registration_number || $fresh->submitted_data_revision !== $fresh->data_revision || $fresh->needsResubmission() || $this->hasActiveReopen($fresh)) {
            return ['common' => null, 'psychology' => null];
        }

        // Hand the eager-loaded relations back to the caller's instance so the
        // rest of the request does not re-query the same period program.
        $registration->setRelation('interviewBatch', $fresh->interviewBatch);
        $registration->setRelation('admissionPeriodProgram', $fresh->admissionPeriodProgram);
        if ($fresh->admissionPeriodProgram !== null) {
            $fresh->admissionPeriodProgram->setRelation('program', $fresh->admissionPeriodProgram->program);
            $registration->admissionPeriodProgram->setRelation('program', $fresh->admissionPeriodProgram->program);
        }

        return [
            'common' => $this->publishedBatch($fresh->interviewBatch, $fresh->common_published_at, $fresh),
            'psychology' => $this->publishedBatch($fresh->psychologyBatch ?? null, $fresh->psychology_published_at, $fresh, true),
        ];
    }

    public function allRequiredPublished(Registration $registration): bool
    {
        // Reuse the caller's instance: AdmissionPeriodProgram/program arrive
        // eager-loaded, and `fresh()` here re-triggered the same lazy loads.
        $program = (string) $registration->admissionPeriodProgram?->program?->code;
        if (! in_array($program, ['REGULER', 'UNGGULAN'], true) || ! $registration->isVerified() || $this->hasActiveReopen($registration)) {
            return false;
        }

        return $this->requiredPublishedFrom($registration, $this->publishedSchedule($registration));
    }

    /**
     * Pure decision over an already-fetched schedule snapshot.
     *
     * Presentation code (the dashboard) fetches the schedule once and must not
     * re-query just to render a boolean; keeping the rule here means the snapshot
     * path and the authoritative path cannot drift apart.
     *
     * @param  array{common:?array,psychology:?array}  $schedule
     */
    public function requiredPublishedFrom(Registration $registration, array $schedule): bool
    {
        $program = (string) $registration->admissionPeriodProgram?->program?->code;
        if (! in_array($program, ['REGULER', 'UNGGULAN'], true) || ! $registration->isVerified() || $this->hasActiveReopen($registration)) {
            return false;
        }
        if ($schedule['common'] === null) {
            return false;
        }

        return $program !== 'UNGGULAN' || $schedule['psychology'] !== null;
    }

    public function assign(Registration $registration, User $actor, string $kind, int $batchId, int $expectedRevision, string $reason): void
    {
        DB::transaction(function () use ($registration, $actor, $kind, $batchId, $expectedRevision, $reason): void {
            [$period, $locked] = $this->lockPair($registration);
            abort_unless(self::operator($actor), 403);
            $this->assertReason($reason);
            $this->assertOperational($locked, $kind, $expectedRevision);
            $batch = InterviewBatch::query()->whereKey($batchId)->lockForUpdate()->firstOrFail();
            $this->assertBatch($batch, $period, $kind);
            $field = $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
            if ($locked->{$field} === $batch->id) {
                return;
            }
            $this->assertSlot($batch, $locked->id, $kind, false);
            $this->assertCompatibleSchedule($locked, $batch, $kind);
            $this->setAssignment($locked, $kind, $batch);
            $this->incrementRevision($locked, $kind);
            $this->audit->record('registration_schedule', $locked->id, 'manual_assign', $actor, null, ['kind' => $kind, 'batch_id' => $batch->id, 'reason' => trim($reason)]);
        });
    }

    public function swap(Registration $registration, Registration $other, User $actor, string $kind, int $expectedRevision, int $otherRevision, string $reason): void
    {
        DB::transaction(function () use ($registration, $other, $actor, $kind, $expectedRevision, $otherRevision, $reason): void {
            abort_unless(self::operator($actor), 403);
            $this->assertReason($reason);
            if ($registration->id === $other->id) {
                throw ValidationException::withMessages(['other_registration_id' => 'Pilih pendaftar lain untuk pertukaran.']);
            }
            $ids = [$registration->id, $other->id];
            sort($ids);
            $periodIds = AdmissionPeriod::query()->whereIn('id', [$registration->admission_period_id, $other->admission_period_id])->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if (count($periodIds) !== 1) {
                throw ValidationException::withMessages(['other_registration_id' => 'Pertukaran harus dalam periode yang sama.']);
            }
            $rows = Registration::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $a = $rows->get($registration->id);
            $b = $rows->get($other->id);
            $this->assertOperational($a, $kind, $expectedRevision);
            $this->assertOperational($b, $kind, $otherRevision);
            $field = $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
            $aBatchId = $a->{$field};
            $bBatchId = $b->{$field};
            if (! $aBatchId || ! $bBatchId) {
                throw ValidationException::withMessages(['registration_id' => 'Pertukaran memerlukan dua jadwal aktif.']);
            }
            if ($aBatchId === $bBatchId) {
                return;
            }
            $batches = InterviewBatch::query()->whereIn('id', [$aBatchId, $bBatchId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $period = AdmissionPeriod::findOrFail($a->admission_period_id);
            $aBatch = $batches->get($aBatchId);
            $bBatch = $batches->get($bBatchId);
            $this->assertBatch($aBatch, $period, $kind);
            $this->assertBatch($bBatch, $period, $kind);
            $this->assertCompatibleSchedule($a, $bBatch, $kind);
            $this->assertCompatibleSchedule($b, $aBatch, $kind);
            if ($this->assignedCountLocked($aBatch) > $aBatch->quota || $this->assignedCountLocked($bBatch) > $bBatch->quota) {
                throw ValidationException::withMessages(['batch_id' => 'Okupansi melebihi kuota.']);
            }
            $this->setAssignment($a, $kind, $bBatch);
            $this->setAssignment($b, $kind, $aBatch);
            $this->incrementRevision($a, $kind);
            $this->incrementRevision($b, $kind);
            $this->audit->record('registration_schedule', $a->id, 'swap', $actor, ['batch_id' => $aBatchId], ['batch_id' => $bBatchId, 'other_registration_id' => $b->id, 'reason' => trim($reason)]);
            $this->audit->record('registration_schedule', $b->id, 'swap', $actor, ['batch_id' => $bBatchId], ['batch_id' => $aBatchId, 'other_registration_id' => $a->id, 'reason' => trim($reason)]);
        });
    }

    public function publish(Registration $registration, User $actor, string $kind, bool $published, int $expectedRevision, string $reason): void
    {
        DB::transaction(function () use ($registration, $actor, $kind, $published, $expectedRevision, $reason): void {
            [, $locked] = $this->lockPair($registration);
            abort_unless(self::operator($actor), 403);
            $this->assertReason($reason);
            $this->assertOperational($locked, $kind, $expectedRevision);
            if ((int) $locked->schedule_revision !== $expectedRevision) {
                throw new ConflictHttpException('Jadwal berubah. Muat ulang sebelum melanjutkan.');
            }
            $this->assertKind($kind);
            if (! $locked->isVerified() || $this->hasActiveReopen($locked)) {
                throw ValidationException::withMessages(['registration' => 'Jadwal hanya dapat dipublikasikan untuk pendaftaran terverifikasi tanpa pembukaan aktif.']);
            }
            $field = $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
            $batch = $locked->{$field} ? InterviewBatch::query()->whereKey($locked->{$field})->lockForUpdate()->first() : null;
            if ($published && (! $batch || ! $this->batchEligible($batch, $locked, $kind) || ! $this->schedulesAreCompatible($locked, $batch, $kind))) {
                throw ValidationException::withMessages(['batch_id' => 'Jadwal yang valid belum ditetapkan.']);
            }
            $period = AdmissionPeriod::query()->whereKey($locked->admission_period_id)->firstOrFail();
            $timestamp = $published ? now() : null;
            $publishField = $kind === 'common' ? 'common_published_at' : 'psychology_published_at';
            $old = $locked->{$publishField};
            if ((! $published && $old === null) || ($published && $old !== null && $old->lte(now()))) {
                return;
            }
            DB::table('registrations')->where('id', $locked->id)->update([$publishField => $timestamp, ...$this->nextRevision($locked, $kind)]);
            $this->audit->record('registration_schedule', $locked->id, $published ? 'published' : 'unpublished', $actor, ['kind' => $kind, 'published_at' => $old], ['kind' => $kind, 'published_at' => $timestamp, 'reason' => trim($reason)]);
        });
    }

    public function requestReschedule(Registration $registration, User $actor, string $kind, int $targetBatchId, int $expectedRevision, string $reason): InterviewRescheduleRequest
    {
        return DB::transaction(function () use ($registration, $actor, $kind, $targetBatchId, $expectedRevision, $reason): InterviewRescheduleRequest {
            [$period, $locked] = $this->lockPair($registration);
            $this->assertOwner($locked, $actor);
            $this->assertReason($reason);
            $this->assertOperational($locked, $kind, $expectedRevision);
            if (! $locked->isVerified() || $this->hasActiveReopen($locked) || (int) $locked->schedule_revision !== $expectedRevision) {
                throw new ConflictHttpException('Jadwal tidak lagi dapat diubah. Muat ulang halaman.');
            }
            if (InterviewRescheduleRequest::query()->where('registration_id', $locked->id)->where('kind', $kind)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['kind' => 'Permintaan perubahan jadwal masih menunggu keputusan.']);
            }
            $target = InterviewBatch::query()->whereKey($targetBatchId)->lockForUpdate()->firstOrFail();
            $this->assertBatch($target, $period, $kind);
            $this->assertSlot($target, $locked->id, $kind, false);
            $oldId = $kind === 'common' ? $locked->interview_batch_id : $locked->psychology_batch_id;
            $this->assertCompatibleSchedule($locked, $target, $kind);
            if (! $oldId || $oldId === $target->id || ! $this->publishedSchedule($locked)[$kind]
                || ! collect($this->applicantOptions($locked)[$kind])->contains('id', $target->id)) {
                throw ValidationException::withMessages(['target_batch_id' => 'Pilihan jadwal ulang tidak tersedia.']);
            }

            return InterviewRescheduleRequest::query()->create([
                'registration_id' => $locked->id, 'kind' => $kind, 'target_batch_id' => $target->id,
                'old_batch_id' => $oldId, 'expected_schedule_revision' => $expectedRevision,
                'status' => 'pending', 'reason' => trim($reason), 'requested_by' => $actor->id,
            ]);
        });
    }

    public function decideReschedule(InterviewRescheduleRequest $request, User $actor, string $decision, string $reason): void
    {
        DB::transaction(function () use ($request, $actor, $decision, $reason): void {
            abort_unless(self::operator($actor), 403);
            $this->assertReason($reason);
            $initial = $request->registration;
            [$period, $registration] = $this->lockPair($initial);
            $lockedRequest = InterviewRescheduleRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status !== 'pending') {
                throw new ConflictHttpException('Permintaan kedaluwarsa atau sudah diproses.');
            }
            if (! in_array($decision, ['approve', 'reject'], true)) {
                throw ValidationException::withMessages(['decision' => 'Keputusan tidak valid.']);
            }
            if ($decision === 'approve') {
                $this->assertOperational($registration, $lockedRequest->kind, $lockedRequest->expected_schedule_revision);
                $field = $lockedRequest->kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
                if ($registration->{$field} !== $lockedRequest->old_batch_id) {
                    throw new ConflictHttpException('Jadwal asal berubah.');
                }
                $target = InterviewBatch::query()->whereKey($lockedRequest->target_batch_id)->lockForUpdate()->firstOrFail();
                $this->assertBatch($target, $period, $lockedRequest->kind);
                $this->assertSlot($target, $registration->id, $lockedRequest->kind, false);
                $this->assertCompatibleSchedule($registration, $target, $lockedRequest->kind);
                $this->setAssignment($registration, $lockedRequest->kind, $target);
                $this->incrementRevision($registration, $lockedRequest->kind);
            }
            $lockedRequest->forceFill(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_reason' => trim($reason)])->save();
            $this->audit->record('interview_reschedule_request', $lockedRequest->id, $lockedRequest->status, $actor, ['status' => 'pending'], ['kind' => $lockedRequest->kind, 'reason' => trim($reason)]);
        });
    }

    public function cancelReschedule(InterviewRescheduleRequest $request, User $actor): void
    {
        DB::transaction(function () use ($request, $actor): void {
            [, $registration] = $this->lockPair($request->registration);
            $this->assertOwner($registration, $actor);
            $lockedRequest = InterviewRescheduleRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->requested_by !== $actor->id || $lockedRequest->status !== 'pending') {
                throw new ConflictHttpException('Permintaan tidak dapat dibatalkan.');
            }
            $lockedRequest->forceFill(['status' => 'cancelled', 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $this->audit->record('interview_reschedule_request', $lockedRequest->id, 'cancelled', $actor, ['status' => 'pending'], ['status' => 'cancelled']);
        });
    }

    public function applicantOptions(Registration $registration): array
    {
        $program = (string) $registration->admissionPeriodProgram?->program?->code;
        if (! $registration->isVerified() || $this->hasActiveReopen($registration) || ! in_array($program, ['REGULER', 'UNGGULAN'], true)) {
            return ['common' => [], 'psychology' => []];
        }
        $out = ['common' => [], 'psychology' => []];
        foreach (['common', 'psychology'] as $kind) {
            if (($kind === 'psychology' && $program !== 'UNGGULAN') || ! $this->publishedSchedule($registration)[$kind]) {
                continue;
            }
            $field = $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
            $publication = $kind === 'common' ? 'common_published_at' : 'psychology_published_at';
            $out[$kind] = InterviewBatch::query()->where('admission_period_id', $registration->admission_period_id)
                ->where('schedule_kind', $kind)->where('is_active', true)
                ->whereKeyNot($registration->{$field})
                ->whereIn('id', Registration::query()->where('admission_period_id', $registration->admission_period_id)
                    ->whereNotNull('verified_at')->whereNotNull('registration_number')->whereColumn('submitted_data_revision', 'data_revision')->whereDoesntHave('activeReopenWindow')->whereNotNull($publication)->where($publication, '<=', now())->select($field))
                ->orderBy('interview_date')->orderBy('start_time')->get()
                ->filter(fn (InterviewBatch $batch): bool => ! $batch->hasEnded() && $this->schedulesAreCompatible($registration, $batch, $kind) && $this->slotAvailable($batch, $registration->id, $kind, false))
                ->map(fn (InterviewBatch $batch): array => ['id' => $batch->id, 'title' => $batch->title, 'date' => $batch->interview_date->toDateString(), 'start_time' => substr((string) $batch->start_time, 0, 5), 'end_time' => substr((string) $batch->end_time, 0, 5)])->values()->all();
        }

        return $out;
    }

    public function pendingRequests(Registration $registration): array
    {
        return InterviewRescheduleRequest::query()->where('registration_id', $registration->id)->where('status', 'pending')->with('targetBatch:id,title,interview_date,start_time,end_time')
            ->orderBy('id')->get()->map(fn (InterviewRescheduleRequest $request): array => ['id' => $request->id, 'kind' => $request->kind, 'status' => $request->status, 'target_title' => $request->targetBatch?->title, 'reason' => $request->reason])->all();
    }

    public function setPublicationMode(AdmissionPeriod $period, User $actor, string $mode, ?\DateTimeInterface $publishAt): void
    {
        if (! in_array($mode, ['immediate', 'manual', 'scheduled'], true) || ($mode === 'scheduled' && $publishAt === null) || ($mode !== 'scheduled' && $publishAt !== null)) {
            throw ValidationException::withMessages(['mode' => 'Mode publikasi atau waktunya tidak valid.']);
        }
        DB::transaction(function () use ($period, $actor, $mode, $publishAt): void {
            abort_unless(self::operator($actor, true), 403);
            $locked = AdmissionPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::operator($actor, true), 403);
            $before = ['mode' => $locked->schedule_publication_mode, 'publish_at' => $locked->schedule_publish_at?->toISOString()];
            $locked->forceFill(['schedule_publication_mode' => $mode, 'schedule_publish_at' => $publishAt])->save();
            $this->audit->record('admission_period_schedule', $locked->id, 'publication_mode', $actor, $before, ['mode' => $mode, 'publish_at' => $publishAt?->format(DATE_ATOM)]);
        });
    }

    public function fillBatch(InterviewBatch $batch, User $actor, string $reason): int
    {
        return DB::transaction(function () use ($batch, $actor, $reason): int {
            $this->assertReason($reason);
            abort_unless(self::operator($actor), 403);
            $period = AdmissionPeriod::query()->whereKey($batch->admission_period_id)->lockForUpdate()->firstOrFail();
            $lockedBatch = InterviewBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $this->assertBatch($lockedBatch, $period, $lockedBatch->schedule_kind);
            $waiting = Registration::query()->where('admission_period_id', $period->id)->where('status', RegistrationStatus::SUBMITTED->value)
                ->whereNotNull('verified_at')->whereNull($lockedBatch->schedule_kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id')
                ->whereHas('admissionPeriodProgram.program', fn ($q) => $lockedBatch->schedule_kind === 'psychology' ? $q->where('code', 'UNGGULAN') : $q->whereIn('code', ['REGULER', 'UNGGULAN']))
                ->whereNotNull('registration_number')->whereBetween('queue_sequence', [$lockedBatch->sequence_start, $lockedBatch->sequence_end])->orderBy('queue_sequence')->orderBy('id')->limit(500)->lockForUpdate()->get();
            $assigned = 0;
            foreach ($waiting as $registration) {
                if (! $this->slotAvailable($lockedBatch, $registration->id, $lockedBatch->schedule_kind, true)) {
                    break;
                }
                if ($registration->needsResubmission() || $this->hasActiveReopen($registration) || ! $this->schedulesAreCompatible($registration, $lockedBatch, $lockedBatch->schedule_kind)) {
                    continue;
                }
                $this->setAssignment($registration, $lockedBatch->schedule_kind, $lockedBatch);
                $this->incrementRevision($registration, $lockedBatch->schedule_kind);
                $assigned++;
            }
            $this->audit->record('interview_batch', $lockedBatch->id, 'fill_waiting', $actor, null, ['assigned_count' => $assigned, 'reason' => trim($reason)]);

            return $assigned;
        });
    }

    private function autoAssignLocked(AdmissionPeriod $period, Registration $registration, User $actor): void
    {
        if (! $registration->isVerified() || ! $registration->registration_number || $registration->submitted_data_revision !== $registration->data_revision || $registration->needsResubmission() || $registration->status !== RegistrationStatus::SUBMITTED || $this->hasActiveReopen($registration)) {
            return;
        }
        $this->assignFirstAvailable($period, $registration, $actor, 'common');
        $program = (string) $registration->admissionPeriodProgram?->program?->code;
        if ($program === 'UNGGULAN') {
            $this->assignFirstAvailable($period, $registration, $actor, 'psychology');
        }
    }

    private function assignFirstAvailable(AdmissionPeriod $period, Registration $registration, User $actor, string $kind): void
    {
        $field = $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
        if ($registration->{$field}) {
            return;
        }
        $batches = InterviewBatch::query()->where('admission_period_id', $period->id)->where('schedule_kind', $kind)->where('is_active', true)->where('sequence_start', '<=', $registration->queue_sequence)->where('sequence_end', '>=', $registration->queue_sequence)->orderBy('id')->lockForUpdate()->get();
        foreach ($batches as $batch) {
            if ($batch->hasEnded() || ! $this->slotAvailable($batch, $registration->id, $kind, true) || ! $this->schedulesAreCompatible($registration, $batch, $kind)) {
                continue;
            }
            $this->setAssignment($registration, $kind, $batch);
            $this->incrementRevision($registration, $kind);
            $registration->refresh();
            $this->audit->record('registration_schedule', $registration->id, 'auto_assign', $actor, null, ['kind' => $kind, 'batch_id' => $batch->id]);

            return;
        }
        // No slot is a normal waiting condition. Approval and official number remain intact.
    }

    private function lockPair(Registration $registration): array
    {
        $period = AdmissionPeriod::query()->whereKey($registration->admission_period_id)->lockForUpdate()->firstOrFail();
        $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->with(['admissionPeriodProgram.program'])->firstOrFail();

        return [$period, $locked];
    }

    private function assertOperational(Registration $registration, string $kind, int $expectedRevision): void
    {
        $this->assertKindRequired($registration, $kind);
        if (! $registration->isVerified() || ! $registration->registration_number || $registration->submitted_data_revision !== $registration->data_revision || $registration->needsResubmission() || $registration->status !== RegistrationStatus::SUBMITTED || $this->hasActiveReopen($registration)) {
            throw ValidationException::withMessages(['registration' => 'Jadwal hanya dapat diubah untuk pendaftaran terverifikasi tanpa pembukaan aktif.']);
        }
        if ((int) $registration->schedule_revision !== $expectedRevision) {
            throw new ConflictHttpException('Jadwal berubah. Muat ulang sebelum melanjutkan.');
        }
    }

    private function assertKindRequired(Registration $registration, string $kind): void
    {
        $this->assertKind($kind);
        $registration = $registration->fresh() ?? $registration;
        $program = (string) $registration->admissionPeriodProgram?->program?->code;
        if (! in_array($program, ['REGULER', 'UNGGULAN'], true) || ($kind === 'psychology' && $program !== 'UNGGULAN')) {
            throw ValidationException::withMessages(['kind' => 'Jenis jadwal tidak berlaku untuk program pendaftaran ini.']);
        }
    }

    private function assertKind(string $kind): void
    {
        if (! in_array($kind, ['common', 'psychology'], true)) {
            throw ValidationException::withMessages(['kind' => 'Jenis jadwal tidak valid.']);
        }
    }

    private function assertBatch(InterviewBatch $batch, AdmissionPeriod $period, string $kind): void
    {
        if ($batch->admission_period_id !== $period->id || ! $batch->is_active || $batch->schedule_kind !== $kind) {
            throw ValidationException::withMessages(['batch_id' => 'Batch tidak aktif, beda periode, atau jenis jadwal tidak sesuai.']);
        }
        $overlap = InterviewBatch::query()->where('admission_period_id', $period->id)->where('schedule_kind', $kind)->where('is_active', true)->whereKeyNot($batch->id)
            ->whereDate('interview_date', $batch->interview_date->toDateString())->where('start_time', '<', $batch->end_time)->where('end_time', '>', $batch->start_time)->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['batch_id' => 'Waktu batch bertabrakan dengan batch aktif lain pada jenis yang sama.']);
        }
    }

    private function assertSlot(InterviewBatch $batch, int $registrationId, string $kind, bool $regularOnly): void
    {
        if (! $this->slotAvailable($batch, $registrationId, $kind, $regularOnly)) {
            throw ValidationException::withMessages(['batch_id' => 'Kapasitas batch telah penuh.']);
        }
    }

    private function assignedCountLocked(InterviewBatch $batch): int
    {
        return DB::table('registrations')->where(fn ($q) => $q->where('interview_batch_id', $batch->id)->orWhere('psychology_batch_id', $batch->id))->lockForUpdate()->get(['id'])->count();
    }

    private function slotAvailable(InterviewBatch $batch, int $registrationId, string $kind, bool $regularOnly): bool
    {
        $field = $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
        $query = DB::table('registrations')->where($field, $batch->id)->where('id', '!=', $registrationId);
        $assigned = DB::transactionLevel() > 0 ? $query->lockForUpdate()->get(['id'])->count() : $query->count();
        $capacity = max(0, (int) $batch->quota - ($regularOnly ? (int) $batch->reserved_slots : 0));

        return $assigned < $capacity;
    }

    private function setAssignment(Registration $registration, string $kind, InterviewBatch $batch): void
    {
        DB::table('registrations')->where('id', $registration->id)->update([
            $kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id' => $batch->id,
            $kind === 'common' ? 'common_published_at' : 'psychology_published_at' => $this->publicationTime(AdmissionPeriod::query()->whereKey($batch->admission_period_id)->lockForUpdate()->firstOrFail()),
            'updated_at' => now(),
        ]);
    }

    private function nextRevision(Registration $registration, string $kind): array
    {
        $revision = $registration->schedule_revision + 1;

        return ['schedule_revision' => $revision, 'updated_at' => now()]
            + ($kind === 'common' ? ['common_schedule_revision' => $revision] : []);
    }

    private function incrementRevision(Registration $registration, string $kind): void
    {
        DB::table('registrations')->where('id', $registration->id)->update($this->nextRevision($registration, $kind));
        $registration->refresh();
    }

    private function publicationTime(AdmissionPeriod $period): ?Carbon
    {
        return match ($period->schedule_publication_mode) {
            'immediate' => now(),
            'scheduled' => $period->schedule_publish_at,
            default => null,
        };
    }

    private function publishedBatch(?InterviewBatch $batch, mixed $publishedAt, Registration $registration, bool $psychology = false): ?array
    {
        if (! $batch || ! $publishedAt || ! $batch->is_active || $batch->admission_period_id !== $registration->admission_period_id) {
            return null;
        }
        if ($psychology && (string) $registration->admissionPeriodProgram?->program?->code !== 'UNGGULAN') {
            return null;
        }
        if ($batch->schedule_kind !== ($psychology ? 'psychology' : 'common')) {
            return null;
        }
        $value = $publishedAt instanceof \DateTimeInterface ? $publishedAt : Carbon::parse($publishedAt);
        if (Carbon::parse($value)->isFuture() || ! $this->schedulesAreCompatible($registration, $batch, $psychology ? 'psychology' : 'common')) {
            return null;
        }

        return ['batch_id' => $batch->id, 'title' => $batch->title, 'date' => $batch->interview_date->toDateString(), 'start_time' => substr((string) $batch->start_time, 0, 5), 'end_time' => substr((string) $batch->end_time, 0, 5)];
    }

    private function batchEligible(InterviewBatch $batch, Registration $registration, string $kind): bool
    {
        return $batch->is_active && $batch->admission_period_id === $registration->admission_period_id && $batch->schedule_kind === $kind;
    }

    private function assertCompatibleSchedule(Registration $registration, InterviewBatch $batch, string $kind): void
    {
        if (! $this->schedulesAreCompatible($registration, $batch, $kind)) {
            throw ValidationException::withMessages(['batch_id' => 'Jadwal khusus Unggulan di hari yang sama harus dimulai setelah BTA dan Calistung selesai.']);
        }
    }

    public function publishBatch(InterviewBatch $batch, User $actor, string $reason): int
    {
        return DB::transaction(function () use ($batch, $actor, $reason): int {
            abort_unless(self::operator($actor), 403);
            $this->assertReason($reason);
            $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($batch->admission_period_id);
            $batch = InterviewBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $this->assertBatch($batch, $period, $batch->schedule_kind);
            $field = $batch->schedule_kind === 'common' ? 'interview_batch_id' : 'psychology_batch_id';
            $count = 0;
            foreach (Registration::query()->where('admission_period_id', $period->id)->where($field, $batch->id)->whereNotNull('verified_at')->orderBy('id')->lockForUpdate()->get() as $registration) {
                if (! $registration->registration_number || $registration->submitted_data_revision !== $registration->data_revision || $registration->needsResubmission() || $this->hasActiveReopen($registration)) {
                    continue;
                }
                $this->publish($registration, $actor, $batch->schedule_kind, true, $registration->schedule_revision, $reason);
                $count++;
            }

            return $count;
        });
    }

    /**
     * The Unggulan stage may share a day with BTA and Calistung only when it starts after they end.
     */
    private function schedulesAreCompatible(Registration $registration, InterviewBatch $candidate, string $kind): bool
    {
        $field = $kind === 'common' ? 'psychology_batch_id' : 'interview_batch_id';
        $other = $registration->{$field} ? InterviewBatch::find($registration->{$field}) : null;
        if (! $other || $other->interview_date->toDateString() !== $candidate->interview_date->toDateString()) {
            return true;
        }
        [$common, $psychology] = $kind === 'common' ? [$candidate, $other] : [$other, $candidate];

        return substr((string) $psychology->start_time, 0, 5) >= substr((string) $common->end_time, 0, 5);
    }

    private function hasActiveReopen(Registration $registration): bool
    {
        return $registration->activeReopenWindow()->exists();
    }
}
