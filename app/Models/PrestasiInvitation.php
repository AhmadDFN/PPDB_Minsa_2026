<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Private Prestasi invitation. The plaintext code is never stored; only a
 * SHA-256 lookup hash and a Crypt-encrypted copy for authorized reveal.
 */
class PrestasiInvitation extends Model
{
    public const STATUS_ISSUED = 'issued';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_CONSUMED = 'consumed';

    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'batch_id',
        'admission_period_id',
        'token_hash',
        'code_encrypted',
        'nik_hash',
        'registration_id',
        'status',
        'expires_at',
        'reserved_at',
        'consumed_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
        'code_encrypted',
        'nik_hash',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'reserved_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PrestasiInvitationBatch::class, 'batch_id');
    }

    /** Unused codes that were revoked or ran out of time give their place back. */
    public function scopeCountedInQuota(Builder $query): Builder
    {
        return $query->where(fn (Builder $counted) => $counted
            ->where('status', self::STATUS_CONSUMED)
            ->orWhere(fn (Builder $open) => $open
                ->whereIn('status', [self::STATUS_ISSUED, self::STATUS_RESERVED])
                ->where('expires_at', '>', now())));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === self::STATUS_CONSUMED => 'Sudah dipakai',
            $this->status === self::STATUS_REVOKED => 'Dicabut',
            $this->expires_at === null || $this->expires_at->isPast() => 'Kedaluwarsa',
            $this->status === self::STATUS_RESERVED => 'Menunggu aktivasi akun',
            default => 'Belum dipakai',
        };
    }

    public function isUsable(): bool
    {
        return $this->status === self::STATUS_ISSUED
            && $this->revoked_at === null
            && $this->consumed_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
