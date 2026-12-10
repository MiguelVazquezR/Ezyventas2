<?php

namespace App\Services\Printing;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * Black and white version of an image of a template, shared by every client.
 *
 * A thermal printer and a label printer have a single ink, so a colour either
 * becomes a dot or disappears: the orange letter of a logo used to be printed as
 * nothing. The server is the one that knows how the paper will look, so it
 * converts the image once (`MonochromeBitmap`) and every client downloads the
 * same PNG —the desktop plugin, the HTML fallback and the preview in the
 * browser—, and none of them is left deciding on its own which pixels are ink.
 */
class MonochromeImage
{
    /** Route that answers the converted PNG. */
    public const ROUTE = 'print.images.monochrome';

    /**
     * Widest rendering: the widest paper (80 mm) in dots. A bigger picture is
     * only scaled down, never up.
     */
    private const MAX_WIDTH_DOTS = EscPosImageRasterizer::DOTS_80MM;

    /**
     * How long a print client has to download the image. It only lives in the
     * payload of a print, which is sent immediately.
     */
    private const LINK_LIFETIME_MINUTES = 30;

    /** How long the converted image is kept: it depends only on its source. */
    private const CACHE_TTL_HOURS = 24;

    /**
     * URL a client can download the converted image from.
     *
     * Images of another site are returned untouched: the conversion downloads
     * the file, and downloading an arbitrary URL from the server is a hole
     * (SSRF), so only our own images are read.
     *
     * The desktop plugin downloads the image without a session, and the browser
     * preview has one, so the link carries its own signature: it works in both
     * and cannot be guessed.
     */
    public static function printUrl(?string $sourceUrl): ?string
    {
        if ($sourceUrl === null || $sourceUrl === '' || !self::isOwnImage($sourceUrl)) {
            return $sourceUrl;
        }

        return URL::temporarySignedRoute(
            self::ROUTE,
            now()->addMinutes(self::LINK_LIFETIME_MINUTES),
            ['src' => $sourceUrl],
        );
    }

    /**
     * PNG of the image with white paper and black ink only, or null when it
     * cannot be read (a broken logo must never stop a ticket from printing).
     */
    public static function png(string $sourceUrl): ?string
    {
        $key = 'print:monochrome:' . sha1($sourceUrl);
        $cached = Cache::get($key);

        // The cache of the application is a table of the database, whose text
        // column refuses the bytes of a PNG, so the image travels encoded and is
        // decoded on the way out.
        if (is_string($cached) && $cached !== '') {
            $png = base64_decode($cached, true);

            if (is_string($png)) {
                return $png;
            }
        }

        $png = MonochromeBitmap::png($sourceUrl, self::MAX_WIDTH_DOTS);

        if ($png !== null) {
            Cache::put($key, base64_encode($png), now()->addHours(self::CACHE_TTL_HOURS));
        }

        return $png;
    }

    /**
     * Whether the image is one the application may read: the only ones it may
     * convert.
     *
     * The first check is the address of a file of the public disk, wherever it
     * is served from, because the conversion reads it from disk and the host
     * name is then irrelevant —the merchant may have opened the POS through the
     * IP of the local network or the www of the domain, and the template keeps
     * that name. The second one is the host of the application, which is what an
     * image of the gallery answers to.
     */
    public static function isOwnImage(string $sourceUrl): bool
    {
        if (PublicDiskFile::readablePath($sourceUrl) !== null) {
            return true;
        }

        $scheme = parse_url($sourceUrl, PHP_URL_SCHEME);
        $host = parse_url($sourceUrl, PHP_URL_HOST);

        if (!is_string($host) || !in_array(strtolower((string) $scheme), ['http', 'https'], true)) {
            return false;
        }

        return in_array(strtolower($host), self::ownHosts(), true);
    }

    /**
     * Hosts of the application: the one it is served on and the one that serves
     * the files of the public disk.
     *
     * @return array<int, string>
     */
    private static function ownHosts(): array
    {
        $urls = [config('app.url'), config('filesystems.disks.public.url')];

        $hosts = array_filter(array_map(
            fn (mixed $url): ?string => is_string($url) && $url !== ''
                ? parse_url($url, PHP_URL_HOST)
                : null,
            $urls,
        ));

        return array_values(array_unique(array_map(
            fn (string $host): string => strtolower($host),
            $hosts,
        )));
    }
}
