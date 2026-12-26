<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

class MasterOptionRegistry
{
    public function load(): array
    {
        $data = json_decode(file_get_contents(database_path('data/master-options.json')), true, flags: JSON_THROW_ON_ERROR);

        return $this->validate($data);
    }

    public function validate(mixed $data): array
    {
        if (! is_array($data) || ! is_array($data['groups'] ?? null) || $data['groups'] === []) {
            throw new InvalidArgumentException('Master option groups are missing.');
        }

        foreach ($data['groups'] as $key => $group) {
            if (! self::validKey($key) || ! is_array($group) || ! is_bool($group['configurable'] ?? null)
                || ! is_array($group['options'] ?? null) || ! array_is_list($group['options']) || $group['options'] === []) {
                throw new InvalidArgumentException('Invalid master option group.');
            }

            $seen = [];
            foreach ($group['options'] as $option) {
                if (! is_array($option) || ! self::validKey($option['code'] ?? null)
                    || ! is_bool($option['active'] ?? null) || ! is_bool($option['requires_other_text'] ?? null)) {
                    throw new InvalidArgumentException('Invalid master option definition.');
                }

                $code = $option['code'];
                $label = $option['label'] ?? null;
                if ((! is_string($label) && ! is_int($label)) || trim((string) $label) === ''
                    || mb_strlen((string) $label) > 160 || isset($seen[$code])
                    || $option['requires_other_text'] !== ($code === 'other')) {
                    throw new InvalidArgumentException('Invalid or duplicate master option.');
                }
                $seen[$code] = true;
            }
        }

        return $data['groups'];
    }

    private static function validKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/\A[a-z0-9_]{1,64}\z/', $key) === 1;
    }
}
