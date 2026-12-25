<?php

declare(strict_types=1);

/*
 * Membuat public/maps/wilayah/{kode kabupaten}.json: titik tengah kabupaten,
 * kecamatan, dan desa untuk memindahkan peta di formulir alamat.
 *
 * Pakai: php scripts/build-region-centers.php /jalur/ke/wilayah_boundaries
 * Sumber: https://github.com/cahyadsn/wilayah_boundaries (MIT), folder db/.
 */

$root = dirname(__DIR__);
$source = rtrim($argv[1] ?? '', '/').'/db';
$output = $argv[2] ?? $root.'/public/maps/wilayah';

if (! is_dir($source.'/kel')) {
    fwrite(STDERR, "Folder sumber tidak ditemukan. Beri jalur ke salinan wilayah_boundaries.\n");
    exit(1);
}

$known = [];
foreach (['regencies', 'districts', 'villages'] as $level) {
    $handle = fopen($root."/database/data/indonesia-regions/{$level}.csv", 'r');
    fgetcsv($handle, escape: '');
    while (($row = fgetcsv($handle, escape: '')) !== false) {
        $known[$row[0]] = true;
    }
    fclose($handle);
}

$centers = [];
$files = [...glob($source.'/kab/*.sql'), ...glob($source.'/kec/*.sql'), ...glob($source.'/kel/*/*.sql')];
foreach ($files as $file) {
    foreach (new SplFileObject($file) as $line) {
        // Hanya kode dan titik tengahnya yang dipakai; batas wilayah di ujung baris diabaikan.
        if (! preg_match_all("/\(\s*'([\d.]+)'\s*,\s*'(?:[^'\\\\]|''|\\\\.)*+'\s*,\s*(-?[\d.]+)\s*,\s*(-?[\d.]+)\s*,/", (string) $line, $rows, PREG_SET_ORDER)) {
            continue;
        }

        foreach ($rows as [, $code, $latitude, $longitude]) {
            $code = str_replace('.', '', $code);
            if (isset($known[$code])) {
                $centers[substr($code, 0, 4)][$code] = [round((float) $latitude, 4), round((float) $longitude, 4)];
            }
        }
    }
}

if (! is_dir($output) && ! mkdir($output, 0775, true) && ! is_dir($output)) {
    fwrite(STDERR, "Direktori keluaran tidak dapat dibuat.\n");
    exit(1);
}

$total = 0;
ini_set('serialize_precision', '-1');
foreach ($centers as $regency => $points) {
    ksort($points, SORT_STRING);
    file_put_contents("{$output}/{$regency}.json", json_encode($points, JSON_THROW_ON_ERROR));
    $total += count($points);
}

printf("%d titik tengah dalam %d berkas; %d kode tanpa titik.\n", $total, count($centers), count($known) - $total);
