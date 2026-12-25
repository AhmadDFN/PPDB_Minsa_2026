<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Pencarian FAQ dengan TF-IDF dan cosine similarity, diadaptasi dari github.com/AhmadDFN/uas-kelompok-02.
 *
 * @phpstan-type Faq array{id: string, question: string, answer: string, aliases: list<string>}
 */
class FaqSearch
{
    private const MINIMUM_SCORE = 0.18;

    private const MINIMUM_COVERAGE = 0.5;

    private const STOPWORDS = [
        'ada', 'agar', 'atau', 'bagi', 'dan', 'dari', 'dengan', 'di', 'jika', 'ke', 'karena', 'oleh', 'pada', 'saat',
        'saya', 'sebagai', 'setelah', 'sebelum', 'sesuai', 'untuk', 'yang', 'apakah', 'bagaimana', 'bisa', 'boleh',
        'cara', 'harus', 'mana', 'perlu', 'sudah', 'tersebut', 'ini', 'itu', 'gimana', 'bila', 'kalau',
    ];

    private const SYNONYMS = [
        'beda' => 'perbedaan', 'daftar' => 'mendaftar', 'pendaftaran' => 'mendaftar', 'berkas' => 'dokumen',
        'file' => 'dokumen', 'hp' => 'ponsel', 'memilih' => 'pilih', 'mengunggah' => 'unggah', 'unggahan' => 'unggah',
        'upload' => 'unggah', 'mengisi' => 'isi', 'wa' => 'whatsapp', 'password' => 'sandi', 'umur' => 'usia',
        'bikin' => 'buat', 'membuat' => 'buat', 'mengganti' => 'ganti', 'kenapa' => 'mengapa', 'no' => 'nomor', 'prestasi' => 'undangan', 'diundang' => 'undangan', 'seragam' => 'pakaian', 'baju' => 'pakaian',
    ];

    /** Topik di luar penerimaan murid madrasah ini. */
    private const UNSUPPORTED_TERMS = ['smp', 'mts', 'sma', 'smk'];

    /** Selalu dijawab dengan penjelasan umum, karena jadwal Jalur Undangan tidak ditampilkan untuk umum. */
    private const INVITATION_FAQ_ID = 'jalur-undangan';

    /** @var list<Faq> */
    private array $faqs;

    /** @param list<Faq>|null $faqs */
    public function __construct(?array $faqs = null)
    {
        $this->faqs = $faqs ?? json_decode((string) file_get_contents(database_path('data/faq-ppdbm.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<Faq> */
    public function search(string $query, int $limit = 3): array
    {
        $queryTokens = $this->tokenize($query);
        $uniqueTokens = array_values(array_unique($queryTokens));
        if ($uniqueTokens === [] || array_intersect($uniqueTokens, self::UNSUPPORTED_TERMS) !== []) {
            return [];
        }
        if (in_array('undangan', $uniqueTokens, true) && array_intersect($uniqueTokens, ['piagam', 'sertifikat']) === []) {
            return array_values(array_filter($this->faqs, fn (array $faq): bool => $faq['id'] === self::INVITATION_FAQ_ID));
        }

        foreach ($this->faqs as $faq) {
            foreach ([$faq['question'], ...$faq['aliases']] as $phrase) {
                if ($this->hasSameTokens($uniqueTokens, $this->tokenize($phrase))) {
                    return [$faq];
                }
            }
        }

        $documents = array_map(
            fn (array $faq): array => array_count_values([
                ...$this->tokenize($faq['question'].' '.$faq['answer']),
                ...array_unique($this->tokenize(implode(' ', $faq['aliases']))),
            ]),
            $this->faqs,
        );
        $weights = $this->inverseDocumentFrequencies($documents);
        $queryVector = $this->normalizedVector(array_count_values($queryTokens), $weights);

        $hits = [];
        foreach ($documents as $index => $counts) {
            $matching = array_filter($uniqueTokens, fn (string $token): bool => isset($counts[$token]));
            $score = 0.0;
            foreach ($this->normalizedVector($counts, $weights) as $token => $weight) {
                $score += $weight * ($queryVector[$token] ?? 0.0);
            }
            if ($score >= self::MINIMUM_SCORE && count($matching) / count($uniqueTokens) >= self::MINIMUM_COVERAGE) {
                $hits[$index] = $score;
            }
        }
        arsort($hits);

        return array_map(fn (int $index): array => $this->faqs[$index], array_slice(array_keys($hits), 0, $limit));
    }

    /** @return list<string> */
    private function tokenize(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $matches);

        return array_values(array_map(
            fn (string $token): string => self::SYNONYMS[$token] ?? $token,
            array_filter($matches[0], fn (string $token): bool => ! in_array($token, self::STOPWORDS, true)),
        ));
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private function hasSameTokens(array $left, array $right): bool
    {
        return array_diff($left, $right) === [] && array_diff($right, $left) === [];
    }

    /**
     * @param  list<array<array-key, int>>  $documents
     * @return array<array-key, float>
     */
    private function inverseDocumentFrequencies(array $documents): array
    {
        $documentCounts = [];
        foreach ($documents as $counts) {
            foreach (array_keys($counts) as $token) {
                $documentCounts[$token] = ($documentCounts[$token] ?? 0) + 1;
            }
        }

        return array_map(fn (int $count): float => log((1 + count($documents)) / (1 + $count)) + 1, $documentCounts);
    }

    /**
     * @param  array<array-key, int>  $counts
     * @param  array<array-key, float>  $weights
     * @return array<array-key, float>
     */
    private function normalizedVector(array $counts, array $weights): array
    {
        $vector = [];
        foreach ($counts as $token => $count) {
            if (isset($weights[$token])) {
                $vector[$token] = $count * $weights[$token];
            }
        }
        $length = sqrt(array_sum(array_map(fn (float $weight): float => $weight ** 2, $vector)));

        return $length > 0 ? array_map(fn (float $weight): float => $weight / $length, $vector) : [];
    }
}
