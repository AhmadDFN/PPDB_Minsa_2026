<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

class InvitationRegisterRequest extends ApplicantRegisterRequest
{
    /** Only the format is checked here; expiry, revocation and ownership are checked under lock. */
    public function rules(): array
    {
        return parent::rules() + [
            'invitation_code' => ['required', 'string', 'regex:/^[A-Fa-f0-9\s-]{32,40}$/'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'invitation_code.required' => 'Kode undangan wajib diisi. Pindai kembali kode QR pada undangan Anda.',
            'invitation_code.regex' => 'Kode undangan terdiri atas 32 huruf dan angka. Periksa kembali atau pindai kode QR.',
        ];
    }
}
