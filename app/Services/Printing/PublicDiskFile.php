<?php

namespace App\Services\Printing;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Files of the public disk addressed by their URL.
 *
 * The images of a template are stored as an address, and the server used to
 * download them from itself to convert them: a whole HTTP request for a file
 * that was already on disk. That request was the slowest part of printing a
 * logo, and it also decided which images could be converted: an address only
 * counted as its own when the host matched APP_URL, so a merchant who opened
 * the POS from the IP of the local network (or from the www of the domain)
 * stored that name in the template and the image was never converted. The file
 * on disk is the same whatever name it was reached by.
 */
class PublicDiskFile
{
    /**
     * Path of the address inside the public disk (`6914/logo.png`), or null when
     * the address does not point at it.
     */
    public static function relativePath(?string $url): ?string
    {
        $path = is_string($url) ? parse_url($url, PHP_URL_PATH) : null;

        if (!is_string($path) || $path === '') {
            return null;
        }

        $prefix = parse_url((string) config('filesystems.disks.public.url'), PHP_URL_PATH);

        // `php artisan storage:link` exposes the disk at /storage, which is also
        // what the configuration names when APP_URL is empty.
        $prefix = is_string($prefix) && $prefix !== '' ? rtrim($prefix, '/') : '/storage';

        if ($prefix === '' || $prefix === '/') {
            return null;
        }

        if (!str_starts_with($path, $prefix . '/')) {
            return null;
        }

        $relative = rawurldecode(substr($path, strlen($prefix) + 1));

        // `../` would step out of the disk: only plain segments are accepted.
        // The name of the host is not part of the decision: the same file answers
        // to the domain, to the www and to the IP of the local network, and the
        // folders of the gallery are named after the business, so another site
        // does not land on one of them.
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        return $relative;
    }

    /**
     * Absolute path of the file, or null when the disk has no files on this
     * machine (S3) or the address is not one of its own.
     */
    public static function absolutePath(?string $url): ?string
    {
        $relative = self::relativePath($url);

        if ($relative === null || config('filesystems.disks.public.driver') !== 'local') {
            return null;
        }

        try {
            return Storage::disk('public')->path($relative);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Absolute path of a file that is really there, or null.
     */
    public static function readablePath(?string $url): ?string
    {
        $path = self::absolutePath($url);

        return $path !== null && is_file($path) ? $path : null;
    }
}
