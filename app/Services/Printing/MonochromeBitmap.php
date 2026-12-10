<?php

namespace App\Services\Printing;

use GdImage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns the URL of an image of a template into a 1-bit bitmap.
 *
 * Thermal printers (ESC/POS) and label printers (TSPL) only understand
 * monochrome bitmaps, and the phone cannot download the image (the internal
 * domains do not resolve from the device), so the server downloads it, scales
 * it to the width of the document and paints it with black ink on white paper.
 * Each printer has its own formatter on top of this bitmap, and the preview
 * shows the same PNG this class builds, so screen and paper never disagree.
 */
class MonochromeBitmap
{
    /**
     * Paper level: a dot is white only when the image is white there.
     *
     * A thermal printer has a single ink, so it cannot print a colour: it either
     * puts a dot or leaves the paper blank. Judging by brightness (the old
     * threshold) made every light colour disappear, and an orange letter of a
     * logo came out of the printer as nothing. The rule now is the one the
     * merchant expects: white stays white, every other colour is ink. The small
     * tolerance absorbs the near white of a JPEG background, which would
     * otherwise be printed as a black frame around the logo.
     */
    private const WHITE_LEVEL = 240;

    /**
     * @param  int  $maxWidthDots  widest the image may be printed (dots)
     * @param  int|null  $canvasWidthDots  width of the resulting bitmap: when it
     *                                     is given, the image is centered on a
     *                                     canvas of that width (tickets); when it
     *                                     is null the bitmap keeps the width of
     *                                     the scaled image (labels, which place
     *                                     the image with their own coordinates)
     * @return array{width: int, height: int, bytes_per_row: int, data: string}|null
     */
    public static function fromUrl(string $url, int $maxWidthDots, ?int $canvasWidthDots = null): ?array
    {
        $source = self::download($url);

        if ($source === null) {
            return null;
        }

        [$targetWidth, $targetHeight] = self::fit($source, $maxWidthDots);

        if ($targetWidth < 1 || $targetHeight < 1) {
            imagedestroy($source);

            return null;
        }

        $bitmapWidth = $canvasWidthDots ?? $targetWidth;

        $canvas = self::render($source, $targetWidth, $targetHeight, $bitmapWidth);
        $data = self::pack($canvas, $bitmapWidth, $targetHeight);

        imagedestroy($canvas);
        imagedestroy($source);

        return [
            'width' => $bitmapWidth,
            'height' => $targetHeight,
            'bytes_per_row' => (int) ceil($bitmapWidth / 8),
            'data' => $data,
        ];
    }

    /**
     * The image as the paper will show it: white paper and black ink only, at
     * most `$maxWidthDots` wide (scaled down, never up).
     *
     * The print clients that download the image themselves (the desktop plugin,
     * the HTML fallback and the preview) receive this PNG: a printer or a plugin
     * that decides on its own which pixels are ink drops the colour again.
     */
    public static function png(string $url, int $maxWidthDots): ?string
    {
        $source = self::download($url);

        if ($source === null) {
            return null;
        }

        [$targetWidth, $targetHeight] = self::fit($source, $maxWidthDots);

        if ($targetWidth < 1 || $targetHeight < 1) {
            imagedestroy($source);

            return null;
        }

        $canvas = self::render($source, $targetWidth, $targetHeight, $targetWidth);
        $png = self::encode($canvas, $targetWidth, $targetHeight);

        imagedestroy($canvas);
        imagedestroy($source);

        return $png === '' ? null : $png;
    }

    /**
     * Size of the image once scaled down to the widest allowed (dots).
     *
     * @return array{0: int, 1: int}
     */
    private static function fit(GdImage $source, int $maxWidthDots): array
    {
        $width = imagesx($source);
        $height = imagesy($source);

        if ($width < 1 || $height < 1) {
            return [0, 0];
        }

        $scale = $width > $maxWidthDots ? $maxWidthDots / $width : 1.0;

        return [
            (int) max(1, floor($width * $scale)),
            (int) max(1, round($height * $scale)),
        ];
    }

    /**
     * Canvas of the printed size with the image centered on white paper.
     */
    private static function render(GdImage $source, int $width, int $height, int $canvasWidth): GdImage
    {
        $canvas = imagecreatetruecolor($canvasWidth, $height);

        // Transparency is paper: blending it over the white canvas is what keeps
        // a logo with a transparent background from printing as a black block.
        imagealphablending($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

        imagecopyresampled(
            $canvas,
            $source,
            intdiv($canvasWidth - $width, 2),
            0,
            0,
            0,
            $width,
            $height,
            imagesx($source),
            imagesy($source)
        );

        return $canvas;
    }

    /**
     * Packs the canvas as 1-bit rows (bit 1 = black dot, MSB first).
     */
    private static function pack(GdImage $canvas, int $width, int $height): string
    {
        $data = '';

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x += 8) {
                $byte = 0;

                // The last byte of a row may hang over the right edge: those dots
                // are paper, so they never become ink.
                $dots = min(8, $width - $x);

                for ($bit = 0; $bit < $dots; $bit++) {
                    if (self::isInk($canvas, $x + $bit, $y)) {
                        $byte |= 0x80 >> $bit;
                    }
                }

                $data .= chr($byte);
            }
        }

        return $data;
    }

    /**
     * PNG of the canvas with two colours only, so no client has anything left to
     * decide: every pixel is either ink or paper.
     */
    private static function encode(GdImage $canvas, int $width, int $height): string
    {
        $image = imagecreate($width, $height);

        // The first colour of a palette image is the background: white paper.
        imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 0, 0, 0);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (self::isInk($canvas, $x, $y)) {
                    imagesetpixel($image, $x, $y, $ink);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        imagedestroy($image);

        return $png;
    }

    /**
     * Whether the printer puts a dot there: white is paper, and anything else —a
     * colour, a grey, a shadow— is the single ink the head has.
     *
     * The canvas is opaque (a transparent logo is blended over white paper when
     * it is drawn), so every pixel has a colour to judge.
     */
    private static function isInk(GdImage $canvas, int $x, int $y): bool
    {
        $pixel = imagecolorat($canvas, $x, $y);

        if ($pixel === false) {
            return false;
        }

        return (($pixel >> 16) & 0xFF) < self::WHITE_LEVEL
            || (($pixel >> 8) & 0xFF) < self::WHITE_LEVEL
            || ($pixel & 0xFF) < self::WHITE_LEVEL;
    }

    private static function download(string $url): ?GdImage
    {
        $bytes = self::readBytes($url);

        if ($bytes === null) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if (!$image instanceof GdImage) {
            Log::warning("No se pudo convertir a imagen el archivo del ticket: {$url}");

            return null;
        }

        // `imagecolorat` answers the palette index of a GIF or an 8-bit PNG, not
        // its colour, so the image is flattened to true colour before it is read.
        imagepalettetotruecolor($image);

        return $image;
    }

    /**
     * Bytes of the image, read from the public disk whenever it is one of its
     * files.
     *
     * The images of the business are stored on the public disk of this
     * application, and asking the server for them over HTTP meant a whole
     * request to itself —the slowest step of printing a logo—. Reading the file
     * also keeps the conversion working when the template holds another name of
     * the same server (the IP of the local network, the www of the domain).
     */
    private static function readBytes(string $url): ?string
    {
        $path = PublicDiskFile::readablePath($url);

        if ($path !== null) {
            $bytes = @file_get_contents($path);

            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }

            Log::warning("No se pudo leer la imagen del disco público: {$path}");

            return null;
        }

        try {
            $response = Http::timeout(5)->get($url);
        } catch (Throwable $exception) {
            Log::warning("No se pudo descargar la imagen del ticket para impresión: {$exception->getMessage()}");

            return null;
        }

        if (!$response->successful()) {
            Log::warning("La imagen del ticket respondió {$response->status()}: {$url}");

            return null;
        }

        return $response->body();
    }
}
