<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\DocumentVerificationStatus;
use App\Models\DocumentRequirement;
use App\Models\InterviewBatch;
use App\Models\Registration;
use App\Models\RegistrationLog;
use App\Models\User;
use App\Services\Registration\RegistrationNumberGeneratorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveAndAssignQueueNumberAction
{
    public function __construct(
        private RegistrationNumberGeneratorService $numberGenerator,
    ) {}

    /**
     * Approve registration, assign official queue number, map interview batch, and notify via WhatsApp.
     *
     * @throws ValidationException
     */
    public function execute(Registration $registration, User $adminUser, ?string $ipAddress = null, ?string $userAgent = null): Registration
    {
        return DB::transaction(function () use ($registration, $adminUser, $ipAddress, $userAgent): Registration {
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

            if ($lockedRegistration->isVerified()) {
                return $lockedRegistration;
            }

            $period = $lockedRegistration->admissionPeriod;
            if (! $period) {
                throw ValidationException::withMessages([
                    'period' => 'Periode pendaftaran tidak ditemukan.',
                ]);
            }

            // 1. Validasi kelengkapan dan persetujuan seluruh dokumen persyaratan wajib
            $requiredRequirements = DocumentRequirement::query()
                ->where('admission_period_id', $period->id)
                ->where('is_required', true)
                ->where(function ($query) use ($lockedRegistration): void {
                    $query->whereNull('program_id')
                        ->orWhere('program_id', $lockedRegistration->admissionPeriodProgram?->program_id);
                })
                ->get();

            $approvedDocReqIds = $lockedRegistration->documents
                ->filter(fn ($doc): bool => $doc->verification_status === DocumentVerificationStatus::APPROVED)
                ->pluck('document_requirement_id')
                ->all();

            foreach ($requiredRequirements as $req) {
                if (! in_array($req->id, $approvedDocReqIds, true)) {
                    throw ValidationException::withMessages([
                        'documents' => "Dokumen wajib [{$req->name}] belum berstatus APPROVED. Seluruh dokumen wajib harus disetujui sebelum mengesahkan pendaftaran.",
                    ]);
                }
            }

            // 2. Terbitkan nomor urut global (Opsi B: 270001..)
            $queueData = $this->numberGenerator->generateQueueNumber($period);
            $queueSequence = $queueData['queue_sequence'];
            $registrationNumber = $queueData['registration_number'];

            // 3. Auto-mapping Interview Batch berdasarkan rentang kuota harian
            $batch = InterviewBatch::query()
                ->where('admission_period_id', $period->id)
                ->where('is_active', true)
                ->where('sequence_start', '<=', $queueSequence)
                ->where('sequence_end', '>=', $queueSequence)
                ->first();

            // 4. Update data pendaftaran
            $lockedRegistration->queue_sequence = $queueSequence;
            $lockedRegistration->registration_number = $registrationNumber;
            $lockedRegistration->interview_batch_id = $batch?->id;
            $lockedRegistration->verified_at = now();
            $lockedRegistration->verified_by = $adminUser->id;
            $lockedRegistration->save();

            // 5. Catat Audit Log
            RegistrationLog::query()->create([
                'registration_id' => $lockedRegistration->id,
                'user_id' => $adminUser->id,
                'action' => 'verified_and_queued',
                'from_revision' => $lockedRegistration->data_revision,
                'to_revision' => $lockedRegistration->data_revision,
                'changes' => [
                    'queue_sequence' => $queueSequence,
                    'registration_number' => $registrationNumber,
                    'interview_batch_id' => $batch?->id,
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

            return $lockedRegistration->fresh([
                'applicant.user',
                'admissionPeriod',
                'admissionPeriodProgram.program',
                'interviewBatch',
                'verifiedByAdmin',
            ]);
        });
    }
}
