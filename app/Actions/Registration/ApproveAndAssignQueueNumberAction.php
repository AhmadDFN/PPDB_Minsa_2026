<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\AccountStatus;
use App\Models\AdmissionPeriod;
use App\Models\Registration;
use App\Models\RegistrationLog;
use App\Models\User;
use App\Services\Document\DocumentRequirementService;
use App\Services\Interview\InterviewScheduleService;
use App\Services\Registration\RegistrationNumberGeneratorService;
use App\Services\Registration\RegistrationReviewLeaseService;
use App\Services\Registration\VerificationQueueService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveAndAssignQueueNumberAction
{
    public function __construct(
        private RegistrationNumberGeneratorService $numberGenerator,
        private DocumentRequirementService $requirementService,
    ) {}

    /**
     * Approve registration, assign official queue number, map interview batch, and notify via WhatsApp.
     *
     * @throws ValidationException
     */
    public function execute(Registration $registration, User $adminUser, ?string $ipAddress = null, ?string $userAgent = null, ?int $generation = null): Registration
    {
        $year = AdmissionPeriod::query()->whereKey($registration->admission_period_id)->value('academic_year');
        if ($year === null) {
            throw ValidationException::withMessages(['period' => 'Periode pendaftaran tidak ditemukan.']);
        }

        return DB::transaction(function () use ($registration, $adminUser, $ipAddress, $userAgent, $generation, $year): Registration {
            // Serialize approval against all ready submissions in the same academic year.
            $periods = AdmissionPeriod::query()->whereIn('academic_year', array_unique([$year, str_replace('/', '-', $year), str_replace('-', '/', $year)]))->orderBy('id')->lockForUpdate()->get();
            $period = $periods->firstWhere('id', $registration->admission_period_id);
            $adminUser = $adminUser->fresh();
            abort_unless($adminUser && $adminUser->isAdmin() && $adminUser->account_status === AccountStatus::ACTIVE
                && count($adminUser->getRoleNames()) === 1
                && in_array($adminUser->getRoleNames()->first(), ['admin_ppdb', 'superadmin'], true)
                && $adminUser->can('verify_documents'), 403);
            /** @var Registration $lockedRegistration */
            $lockedRegistration = Registration::query()
                ->whereKey($registration->id)
                ->lockForUpdate()
                ->with(['applicant.user', 'admissionPeriod', 'admissionPeriodProgram.program', 'documents.requirement'])
                ->firstOrFail();

            if (! $lockedRegistration->isSubmitted()) {
                throw ValidationException::withMessages([
                    'status' => 'Pendaftaran hanya dapat disahkan jika berstatus SUBMITTED.',
                ]);
            }

            if (! $period || $period->id !== $lockedRegistration->admission_period_id) {
                throw ValidationException::withMessages([
                    'period' => 'Periode pendaftaran tidak ditemukan.',
                ]);
            }

            $lockedRegistration->setRelation('admissionPeriod', $period);
            $queue = app(VerificationQueueService::class);
            if ($lockedRegistration->isVerified() && $queue->state($lockedRegistration) === 'completed') {
                if (! filled($lockedRegistration->registration_number) || ! ctype_digit($lockedRegistration->registration_number)
                    || ! $lockedRegistration->queue_sequence || $lockedRegistration->queue_sequence < 1) {
                    throw ValidationException::withMessages(['registration' => 'Identitas resmi historis perlu rekonsiliasi.']);
                }

                return $lockedRegistration;
            }
            $queue->assertReady($lockedRegistration);
            if ($generation === null || $generation < 1) {
                throw ValidationException::withMessages(['review_generation' => 'Ambil sesi review terlebih dahulu.']);
            }
            $leases = app(RegistrationReviewLeaseService::class);
            $leases->assertHeld($lockedRegistration, $adminUser, $generation);
            $queue->assertOldestReady($lockedRegistration);

            // 1. Validasi kelengkapan dan persetujuan seluruh dokumen persyaratan wajib.
            // Aturan efektif (termasuk pengecualian NISN dan scoping program) berasal
            // dari DocumentRequirementService agar konsisten dengan UI dan gate lain.
            $recommendationIssues = $this->requirementService->recommendationIssues($lockedRegistration, true);
            if ($recommendationIssues !== []) {
                throw ValidationException::withMessages(['documents' => $recommendationIssues]);
            }
            $unapproved = $this->requirementService->unapprovedRequiredForRegistration($lockedRegistration);

            foreach ($unapproved as $req) {
                throw ValidationException::withMessages([
                    'documents' => "Dokumen wajib [{$req->name}] belum berstatus APPROVED. Seluruh dokumen wajib harus disetujui sebelum mengesahkan pendaftaran.",
                ]);
            }

            // 2. Terbitkan nomor resmi per jalur: Undangan 0001-0100, Umum mulai 0101
            $existingNumber = $lockedRegistration->registration_number;
            if ($existingNumber !== null) {
                if (! ctype_digit($existingNumber) || ! $lockedRegistration->queue_sequence || $lockedRegistration->queue_sequence < 1) {
                    throw ValidationException::withMessages(['registration' => 'Identitas resmi historis perlu rekonsiliasi.']);
                }
                $queueSequence = $lockedRegistration->queue_sequence;
                $registrationNumber = $existingNumber;
            } else {
                $queueData = $this->numberGenerator->generateQueueNumber($period, $lockedRegistration->pathway);
                $queueSequence = $queueData['queue_sequence'];
                $registrationNumber = $queueData['registration_number'];
            }

            // 4. Update data pendaftaran
            $lockedRegistration->queue_sequence = $queueSequence;
            $lockedRegistration->registration_number = $registrationNumber;
            $lockedRegistration->verified_at = now();
            $lockedRegistration->verified_by = $adminUser->id;
            $lockedRegistration->save();
            app(InterviewScheduleService::class)->autoAssign($lockedRegistration, $adminUser);
            $lockedRegistration->refresh();
            $batch = $lockedRegistration->interviewBatch;

            // 5. Catat Audit Log
            RegistrationLog::query()->create([
                'registration_id' => $lockedRegistration->id,
                'user_id' => $adminUser->id,
                'action' => $existingNumber === null ? 'verified_and_queued' : 'reverified',
                'from_revision' => $lockedRegistration->data_revision,
                'to_revision' => $lockedRegistration->data_revision,
                'changes' => [
                    'queue_sequence' => $queueSequence,
                    'registration_number' => $registrationNumber,
                    'interview_batch_id' => $lockedRegistration->interview_batch_id,
                    'batch_title' => $batch?->title,
                    'interview_date' => $batch?->interview_date?->toDateString(),
                ],
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]);

            // Sprint 1 #3: WhatsApp notification removed from the approval transaction.
            // Notification scheduling and dispatch will be handled by a separate pipeline.
            // Dummy schedule values ('07:30 WIB', 'Gelombang 1') are no longer generated here.

            $leases->clearAfterApproval($lockedRegistration, $adminUser, $generation);

            return $lockedRegistration->fresh([
                'applicant.user',
                'admissionPeriod',
                'admissionPeriodProgram.program',
                'interviewBatch',
                'verifiedByAdmin',
            ]);
        }, 3); // Retry the entire atomic approval on database concurrency errors only.
    }
}
