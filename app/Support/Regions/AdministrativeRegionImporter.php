<?php

declare(strict_types=1);

namespace App\Support\Regions;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AdministrativeRegionImporter
{
    private const SOURCES = [
        ['file' => 'provinces.csv', 'level' => 1, 'code_length' => 2, 'parent_column' => null, 'parent_code_length' => null, 'header' => ['id', 'name']],
        ['file' => 'regencies.csv', 'level' => 2, 'code_length' => 4, 'parent_column' => 'province_id', 'parent_code_length' => 2, 'header' => ['id', 'province_id', 'name']],
        ['file' => 'districts.csv', 'level' => 3, 'code_length' => 6, 'parent_column' => 'regency_id', 'parent_code_length' => 4, 'header' => ['id', 'regency_id', 'name']],
        ['file' => 'villages.csv', 'level' => 4, 'code_length' => 10, 'parent_column' => 'district_id', 'parent_code_length' => 6, 'header' => ['id', 'district_id', 'name']],
    ];

    public function __construct(private readonly string $directory) {}

    public function import(): void
    {
        $regionsByLevel = $this->validateSources();

        DB::transaction(function () use ($regionsByLevel): void {
            foreach ($regionsByLevel as $regions) {
                $this->insertMissingRegions($regions);
            }
        });
    }

    /**
     * @return list<list<array{string, ?string, int, string, string, int}>>
     */
    private function validateSources(): array
    {
        $regionsByLevel = [];
        $knownCodes = [];

        foreach (self::SOURCES as $source) {
            $file = $source['file'];
            $path = $this->directory.DIRECTORY_SEPARATOR.$file;
            if (! is_file($path)) {
                throw new RuntimeException('Sumber data wilayah tidak ditemukan: '.$file);
            }

            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new RuntimeException('Sumber data wilayah tidak dapat dibaca: '.$file);
            }
            if (! mb_check_encoding($contents, 'UTF-8')) {
                throw new RuntimeException('Encoding CSV wilayah harus UTF-8: '.$file);
            }
            if (preg_match('/\r(?!\n)/', $contents) === 1) {
                throw new RuntimeException('Format baris CSV wilayah tidak valid: '.$file);
            }
            if (str_starts_with($contents, "\xEF\xBB\xBF")) {
                $contents = substr($contents, 3);
            }

            $lines = preg_split('/\r\n|\n/', $contents);
            if (! is_array($lines)) {
                throw new RuntimeException('CSV wilayah tidak dapat diproses: '.$file);
            }
            if (end($lines) === '') {
                array_pop($lines);
            }
            if (count($lines) < 2) {
                throw new RuntimeException('CSV wilayah harus memiliki header dan data: '.$file);
            }

            $header = $this->parseRecord($lines[0], $file, 1);
            if ($header !== $source['header']) {
                throw new RuntimeException('Header CSV wilayah tidak sesuai: '.$file);
            }

            $levelRegions = [];
            foreach ($lines as $lineIndex => $line) {
                if ($lineIndex === 0) {
                    continue;
                }
                $lineNumber = $lineIndex + 1;
                if ($line === '') {
                    throw new RuntimeException(sprintf('CSV wilayah %s baris %d kosong.', $file, $lineNumber));
                }

                $values = $this->parseRecord($line, $file, $lineNumber);
                if (count($values) !== count($source['header'])) {
                    throw new RuntimeException(sprintf('Jumlah kolom CSV wilayah %s baris %d tidak sesuai.', $file, $lineNumber));
                }

                $values = array_map(static fn (string $value): string => trim($value), $values);
                $code = $values[0];
                $name = $values[count($values) - 1];
                $parentCode = $source['parent_column'] === null ? null : $values[1];

                if (preg_match('/\A[0-9]{'.$source['code_length'].'}\z/', $code) !== 1) {
                    throw new RuntimeException(sprintf('Format kode wilayah %s baris %d tidak valid.', $file, $lineNumber));
                }
                if (isset($knownCodes[$code])) {
                    throw new RuntimeException(sprintf('Kode wilayah duplikat %s pada %s baris %d.', $code, $file, $lineNumber));
                }
                if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
                    throw new RuntimeException(sprintf('Nama wilayah %s baris %d harus berisi 1 sampai 100 karakter.', $file, $lineNumber));
                }

                if ($source['parent_column'] !== null) {
                    if ($parentCode === '' || preg_match('/\A[0-9]{'.$source['parent_code_length'].'}\z/', $parentCode) !== 1) {
                        throw new RuntimeException(sprintf('Format kode induk wilayah %s baris %d tidak valid.', $file, $lineNumber));
                    }
                    if (! isset($knownCodes[$parentCode]) || $knownCodes[$parentCode] !== $source['level'] - 1) {
                        throw new RuntimeException(sprintf('Kode induk %s tidak ditemukan untuk %s baris %d.', $parentCode, $file, $lineNumber));
                    }
                    if (! str_starts_with($code, $parentCode)) {
                        throw new RuntimeException(sprintf('Prefix kode wilayah %s tidak cocok dengan induk pada %s baris %d.', $code, $file, $lineNumber));
                    }
                }

                // Packed tuples keep full-source prevalidation within the CLI memory budget.
                $levelRegions[] = [$code, $parentCode, $source['level'], $name, $file, $lineNumber];
                $knownCodes[$code] = $source['level'];
            }

            $regionsByLevel[] = $levelRegions;
        }

        return $regionsByLevel;
    }

    /**
     * @return list<string>
     */
    private function parseRecord(string $line, string $file, int $lineNumber): array
    {
        $fields = [];
        $field = '';
        $insideQuotes = false;
        $closedQuote = false;
        $length = strlen($line);

        for ($index = 0; $index < $length; $index++) {
            $character = $line[$index];

            if ($insideQuotes) {
                if ($character === '"') {
                    if ($index + 1 < $length && $line[$index + 1] === '"') {
                        $field .= '"';
                        $index++;

                        continue;
                    }

                    $insideQuotes = false;
                    $closedQuote = true;

                    continue;
                }

                $field .= $character;

                continue;
            }

            if ($closedQuote) {
                if ($character !== ',') {
                    throw new RuntimeException(sprintf('Format kutip CSV wilayah %s baris %d tidak valid.', $file, $lineNumber));
                }

                $fields[] = $field;
                $field = '';
                $closedQuote = false;

                continue;
            }

            if ($character === ',') {
                $fields[] = $field;
                $field = '';

                continue;
            }

            if ($character === '"') {
                if ($field !== '') {
                    throw new RuntimeException(sprintf('Format kutip CSV wilayah %s baris %d tidak valid.', $file, $lineNumber));
                }

                $insideQuotes = true;

                continue;
            }

            $field .= $character;
        }

        if ($insideQuotes) {
            throw new RuntimeException(sprintf('Kutip CSV wilayah tidak ditutup pada %s baris %d.', $file, $lineNumber));
        }

        $fields[] = $field;

        return $fields;
    }

    /**
     * @param  list<array{string, ?string, int, string, string, int}>  $regions
     */
    private function insertMissingRegions(array $regions): void
    {
        for ($offset = 0, $total = count($regions); $offset < $total; $offset += 500) {
            $chunk = array_slice($regions, $offset, 500);
            $existingRegions = DB::table('administrative_regions')
                ->whereIn('code', array_column($chunk, 0))
                ->get(['code', 'parent_code', 'level', 'name'])
                ->keyBy('code');

            $now = now();
            $missingRegions = [];
            foreach ($chunk as [$code, $parentCode, $level, $name, $file, $line]) {
                $existing = $existingRegions->get($code);
                if ($existing !== null) {
                    if (
                        $existing->parent_code !== $parentCode
                        || (int) $existing->level !== $level
                        || $existing->name !== $name
                    ) {
                        throw new RuntimeException(sprintf(
                            'Konflik metadata wilayah existing untuk kode %s (%s baris %d); tinjau manual sebelum import.',
                            $code,
                            $file,
                            $line,
                        ));
                    }

                    continue;
                }

                $missingRegions[] = [
                    'code' => $code,
                    'parent_code' => $parentCode,
                    'level' => $level,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($missingRegions !== []) {
                DB::table('administrative_regions')->insert($missingRegions);
            }
        }
    }
}
