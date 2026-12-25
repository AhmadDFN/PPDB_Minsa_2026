<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AnnualConfigPublication extends Model
{
    protected $fillable = ['academic_year_config_revision_id', 'prestasi_start', 'prestasi_end', 'umum_start', 'umum_end'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat publikasi tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat publikasi tidak dapat dihapus.'));
    }
}
