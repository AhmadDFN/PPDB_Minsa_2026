<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrestasiInvitationBatch extends Model
{
    protected $fillable = [
        'admission_period_id',
        'issuer_source',
        'issuer_name',
        'token_count',
        'created_by',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'token_count' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    public function admissionPeriod(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(PrestasiInvitation::class, 'batch_id');
    }
}
