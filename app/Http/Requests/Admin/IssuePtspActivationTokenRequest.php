<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class IssuePtspActivationTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('verify_applicant_identity') === true;
    }

    public function rules(): array
    {
        return [
            'identity_verified' => ['required', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'identity_verified.required' => 'Pemeriksaan identitas wajib dikonfirmasi.',
            'identity_verified.accepted' => 'Pemeriksaan identitas wajib dikonfirmasi.',
        ];
    }
}
