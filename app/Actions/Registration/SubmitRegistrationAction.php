<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\RegistrationStatus;
use App\Models\AdmissionPeriod;
use App\Models\AdmissionPeriodProgram;
use App\Models\Applicant;
use App\Models\Program;
use App\Models\Registration;
use App\Models\RegistrationLog;
use App\Models\RegistrationSubmissionSnapshot;
use App\Models\User;
use App\Services\Registration\RegistrationEditService;
use App\Services\Registration\RegistrationReadinessService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Services\Registration\SectionDraftService;
use App\Services\Registration\VerificationQueueService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SubmitRegistrationAction
{
    public function __construct(
        private RegistrationReadinessService $readinessService
    ) {}

    public function execute(
        User $user,
        string $acceptedByName,
        ?string $ipAddress,
        ?string $userAgent,
        ?int $registrationId = null,
        ?int $expectedDataRevision = null
    ): Registration {
        $applicant = $user->applicant()->firstOrFail();
        $candidate = app(RegistrationEditService::class)->registrationForApplicant($applicant);
        if ($registrationId !== null && $candidate?->id !== $registrationId) {
            throw ValidationException::withMessages(['registration' => 'Formulir tidak sesuai dengan pendaftaran aktif. Muat ulang halaman.']);
        }

        return DB::transaction(function () use (
            $user,
            $applicant,
            $candidate,
            $acceptedByName,
            $ipAddress,
            $userAgent,
            $expectedDataRevision
        ): Registration {

            if ($candidate === null) {
                throw ValidationException::withMessages([
                    'registration' => 'Pilih program pada periode pendaftaran sebelum mengirim formulir.',
                ]);
            }

            $period = AdmissionPeriod::query()
                ->whereKey($candidate->admission_period_id)
                ->lockForUpdate()
                ->firstOrFail();

            $registration = $applicant->registrations()
                ->whereKey($candidate->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($registration->admission_period_id !== $period->id
                || ($expectedDataRevision !== null && $registration->data_revision !== $expectedDataRevision)) {
                throw ValidationException::withMessages(['registration' => 'Data berubah. Tinjau ulang formulir sebelum mengirim.']);
            }
            $queue = app(VerificationQueueService::class);
            $resubmit = $registration->needsResubmission();
            if ($registration->isSubmitted() && ! $resubmit) {
                return $registration;
            }

            if (! $registration->isDraft() && ! $resubmit) {
                throw ValidationException::withMessages([
                    'registration' => 'Status pendaftaran tidak dapat dikirim.',
                ]);
            }

            $reopen = $registration->reopenWindows()->whereNull('closed_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($resubmit && app(RegistrationReviewLeaseService::class)->hasActive($registration)) {
                throw ValidationException::withMessages(['registration' => 'Pendaftaran sedang diperiksa petugas.']);
            }
            if (($registration->registration_number !== null && ! $reopen)
                || (! $registration->pathwayIsOpen($period) && ! ($resubmit && $reopen))) {
                throw ValidationException::withMessages([
                    'registration' => 'Pendaftaran hanya dapat dikirim selama periode pendaftaran dibuka.',
                ]);
            }

            $applicant = Applicant::query()->lockForUpdate()->findOrFail($applicant->id);
            if (app(SectionDraftService::class)->pending($registration)) {
                throw ValidationException::withMessages(['registration' => 'Masih ada draf otomatis. Pulihkan dan simpan atau buang draf sebelum mengirim pendaftaran.']);
            }

            $periodProgram = AdmissionPeriodProgram::query()
                ->whereKey($registration->admission_period_program_id)
                ->where('admission_period_id', $period->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($periodProgram === null) {
                throw ValidationException::withMessages([
                    'registration' => 'Program yang dipilih sudah tidak dibuka pada periode ini.',
                ]);
            }

            $program = Program::query()
                ->whereKey($periodProgram->program_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($program === null) {
                throw ValidationException::withMessages([
                    'registration' => 'Program yang dipilih sudah tidak aktif.',
                ]);
            }

            $registration->setRelation('admissionPeriod', $period);
            $registration->setRelation('admissionPeriodProgram', $periodProgram);
            $periodProgram->setRelation('program', $program);

            if ($queue->hasRequiredCorrections($registration)) {
                throw ValidationException::withMessages(['registration' => 'Perbaiki dokumen wajib yang ditolak atau perlu revisi.']);
            }
            $readiness = $this->readinessService->assess($applicant, $registration, true, authorizedReopen: $resubmit && $reopen !== null);
            if (! $readiness['is_complete']) {
                throw ValidationException::withMessages([
                    'registration' => $readiness['blocking_messages'],
                ]);
            }

            $consentStatement = trim((string) config('ppdb.registration.consent_statement'));
            $consentVersion = trim((string) config('ppdb.registration.consent_version'));
            if ($consentStatement === '' || $consentVersion === '') {
                throw new RuntimeException('Pernyataan dan versi persetujuan pendaftaran belum dikonfigurasi.');
            }

            // v2 (Opsi B): Nomor urut resmi (format 270001) diterbitkan saat pengesahan berkas oleh Panitia (ApproveAndAssignQueueNumberAction)
            // Saat status SUBMITTED, pendaftaran masuk ke antrean verifikasi panitia.

            $previous = $registration->consent()->first();
            if ($resubmit && $previous && ! $registration->submissionSnapshots()->exists()) {
                $registration->submissionSnapshots()->create([
                    'data_revision' => null, 'submitted_at' => $registration->submitted_at,
                    'consent_snapshot' => RegistrationSubmissionSnapshot::consentData($previous), 'created_at' => now(),
                ]);
            }
            $submittedAt = now();
            $consent = $registration->consent()->updateOrCreate(
                ['registration_id' => $registration->id],
                [
                    'statement_text' => $consentStatement,
                    'consent_version' => $consentVersion,
                    'accepted_by_name' => trim($acceptedByName),
                    'is_agreed' => true,
                    'agreed_at' => $submittedAt,
                    'ip_address' => $ipAddress,
                    'user_agent' => $userAgent,
                ],
            );

            $registration->forceFill([
                'status' => RegistrationStatus::SUBMITTED, 'submitted_at' => $submittedAt,
                'submitted_data_revision' => $registration->data_revision, 'review_returned_at' => null,
            ])->save();
            $registration->submissionSnapshots()->create([
                'data_revision' => $registration->data_revision, 'submitted_at' => $registration->submitted_at,
                'consent_snapshot' => RegistrationSubmissionSnapshot::consentData($consent->fresh()), 'created_at' => now(),
            ]);
            if ($reopen) {
                $reopen->forceFill(['closed_at' => now(), 'closed_by' => $user->id, 'close_reason' => 'Pengajuan ulang diterima.'])->save();
                $registration->logs()->create([
                    'user_id' => $user->id, 'action' => 'reopen_window_closed',
                    'from_revision' => $registration->data_revision, 'to_revision' => $registration->data_revision,
                    'changes' => ['reopen_window_id' => $reopen->id, 'close_reason' => 'Pengajuan ulang diterima.'],
                    'created_at' => now(),
                ]);
            }

            RegistrationLog::query()->create([
                'registration_id' => $registration->id,
                'user_id' => $user->id,
                'action' => $resubmit ? 'resubmitted' : 'submitted',
                'from_revision' => $registration->data_revision,
                'to_revision' => $registration->data_revision,
                'changes' => [
                    'from_status' => $resubmit ? RegistrationStatus::SUBMITTED->value : RegistrationStatus::DRAFT->value,
                    'to_status' => RegistrationStatus::SUBMITTED->value,
                ],
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            return $registration->fresh([
                'applicant',
                'admissionPeriod',
                'admissionPeriodProgram.program',
                'consent',
            ]);
        });
    }
}
