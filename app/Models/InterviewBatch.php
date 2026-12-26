<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InterviewBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'admission_period_id',
        'batch_number',
        'title',
        'interview_date',
        'start_time',
        'end_time',
        'quota',
        'sequence_start',
        'sequence_end',
        'is_active',
        'schedule_kind',
        'reserved_slots',
    ];

    protected function casts(): array
    {
        return [
            // Without a format, JSON carries the UTC instant, which is the previous day in WIB.
            'interview_date' => 'date:Y-m-d',
            'quota' => 'integer',
            'sequence_start' => 'integer',
            'sequence_end' => 'integer',
            'is_active' => 'boolean',
            'reserved_slots' => 'integer',
        ];
    }

    public function admissionPeriod(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function psychologyRegistrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'psychology_batch_id');
    }

    /** Registrations placed in this batch, whichever stage it serves. */
    public function scheduledRegistrations(): HasMany
    {
        return $this->schedule_kind === 'psychology' ? $this->psychologyRegistrations() : $this->registrations();
    }

    public function hasEnded(): bool
    {
        return $this->interview_date->copy()->setTimeFromTimeString((string) $this->end_time)->lte(now());
    }

    public function assignedCount(): int
    {
        return (int) $this->registrations()->count() + (int) $this->psychologyRegistrations()->count();
    }
}
