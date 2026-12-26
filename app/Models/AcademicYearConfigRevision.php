<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AcademicYearConfigRevision extends Model
{
    protected $fillable = [
        'academic_year_configuration_id', 'version', 'institution_name', 'institution_abbreviation', 'age_reference_date', 'options',
    ];

    protected function casts(): array
    {
        return ['version' => 'integer', 'age_reference_date' => 'date', 'options' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Revisi konfigurasi yang telah dibekukan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Revisi konfigurasi yang telah dibekukan tidak dapat dihapus.'));
    }
}
