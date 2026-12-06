<?php

declare(strict_types=1);

namespace App\Enums;

enum OtpPurpose: string
{
    case ACTIVATION = 'activation';
    case PASSWORD_RESET = 'password_reset';
    case PHONE_CHANGE_OLD = 'phone_change_old';
    case PHONE_CHANGE_NEW = 'phone_change_new';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVATION => 'Aktivasi Akun Baru',
            self::PASSWORD_RESET => 'Pemulihan Kata Sandi',
            self::PHONE_CHANGE_OLD => 'Verifikasi Nomor Lama',
            self::PHONE_CHANGE_NEW => 'Verifikasi Nomor Baru',
        };
    }
}
