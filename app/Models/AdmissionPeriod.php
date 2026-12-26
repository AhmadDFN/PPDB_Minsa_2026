<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdmissionPeriodStatus;
use Carbon\Carbon;
use Database\Factories\AdmissionPeriodFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmissionPeriod extends Model
{
    /** @use HasFactory<AdmissionPeriodFactory> */
    use HasFactory;

    protected $hidden = ['prestasi_start_date', 'prestasi_end_date'];

    protected $fillable = [
        'name',
        'academic_year',
        'start_date',
        'end_date',
        'age_reference_date',
        'status',
        'is_active',
        'description',
        'schedule_publication_mode',
        'schedule_publish_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'prestasi_start_date' => 'datetime',
            'prestasi_end_date' => 'datetime',
            'age_reference_date' => 'date',
            'status' => AdmissionPeriodStatus::class,
            'is_active' => 'boolean',
            'schedule_publish_at' => 'datetime',
        ];
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function periodPrograms(): HasMany
    {
        return $this->hasMany(AdmissionPeriodProgram::class);
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'admission_period_programs')
            ->withPivot(['id', 'is_active', 'notes'])
            ->withTimestamps();
    }

    public function documentRequirements(): HasMany
    {
        return $this->hasMany(DocumentRequirement::class);
    }

    public function interviewBatches(): HasMany
    {
        return $this->hasMany(InterviewBatch::class);
    }

    /** Tahap yang sudah ada tidak diubah agar hasil suntingan operator tetap tersimpan. */
    public function ensureInterviewStages(): void
    {
        foreach ([1 => ['BTA', 'ALL', false], 2 => ['Calistung', 'ALL', false], 3 => ['Psikologi', 'UNGGULAN', true]] as $order => [$title, $scope, $confidential]) {
            $this->interviewStages()->firstOrCreate(['stage_order' => $order], [
                'code' => 'STAGE_'.$order, 'title' => $title, 'program_scope' => $scope,
                'required_role' => 'interviewer_stage_'.$order, 'is_confidential' => $confidential, 'is_active' => true,
            ]);
        }
    }

    public function interviewStages(): HasMany
    {
        return $this->hasMany(InterviewStage::class)->orderBy('stage_order');
    }

    /**
     * Scope for currently active admission period.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('status', AdmissionPeriodStatus::ACTIVE->value);
    }

    /**
     * Check if registration is currently open in wall-clock time.
     */
    public function isOpen(): bool
    {
        if (! $this->is_active || $this->status !== AdmissionPeriodStatus::ACTIVE) {
            return false;
        }

        $now = Carbon::now();

        return $now->between($this->start_date, $this->end_date);
    }

    /** Why public registration is unavailable, or null while it is open. Never mentions the private Prestasi window. */
    public function publicRegistrationNotice(): ?string
    {
        if ($this->isOpen()) {
            return null;
        }

        if (! $this->start_date->isFuture()) {
            return 'Pendaftaran sudah ditutup';
        }

        $opensAtMidnight = $this->start_date->format('H:i') === '00:00';

        return 'Pendaftaran dibuka '.$this->start_date->translatedFormat('d F Y')
            .($opensAtMidnight ? '' : ' pukul '.$this->start_date->format('H.i').' WIB');
    }

    /** Public calendar remains isOpen(). Private dates are never public countdown input. */
    public function isOpenForPathway(string $pathway): bool
    {
        if ($pathway === 'umum') {
            return $this->isOpen();
        }
        if ($pathway !== 'prestasi' || ! $this->is_active || $this->status !== AdmissionPeriodStatus::ACTIVE) {
            return false;
        }

        $start = $this->prestasi_start_date;
        $end = $this->prestasi_end_date;

        // Owner decision, 26 Dec 2026: the two windows may overlap.
        return $start !== null && $end !== null && $start->lt($end)
            && Carbon::now()->between($start, $end);
    }
}
