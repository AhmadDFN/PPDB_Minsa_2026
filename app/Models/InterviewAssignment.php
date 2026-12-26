<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewAssignment extends Model
{
    protected $fillable = [
        'user_id', 'interview_stage_id', 'interview_batch_id', 'can_import', 'is_active',
    ];

    protected function casts(): array
    {
        return ['can_import' => 'boolean', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(InterviewStage::class, 'interview_stage_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InterviewBatch::class, 'interview_batch_id');
    }
}
