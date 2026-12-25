<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Models\AdmissionPeriod;
use App\Models\Applicant;
use App\Models\Registration;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SectionDraftService
{
    public const SECTIONS = ['biodata', 'address', 'parents', 'education'];

    /** @return list<string> */
    public function fields(string $section): array
    {
        $address = ['address_line', 'rt', 'rw', 'kelurahan', 'kecamatan', 'city', 'province', 'postal_code', 'province_code', 'city_code', 'district_code', 'village_code'];

        return match ($section) {
            'biodata' => ['full_name', 'gender', 'birth_place', 'birth_date', 'height_cm', 'weight_kg', 'nisn', 'nisn_unavailable', 'family_card_number', 'family_status', 'religion', 'child_order', 'siblings_count', 'hobby', 'hobby_other', 'aspiration', 'aspiration_other', 'residence_status', 'travel_time', 'transportation', 'social_assistance_number'],
            'address' => [...$address, 'latitude', 'longitude'],
            'parents' => ['has_guardian', 'responsibility', 'primary_contact', 'alternative_contact', ...array_merge(...array_map(
                fn (string $prefix): array => array_map(fn (string $field): string => $prefix.'_'.$field, [...$address, 'name', 'nik', 'birth_place', 'birth_date', 'status_label', 'education', 'occupation', 'monthly_income', 'phone', 'residence', 'residence_status']),
                ['father', 'mother', 'guardian'],
            ))],
            'education' => ['education_level', 'school_name', 'npsn', 'city', 'nisn_unavailable'],
            default => abort(404),
        };
    }

    /** Reject unknown names, nested structures, and oversized unvalidated draft input. */
    public function validateFields(string $section, array $fields): array
    {
        $allowed = $this->fields($section);
        if ($fields === [] || count($fields) > count($allowed)) {
            throw ValidationException::withMessages(['fields' => 'Isian draf tidak valid.']);
        }
        foreach ($fields as $key => $value) {
            if (! in_array($key, $allowed, true) || (! is_string($value) && $value !== null) || (is_string($value) && (strlen($value) > 2000 || ! mb_check_encoding($value, 'UTF-8')))) {
                throw ValidationException::withMessages(['fields' => 'Isian draf tidak valid.']);
            }
        }
        if (strlen(json_encode($fields, JSON_THROW_ON_ERROR)) > 32768) {
            throw ValidationException::withMessages(['fields' => 'Isian draf terlalu besar.']);
        }

        return $fields;
    }

    public function withOpenDraft(User $user, int $registrationId, Closure $operation): mixed
    {
        $owner = $user->applicant()->firstOrFail();
        $candidate = $owner->registrations()->findOrFail($registrationId);
        abort_unless(app(RegistrationEditService::class)->registrationForApplicant($owner)?->id === $candidate->id, 409, 'Draf bukan pendaftaran aktif.');

        return DB::transaction(function () use ($owner, $candidate, $operation) {
            $period = AdmissionPeriod::query()->lockForUpdate()->findOrFail($candidate->admission_period_id);
            $registration = Registration::query()->where('applicant_id', $owner->id)->lockForUpdate()->findOrFail($candidate->id);
            abort_unless($registration->admission_period_id === $period->id && $registration->isDraft() && $registration->pathwayIsOpen($period), 409, 'Draf pendaftaran tidak lagi dapat diedit.');
            Applicant::query()->lockForUpdate()->findOrFail($owner->id);

            return $operation($registration);
        });
    }

    private function row(Registration $registration, string $section): ?object
    {
        return DB::table('registration_section_drafts')->where('registration_id', $registration->id)->where('section', $section)->lockForUpdate()->first();
    }

    public function read(Registration $registration, string $section): array
    {
        $allowed = $this->fields($section);
        $row = $this->row($registration, $section);

        return [
            'registration_id' => $registration->id,
            'data_revision' => (int) $registration->data_revision,
            'section_revision' => (int) ($row->section_revision ?? 0),
            'base_revision' => (int) ($row->base_revision ?? $registration->data_revision),
            'pending' => $row?->payload !== null,
            'fields' => $row?->payload === null ? null : json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR),
            'allowed_fields' => $allowed,
        ];
    }

    public function change(Registration $registration, string $section, int $dataRevision, int $sectionRevision, ?array $fields): array
    {
        $row = $this->row($registration, $section);
        abort_unless($dataRevision === (int) $registration->data_revision && $sectionRevision === (int) ($row->section_revision ?? 0), 409, 'Versi draf telah berubah. Muat ulang halaman.');
        $this->write($registration, $section, $row, $fields);

        return $this->read($registration, $section);
    }

    private function write(Registration $registration, string $section, ?object $row, ?array $fields): void
    {
        $values = [
            'section_revision' => (int) ($row->section_revision ?? 0) + 1,
            'base_revision' => (int) $registration->data_revision,
            'payload' => $fields === null ? null : Crypt::encryptString(json_encode($fields, JSON_THROW_ON_ERROR)),
            'updated_at' => now(),
        ];
        if ($row) {
            DB::table('registration_section_drafts')->where('id', $row->id)->update($values);
        } else {
            DB::table('registration_section_drafts')->insert([...$values, 'registration_id' => $registration->id, 'section' => $section, 'created_at' => now()]);
        }
    }

    /** Under RegistrationEditService locks. No-token legacy saves may not erase pending drafts. */
    public function beforeManual(?Registration $registration, string $section, array $versions): void
    {
        $row = $registration ? $this->row($registration, $section) : null;
        $hasToken = array_filter($versions, fn ($value) => $value !== null) !== [];
        if ($hasToken) {
            $valid = $registration?->isDraft() && collect($versions)->every(fn ($value) => is_scalar($value) && preg_match('/\A[0-9]+\z/', (string) $value))
                && (int) $versions['registration_id'] === $registration->id
                && (int) $versions['data_revision'] === (int) $registration->data_revision
                && (int) $versions['section_revision'] === (int) ($row->section_revision ?? 0);
            if (! $valid) {
                throw ValidationException::withMessages(['registration' => 'Versi formulir berubah. Muat ulang dan tinjau draf sebelum menyimpan.']);
            }
        } elseif ($row?->payload !== null) {
            throw ValidationException::withMessages(['registration' => 'Ada draf otomatis. Pulihkan atau buang draf sebelum menyimpan.']);
        }
    }

    public function afterManual(?Registration $registration, string $section): void
    {
        if ($registration?->isDraft()) {
            $this->write($registration, $section, $this->row($registration, $section), null);
        }
    }

    /** First section with an unsaved automatic draft, in form order. */
    public function pendingSection(Registration $registration): ?string
    {
        $pending = DB::table('registration_section_drafts')
            ->where('registration_id', $registration->id)
            ->whereNotNull('payload')
            ->pluck('section');

        return collect(self::SECTIONS)->first(fn (string $section): bool => $pending->contains($section));
    }

    public function pending(Registration $registration): bool
    {
        return DB::table('registration_section_drafts')->where('registration_id', $registration->id)->whereNotNull('payload')->exists();
    }
}
