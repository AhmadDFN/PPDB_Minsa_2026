<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ChangeRegistrationProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reopen_registration') ?? false;
    }

    public function rules(): array
    {
        return [
            'admission_period_program_id' => ['required', 'integer', 'min:1'],
            'expected_data_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
            'consent_name' => ['required', 'string', 'max:150'],
            'consent_confirmed' => ['required', 'accepted'],
        ];
    }
}
