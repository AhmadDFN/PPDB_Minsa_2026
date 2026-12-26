<?php

declare(strict_types=1);

namespace App\Services\Communication;

use App\Enums\OutboxStatus;
use App\Jobs\ProcessOutboxMessageJob;
use App\Models\CommunicationConsent;
use App\Models\CommunicationOutbox;
use App\Models\InterviewBatch;
use App\Models\NonConsentContactLog;
use App\Models\Registration;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Interview\InterviewScheduleService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ScheduleNotificationService
{
    public function __construct(
        private readonly CommunicationMessageTemplateService $templates,
    ) {}

    /**
     * Eligible recipients: registrations mapped to the batch that are verified.
     */
    private function eligibleRegistrations(InterviewBatch $batch): Collection
    {
        return $batch->scheduledRegistrations()
            ->whereNotNull('verified_at')
            ->with(['applicant.user', 'admissionPeriodProgram.program'])
            ->orderBy('queue_sequence')
            ->get()->filter(fn (Registration $registration) => $this->isCurrentPublishedBatch($registration, $batch))->values();
    }

    /**
     * Preview list of recipients with consent status for a batch.
     *
     * @return Collection<int, array{registration_number: string, applicant_name: string, phone: string, has_whatsapp_consent: bool}>
     */
    public function previewRecipients(InterviewBatch $batch): Collection
    {
        // ponytail: consent checked per-item via User::hasCommunicationConsent (N queries).
        // Acceptable for preview of a single batch (quota <= ~70). Add eager aggregation if batches grow.
        return $this->eligibleRegistrations($batch)->map(fn (Registration $reg) => [
            'registration_number' => (string) ($reg->registration_number ?? ''),
            'applicant_name' => (string) ($reg->applicant?->full_name ?? ''),
            'phone' => (string) ($reg->applicant?->user?->phone ?? ''),
            'has_whatsapp_consent' => (bool) ($reg->applicant?->user?->hasCommunicationConsent(CommunicationConsent::WHATSAPP_COMMUNICATION) ?? false),
        ]);
    }

    /**
     * Render a notification message for a registration/batch using the given template key.
     */
    public function renderMessage(Registration $reg, InterviewBatch $batch, string $templateKey): string
    {
        return $this->templates->render($templateKey, [
            'institution_name' => SystemSetting::getInstitutionName(),
            'applicant_name' => (string) ($reg->applicant?->full_name ?? ''),
            'registration_number' => (string) ($reg->registration_number ?? ''),
            'program_name' => (string) ($reg->admissionPeriodProgram?->program?->name ?? ''),
            'batch_title' => (string) ($batch->title ?? ''),
            // ponytail: date/time formatting mirrors GenerateRegistrationPdfAction; no shared helper yet.
            'interview_date' => $batch->interview_date?->copy()->locale('id')->translatedFormat('l, d F Y') ?? '',
            'interview_time' => trim(((string) ($batch->start_time ?? '')).' - '.((string) ($batch->end_time ?? ''))),
        ]);
    }

    /**
     * Stable hash of the batch's last update timestamp. Changes when the schedule changes,
     * which invalidates prior idempotency keys for schedule_change notifications.
     */
    public function isCurrentPublishedBatch(Registration $registration, InterviewBatch $batch): bool
    {
        $kind = $batch->schedule_kind === 'psychology' ? 'psychology' : 'common';

        return (app(InterviewScheduleService::class)->publishedSchedule($registration)[$kind]['batch_id'] ?? null) === $batch->id;
    }

    public function scheduleVersion(InterviewBatch $batch, ?Registration $registration = null): string
    {
        // Match MySQL TIME on reload without discarding non-zero seconds.
        $time = static fn ($value) => strlen((string) $value) === 5 ? $value.':00' : $value;

        return hash('sha256', implode('|', [$batch->id, $batch->updated_at?->toIso8601String(), $batch->interview_date?->toDateString(),
            $time($batch->start_time), $time($batch->end_time), $batch->title, $registration?->schedule_revision]));
    }

    /**
     * Create outbox entries for eligible recipients of a batch.
     *
     * Consent holders get a queued outbox entry (idempotent on schedule version);
     * non-consent holders get a contact log for manual follow-up.
     *
     * @return array{sent_count: int, non_consent_count: int, entries: list<CommunicationOutbox>}
     */
    public function createOutboxEntries(InterviewBatch $batch, User $admin, string $type = 'schedule'): array
    {
        // ponytail: $admin reserved for future audit wiring; not persisted on outbox (no created_by column).
        $version = $this->scheduleVersion($batch);
        $templateKey = $type === 'schedule_change'
            ? CommunicationMessageTemplateService::SCHEDULE_CHANGE
            : CommunicationMessageTemplateService::DOCUMENT_APPROVED_SCHEDULE;

        $registrations = $type === 'schedule_change'
            ? $this->previouslyNotifiedRegistrations($batch)
            : $this->eligibleRegistrations($batch);

        $created = [];
        $nonConsent = 0;

        DB::transaction(function () use ($registrations, $batch, $type, $version, $templateKey, &$created, &$nonConsent): void {
            // Serialize dispatches per batch; locking before the first read keeps the snapshot current under REPEATABLE READ.
            InterviewBatch::query()->whereKey($batch->id)->lockForUpdate()->first();

            foreach ($registrations as $registration) {
                /** @var Registration $registration */
                if (! $this->isCurrentPublishedBatch($registration, $batch)) {
                    continue;
                }
                $version = $this->scheduleVersion($batch, $registration);
                $user = $registration->applicant?->user;
                $hasConsent = $user?->hasCommunicationConsent(CommunicationConsent::WHATSAPP_COMMUNICATION) ?? false;

                if (! $hasConsent) {
                    // ponytail: no unique index on contact logs; firstOrCreate dedupes within a run.
                    // Add a unique(batch_id, registration_id) migration if concurrent admin runs occur.
                    NonConsentContactLog::firstOrCreate(
                        [
                            'interview_batch_id' => $batch->id,
                            'registration_id' => $registration->id,
                        ],
                        [
                            'applicant_name' => (string) ($registration->applicant?->full_name ?? ''),
                            'phone' => (string) ($user?->phone ?? ''),
                        ],
                    );
                    $nonConsent++;

                    continue;
                }

                $idempotencyKey = "{$batch->id}:{$registration->id}:{$type}:{$version}";

                $entry = CommunicationOutbox::firstOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'interview_batch_id' => $batch->id,
                        'registration_id' => $registration->id,
                        'recipient_phone' => (string) ($user?->phone ?? ''),
                        'message_body' => $this->renderMessage($registration, $batch, $templateKey),
                        'notification_type' => $type,
                        'schedule_version' => $version,
                        'status' => OutboxStatus::PENDING->value,
                        'attempts' => 0,
                    ],
                );

                if ($entry->wasRecentlyCreated) {
                    $created[] = $entry;
                }
            }
        });

        return [
            'sent_count' => count($created),
            'non_consent_count' => $nonConsent,
            'entries' => $created,
        ];
    }

    /**
     * Create schedule-change notifications only for registrations already notified
     * with the original 'schedule' type.
     *
     * @return array{sent_count: int, non_consent_count: int, entries: list<CommunicationOutbox>}
     */
    public function createScheduleChangeOutbox(InterviewBatch $batch, User $admin): array
    {
        return $this->createOutboxEntries($batch, $admin, 'schedule_change');
    }

    /**
     * Counts of outbox entries per status for a batch.
     *
     * @return array{pending: int, processing: int, sent: int, failed: int, unknown: int, total: int}
     */
    public function getSummary(InterviewBatch $batch): array
    {
        $counts = CommunicationOutbox::query()
            ->where('interview_batch_id', $batch->id)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'pending' => (int) ($counts[OutboxStatus::PENDING->value] ?? 0),
            'processing' => (int) ($counts[OutboxStatus::PROCESSING->value] ?? 0),
            'sent' => (int) ($counts[OutboxStatus::SENT->value] ?? 0),
            'failed' => (int) ($counts[OutboxStatus::FAILED->value] ?? 0),
            'unknown' => (int) ($counts[OutboxStatus::UNKNOWN->value] ?? 0),
            'total' => (int) $counts->sum(),
        ];
    }

    /**
     * Reset failed entries (below the attempt cap) to pending and re-dispatch.
     */
    public function retryFailed(InterviewBatch $batch, User $admin): int
    {
        // ponytail: $admin reserved for audit; retry itself needs no actor.
        $entries = CommunicationOutbox::query()
            ->where('interview_batch_id', $batch->id)
            ->where('status', OutboxStatus::FAILED->value)
            ->where('attempts', '<', 3)
            ->get();

        foreach ($entries as $entry) {
            $entry->update([
                'status' => OutboxStatus::PENDING->value,
                'last_error' => null,
            ]);

            ProcessOutboxMessageJob::dispatch($entry);
        }

        return $entries->count();
    }

    /**
     * Non-consent contact logs for a batch (manual follow-up tracking).
     *
     * @return Collection<int, NonConsentContactLog>
     */
    public function getNonConsentContacts(InterviewBatch $batch): Collection
    {
        return NonConsentContactLog::query()
            ->where('interview_batch_id', $batch->id)
            ->with('contactedBy')
            ->latest('id')
            ->get();
    }

    /**
     * Record the outcome of a manual contact attempt for a non-consent recipient.
     */
    public function updateContactStatus(NonConsentContactLog $log, string $status, ?string $note, User $admin): void
    {
        $log->update([
            'status' => $status,
            'note' => $note,
            'contacted_by' => $admin->id,
            'contacted_at' => now(),
        ]);
    }

    /**
     * Registrations already notified with the original 'schedule' type for this batch.
     */
    private function previouslyNotifiedRegistrations(InterviewBatch $batch): Collection
    {
        $notifiedIds = CommunicationOutbox::query()
            ->where('interview_batch_id', $batch->id)
            ->where('notification_type', 'schedule')
            ->pluck('registration_id');

        return $this->eligibleRegistrations($batch)
            ->whereIn('id', $notifiedIds)
            ->values();
    }
}
