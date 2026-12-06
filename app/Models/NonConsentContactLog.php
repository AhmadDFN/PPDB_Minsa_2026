<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NonConsentContactLog extends Model
{
    use HasFactory;

    protected $table = 'non_consent_contact_logs';

    protected $fillable = [
        'interview_batch_id',
        'registration_id',
        'applicant_name',
        'phone',
        'status',
        'note',
        'contacted_by',
        'contacted_at',
    ];

    protected function casts(): array
    {
        return [
            'contacted_at' => 'datetime',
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

    public function contactedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }
}
