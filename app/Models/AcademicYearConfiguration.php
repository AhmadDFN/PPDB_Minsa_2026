<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AcademicYearConfiguration extends Model
{
    protected $fillable = [
        'academic_year', 'version', 'institution_name', 'institution_abbreviation', 'age_reference_date', 'options',
    ];

    protected function casts(): array
    {
        return ['version' => 'integer', 'age_reference_date' => 'date', 'options' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $configuration): void {
            if ($configuration->isDirty('academic_year')) {
                throw new LogicException('Identitas tahun ajaran tidak dapat diubah.');
            }
        });
    }
}
