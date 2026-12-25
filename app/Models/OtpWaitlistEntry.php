<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An activation OTP request waiting for capacity. Never holds an OTP code. */
class OtpWaitlistEntry extends Model
{
    protected $fillable = ['user_id', 'phone', 'failures', 'claimed_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'failures' => 'integer',
            'claimed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public static function notice(int $minutes): string
    {
        return "Pengiriman OTP sedang penuh. Anda sudah masuk daftar tunggu dan kode akan dikirim otomatis ke WhatsApp, perkiraan {$minutes} menit. Anda tidak perlu mendaftar ulang.";
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
