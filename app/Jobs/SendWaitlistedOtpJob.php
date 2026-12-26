<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\OtpWaitlistEntry;
use App\Services\Authentication\OtpService;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class SendWaitlistedOtpJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $entryId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(OtpService::WAITLIST_MINUTES);
    }

    public function handle(OtpService $otpService): void
    {
        $retryAfter = $otpService->sendWaitlisted($this->entryId);

        if ($retryAfter !== null) {
            $this->release($retryAfter);
        }
    }

    public function failed(?Throwable $exception): void
    {
        OtpWaitlistEntry::query()->whereKey($this->entryId)->delete();
    }
}
