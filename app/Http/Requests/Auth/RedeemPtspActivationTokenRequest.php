<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RedeemPtspActivationTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // AUTH-15: guardian can choose auto-generated or custom password.
            'password_choice' => ['required', 'in:auto,custom'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
            // AUTH-14: the token travels in the POST body, never the URL.
            'token' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'manual_code' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * Require at least one delivery credential (link token or manual code).
     * Require password fields only when the guardian chooses a custom password.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->filled('token') && ! $this->filled('manual_code')) {
                $validator->errors()->add('manual_code', 'Token atau kode aktivasi manual wajib diisi.');
            }

            if ($this->input('password_choice') === 'custom') {
                if (! $this->filled('password')) {
                    $validator->errors()->add('password', 'Kata sandi baru wajib diisi.');
                }
                if (! $this->filled('password_confirmation')) {
                    $validator->errors()->add('password_confirmation', 'Konfirmasi kata sandi wajib diisi.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'password_choice.required' => 'Pilih jenis kata sandi.',
            'password_choice.in' => 'Pilihan kata sandi tidak valid.',
            'password.min' => 'Kata sandi baru minimal 12 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'token.regex' => 'Format token aktivasi tidak valid.',
        ];
    }
}
