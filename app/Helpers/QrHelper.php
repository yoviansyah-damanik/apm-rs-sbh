<?php

namespace App\Helpers;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrHelper
{
    /**
     * Buat QR code sebagai data URI SVG. Return null jika library bacon/bacon-qr-code belum terpasang.
     */
    public static function svgDataUri(string $text, int $size = 240): ?string
    {
        if (!class_exists(Writer::class)) {
            return null;
        }

        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($text));
    }
}
