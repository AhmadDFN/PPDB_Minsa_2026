<?php

declare(strict_types=1);

namespace App\Http\Requests\Interview;

use App\Support\ScannedRegistrationNumber;
use Illuminate\Foundation\Http\FormRequest;

class LookupApplicantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->getRoleNames()->all() === ['interviewer'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['identifier' => ScannedRegistrationNumber::normalize($this->input('identifier'))]);
    }

    public function rules(): array
    {
        return [
            'assignment_id' => ['required', 'integer', 'min:1'],
            'identifier' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'assignment_id.required' => 'Pilih penugasan wawancara.',
            'assignment_id.integer' => 'Penugasan tidak valid.',
            'identifier.required' => 'Nomor pendaftaran wajib diisi.',
            'identifier.string' => 'Format nomor pendaftaran tidak valid.',
            'identifier.max' => 'Panjang nomor pendaftaran maksimal 255 karakter.',
        ];
    }
}
