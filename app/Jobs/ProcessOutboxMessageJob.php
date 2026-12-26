<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Data\Communication\SendMessageResult;
use App\Enums\OutboxStatus;
use App\Models\CommunicationConsent;
use App\Models\CommunicationOutbox;
use App\Services\Authentication\Delivery\FonnteOtpDelivery;
use App\Services\Communication\CommunicationChannelService;
use App\Services\Communication\ScheduleNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessOutboxMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $maxAttempts = 3;

    public function __construct(
        public readonly CommunicationOutbox $outbox,
    ) {}

    public function handle(CommunicationChannelService $channelService): void
    {
        try {
            // Claim the row under a lock: validate state + consent, mark processing, bump attempts.
            $entry = $this->claim();

            if ($entry === null) {
                return;
            }

            // Send outside the transaction so the row lock is not held during network I/O.
            $result = $channelService->sendMessage(FonnteOtpDelivery::normalizePhone($entry->recipient_phone), $entry->message_body);

            $this->applyResult($entry, $result);
        } catch (Throwable $e) {
            $this->markFailed($e->getMessage());
        }
    }

    /**
     * Atomically transition a pending/failed entry to processing after consent re-check.
     */
    private function claim(): ?CommunicationOutbox
    {
        return DB::transaction(function (): ?CommunicationOutbox {
            $entry = CommunicationOutbox::query()
                ->whereKey($this->outbox->id)
                ->with(['registration.applicant.user', 'interviewBatch'])
                ->lockForUpdate()
                ->first();

            if ($entry === null) {
                return null;
            }

            if (! in_array($entry->status, [OutboxStatus::PENDING->value, OutboxStatus::FAILED->value], true)) {
                return null;
            }

            if ($entry->attempts >= $this->maxAttempts) {
                return null;
            }

            // Re-check consent immediately before sending; abort if revoked.
            $user = $entry->registration?->applicant?->user;

            if (! $user || ! $user->hasCommunicationConsent(CommunicationConsent::WHATSAPP_COMMUNICATION)) {
                // ponytail: no 'cancelled' status in OutboxStatus; reused 'failed' with a clear reason.
                // retryFailed will keep skipping it (consent re-check aborts again), so no spurious sends.
                $entry->update([
                    'status' => OutboxStatus::FAILED->value,
                    'last_error' => 'consent_revoked',
                    'failed_at' => now(),
                ]);

                return null;
            }

            // Stale schedule guard: if the batch was edited after this entry was created,
            // the stored message body reflects the old schedule. Abort and mark failed.
            $batch = $entry->interviewBatch;
            if ($entry->interview_batch_id !== null) {
                $notifications = app(ScheduleNotificationService::class);
                if ($batch === null || ! $entry->registration || ! $notifications->isCurrentPublishedBatch($entry->registration, $batch)
                    || $entry->schedule_version !== $notifications->scheduleVersion($batch, $entry->registration)) {
                    $entry->update([
                        'status' => OutboxStatus::FAILED->value,
                        'last_error' => 'stale_schedule',
                        'failed_at' => now(),
                    ]);

                    return null;
                }
            }

            $entry->update([
                'status' => OutboxStatus::PROCESSING->value,
                'attempts' => $entry->attempts + 1,
            ]);

            return $entry;
        });
    }

    private function applyResult(CommunicationOutbox $entry, SendMessageResult $result): void
    {
        if ($result->accepted && $result->providerMessageId !== null) {
            $entry->update([
                'status' => OutboxStatus::SENT->value,
                'sent_at' => now(),
                'last_error' => null,
            ]);

            return;
        }

        if ($result->accepted) {
            // Accepted by the provider but no message id: outcome unverifiable.
            $entry->update([
                'status' => OutboxStatus::UNKNOWN->value,
                'last_error' => null,
            ]);

            return;
        }

        $entry->update([
            'status' => OutboxStatus::FAILED->value,
            'failed_at' => now(),
            'last_error' => $result->errorCode ?? $result->status ?? 'send_failed',
        ]);
    }

    private function markFailed(string $message): void
    {
        CommunicationOutbox::query()
            ->whereKey($this->outbox->id)
            ->update([
                'status' => OutboxStatus::FAILED->value,
                'last_error' => $message,
                'failed_at' => now(),
            ]);
    }
}
