<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationConsent extends Model
{
    public const WHATSAPP_COMMUNICATION = 'WHATSAPP_COMMUNICATION';

    protected $fillable = [
        'user_id',
        'registration_id',
        'purpose',
        'consent_version',
        'statement_text',
        'is_granted',
        'decided_at',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'is_granted' => 'boolean',
            'decided_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
