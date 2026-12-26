<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RegistrationStatus;
use App\Services\Document\DocumentRequirementService;
use Database\Factories\RegistrationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Registration extends Model
{
    /** @use HasFactory<RegistrationFactory> */
    use HasFactory;

    protected $attributes = ['pathway' => 'umum'];

    protected $fillable = [
        'registration_number',
        'queue_sequence',
        'applicant_id',
        'admission_period_id',
        'admission_period_program_id',
        'interview_batch_id',
        'status',
        'submitted_at',
        'verified_at',
        'verified_by',
        'data_revision',
        'family_contact_required',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'queue_sequence' => 'integer',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'data_revision' => 'integer',
            'submitted_data_revision' => 'integer',
            'schedule_revision' => 'integer',
            'common_schedule_revision' => 'integer',
            'common_published_at' => 'datetime',
            'psychology_published_at' => 'datetime',
            'review_returned_at' => 'datetime',
            'family_contact_required' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $registration): void {
            if ($registration->exists && $registration->getRawOriginal('registration_number') !== null
                && $registration->isDirty('registration_number')) {
                throw new \LogicException('Nomor resmi pendaftaran tidak dapat diubah.');
            }
            if ($registration->exists && $registration->getRawOriginal('queue_sequence') !== null
                && $registration->getRawOriginal('registration_number') !== null && $registration->isDirty('queue_sequence')) {
                throw new \LogicException('Urutan resmi pendaftaran tidak dapat diubah.');
            }
            if (! in_array($registration->pathway, ['umum', 'prestasi'], true)
                || ($registration->exists && $registration->isDirty('pathway'))) {
                throw new \LogicException('Jalur pendaftaran tidak dapat diubah.');
            }
            if ($registration->recommendation_source !== null
                && ($registration->pathway !== 'prestasi' || ! in_array($registration->recommendation_source, DocumentRequirementService::RECOMMENDATION_SOURCES, true))) {
                throw new \LogicException('Sumber rekomendasi tidak valid.');
            }
            if ($registration->exists && $registration->getRawOriginal('academic_year_config_revision_id') !== null
                && ($registration->isDirty('academic_year_config_revision_id') || $registration->isDirty('admission_period_id'))) {
                throw new \LogicException('Revisi konfigurasi pendaftaran tidak dapat diganti.');
            }
            if ($registration->exists && $registration->getRawOriginal('family_contact_required')
                && ! $registration->family_contact_required) {
                throw new \LogicException('Kewajiban kontak pendaftaran tidak dapat dinonaktifkan.');
            }
            if ($registration->academic_year_config_revision_id !== null) {
                $registration->boundAnnualRevision();
            }
        });
    }

    /** Internal only: no candidate, current draft, or global fallback. */
    public function boundAnnualRevision(): ?AcademicYearConfigRevision
    {
        if ($this->academic_year_config_revision_id === null) {
            return null;
        }

        $revision = AcademicYearConfigRevision::query()->findOrFail($this->academic_year_config_revision_id);
        $year = AcademicYearConfiguration::query()->findOrFail($revision->academic_year_configuration_id);
        $period = AdmissionPeriod::query()->findOrFail($this->admission_period_id);
        if ($year->academic_year !== $period->academic_year) {
            throw new \LogicException('Tahun konfigurasi tidak sesuai dengan periode pendaftaran.');
        }

        return $revision;
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    /** 'prestasi' is the stored value of what every user sees as Jalur Undangan. */
    public function pathwayLabel(): string
    {
        return $this->pathway === 'prestasi' ? 'Undangan' : 'Umum';
    }

    public function pathwayIsOpen(?AdmissionPeriod $period = null): bool
    {
        $period ??= $this->admissionPeriod;

        return $period !== null && $period->id === $this->admission_period_id
            && $period->isOpenForPathway($this->pathway);
    }

    public function admissionPeriod(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class);
    }

    public function admissionPeriodProgram(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriodProgram::class);
    }

    /**
     * Set only by VerificationQueueService for read-only lists, after it eager loads every
     * relation the readiness checks need. Write paths must keep reading fresh rows.
     */
    public bool $readsPreloadedRelations = false;

    /** @return Collection<int, RegistrationDocument> */
    public function documentRows(): Collection
    {
        return $this->readsPreloadedRelations ? $this->documents : $this->documents()->get();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(RegistrationDocument::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(RegistrationLog::class);
    }

    public function pdfVersions(): HasMany
    {
        return $this->hasMany(RegistrationPdfVersion::class);
    }

    public function submissionSnapshots(): HasMany
    {
        return $this->hasMany(RegistrationSubmissionSnapshot::class);
    }

    public function needsResubmission(): bool
    {
        return $this->isSubmitted() && ! $this->isVerified()
            && ($this->submitted_data_revision === null || $this->submitted_data_revision !== $this->data_revision
                || $this->review_returned_at !== null);
    }

    public function consent(): HasOne
    {
        return $this->hasOne(RegistrationConsent::class);
    }

    public function reopenWindows(): HasMany
    {
        return $this->hasMany(RegistrationReopenWindow::class);
    }

    public function activeReopenWindow(): HasOne
    {
        return $this->hasOne(RegistrationReopenWindow::class)
            ->whereNull('closed_at')
            ->where('expires_at', '>', now());
    }

    public function latestReopenWindow(): HasOne
    {
        return $this->hasOne(RegistrationReopenWindow::class)->latestOfMany();
    }

    public function interviewBatch(): BelongsTo
    {
        return $this->belongsTo(InterviewBatch::class, 'interview_batch_id');
    }

    public function psychologyBatch(): BelongsTo
    {
        return $this->belongsTo(InterviewBatch::class, 'psychology_batch_id');
    }

    public function verifiedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function interviewSessions(): HasMany
    {
        return $this->hasMany(InterviewSession::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Check if all effective required documents for this registration's
     * period/program are APPROVED. Delegates to DocumentRequirementService so the
     * NISN exclusion and program scoping match every other gate.
     *
     * Used by the interview flow to hold interviews when documents are pending,
     * in revision, or rejected — not just REVISION_REQUIRED, since a revised
     * document returns to PENDING and must be re-approved before interview.
     */
    public function hasAllRequiredDocumentsApproved(): bool
    {
        return app(DocumentRequirementService::class)->hasAllRequiredApproved($this);
    }

    public function isDraft(): bool
    {
        return $this->status === RegistrationStatus::DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === RegistrationStatus::SUBMITTED;
    }

    /**
     * Scope only submitted registrations (counted in public stats).
     */
    public function scopeSubmitted(Builder $query): Builder
    {
        return $query->where('registrations.status', RegistrationStatus::SUBMITTED->value);
    }

    /**
     * Scope draft registrations (never counted in public stats).
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('registrations.status', RegistrationStatus::DRAFT->value);
    }

    /**
     * Increment the data revision counter and save.
     */
    public function incrementRevision(): void
    {
        $this->increment('data_revision');
    }
}
