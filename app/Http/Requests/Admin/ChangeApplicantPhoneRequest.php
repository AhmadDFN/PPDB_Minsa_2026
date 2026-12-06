<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ChangeApplicantPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('verify_applicant_identity') === true;
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^(\+62|62|0)8[0-9]{8,12}$/'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'identity_verified' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Nomor telepon baru wajib diisi.',
            'phone.regex' => 'Format nomor telepon baru tidak valid.',
            'reason.required' => 'Alasan perubahan nomor wajib diisi.',
            'reason.min' => 'Alasan perubahan nomor minimal 10 karakter.',
            'identity_verified.required' => 'Pemeriksaan identitas wajib dikonfirmasi.',
            'identity_verified.accepted' => 'Pemeriksaan identitas wajib dikonfirmasi.',
        ];
    }
}
