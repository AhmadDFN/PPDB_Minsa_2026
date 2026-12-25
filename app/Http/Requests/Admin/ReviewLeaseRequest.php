<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReviewLeaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route-level can:verify_documents; lease ownership rechecked in the service.
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'review_generation' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'review_generation.required' => 'Generasi lease wajib disertakan.',
            'review_generation.integer' => 'Generasi lease tidak valid.',
            'review_generation.min' => 'Generasi lease tidak valid.',
        ];
    }
}
