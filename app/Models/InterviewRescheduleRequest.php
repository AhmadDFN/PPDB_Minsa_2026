<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewRescheduleRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'registration_id',
        'kind',
        'target_batch_id',
        'old_batch_id',
        'expected_schedule_revision',
        'status',
        'reason',
        'requested_by',
        'decided_by',
        'decided_at',
        'decision_reason',
    ];

    protected function casts(): array
    {
        return [
            'expected_schedule_revision' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function targetBatch(): BelongsTo
    {
        return $this->belongsTo(InterviewBatch::class, 'target_batch_id');
    }

    public function oldBatch(): BelongsTo
    {
        return $this->belongsTo(InterviewBatch::class, 'old_batch_id');
    }
}
