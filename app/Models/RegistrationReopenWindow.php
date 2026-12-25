<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationReopenWindow extends Model
{
    public const SECTIONS = ['biodata', 'address', 'parents', 'education', 'documents', 'program'];

    public static function authorizedOperator(User $actor): bool
    {
        $fresh = $actor->fresh();

        return $fresh !== null && $fresh->isAdmin()
            && $fresh->account_status === AccountStatus::ACTIVE
            && $fresh->getRoleNames()->all() === ['superadmin']
            && $fresh->can('reopen_registration');
    }

    public function permits(string $section): bool
    {
        // Null is the historical whole-form contract only. New windows require explicit sections.
        return in_array($section, self::SECTIONS, true)
            && ($this->sections === null || in_array($section, $this->sections, true));
    }

    protected $fillable = [
        'sections',
        'registration_id',
        'opened_by',
        'closed_by',
        'reason',
        'opened_at',
        'expires_at',
        'closed_at',
        'close_reason',
    ];

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'opened_at' => 'datetime',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
