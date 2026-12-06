<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class ApplicantPhoneChangeLog extends Model
{
    protected $fillable = [
        'applicant_id',
        'changed_by',
        'new_phone',
        'new_phone_encrypted',
        'new_phone_masked',
        'reason',
        'identity_verified',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'identity_verified' => 'boolean',
            'changed_at' => 'datetime',
        ];
    }

    protected function newPhone(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->new_phone_encrypted
                ? Crypt::decryptString($this->new_phone_encrypted)
                : null,
            set: fn (string $value): array => [
                'new_phone_encrypted' => Crypt::encryptString($value),
                'new_phone_masked' => substr($value, 0, 4).str_repeat('*', max(0, strlen($value) - 7)).substr($value, -3),
            ],
        );
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
