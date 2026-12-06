<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationOutbox extends Model
{
    use HasFactory;

    protected $table = 'communication_outbox';

    protected $fillable = [
        'interview_batch_id',
        'registration_id',
        'recipient_phone',
        'message_body',
        'idempotency_key',
        'notification_type',
        'schedule_version',
        'status',
        'attempts',
        'last_error',
        'sent_at',
        'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function interviewBatch(): BelongsTo
    {
        return $this->belongsTo(InterviewBatch::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
