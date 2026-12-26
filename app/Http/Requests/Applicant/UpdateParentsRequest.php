<?php

declare(strict_types=1);

namespace App\Http\Requests\Applicant;

use App\Support\AdministrativeRegionRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateParentsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $applicant = $this->user()?->applicant;
        if (! $applicant) {
            return;
        }

        $stored = [];
        foreach (['father', 'mother', 'guardian'] as $prefix) {
            $record = $applicant->{$prefix};
            if (! $record) {
                continue;
            }

            foreach (['name', 'nik', 'birth_place', 'birth_date', 'education', 'occupation', 'monthly_income', 'phone', 'residence', 'address_line', 'rt', 'rw', 'province', 'city', 'kecamatan', 'kelurahan', 'postal_code', 'residence_status', 'province_code', 'city_code', 'district_code', 'village_code'] as $field) {
                $stored[$prefix.'_'.$field] = $field === 'birth_date'
                    ? $record->birth_date?->format('Y-m-d')
                    : $record->{$field};
            }
            $stored[$prefix.'_status_label'] = $record->status_label
                ?? ($record->is_alive ? 'Masih Hidup' : 'Sudah Meninggal');
        }

        $this->merge(array_filter(array_diff_key($stored, $this->all()), static fn (mixed $value): bool => $value !== null));
    }

    public function authorize(): bool
    {
        return $this->user() && $this->user()->isApplicant();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $occupations = [
            'Tidak bekerja', 'Pensiunan', 'PNS', 'TNI/POLRI', 'Guru/Dosen', 'Wiraswasta',
            'Pegawai Swasta', 'Pengacara/Jaksa/Hakim/Notaris', 'Seniman/Pelukis/Artis',
            'Dokter/Bidan/Perawat', 'Pilot/Pramugara', 'Buruh(Tani/Pabrik,Bangunan)', 'Politikus', 'Lainnya',
        ];
        $education = ['SD/Sederajat', 'SMP/Sederajat', 'SMA/Sederajat', 'D1', 'D2', 'D3', 'D4/S1', 'S2', 'S3', 'Tidak Bersekolah', 'Lainnya'];
        $income = ['dibawah 800.000', '800.001 - 1.200.000', '1.200.001 - 1.800.000', '1.800.001 - 2.500.000', '2.500.001 - 3.500.000', '3.500.001 - 4.800.000', '4.800.001 - 6.500.000', '6.500.001 - 10.000.000', '10.000.001 - 20.000.000', 'diatas 20.000.001'];
        $statusValues = ['Masih Hidup', 'Sudah Meninggal', 'Tidak di ketahui'];
        $residenceStatuses = ['Rumah Orangtua', 'Rumah Saudara/Kerabat', 'Rumah Dinas', 'Rumah Sewa/Kontrak', 'Lainnya'];
        $fieldRules = [
            'name' => ['string', 'max:255'],
            'nik' => ['string', 'regex:/^\d{16}$/'],
            'birth_place' => ['string', 'max:100'],
            'birth_date' => ['date', 'before:today'],
            'education' => ['string', Rule::in($education)],
            'occupation' => ['string', Rule::in($occupations)],
            'monthly_income' => ['string', Rule::in($income)],
            'phone' => ['string', 'max:25'],
            'residence' => ['string', 'max:255'],
            'address_line' => ['string', 'max:500'],
            'rt' => ['string', 'max:5'],
            'rw' => ['string', 'max:5'],
            'province' => ['string', 'max:100'],
            'city' => ['string', 'max:100'],
            'kecamatan' => ['string', 'max:100'],
            'kelurahan' => ['string', 'max:100'],
            'postal_code' => ['string', 'digits:5'],
            'residence_status' => ['string', Rule::in($residenceStatuses)],
        ];

        $rules = [
            'has_guardian' => ['nullable', 'boolean'],
            'responsibility' => ['sometimes', 'nullable', 'string', Rule::in(['ayah', 'ibu', 'ayah_dan_ibu', 'wali'])],
            'primary_contact' => ['sometimes', 'nullable', 'string', Rule::in(['ayah', 'ibu', 'wali'])],
            'alternative_contact' => ['sometimes', 'nullable', 'string', Rule::in(['ayah', 'ibu', 'wali'])],
        ];

        foreach (['father', 'mother'] as $prefix) {
            $statusField = $prefix.'_status_label';
            $rules[$statusField] = ['required', 'string', Rule::in($statusValues)];

            foreach ($fieldRules as $field => $validationRules) {
                $requiredWhenAlive = $field !== 'phone';
                $rules[$prefix.'_'.$field] = [
                    ...($requiredWhenAlive ? ['required_if:'.$statusField.',Masih Hidup'] : []),
                    'nullable',
                    ...$validationRules,
                ];
            }
        }

        $guardianEnabled = $this->input('has_guardian') === '1' || $this->input('has_guardian') === 1 || $this->input('has_guardian') === true;
        $guardianIsAlive = $this->input('guardian_status_label') === 'Masih Hidup';
        $rules['guardian_status_label'] = [
            'exclude_unless:has_guardian,1',
            'required',
            'string',
            Rule::in($statusValues),
        ];

        foreach ($fieldRules as $field => $validationRules) {
            $requiredWhenAlive = $field !== 'phone' && $guardianEnabled && $guardianIsAlive;
            $rules['guardian_'.$field] = [
                'exclude_unless:has_guardian,1',
                ...($requiredWhenAlive ? ['required'] : ['nullable']),
                ...$validationRules,
            ];
        }

        return array_merge(
            $rules,
            AdministrativeRegionRules::for($this, 'father_'),
            AdministrativeRegionRules::for($this, 'mother_'),
            array_map(
                static fn (array $regionRules): array => ['exclude_unless:has_guardian,1', ...$regionRules],
                AdministrativeRegionRules::for($this, 'guardian_'),
            ),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required_if' => 'Kolom :attribute wajib diisi sesuai status yang dipilih.',
            'father_status_label.required' => 'Status ayah wajib dipilih.',
            'mother_status_label.required' => 'Status ibu wajib dipilih.',
            'father_name.required_if' => 'Nama ayah wajib diisi jika diketahui.',
            'father_nik.required_if' => 'NIK ayah wajib diisi jika status ayah masih hidup.',
            'father_nik.regex' => 'NIK ayah harus terdiri dari 16 digit angka.',
            'mother_name.required_if' => 'Nama ibu wajib diisi jika diketahui.',
            'mother_nik.required_if' => 'NIK ibu wajib diisi jika status ibu masih hidup.',
            'mother_nik.regex' => 'NIK ibu harus terdiri dari 16 digit angka.',
            'guardian_status_label.required' => 'Status wali wajib dipilih jika data wali diisi.',
            'guardian_name.required' => 'Nama wali wajib diisi jika status wali masih hidup.',
            'guardian_nik.regex' => 'NIK wali harus terdiri dari 16 digit angka.',
        ];
    }
}
