<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\RegistrationReopenWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpenRegistrationReopenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && RegistrationReopenWindow::authorizedOperator($this->user());
    }

    public function rules(): array
    {
        return [
            'sections' => ['required', 'array', 'min:1', 'max:6'],
            'sections.*' => ['required', 'string', 'distinct', Rule::in(RegistrationReopenWindow::SECTIONS)],
            'reason' => ['required', 'string', 'max:1000'],
            'expires_at' => ['required', 'date', 'after:now'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pembukaan akses wajib diisi.',
            'reason.max' => 'Alasan pembukaan akses maksimal 1000 karakter.',
            'expires_at.required' => 'Waktu kedaluwarsa wajib diisi.',
            'expires_at.date' => 'Waktu kedaluwarsa harus berupa tanggal dan waktu yang valid.',
            'expires_at.after' => 'Waktu kedaluwarsa harus berada di masa depan.',
        ];
    }
}
