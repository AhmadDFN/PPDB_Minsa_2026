<?php

declare(strict_types=1);

namespace App\Services\Authentication;

use App\Contracts\OtpDeliveryInterface;
use App\Enums\AccountStatus;
use App\Enums\OtpPurpose;
use App\Exceptions\OtpCapacityException;
use App\Exceptions\OtpDailyLimitException;
use App\Exceptions\OtpDeliveryUncertainException;
use App\Exceptions\OtpPhoneLimitException;
use App\Jobs\SendWaitlistedOtpJob;
use App\Models\CommunicationConsent;
use App\Models\OtpWaitlistEntry;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserOtpToken;
use App\Services\Communication\CommunicationCapacityService;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use RuntimeException;

class OtpService
{
    public const WAITLIST_MINUTES = 60;

    private const PHONE_MAX_PER_HOUR = 3;

    private const WAITLIST_MAX_FAILURES = 3;

    public function __construct(
        protected OtpDeliveryInterface $delivery
    ) {}

    /**
     * Compute HMAC-SHA256 hash using the dedicated OTP secret key.
     * Binds user ID, purpose, plain OTP, and phone to prevent cross-context token reuse.
     *
     * @throws RuntimeException
     */
    public static function computeHash(int|string $userId, string $purpose, string $plainOtp, string $phone): string
    {
        $key = config('ppdb.otp.hmac_key');
        if (empty($key) || ! is_string($key)) {
            throw new RuntimeException('Kunci rahasia OTP_HMAC_KEY belum dikonfigurasi pada sistem.');
        }

        $appKey = config('app.key');
        if (! empty($appKey) && $key === $appKey) {
            throw new RuntimeException('OTP_HMAC_KEY tidak boleh sama dengan APP_KEY.');
        }

        $nikKey = config('ppdb.nik_hmac_key');
        if (! empty($nikKey) && $key === $nikKey) {
            throw new RuntimeException('OTP_HMAC_KEY tidak boleh sama dengan NIK_HMAC_KEY.');
        }

        $normalizedPhone = preg_replace('/\D/', '', $phone);
        $context = "{$userId}|{$purpose}|{$plainOtp}|{$normalizedPhone}";

        return hash_hmac('sha256', $context, $key);
    }

    /**
     * Generate and dispatch a fresh 6-digit OTP token for the specified user and purpose.
     *
     * Sprint 1 #8: the token row is persisted ONLY after a successful dispatch so that
     * expiry is measured from actual delivery time, and no orphan undelivered tokens remain.
     * A global cross-sender rate limiter guards the shared WhatsApp channel capacity.
     *
     * @return array{token: UserOtpToken, plain_otp: string, delivery_uncertain: bool}
     *
     * @throws RuntimeException
     */
    public function generateAndSend(User $user, OtpPurpose|string $purpose, ?string $phone = null): array
    {
        $targetPhone = $phone ?? $user->phone;
        if (empty($targetPhone)) {
            throw new InvalidArgumentException('Nomor telepon tujuan pengiriman OTP tidak boleh kosong.');
        }

        $this->claimPhone($targetPhone);

        try {
            return $this->dispatchOtp($user, $purpose, $targetPhone);
        } catch (RuntimeException $exception) {
            $this->releasePhone($targetPhone);

            throw $exception;
        }
    }

    /**
     * Send an activation OTP, or join the waitlist when capacity is full.
     *
     * @return array{plain_otp: string, delivery_uncertain: bool, wait_minutes: ?int}
     *
     * @throws RuntimeException
     */
    public function sendActivationOrWait(User $user): array
    {
        // Drop expired entries and claims abandoned by a worker that died mid-send.
        OtpWaitlistEntry::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query
                ->where('expires_at', '<=', now())
                ->orWhere('claimed_at', '<=', now()->subMinutes(5)))
            ->delete();

        $waiting = OtpWaitlistEntry::query()->where('user_id', $user->id)->first();
        if ($waiting !== null) {
            return $this->waitlisted($waiting, 0);
        }

        try {
            return [...$this->generateAndSend($user, OtpPurpose::ACTIVATION), 'wait_minutes' => null];
        } catch (OtpCapacityException $exception) {
            // The sync driver cannot retry later, so never promise an automatic send there.
            if (config('queue.connections.'.config('queue.default').'.driver') === 'sync'
                || ! $user->hasCommunicationConsent(CommunicationConsent::WHATSAPP_COMMUNICATION)) {
                throw $exception;
            }

            $this->claimPhone((string) $user->phone);
            $entry = OtpWaitlistEntry::query()->createOrFirst(['user_id' => $user->id], [
                'phone' => $user->phone,
                'expires_at' => now()->addMinutes(self::WAITLIST_MINUTES),
            ]);

            if ($entry->wasRecentlyCreated) {
                SendWaitlistedOtpJob::dispatch($entry->id)->delay($exception->waitSeconds);
            } else {
                $this->releasePhone((string) $user->phone);
            }

            return $this->waitlisted($entry, $exception->waitSeconds);
        }
    }

    /**
     * Send one waitlisted OTP. Returns seconds until the next try, or null when finished.
     */
    public function sendWaitlisted(int $entryId): ?int
    {
        // Atomic claim: a duplicated job can never send a second message.
        $claimed = OtpWaitlistEntry::query()->whereKey($entryId)->whereNull('claimed_at')->update(['claimed_at' => now()]);
        $entry = $claimed === 1 ? OtpWaitlistEntry::query()->with('user')->find($entryId) : null;
        if ($entry === null) {
            return null;
        }

        $user = $entry->user;
        if ($entry->expires_at->isPast()
            || $user === null
            || $user->account_status !== AccountStatus::PENDING_ACTIVATION
            || ! PhoneNumber::same($user->phone, $entry->phone)
            || ! $user->hasCommunicationConsent(CommunicationConsent::WHATSAPP_COMMUNICATION)) {
            $entry->delete();

            return null;
        }

        try {
            $this->dispatchOtp($user, OtpPurpose::ACTIVATION, $entry->phone);
        } catch (OtpCapacityException $exception) {
            $entry->update(['claimed_at' => null]);

            return max(1, $exception->waitSeconds);
        } catch (RuntimeException $exception) {
            if (! $exception instanceof OtpDailyLimitException && $entry->failures + 1 < self::WAITLIST_MAX_FAILURES) {
                $entry->update(['claimed_at' => null, 'failures' => $entry->failures + 1]);

                return 60;
            }

            $this->releasePhone($entry->phone);
        }

        $entry->delete();

        return null;
    }

    /**
     * @throws OtpPhoneLimitException
     */
    public function ensurePhoneAvailable(string $phone): void
    {
        $key = $this->phoneKey($phone);
        if (RateLimiter::tooManyAttempts($key, self::PHONE_MAX_PER_HOUR)) {
            throw new OtpPhoneLimitException(RateLimiter::availableIn($key));
        }
    }

    private function claimPhone(string $phone): void
    {
        $this->ensurePhoneAvailable($phone);

        // hit() is atomic; the count check closes the race between parallel requests.
        if (RateLimiter::hit($this->phoneKey($phone), 3600) > self::PHONE_MAX_PER_HOUR) {
            $this->releasePhone($phone);

            throw new OtpPhoneLimitException(RateLimiter::availableIn($this->phoneKey($phone)));
        }
    }

    private function releasePhone(string $phone): void
    {
        RateLimiter::decrement($this->phoneKey($phone), 3600);
    }

    private function phoneKey(string $phone): string
    {
        return 'otp-phone:'.hash_hmac('sha256', PhoneNumber::canonical($phone), (string) config('app.key'));
    }

    /**
     * @return array{plain_otp: string, delivery_uncertain: bool, wait_minutes: int}
     */
    private function waitlisted(OtpWaitlistEntry $entry, int $waitSeconds): array
    {
        $ahead = OtpWaitlistEntry::query()->where('id', '<', $entry->id)->where('expires_at', '>', now())->count();
        $windowMax = max(1, (int) config('ppdb.otp.global_max_per_window', 10));
        $windowSeconds = max(1, (int) config('ppdb.otp.global_decay_seconds', 5));
        $perMinute = max(1, min(
            intdiv($windowMax * 60, $windowSeconds),
            app(CommunicationCapacityService::class)->limits()['total'],
        ));

        // One extra minute covers the cron worker, which starts once per minute.
        return [
            'plain_otp' => '',
            'delivery_uncertain' => false,
            'wait_minutes' => (int) ceil($waitSeconds / 60) + intdiv($ahead, $perMinute) + 1,
        ];
    }

    /**
     * @return array{token: UserOtpToken, plain_otp: string, delivery_uncertain: bool}
     */
    private function dispatchOtp(User $user, OtpPurpose|string $purpose, string $targetPhone): array
    {
        $purposeValue = $purpose instanceof OtpPurpose ? $purpose->value : $purpose;

        // Global cross-sender limiter: 10 messages per 5 seconds (configurable).
        $globalMax = max(1, (int) config('ppdb.otp.global_max_per_window', 10));
        $globalDecay = max(1, (int) config('ppdb.otp.global_decay_seconds', 5));
        if (RateLimiter::tooManyAttempts('otp-send:global', $globalMax)) {
            throw new OtpCapacityException(RateLimiter::availableIn('otp-send:global'));
        }

        // Invalidate previous unconsumed tokens for this user and purpose
        $this->invalidatePrevious($user, $purposeValue);

        // Generate cryptographically secure 6-digit OTP code
        $length = (int) config('ppdb.otp.length', 6);
        $min = (int) ('1'.str_repeat('0', $length - 1));
        $max = (int) str_repeat('9', $length);
        $plainOtp = (string) random_int($min, $max);

        // Compute HMAC hash
        $otpHash = self::computeHash($user->id, $purposeValue, $plainOtp, $targetPhone);

        $maxAttempts = (int) config('ppdb.otp.max_attempts', 5);

        // Dispatch FIRST. The token row is written only when the delivery channel accepts
        // the message, so the expiry window starts at actual dispatch time.
        $deliveryUncertain = false;
        try {
            $dispatched = $this->delivery->send($targetPhone, $plainOtp, $purposeValue, $user);
        } catch (OtpDeliveryUncertainException) {
            $dispatched = false;
            $deliveryUncertain = true;
        }

        if (! $dispatched && ! $deliveryUncertain) {
            throw new RuntimeException('Kode OTP belum dapat dikirim. Silakan coba kembali beberapa saat lagi atau hubungi panitia '.SystemSetting::getShortName().'.');
        }

        RateLimiter::hit('otp-send:global', $globalDecay);

        $expiryMinutes = (int) config('ppdb.otp.expiry_minutes', 10);

        $token = UserOtpToken::create([
            'user_id' => $user->id,
            'phone' => $targetPhone,
            'purpose' => $purposeValue,
            'otp_hash' => $otpHash,
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'expires_at' => Carbon::now()->addMinutes($expiryMinutes),
            'verified_at' => null,
        ]);

        return [
            'token' => $token,
            'plain_otp' => $plainOtp,
            'delivery_uncertain' => $deliveryUncertain,
        ];
    }

    /**
     * Invalidate all unverified tokens for a user and purpose.
     */
    public function invalidatePrevious(User $user, string $purpose): void
    {
        UserOtpToken::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->update([
                'expires_at' => Carbon::now()->subMinute(),
            ]);
    }

    /**
     * Verify submitted OTP using database locking to prevent concurrent reuse.
     *
     * @return array{success: bool, message: string, token: ?UserOtpToken}
     */
    public function verify(User $user, OtpPurpose|string $purpose, string $plainOtp): array
    {
        $purposeValue = $purpose instanceof OtpPurpose ? $purpose->value : $purpose;

        return DB::transaction(function () use ($user, $purposeValue, $plainOtp) {
            /** @var UserOtpToken|null $token */
            $token = UserOtpToken::where('user_id', $user->id)
                ->where('purpose', $purposeValue)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $token) {
                return [
                    'success' => false,
                    'message' => 'Kode OTP tidak ditemukan atau belum pernah diminta.',
                    'token' => null,
                ];
            }

            if ($token->isVerified()) {
                return [
                    'success' => false,
                    'message' => 'Kode OTP ini sudah digunakan sebelumnya. Silakan minta kode baru.',
                    'token' => $token,
                ];
            }

            if ($token->isExpired()) {
                return [
                    'success' => false,
                    'message' => 'Kode OTP telah kedaluwarsa. Silakan minta kode verifikasi baru.',
                    'token' => $token,
                ];
            }

            if ($token->isExhausted()) {
                return [
                    'success' => false,
                    'message' => 'Batas maksimal percobaan OTP telah terlampaui. Silakan minta kode baru.',
                    'token' => $token,
                ];
            }

            // Increment attempt count
            $token->increment('attempts');

            $expectedHash = self::computeHash($user->id, $purposeValue, $plainOtp, $token->phone);

            if (! hash_equals($token->otp_hash, $expectedHash)) {
                $remaining = max(0, $token->max_attempts - $token->attempts);
                $message = $remaining > 0
                    ? "Kode OTP tidak cocok. Sisa percobaan: {$remaining} kali."
                    : 'Batas maksimal percobaan OTP telah habis. Silakan kirim ulang kode baru.';

                return [
                    'success' => false,
                    'message' => $message,
                    'token' => $token,
                ];
            }

            // OTP verified successfully
            $token->update([
                'verified_at' => Carbon::now(),
            ]);

            return [
                'success' => true,
                'message' => 'Kode OTP berhasil diverifikasi.',
                'token' => $token,
            ];
        });
    }

    /**
     * Check if sending OTP is rate limited.
     */
    public function isSendRateLimited(string $identifier, int $maxAttempts = 3, int $decaySeconds = 300): bool
    {
        return RateLimiter::tooManyAttempts("otp-send:{$identifier}", $maxAttempts);
    }

    /**
     * Hit the send OTP rate limiter.
     */
    public function hitSendRateLimiter(string $identifier, int $decaySeconds = 300): void
    {
        RateLimiter::hit("otp-send:{$identifier}", $decaySeconds);
    }

    /**
     * Seconds until send rate limit resets.
     */
    public function sendRateLimitAvailableIn(string $identifier): int
    {
        return RateLimiter::availableIn("otp-send:{$identifier}");
    }
}
