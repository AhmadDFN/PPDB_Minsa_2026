<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterviewRubric extends Model
{
    protected $fillable = ['interview_stage_id', 'version', 'bounds'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'bounds' => 'array'];
    }
}
