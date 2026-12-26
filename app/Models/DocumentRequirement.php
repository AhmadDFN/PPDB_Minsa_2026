<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Document\DocumentRequirementService;
use App\Services\Document\DocumentUploadService;
use Database\Factories\DocumentRequirementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentRequirement extends Model
{
    /** @use HasFactory<DocumentRequirementFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $requirement): void {
            $isRecommendation = strtoupper(trim((string) $requirement->code)) === DocumentRequirementService::RECOMMENDATION_CODE;
            if ($requirement->exists && strtoupper(trim((string) $requirement->getRawOriginal('code'))) === DocumentRequirementService::RECOMMENDATION_CODE
                && ($requirement->isDirty('code') || $requirement->isDirty('admission_period_id'))) {
                throw ValidationException::withMessages(['code' => 'Persyaratan rekomendasi Jalur Undangan tidak dapat dipindahkan atau diganti kodenya.']);
            }
            if ($isRecommendation) {
                if ($requirement->exists && $requirement->isDirty('code')) {
                    throw ValidationException::withMessages(['code' => 'Buat persyaratan rekomendasi baru; jangan ubah jenis dokumen yang ada.']);
                }
                if ($requirement->program_id !== null || ! $requirement->is_required) {
                    throw ValidationException::withMessages(['code' => 'Surat rekomendasi Jalur Undangan wajib dan berlaku untuk semua program.']);
                }
                $duplicate = self::query()->where('admission_period_id', $requirement->admission_period_id)
                    ->whereRaw('UPPER(TRIM(code)) = ?', [DocumentRequirementService::RECOMMENDATION_CODE]);
                if ($requirement->exists) {
                    $duplicate->whereKeyNot($requirement->id);
                }
                if ($duplicate->exists()) {
                    throw ValidationException::withMessages(['code' => 'Persyaratan rekomendasi Jalur Undangan sudah tersedia pada periode ini.']);
                }
            }

            $maxSizeKb = $requirement->max_size_kb;
            $globalMaxSizeKb = DocumentUploadService::effectiveGlobalLimitKb();

            if ($maxSizeKb !== null && ((int) $maxSizeKb < 1 || (int) $maxSizeKb > $globalMaxSizeKb)) {
                throw ValidationException::withMessages([
                    'max_size_kb' => "Batas ukuran dokumen harus antara 1 KB dan {$globalMaxSizeKb} KB.",
                ]);
            }
        });
    }

    protected $fillable = [
        'admission_period_id',
        'program_id',
        'code',
        'name',
        'description',
        'is_required',
        'allowed_mimes',
        'max_size_kb',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'max_size_kb' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function admissionPeriod(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function registrationDocuments(): HasMany
    {
        return $this->hasMany(RegistrationDocument::class);
    }

    public function isApplicantPhoto(): bool
    {
        return in_array(strtoupper(trim((string) $this->code)), ['FOTO', 'PAS_FOTO'], true)
            || Str::contains(Str::lower((string) $this->name), 'pas foto');
    }

    /**
     * Get allowed MIME types as an array.
     *
     * @return list<string>
     */
    public function getAllowedMimesArray(): array
    {
        return array_map('trim', explode(',', $this->allowed_mimes));
    }
}
