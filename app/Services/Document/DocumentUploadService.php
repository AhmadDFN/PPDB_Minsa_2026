<?php

declare(strict_types=1);

namespace App\Services\Document;

use App\Models\DocumentRequirement;
use App\Models\Registration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DocumentUploadService
{
    public const ABSOLUTE_MAX_SIZE_KB = 15360;

    public static function effectiveGlobalLimitKb(): int
    {
        $configured = (int) config('ppdb.documents.global_max_size_kb', self::ABSOLUTE_MAX_SIZE_KB);
        if ($configured < 1) {
            throw new RuntimeException('Konfigurasi batas ukuran dokumen global tidak valid.');
        }

        return min($configured, self::ABSOLUTE_MAX_SIZE_KB);
    }

    /**
     * Store a validated document under a generated private path.
     *
     * @return array{
     *     file_path: string,
     *     original_name: string,
     *     mime_type: string,
     *     file_size_bytes: int,
     *     file_hash: string
     * }
     */
    public function store(
        UploadedFile $file,
        Registration $registration,
        DocumentRequirement $requirement
    ): array {
        $effectiveLimit = $this->effectiveLimit($requirement);
        $this->validateFile($file, $requirement, $effectiveLimit);

        $size = $file->getSize();
        $hash = hash_file('sha256', $file->getRealPath());

        if (! is_int($size) || ! is_string($hash)) {
            throw new RuntimeException('Metadata integritas dokumen tidak dapat dibaca.');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! is_string($mimeType)) {
            throw new RuntimeException('Tipe MIME dokumen tidak dapat dibaca.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $safeName = $this->safeOriginalName($file->getClientOriginalName());
        $directory = trim((string) config('ppdb.documents.base_path'), '/')
            .'/'.$registration->id
            .'/'.$requirement->id;
        $path = Storage::disk((string) config('ppdb.documents.disk'))
            ->putFileAs($directory, $file, Str::uuid().'.'.$extension);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Dokumen gagal disimpan pada penyimpanan privat.');
        }

        return [
            'file_path' => $path,
            'original_name' => $safeName,
            'mime_type' => $mimeType,
            'file_size_bytes' => $size,
            'file_hash' => $hash,
        ];
    }

    public function deleteStoredFile(string $path): void
    {
        $disk = Storage::disk((string) config('ppdb.documents.disk'));

        if ($disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('Berkas yatim gagal dibersihkan dari penyimpanan privat.');
        }
    }

    private function effectiveLimit(DocumentRequirement $requirement): int
    {
        $globalLimit = self::effectiveGlobalLimitKb();
        $requirementLimit = (int) $requirement->max_size_kb;

        if ($requirementLimit < 1 || $requirementLimit > self::ABSOLUTE_MAX_SIZE_KB) {
            throw ValidationException::withMessages([
                'file' => 'Konfigurasi batas ukuran persyaratan dokumen tidak valid.',
            ]);
        }

        return min($globalLimit, $requirementLimit);
    }

    private function validateFile(UploadedFile $file, DocumentRequirement $requirement, int $maxSizeKb): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'file' => 'Berkas gagal diunggah. Silakan coba kembali.',
            ]);
        }

        $size = $file->getSize();
        if (! is_int($size) || $size > $maxSizeKb * 1024) {
            throw ValidationException::withMessages([
                'file' => "Ukuran berkas tidak boleh lebih dari {$maxSizeKb} KB.",
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $allowedExtensions = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
        ];

        $name = $file->getClientOriginalName();
        // Phone names such as "at 10.30.15.jpeg" are fine; a dot before a letter could hide a second extension.
        if (preg_match('/\A[^.\p{C}\/\\\\]+(?:\.[\d ][^.\p{C}\/\\\\]*)*\.[a-zA-Z]+\z/u', $name) !== 1 || trim(pathinfo($name, PATHINFO_FILENAME)) === '') {
            throw ValidationException::withMessages([
                'file' => 'Gunakan nama sederhana dengan satu ekstensi, misalnya Kartu Keluarga.pdf.',
            ]);
        }
        if ($size < 1) {
            throw ValidationException::withMessages(['file' => 'Berkas kosong. Pilih berkas lain.']);
        }

        if (! isset($allowedExtensions[$extension])) {
            throw ValidationException::withMessages([
                'file' => 'Format berkas harus PDF, JPG, JPEG, atau PNG.',
            ]);
        }

        $actualMime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $allowedMimes = array_intersect(
            ['application/pdf', 'image/jpeg', 'image/png'],
            $requirement->getAllowedMimesArray(),
        );

        if ($actualMime !== $allowedExtensions[$extension] || ! in_array($actualMime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'file' => 'Isi berkas tidak sesuai dengan format dokumen yang diizinkan.',
            ]);
        }
        if ($actualMime === 'application/pdf') {
            $pdf = $file->get();
            // Envelope checks only, not a PDF sanitizer or malware scan.
            if (! preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $pdf)
                || ! preg_match('/startxref\s+([0-9]{1,10})\s+%%EOF\s*\z/', substr($pdf, -2048), $match)
                || (int) $match[1] >= strlen($pdf)
                || ! preg_match('/\A(?:xref\s|\d+\s+\d+\s+obj\b)/', substr($pdf, (int) $match[1], 64))
                || ! preg_match('~/Root\s+\d+\s+\d+\s+R\b~', $pdf)
                || preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFile|Encrypt|RichMedia)\b~', $pdf) !== 0) {
                throw ValidationException::withMessages(['file' => 'PDF tidak lengkap, terkunci, atau memuat fitur yang tidak didukung. Ekspor ulang sebagai PDF biasa.']);
            }
        }

        if (str_starts_with($actualMime, 'image/')) {
            $dimensions = @getimagesize($file->getRealPath());
            if (! $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1
                || $dimensions[0] * $dimensions[1] > 20000000) {
                throw ValidationException::withMessages(['file' => 'Gambar rusak atau melebihi 20 megapiksel.']);
            }
            if (! function_exists('imagecreatefromstring') || ! @imagecreatefromstring($file->get())) {
                throw ValidationException::withMessages(['file' => 'Gambar tidak dapat dibaca. Pilih gambar lain.']);
            }
        }
    }

    private function safeOriginalName(string $originalName): string
    {
        $name = basename(str_replace('\\', '/', $originalName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = mb_substr(trim($name), 0, 255);

        return $name !== '' ? $name : 'dokumen';
    }
}
