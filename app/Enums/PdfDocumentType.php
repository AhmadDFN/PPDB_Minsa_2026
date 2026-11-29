<?php

declare(strict_types=1);

namespace App\Enums;

enum PdfDocumentType: string
{
    case DRAFT = 'draft';
    case SUBMISSION_RECEIPT = 'submission_receipt';
    case FINAL = 'final';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Lembar Draf Pendaftaran (Watermark DRAFT)',
            self::SUBMISSION_RECEIPT => 'Bukti Pengiriman Pendaftaran (Ber-QR, tanpa nomor urut)',
            self::FINAL => 'Bukti Pendaftaran Resmi (Final PTSP)',
        };
    }
}
