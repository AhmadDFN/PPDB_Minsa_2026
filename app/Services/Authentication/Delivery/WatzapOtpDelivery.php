<?php

declare(strict_types=1);

namespace App\Services\Authentication\Delivery;

use App\Contracts\OtpDeliveryInterface;
use App\Data\Communication\SendMessageResult;
use App\Enums\OtpPurpose;
use App\Exceptions\OtpCapacityException;
use App\Exceptions\OtpDailyLimitException;
use App\Exceptions\OtpDeliveryUncertainException;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Communication\CommunicationCapacityService;
use App\Services\Communication\CommunicationChannelService;
use App\Services\Communication\CommunicationMessageTemplateService;
use Illuminate\Support\Facades\Log;

/**
 * WatZap Legacy OTP delivery.
 *
 * Credentials live only in the Communication Center database channel
 * (encrypted); there is deliberately no env-only fallback. OTP and temporary
 * password sends always claim the priority budget (bulk headroom is reserved).
 */
class WatzapOtpDelivery implements OtpDeliveryInterface
{
    public function __construct(
        private readonly CommunicationChannelService $channels,
    ) {}

    public function send(string $phone, string $otp, string $purpose, User $user): bool
    {
        return $this->dispatch($phone, $this->buildMessage($otp, $purpose, $user), $user, [
            'purpose' => $purpose,
        ]);
    }

    public function sendTemporaryPassword(
        string $phone,
        string $temporaryPassword,
        User $user,
        string $registrationNumber,
        bool $isResend = false
    ): bool {
        return $this->dispatch($phone, $this->buildTemporaryPasswordMessage(
            $temporaryPassword,
            $registrationNumber,
            $user->getMaskedNik(),
            $isResend
        ), $user, [
            'purpose' => 'temporary_password',
            'is_resend' => $isResend,
        ]);
    }

    private function dispatch(string $phone, string $message, User $user, array $context): bool
    {
        $normalizedPhone = FonnteOtpDelivery::normalizePhone($phone);

        if (! FonnteOtpDelivery::isValidIndonesianPhone($normalizedPhone)) {
            Log::warning('WatZap OTP delivery rejected: invalid phone number format.', [
                'user_id' => $user->id,
                'phone_masked' => FonnteOtpDelivery::maskPhone($phone),
            ]);

            return false;
        }

        if (! $this->channels->databaseModeEnabled()) {
            Log::error('WatZap OTP delivery failed: database provider mode is not enabled.', [
                'user_id' => $user->id,
            ]);

            return false;
        }

        $result = $this->channels->sendMessage($normalizedPhone, $message, priority: true, expectedProvider: 'watzap');

        return $this->interpret($result, $user, $context, $normalizedPhone);
    }

    private function interpret(SendMessageResult $result, User $user, array $context, string $phone): bool
    {
        if ($result->accepted) {
            Log::info('WatZap OTP message accepted by provider.', [
                'user_id' => $user->id,
                'phone_masked' => FonnteOtpDelivery::maskPhone($phone),
            ]);

            return true;
        }

        if ($result->status === 'ambiguous') {
            // Outcome genuinely unknown; surface as uncertain so the OTP row is
            // not persisted on a maybe-delivered code (matches existing policy).
            throw new OtpDeliveryUncertainException('Status pengiriman OTP belum dapat dipastikan.');
        }

        Log::warning('WatZap OTP delivery rejected by provider.', [
            'user_id' => $user->id,
            'error_code' => $result->errorCode,
        ]);

        if ($context['purpose'] !== 'temporary_password') {
            if ($result->errorCode === 'rate_limited') {
                throw new OtpCapacityException(60);
            }

            if ($result->errorCode === CommunicationCapacityService::REASON_DAILY_EXHAUSTED) {
                throw new OtpDailyLimitException;
            }
        }

        return false;
    }

    private function buildMessage(string $otp, string $purpose, ?User $user = null): string
    {
        $brandName = SystemSetting::getInstitutionName();

        if ($purpose === OtpPurpose::PASSWORD_RESET->value || $purpose === 'password_reset') {
            return app(CommunicationMessageTemplateService::class)->render(
                CommunicationMessageTemplateService::OTP_PASSWORD_RESET,
                [
                    'institution_name' => $brandName,
                    'otp' => $otp,
                    'otp_validity_minutes' => (string) config('ppdb.otp.expiry_minutes', 10),
                ]
            );
        }

        $regNumber = '—';
        $maskedNik = '—';
        $applicantName = 'Calon Siswa';

        if ($user) {
            $maskedNik = $user->getMaskedNik();
            $applicant = $user->applicant;

            if ($applicant) {
                $applicantName = $applicant->full_name ?: $user->name;
                $registration = $applicant->registrations()->latest()->first();

                if ($registration && $registration->registration_number) {
                    $regNumber = $registration->registration_number;
                }
            }
        }

        return app(CommunicationMessageTemplateService::class)->render(
            CommunicationMessageTemplateService::OTP_ACTIVATION,
            [
                'institution_name' => $brandName,
                'applicant_name' => $applicantName,
                'otp' => $otp,
                'registration_number' => $regNumber,
                'masked_nik' => $maskedNik,
                'otp_validity_minutes' => (string) config('ppdb.otp.expiry_minutes', 10),
            ]
        );
    }

    private function buildTemporaryPasswordMessage(
        string $temporaryPassword,
        string $registrationNumber,
        ?string $nik = null,
        bool $isResend = false
    ): string {
        return app(CommunicationMessageTemplateService::class)->render(
            $isResend
                ? CommunicationMessageTemplateService::TEMPORARY_PASSWORD_RESEND
                : CommunicationMessageTemplateService::TEMPORARY_PASSWORD,
            [
                'institution_name' => SystemSetting::getInstitutionName(),
                'registration_number' => $registrationNumber,
                'masked_nik' => $nik ?: '—',
                'temporary_password' => $temporaryPassword,
            ]
        );
    }
}
