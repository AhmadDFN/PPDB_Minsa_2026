<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\PdfDocumentType;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\Log;

class RegistrationPdfRenderer
{
    /**
     * Base font sizes (pt) for the final form, tried in order until it fits one A4 page.
     *
     * @var list<float>
     */
    private const FINAL_FONT_SIZES = [9.0, 8.0, 7.0, 6.0, 5.5];

    private const PHOTO_WIDTH_MM = 29.0;

    private const PHOTO_HEIGHT_MM = 38.67;

    /**
     * @param  array<string, mixed>  $documentData
     */
    public function render(
        PdfDocumentType $type,
        array $documentData,
        ?string $verificationUrl = null
    ): string {
        if ($type === PdfDocumentType::FINAL) {
            return $this->renderFinal($documentData);
        }

        $view = match ($type) {
            PdfDocumentType::DRAFT => 'pdf.registration.draft',
            PdfDocumentType::SUBMISSION_RECEIPT => 'pdf.registration.submission-receipt',
        };

        $pdf = $this->renderView($type, $view, [
            'document' => $documentData,
            'qrCodeDataUri' => $verificationUrl === null ? null : $this->qrCodeDataUri($verificationUrl),
            'verificationUrl' => $verificationUrl,
        ]);

        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text(460, 820, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 8, [0.25, 0.25, 0.25]);

        if ($type === PdfDocumentType::DRAFT) {
            $canvas->page_text(78, 440, 'DRAFT - BUKAN BUKTI RESMI', $font, 34, [0.82, 0.82, 0.82], 0, 0, 45);
        }

        return $pdf->output(['compress' => 0]);
    }

    /**
     * The QR holds only the official registration number, so any scanner used by staff can read it.
     *
     * @param  array<string, mixed>  $documentData
     */
    private function renderFinal(array $documentData): string
    {
        $viewData = [
            'document' => $documentData,
            'qrCodeDataUri' => $this->qrCodeDataUri((string) $documentData['registration_number']),
            'photoSize' => $this->photoSize($documentData['photo_data_uri'] ?? null),
            'logos' => [
                'Kementerian Agama' => $this->logoDataUri('pdf-logo-kemenag.jpg'),
                'MIN 1 Kota Madiun' => $this->logoDataUri('pdf-logo-madrasah.jpg'),
            ],
        ];

        foreach (self::FINAL_FONT_SIZES as $fontSize) {
            $pdf = $this->renderView(PdfDocumentType::FINAL, 'pdf.registration.final', [...$viewData, 'fontSize' => $fontSize]);
            $pageCount = $pdf->getCanvas()->get_page_count();

            if ($pageCount === 1) {
                break;
            }
        }

        if ($pageCount > 1) {
            Log::warning('PDF final melebihi satu halaman A4.', [
                'registration_id' => $documentData['registration_id'] ?? null,
                'page_count' => $pageCount,
            ]);
        }

        return $pdf->output(['compress' => 0]);
    }

    /**
     * @param  array<string, mixed>  $viewData
     */
    private function renderView(PdfDocumentType $type, string $view, array $viewData): DomPdf
    {
        $pdf = Pdf::loadView($view, $viewData)
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false)
            ->setOption('chroot', storage_path('app/private'));

        $pdf->addInfo([
            'Title' => match ($type) {
                PdfDocumentType::DRAFT => 'Draf Pendaftaran MIN 1 Kota Madiun',
                PdfDocumentType::SUBMISSION_RECEIPT => 'Bukti Pengiriman Pendaftaran MIN 1 Kota Madiun',
                PdfDocumentType::FINAL => 'Formulir Pendaftaran MIN 1 Kota Madiun',
            },
            'Author' => config('ppdb.pdf.school_name'),
            'Subject' => $type->label(),
        ]);
        $pdf->render();

        return $pdf;
    }

    private function qrCodeDataUri(string $content): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(
            (new Writer(new ImageRenderer(new RendererStyle(160, 2), new SvgImageBackEnd)))
                ->writeString($content)
        );
    }

    private function logoDataUri(string $fileName): string
    {
        return 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(public_path('images/'.$fileName)));
    }

    /**
     * Largest size (mm) that keeps the whole photo, undistorted, inside the 3:4 frame.
     *
     * @return array{width: float, height: float}|null
     */
    private function photoSize(?string $photoDataUri): ?array
    {
        if ($photoDataUri === null) {
            return null;
        }

        $size = getimagesizefromstring((string) base64_decode(substr($photoDataUri, strpos($photoDataUri, ',') + 1)));
        if ($size === false || $size[0] === 0 || $size[1] === 0) {
            return null;
        }

        $scale = min(self::PHOTO_WIDTH_MM / $size[0], self::PHOTO_HEIGHT_MM / $size[1]);

        return ['width' => round($size[0] * $scale, 2), 'height' => round($size[1] * $scale, 2)];
    }
}
