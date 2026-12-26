<?php

declare(strict_types=1);

namespace App\Actions\Authentication;

use App\Enums\OtpPurpose;
use App\Models\Applicant;
use App\Models\ApplicantPhoneChangeLog;
use App\Models\User;
use App\Services\Authentication\OtpService;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChangeApplicantPhoneAction
{
    public function __construct(private readonly OtpService $otpService) {}

    public function execute(Applicant $applicant, User $actor, string $phone, string $reason, bool $identityVerified): Applicant
    {
        if (! $actor->can('verify_applicant_identity')) {
            throw new AuthorizationException('Anda tidak berwenang mengubah nomor pendaftar.');
        }

        if (! $identityVerified) {
            throw new InvalidArgumentException('Pemeriksaan identitas wajib dikonfirmasi.');
        }

        $normalizedPhone = PhoneNumber::canonical($phone);

        return DB::transaction(function () use ($applicant, $actor, $normalizedPhone, $reason): Applicant {
            $lockedApplicant = Applicant::query()->lockForUpdate()->findOrFail($applicant->id);
            $user = User::query()->lockForUpdate()->findOrFail($lockedApplicant->user_id);

            if (PhoneNumber::same($user->phone, $normalizedPhone)) {
                throw new InvalidArgumentException('Nomor telepon baru sama dengan nomor yang tersimpan.');
            }

            $user->update([
                'phone' => $normalizedPhone,
                'phone_verified_at' => null,
            ]);

            foreach ([OtpPurpose::ACTIVATION, OtpPurpose::PASSWORD_RESET, OtpPurpose::PHONE_CHANGE_OLD, OtpPurpose::PHONE_CHANGE_NEW] as $purpose) {
                $this->otpService->invalidatePrevious($user, $purpose->value);
            }

            ApplicantPhoneChangeLog::create([
                'applicant_id' => $lockedApplicant->id,
                'changed_by' => $actor->id,
                'new_phone' => $normalizedPhone,
                'reason' => trim($reason),
                'identity_verified' => true,
                'changed_at' => now(),
            ]);

            return $lockedApplicant->refresh();
        });
    }
}
