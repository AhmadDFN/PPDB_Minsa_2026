<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\AccountStatus;
use App\Enums\DocumentVerificationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Registration;
use App\Models\RegistrationDocumentVerification;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Services\Registration\SectionDraftService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeRegistrationProgramAction
{
    public function canChange(Registration $registration, User $actor): bool
    {
        $fresh = $actor->fresh();
        if (! $fresh || $fresh->account_status !== AccountStatus::ACTIVE || ! $registration->isSubmitted()) {
            return false;
        }
        $owner = $fresh->isApplicant() && $registration->applicant()->where('user_id', $fresh->id)->exists();
        $staff = $fresh->isAdmin() && count($fresh->getRoleNames()) === 1
            && in_array($fresh->getRoleNames()->first(), ['admin_ppdb', 'superadmin'], true)
            && $fresh->can('reopen_registration');

        return ($owner || $staff) && ($registration->activeReopenWindow()->first()?->permits('program') ?? false)
            && ! app(RegistrationReviewLeaseService::class)->hasActive($registration);
    }

    public function execute(Registration $registration, User $actor, int $targetId, int $expectedRevision, ?string $reason = null, ?string $consentName = null, bool $consentConfirmed = false): Registration
    {
        return DB::transaction(function () use ($registration, $actor, $targetId, $expectedRevision, $reason, $consentName, $consentConfirmed): Registration {
            $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($registration->admission_period_id);
            $locked = Registration::query()->lockForUpdate()->findOrFail($registration->id);
            $actor = $actor->fresh();
            abort_unless($actor && $locked->admission_period_id === $period->id, 403);
            if ($actor->isApplicant()) {
                abort_unless($locked->applicant()->where('user_id', $actor->id)->exists(), 404);
            }
            abort_unless($this->canChange($locked, $actor), 403);
            if ($locked->data_revision !== $expectedRevision || app(SectionDraftService::class)->pending($locked)) {
                throw ValidationException::withMessages(['registration' => 'Versi berubah atau masih ada draf otomatis. Muat ulang formulir.']);
            }
            if (! $actor->isApplicant() && (! $consentConfirmed || ! filled($consentName) || ! filled($reason)
                || mb_strlen(trim((string) $consentName)) > 150 || mb_strlen(trim((string) $reason)) > 1000)) {
                throw ValidationException::withMessages(['consent_confirmed' => 'Alasan dan persetujuan orang tua/wali wajib dicatat.']);
            }
            $target = AdmissionPeriodProgram::query()->whereKey($targetId)->where('admission_period_id', $period->id)
                ->where('is_active', true)->whereHas('program', fn ($query) => $query->where('is_active', true))
                ->with('program')->lockForUpdate()->first();
            if (! $target) {
                throw ValidationException::withMessages(['admission_period_program_id' => 'Program tujuan tidak tersedia pada periode ini.']);
            }
            $previousId = $locked->admission_period_program_id;
            if ($previousId === $target->id) {
                return $locked;
            }
            $previousCode = strtoupper((string) $locked->admissionPeriodProgram?->program?->code);
            $nextCode = strtoupper((string) $target->program->code);
            if (! in_array($previousCode, ['REGULER', 'UNGGULAN'], true) || ! in_array($nextCode, ['REGULER', 'UNGGULAN'], true)) {
                throw ValidationException::withMessages(['admission_period_program_id' => 'Program memerlukan rekonsiliasi aturan.']);
            }
            // Do not erase or silently reactivate historical psychology assessments.
            if ($previousCode !== $nextCode && $locked->interviewSessions()->whereHas('stage', fn ($query) => $query->where('program_scope', 'UNGGULAN')->orWhere('code', 'STAGE_3'))->exists()) {
                throw ValidationException::withMessages(['admission_period_program_id' => 'Riwayat wawancara khusus perlu ditinjau sebelum perubahan program.']);
            }
            $requirements = app(DocumentRequirementService::class);
            $before = $requirements->requiredForRegistration($locked)->modelKeys();
            $revision = $locked->data_revision;
            $verifiedAt = $locked->verified_at?->toDateTimeString();
            $verifiedBy = $locked->verified_by;
            $locked->forceFill(['admission_period_program_id' => $target->id, 'data_revision' => $revision + 1,
                'verified_at' => null, 'verified_by' => null])->save();
            $locked->setRelation('admissionPeriodProgram', $target);
            $newRequirements = array_diff($requirements->requiredForRegistration($locked)->modelKeys(), $before);
            foreach ($locked->documents()->whereIn('document_requirement_id', $newRequirements)->where('verification_status', DocumentVerificationStatus::APPROVED->value)->lockForUpdate()->get() as $document) {
                RegistrationDocumentVerification::create([
                    'registration_document_id' => $document->id, 'actor_id' => $actor->id,
                    'from_status' => DocumentVerificationStatus::APPROVED, 'to_status' => DocumentVerificationStatus::PENDING,
                    'reason' => 'Perubahan program memerlukan verifikasi persyaratan terkait.', 'created_at' => now(),
                ]);
                $document->forceFill(['verification_status' => DocumentVerificationStatus::PENDING, 'verified_at' => null, 'verified_by' => null, 'verification_reason' => null])->save();
            }
            app(InterviewScheduleService::class)->onProgramChanged($locked, $actor, $previousCode);
            $locked->logs()->create([
                'user_id' => $actor->id, 'action' => 'program_changed',
                'from_revision' => $revision, 'to_revision' => $revision + 1,
                'changes' => ['from_program_id' => $previousId, 'to_program_id' => $target->id,
                    'reason' => $actor->isApplicant() ? 'Pilihan pendaftar dalam akses edit ulang.' : trim($reason),
                    'consent_name_encrypted' => $actor->isApplicant() ? null : Crypt::encryptString(trim($consentName)),
                    'consent_confirmed' => ! $actor->isApplicant(), 'invalidated_verified_at' => $verifiedAt,
                    'invalidated_verified_by' => $verifiedBy, 'reopen_window_id' => $locked->activeReopenWindow()->value('id')],
                'created_at' => now(),
            ]);

            return $locked->fresh();
        }, 3);
    }
}
