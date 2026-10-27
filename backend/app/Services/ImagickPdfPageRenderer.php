<?php

namespace App\Services;

use App\Contracts\PdfPageRenderer;
use Imagick;
use RuntimeException;

/**
 * ADR-090 — the only place that touches Imagick. Rendering settings are part of
 * the OCR quality bar: 150 dpi and JPEG q85 is what the transcription prompt was
 * written against, so they stay here rather than in the caller.
 */
class ImagickPdfPageRenderer implements PdfPageRenderer
{
    public function isSupported(): bool
    {
        return class_exists(Imagick::class);
    }

    public function pageCount(string $absolutePath): int
    {
        $probe = new Imagick;
        $probe->pingImage($absolutePath);
        $count = $probe->getNumberImages();
        $probe->clear();
        $probe->destroy();

        return $count;
    }

    public function renderPageAsJpeg(string $absolutePath, int $pageIndex): string
    {
        $imagick = new Imagick;
        $imagick->setResolution(150, 150);
        $imagick->readImage("{$absolutePath}[{$pageIndex}]");
        $imagick->setImageFormat('jpeg');
        $imagick->setImageCompressionQuality(85);

        $blob = $imagick->getImageBlob();
        $imagick->clear();
        $imagick->destroy();

        if ($blob === '') {
            throw new RuntimeException("Rendered page {$pageIndex} produced no image data.");
        }

        return $blob;
    }
}
