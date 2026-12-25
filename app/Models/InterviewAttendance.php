<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterviewAttendance extends Model
{
    protected $fillable = [
        'registration_id', 'interview_batch_id', 'data_revision', 'schedule_revision',
        'checked_in_by', 'checked_in_at', 'physical', 'physical_checked_by', 'physical_checked_at', 'revision',
    ];

    protected function casts(): array
    {
        return ['data_revision' => 'integer', 'schedule_revision' => 'integer', 'revision' => 'integer',
            'checked_in_at' => 'datetime', 'physical_checked_at' => 'datetime'];
    }
}
