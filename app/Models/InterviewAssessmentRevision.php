<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterviewAssessmentRevision extends Model
{
    protected $fillable = [
        'interview_session_id', 'actor_id', 'revision', 'data_revision', 'schedule_revision',
        'rubric_version', 'rubric_bounds', 'status', 'values', 'notes', 'total', 'reason',
    ];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'data_revision' => 'integer', 'schedule_revision' => 'integer',
            'rubric_version' => 'integer', 'rubric_bounds' => 'array', 'values' => 'array', 'total' => 'integer'];
    }
}
