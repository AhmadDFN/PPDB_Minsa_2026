<?php

declare(strict_types=1);

namespace App\Actions\Authentication;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\AdmissionPeriodStatus;
use App\Enums\Gender;
use App\Enums\OtpPurpose;
use App\Enums\RegistrationStatus;
use App\Exceptions\OtpPhoneLimitException;
use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\CommunicationConsent;
use App\Models\PrestasiInvitation;
use App\Models\Registration;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Authentication\OtpService;
use App\Services\Authentication\PrestasiInvitationService;
use App\Support\NikManager;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class RegisterApplicantAction
{
    public function __construct(
        protected OtpService $otpService,
        protected PrestasiInvitationService $invitationService = new PrestasiInvitationService,
    ) {}

    /**
     * Atomically register a new applicant user or recover a pending registration.
     * OTP dispatch happens AFTER the transaction commits (Sprint 1 #8) so that the
     * token expiry is measured from actual delivery time and no OTP work runs while
     * database row locks are held.
     *
     * @param  array{nik: string, full_name: string, phone: string, consent?: mixed, gender?: string|Gender|null, birth_place?: string|null, birth_date?: string|null}  $data
     * @return array{user: User, applicant: Applicant, plain_otp: string, is_recovery: bool, otp_dispatched: bool, otp_delivery_uncertain: bool, otp_wait_minutes: ?int, otp_error: ?string, registration_number: ?string}
     *
     * @throws InvalidArgumentException
     * @throws OtpPhoneLimitException
     */
    public function execute(array $data): array
    {
        $normalizedNik = NikManager::normalize($data['nik']);
        $nikHash = NikManager::hash($normalizedNik);
        $encryptedNik = NikManager::encrypt($normalizedNik);
        $normalizedPhone = PhoneNumber::canonical($data['phone']);
        $whatsappConsentGranted = ($data['whatsapp_consent'] ?? null) === '1'
            || ($data['whatsapp_consent'] ?? null) === 1
            || ($data['whatsapp_consent'] ?? null) === true;

        if ($whatsappConsentGranted) {
            $this->otpService->ensurePhoneAvailable($normalizedPhone);
        }

        $result = DB::transaction(function () use ($data, $nikHash, $encryptedNik, $normalizedPhone, $whatsappConsentGranted) {
            $activePeriod = AdmissionPeriod::query()
                ->where('status', AdmissionPeriodStatus::ACTIVE)
                ->where('is_active', true)
                ->lockForUpdate()->first();

            /** @var User|null $existingUser */
            $existingUser = User::where('nik_lookup_hash', $nikHash)
                ->lockForUpdate()
                ->first();

            // Sprint 1 #2: no period auto-creation or fallback. Registration is gated
            // on an explicitly activated admission period.
            if ($activePeriod === null) {
                throw new InvalidArgumentException('Periode pendaftaran belum dibuka. Silakan menunggu informasi resmi dari panitia '.SystemSetting::getShortName().'.');
            }

            // P06A: resolve optional Prestasi invitation (never infer pathway
            // from any other field). A supplied code is strict: no fallback to
            // the public Umum window and no partial acceptance.
            $rawCode = trim((string) ($data['invitation_code'] ?? ''));
            $peekedInvitation = null;
            $isPrestasi = false;

            if ($rawCode !== '') {
                $peekedInvitation = $this->invitationService->peekActiveForPeriod($rawCode, $activePeriod, $nikHash);

                if ($peekedInvitation === null) {
                    throw new InvalidArgumentException(PrestasiInvitationService::GENERIC_REJECTION);
                }

                $isPrestasi = true;
            }

            if ($existingUser) {
                // Rule C: Active account is strictly rejected
                if ($existingUser->account_status === AccountStatus::ACTIVE) {
                    throw new InvalidArgumentException('NIK ini sudah memiliki akun aktif. Silakan masuk menggunakan NIK dan kata sandi yang telah dibuat.');
                }

                // Rule D: Status other than PENDING_ACTIVATION (e.g. SUSPENDED) cannot be recovered
                if ($existingUser->account_status !== AccountStatus::PENDING_ACTIVATION) {
                    throw new InvalidArgumentException('Akun dengan NIK ini berstatus ditangguhkan atau tidak dapat dipulihkan. Silakan hubungi panitia '.SystemSetting::getShortName().' MIN 1 Kota Madiun.');
                }

                /** @var Applicant|null $applicant */
                $applicant = $existingUser->applicant()
                    ->lockForUpdate()
                    ->first();

                if (! $applicant) {
                    throw new InvalidArgumentException('Profil pendaftar untuk NIK ini tidak ditemukan. Silakan hubungi panitia '.SystemSetting::getShortName().'.');
                }

                // Rule B.3: Verify identity matches initial registration
                if (! $this->verifyIdentityMatches($applicant, $data)) {
                    throw new InvalidArgumentException('Data nama lengkap tidak sesuai dengan data awal yang didaftarkan untuk NIK ini.');
                }

                // Sprint 1 #1: Recovery must only target the stored WhatsApp number.
                // Phone changes require verified PTSP assistance
                // (POST /admin/applicants/{applicant}/change-phone).
                if (! PhoneNumber::same($normalizedPhone, $existingUser->phone)) {
                    throw new InvalidArgumentException('Nomor WhatsApp tidak sesuai dengan nomor terdaftar. Pergantian nomor hanya dapat dilakukan melalui verifikasi di loket PTSP pada hari kerja pukul 07.00 - 15.00 WIB.');
                }

                // Ensure registration number is preserved and exists
                $regNumber = null;
                $registration = Registration::query()
                    ->where('applicant_id', $applicant->id)
                    ->where('admission_period_id', $activePeriod->id)
                    ->lockForUpdate()->first();

                if (! $registration) {
                    if ($applicant->registrations()->where('pathway', 'prestasi')->exists()
                        || (! $isPrestasi && ! $activePeriod->isOpenForPathway('umum'))) {
                        throw new InvalidArgumentException(PrestasiInvitationService::GENERIC_REJECTION);
                    }
                    $registration = new Registration([
                        'applicant_id' => $applicant->id,
                        'admission_period_id' => $activePeriod->id,
                        'registration_number' => $regNumber,
                        'status' => RegistrationStatus::DRAFT,
                        'data_revision' => 1,
                        'family_contact_required' => true,
                    ]);
                    if ($isPrestasi) {
                        $registration->forceFill(['pathway' => 'prestasi']);
                    }
                    $registration->save();
                } else {
                    $regNumber = $registration->registration_number;
                }

                // P06A: private recovery must never switch pathway or reserve a
                // second token. A code is only accepted for an existing Prestasi
                // registration; without a code the reservation is left untouched.
                if ($isPrestasi) {
                    if ($registration->pathway !== 'prestasi') {
                        throw new InvalidArgumentException(PrestasiInvitationService::GENERIC_REJECTION);
                    }

                    $this->reserveInvitation($peekedInvitation, $registration, $nikHash, $activePeriod);
                } elseif ($registration->pathway === 'prestasi') {
                    try {
                        $this->invitationService->reservedForRegistration($registration, $nikHash, $activePeriod);
                    } catch (RuntimeException) {
                        throw new InvalidArgumentException(PrestasiInvitationService::GENERIC_REJECTION);
                    }
                }

                // Record or update initial consent
                $registration->consent()->updateOrCreate(
                    ['registration_id' => $registration->id],
                    [
                        'statement_text' => config('ppdb.registration.consent_statement', 'Saya selaku orang tua/wali menyatakan bahwa seluruh data yang diisikan adalah benar dan dapat dipertanggungjawabkan.'),
                        'consent_version' => config('ppdb.registration.consent_version', 'v1.0'),
                        'accepted_by_name' => trim($data['full_name']),
                        'is_agreed' => true,
                        'agreed_at' => now(),
                        'ip_address' => request()?->ip() ?? '127.0.0.1',
                        'user_agent' => request()?->userAgent() ?? 'Registration Form',
                    ]
                );

                $this->recordWhatsappConsent($existingUser, $registration, $whatsappConsentGranted);

                if ($whatsappConsentGranted) {
                    $this->otpService->invalidatePrevious($existingUser, OtpPurpose::ACTIVATION->value);
                }

                return [
                    'user' => $existingUser,
                    'applicant' => $applicant,
                    'is_recovery' => true,
                    'registration_number' => $regNumber,
                ];
            }

            // Rule A: New Registration
            // P06A: public registration requires an open Umum window. Prestasi
            // requires a validated invitation already peeked above; the strict
            // re-check happens under lock after the registration row exists.
            if (! $isPrestasi && ! $activePeriod->isOpenForPathway('umum')) {
                $state = $activePeriod->start_date->isFuture() ? 'belum dibuka' : 'sudah ditutup';

                throw new InvalidArgumentException('Periode pendaftaran jalur Umum '.$state.'. Silakan menunggu informasi resmi dari panitia '.SystemSetting::getShortName().'.');
            }

            /** @var User $user */
            $user = User::create([
                'name' => trim($data['full_name']),
                'nik_lookup_hash' => $nikHash,
                'nik_encrypted' => $encryptedNik,
                'phone' => $normalizedPhone,
                'account_type' => AccountType::APPLICANT,
                'account_status' => AccountStatus::PENDING_ACTIVATION,
                'password' => Hash::make(Str::random(40)),
                'must_change_password' => false,
            ]);

            $gender = isset($data['gender'])
                ? ($data['gender'] instanceof Gender ? $data['gender']->value : $data['gender'])
                : null;

            /** @var Applicant $applicant */
            $applicant = Applicant::create([
                'user_id' => $user->id,
                'full_name' => trim($data['full_name']),
                'gender' => $gender,
                'birth_place' => isset($data['birth_place']) ? trim((string) $data['birth_place']) : null,
                'birth_date' => $data['birth_date'] ?? null,
            ]);

            $registration = new Registration([
                'applicant_id' => $applicant->id,
                'admission_period_id' => $activePeriod->id,
                'registration_number' => null,
                'status' => RegistrationStatus::DRAFT,
                'data_revision' => 1,
                'family_contact_required' => true,
            ]);
            if ($isPrestasi) {
                $registration->forceFill(['pathway' => 'prestasi']);
            }
            $registration->save();

            if ($isPrestasi) {
                $this->reserveInvitation($peekedInvitation, $registration, $nikHash, $activePeriod);
            }

            // Record initial consent
            $registration->consent()->create([
                'statement_text' => config('ppdb.registration.consent_statement', 'Saya selaku orang tua/wali menyatakan bahwa seluruh data yang diisikan adalah benar dan dapat dipertanggungjawabkan.'),
                'consent_version' => config('ppdb.registration.consent_version', 'v1.0'),
                'accepted_by_name' => trim($data['full_name']),
                'is_agreed' => true,
                'agreed_at' => now(),
                'ip_address' => request()?->ip() ?? '127.0.0.1',
                'user_agent' => request()?->userAgent() ?? 'Registration Form',
            ]);

            $this->recordWhatsappConsent($user, $registration, $whatsappConsentGranted);

            return [
                'user' => $user,
                'applicant' => $applicant,
                'is_recovery' => false,
                'registration_number' => null,
            ];
        });

        // Sprint 1 #8: dispatch OTP after the transaction commits.
        $otpDispatched = false;
        $otpDeliveryUncertain = false;
        $otpWaitMinutes = null;
        $otpError = null;
        $plainOtp = '';

        if ($whatsappConsentGranted) {
            try {
                $otpData = $this->otpService->sendActivationOrWait($result['user']);
                $plainOtp = $otpData['plain_otp'];
                $otpWaitMinutes = $otpData['wait_minutes'];
                $otpDispatched = $otpWaitMinutes === null;
                $otpDeliveryUncertain = $otpData['delivery_uncertain'];
            } catch (RuntimeException $exception) {
                $otpError = $exception->getMessage();
            }
        }

        return [
            'user' => $result['user'],
            'applicant' => $result['applicant'],
            'plain_otp' => $plainOtp,
            'is_recovery' => $result['is_recovery'],
            'otp_dispatched' => $otpDispatched,
            'otp_delivery_uncertain' => $otpDeliveryUncertain,
            'otp_wait_minutes' => $otpWaitMinutes,
            'otp_error' => $otpError,
            'registration_number' => $result['registration_number'],
        ];
    }

    /**
     * Reserve under lock; convert service rejections to InvalidArgumentException
     * so the registration transaction rolls back atomically (P06A).
     */
    private function reserveInvitation(
        ?PrestasiInvitation $invitation,
        Registration $registration,
        string $nikHash,
        AdmissionPeriod $period,
    ): void {
        if ($invitation === null) {
            throw new InvalidArgumentException(PrestasiInvitationService::GENERIC_REJECTION);
        }

        try {
            $this->invitationService->reserveForRegistration($invitation, $registration, $nikHash, $period);
        } catch (RuntimeException) {
            throw new InvalidArgumentException(PrestasiInvitationService::GENERIC_REJECTION);
        }
    }

    private function recordWhatsappConsent(User $user, Registration $registration, bool $isGranted): void
    {
        CommunicationConsent::create([
            'user_id' => $user->id,
            'registration_id' => $registration->id,
            'purpose' => CommunicationConsent::WHATSAPP_COMMUNICATION,
            'consent_version' => (string) config('ppdb.whatsapp_consent.version', 'v1.0'),
            'statement_text' => (string) config(
                'ppdb.whatsapp_consent.statement',
                'Saya menyetujui penggunaan nomor ini untuk menerima kode OTP, kata sandi sementara, dan informasi layanan PPDBM melalui WhatsApp.'
            ),
            'is_granted' => $isGranted,
            'decided_at' => now(),
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Check if submitted identity matches the applicant record on pending recovery.
     *
     * @param  array<string, mixed>  $data
     */
    private function verifyIdentityMatches(Applicant $applicant, array $data): bool
    {
        $normalize = fn (string $value): string => mb_strtoupper(preg_replace('/\s+/', ' ', trim($value)));

        $submittedName = $normalize((string) $data['full_name']);
        $existingName = $normalize((string) $applicant->full_name);

        if ($submittedName !== $existingName) {
            return false;
        }

        // If gender was optionally provided and existing has gender
        if (! empty($data['gender']) && ! empty($applicant->gender)) {
            $submittedGender = is_object($data['gender']) ? $data['gender']->value : (string) $data['gender'];
            $existingGender = is_object($applicant->gender) ? $applicant->gender->value : (string) $applicant->gender;
            if ($submittedGender !== $existingGender) {
                return false;
            }
        }

        // If birth place was optionally provided and existing has birth place
        if (! empty($data['birth_place']) && ! empty($applicant->birth_place)) {
            if ($normalize((string) $data['birth_place']) !== $normalize((string) $applicant->birth_place)) {
                return false;
            }
        }

        // If birth date was optionally provided and existing has birth date
        if (! empty($data['birth_date']) && ! empty($applicant->birth_date)) {
            $submittedBirthDate = $data['birth_date'] instanceof \DateTimeInterface
                ? $data['birth_date']->format('Y-m-d')
                : (string) $data['birth_date'];

            $existingBirthDate = $applicant->birth_date instanceof \DateTimeInterface
                ? $applicant->birth_date->format('Y-m-d')
                : (string) $applicant->birth_date;

            if ($submittedBirthDate !== $existingBirthDate) {
                return false;
            }
        }

        return true;
    }
}
