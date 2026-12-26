<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\MasterOption;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class MasterOptionCatalog
{
    public function __construct(private readonly MasterOptionRegistry $registry) {}

    /** @return list<array{code: string, label: string, requires_other_text: bool}> */
    public function choices(string $group): array
    {
        return $this->active($group)->orderBy('sort_order')->orderBy('code')->get()
            ->map(fn (MasterOption $option): array => [
                'code' => $option->code,
                'label' => $option->label,
                'requires_other_text' => $option->requires_other_text,
            ])->all();
    }

    /**
     * Validate a new selection only; historical values remain untouched.
     * Consumer field length/storage rules are separate from this catalog contract.
     *
     * @return array{code: string, other_text: ?string}
     */
    public function resolve(string $group, string $code, ?string $otherText = null): array
    {
        $option = $this->active($group)->where('code', $code)->first();

        // Enforce the exact stable code even on case-insensitive database collations.
        if (! $option || $option->code !== $code) {
            throw new InvalidArgumentException('Pilihan tidak tersedia.');
        }

        $otherText = $option->requires_other_text ? trim($otherText ?? '') : null;
        if ($otherText === '') {
            throw new InvalidArgumentException('Isian Lainnya wajib diisi.');
        }

        return ['code' => $option->code, 'other_text' => $otherText];
    }

    private function active(string $group): Builder
    {
        $groups = $this->registry->load();
        if (($groups[$group]['configurable'] ?? false) !== true) {
            throw new InvalidArgumentException('Grup pilihan tidak tersedia dalam katalog konfigurabel.');
        }

        return MasterOption::query()->where('group_key', $group)->where('is_active', true);
    }
}
