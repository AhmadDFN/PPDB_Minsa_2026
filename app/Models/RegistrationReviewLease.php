<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationReviewLease extends Model
{
    protected $fillable = ['registration_id', 'owner_user_id', 'generation', 'acquired_at', 'heartbeat_at', 'expires_at'];

    protected $casts = [
        'generation' => 'integer',
        'acquired_at' => 'datetime',
        'heartbeat_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function isActive(): bool
    {
        return $this->owner_user_id !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
