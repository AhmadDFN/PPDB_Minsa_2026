<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class RegistrationSubmissionSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = ['registration_id', 'data_revision', 'submitted_at', 'consent_snapshot', 'created_at'];

    protected $hidden = ['consent_snapshot'];

    protected function casts(): array
    {
        return ['data_revision' => 'integer', 'submitted_at' => 'datetime', 'created_at' => 'datetime', 'consent_snapshot' => 'encrypted:array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Riwayat pengajuan tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Riwayat pengajuan tidak dapat dihapus.'));
    }

    public static function consentData(RegistrationConsent $consent): array
    {
        return [
            'statement_text' => $consent->statement_text,
            'consent_version' => $consent->consent_version,
            'accepted_by_name' => $consent->accepted_by_name,
            'is_agreed' => $consent->is_agreed,
            'agreed_at' => $consent->agreed_at?->toDateTimeString(),
            'ip_address' => $consent->ip_address,
            'user_agent' => $consent->user_agent,
        ];
    }
}
