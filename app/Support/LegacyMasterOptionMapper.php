<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

class LegacyMasterOptionMapper
{
    private const MAPPABLE = ['EXACT_VALIDATOR', 'ALIAS', 'ENUM', 'SEEDED_ENTITY'];

    private const DISPOSITIONS = ['EXACT_VALIDATOR', 'ALIAS', 'ENUM', 'SEEDED_ENTITY', 'AMBIGUOUS', 'VERIFY_SEMANTICS', 'NEW_CANDIDATE'];

    private ?array $rows = null;

    public function __construct(private readonly MasterOptionRegistry $registry) {}

    public function load(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $file = fopen(database_path('data/master-option-legacy.csv'), 'r');
        if ($file === false) {
            throw new RuntimeException('Legacy option mapping unavailable.');
        }

        try {
            $header = fgetcsv($file, escape: '');
            if ($header !== ['group_key', 'code', 'label', 'configurable', 'active', 'requires_other_text', 'sort_order', 'legacy_value', 'disposition', 'source', 'note']) {
                throw new InvalidArgumentException('Invalid legacy mapping header.');
            }
            $rows = [];
            while (($row = fgetcsv($file, escape: '')) !== false) {
                if (count($row) !== count($header)) {
                    throw new InvalidArgumentException('Invalid legacy mapping row.');
                }
                $rows[] = array_combine($header, $row);
            }
        } finally {
            fclose($file);
        }

        $this->validate($rows, $this->registry->load());

        return $this->rows = $rows;
    }

    public function validate(array $rows, array $groups): void
    {
        $expected = [];
        foreach ($groups as $group => $definition) {
            foreach ($definition['options'] as $option) {
                $expected[$group.'|'.$option['code']] = true;
            }
        }

        $seen = [];
        $legacy = [];
        foreach ($rows as $row) {
            $key = ($row['group_key'] ?? '').'|'.($row['code'] ?? '');
            $status = $row['disposition'] ?? null;
            $value = $row['legacy_value'] ?? null;
            if (! isset($expected[$key]) || isset($seen[$key]) || ! in_array($status, self::DISPOSITIONS, true)
                || ! is_string($value) || ($status !== 'NEW_CANDIDATE' && $value === '')) {
                throw new InvalidArgumentException('Invalid or duplicate legacy mapping.');
            }
            $seen[$key] = true;
            if ($value === '' || $status === 'NEW_CANDIDATE') {
                continue;
            }
            $identity = $row['group_key'].'|'.$value;
            if (isset($legacy[$identity]) && ($legacy[$identity] !== 'AMBIGUOUS' || $status !== 'AMBIGUOUS')) {
                throw new InvalidArgumentException('Conflicting legacy mapping.');
            }
            $legacy[$identity] = $status;
        }

        if (count($seen) !== count($expected)) {
            throw new InvalidArgumentException('Incomplete legacy mapping.');
        }
    }

    /** @return array{code: ?string, legacy_value: ?string, status: string} */
    public function map(string $group, ?string $value): array
    {
        if ($value === null || $value === '') {
            return ['code' => null, 'legacy_value' => $value, 'status' => 'empty'];
        }

        foreach ($this->load() as $row) {
            if ($row['group_key'] !== $group || $row['legacy_value'] !== $value || $row['disposition'] === 'NEW_CANDIDATE') {
                continue;
            }

            if (in_array($row['disposition'], self::MAPPABLE, true)) {
                return ['code' => $row['code'], 'legacy_value' => $value, 'status' => 'mapped'];
            }

            return ['code' => null, 'legacy_value' => $value, 'status' => $row['disposition'] === 'AMBIGUOUS' ? 'ambiguous' : 'unverified'];
        }

        return ['code' => null, 'legacy_value' => $value, 'status' => 'unmapped'];
    }
}
