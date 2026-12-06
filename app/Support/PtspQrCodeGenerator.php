<?php

declare(strict_types=1);

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Generates QR codes locally as inline SVG (AUTH-11).
 *
 * No external API is contacted; the secret never leaves the server process.
 * ponytail: ceiling is vector color/eye styling; add when branding requires it.
 */
final class PtspQrCodeGenerator
{
    public function generate(string $data, int $size = 200): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size),
            new SvgImageBackEnd,
        );

        return (new Writer($renderer))->writeString($data);
    }
}
