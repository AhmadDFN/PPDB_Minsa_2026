<?php

declare(strict_types=1);

namespace App\Actions\Applicant;

use App\Enums\GuardianRelationship;
use App\Models\AdministrativeRegion;
use App\Models\Applicant;
use App\Models\ApplicantGuardian;
use App\Models\Registration;
use App\Services\Applicant\FamilyContactService;
use App\Support\NikManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveApplicantParentsAction
{
    /**
     * Atomically save or update both parents and the optional guardian.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Applicant $applicant, array $data, ?Registration $registration = null): void
    {
        $regionCodes = [];
        foreach (['father', 'mother', 'guardian'] as $prefix) {
            foreach (['province', 'city', 'district', 'village'] as $level) {
                $regionCodes[$prefix.'_'.$level.'_code'] = $data[$prefix.'_'.$level.'_code'] ?? null;
            }
        }

        $regionNames = AdministrativeRegion::query()
            ->whereIn('code', array_filter($regionCodes))
            ->pluck('name', 'code');

        DB::transaction(function () use ($applicant, $data, $regionNames, $registration): void {
            $applicant = Applicant::query()->lockForUpdate()->findOrFail($applicant->id);
            foreach ([
                'father' => GuardianRelationship::FATHER,
                'mother' => GuardianRelationship::MOTHER,
            ] as $prefix => $relationship) {
                ApplicantGuardian::updateOrCreate(
                    [
                        'applicant_id' => $applicant->id,
                        'relationship_type' => $relationship->value,
                    ],
                    $this->attributesFor($data, $prefix, $regionNames),
                );
            }

            if (! empty($data['has_guardian'])) {
                ApplicantGuardian::updateOrCreate(
                    [
                        'applicant_id' => $applicant->id,
                        'relationship_type' => GuardianRelationship::GUARDIAN->value,
                    ],
                    $this->attributesFor($data, 'guardian', $regionNames),
                );
            } else {
                ApplicantGuardian::query()
                    ->where('applicant_id', $applicant->id)
                    ->where('relationship_type', GuardianRelationship::GUARDIAN->value)
                    ->delete();
            }

            foreach (['responsibility', 'primary_contact', 'alternative_contact'] as $field) {
                if (array_key_exists($field, $data)) {
                    $applicant->{$field} = $this->nullableString($data, $field);
                }
            }

            $applicant->load(['father', 'mother', 'guardian']);
            $required = $registration?->isSubmitted() && $registration->family_contact_required;
            $errors = app(FamilyContactService::class)->errors($applicant, (bool) $required);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $applicant->save();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, bool|string|null>
     */
    private function attributesFor(array $data, string $prefix, Collection $regionNames): array
    {
        $status = $data[$prefix.'_status_label'];
        $nik = $this->nullableString($data, $prefix.'_nik');
        $provinceCode = $this->nullableString($data, $prefix.'_province_code');
        $cityCode = $this->nullableString($data, $prefix.'_city_code');
        $districtCode = $this->nullableString($data, $prefix.'_district_code');
        $villageCode = $this->nullableString($data, $prefix.'_village_code');

        return [
            'name' => $this->nullableString($data, $prefix.'_name'),
            'nik' => null,
            'nik_encrypted' => $nik === null ? null : Crypt::encryptString(NikManager::normalize($nik)),
            'nik_lookup_hash' => $nik === null ? null : NikManager::hash($nik),
            'birth_place' => $this->nullableString($data, $prefix.'_birth_place'),
            'birth_date' => $this->nullableString($data, $prefix.'_birth_date'),
            'status_label' => $status,
            'is_alive' => $status === 'Masih Hidup',
            'education' => $this->nullableString($data, $prefix.'_education'),
            'occupation' => $this->nullableString($data, $prefix.'_occupation'),
            'monthly_income' => $this->nullableString($data, $prefix.'_monthly_income'),
            'phone' => $this->nullableString($data, $prefix.'_phone'),
            'residence' => $this->nullableString($data, $prefix.'_residence'),
            'address_line' => $this->nullableString($data, $prefix.'_address_line'),
            'rt' => $this->nullableString($data, $prefix.'_rt'),
            'rw' => $this->nullableString($data, $prefix.'_rw'),
            'province' => $regionNames->get($provinceCode) ?? $this->nullableString($data, $prefix.'_province'),
            'province_code' => $provinceCode,
            'city' => $regionNames->get($cityCode) ?? $this->nullableString($data, $prefix.'_city'),
            'city_code' => $cityCode,
            'kecamatan' => $regionNames->get($districtCode) ?? $this->nullableString($data, $prefix.'_kecamatan'),
            'district_code' => $districtCode,
            'kelurahan' => $regionNames->get($villageCode) ?? $this->nullableString($data, $prefix.'_kelurahan'),
            'village_code' => $villageCode,
            'postal_code' => $this->nullableString($data, $prefix.'_postal_code'),
            'residence_status' => $this->nullableString($data, $prefix.'_residence_status'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
