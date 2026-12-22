<?php

namespace App\Services\Wayback;

/**
 * Adressen im Wolffiles-Wayback-Archiv: https://wayback.wolffiles.eu/<host>/<pfad>
 */
class WaybackUrl
{
    public static function domain(): ?string
    {
        $d = config('app.wayback_domain');

        return is_string($d) && $d !== '' ? $d : null;
    }

    public static function base(): string
    {
        return self::domain() ? 'https://' . self::domain() : url('/wayback');
    }

    /** Übersichtsseite im normalen Wolffiles-Layout */
    public static function home(): string
    {
        return rtrim((string) config('app.url'), '/') . '/wayback';
    }

    public static function to(string $host, string $path = ''): string
    {
        return self::base() . '/' . $host . '/' . ltrim($path, '/');
    }

    /** "https://www.NoQuarter.org/forum" → "noquarter.org" */
    public static function cleanDomain(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('#^[a-z]+://#', '', $value);
        $value = explode('/', $value)[0];
        $value = preg_replace('/:\d+$/', '', $value);

        return preg_replace('/^www\d?\./', '', $value);
    }

    /**
     * Originaladresse → [host, pfad inkl. Query]. Host ohne www und Port.
     */
    public static function split(string $original): array
    {
        $original = preg_replace('#^[a-z]+://#i', '', trim($original));
        $slash = strpos($original, '/');
        $q = strpos($original, '?');
        $cut = $slash === false ? $q : ($q === false ? $slash : min($slash, $q));
        $host = $cut === false ? $original : substr($original, 0, $cut);
        $path = $cut === false ? '/' : substr($original, $cut);
        if ($path === '' || $path[0] === '?') {
            $path = '/' . $path;
        }

        return [self::cleanDomain($host), $path];
    }

    public static function hash(string $host, string $path): string
    {
        return sha1(strtolower($host . $path));
    }
}
