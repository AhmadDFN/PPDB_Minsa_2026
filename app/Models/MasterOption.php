<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterOption extends Model
{
    protected $fillable = ['group_key', 'code', 'label', 'sort_order', 'is_active', 'requires_other_text'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'requires_other_text' => 'boolean',
        ];
    }
}
