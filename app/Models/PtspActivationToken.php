<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PtspActivationToken extends Model
{
    protected $fillable = [
        'user_id',
        'issued_by',
        'token_hash',
        'manual_code_hash',
        'expires_at',
        'consumed_at',
        'identity_verified_at',
    ];

    protected $hidden = ['token_hash', 'manual_code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'identity_verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
