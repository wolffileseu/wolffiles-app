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

        return [self::cleanDomain($host), self::stripSession($path)];
    }

    /**
     * Unwichtige Adressen (Wiki-Bearbeiten/Versionen, Forum-Formulare, Feeds …),
     * die nur Zeit kosten und keinen Inhalt haben.
     */
    public static function isJunk(string $path): bool
    {
        $p = strtolower(rawurldecode($path));

        return (bool) preg_match(
            '#(action=(edit|history|raw|info|creativecommons|credits|purge|watch|unwatch|delete|protect|submit)'
            . '|[?&](diff|oldid|curid|printable|redirect|feed|hidebots|hideminor|hideliu|hideanons|hidemyself|limit|days|from|returnto|useskin)='
            . '|title=special:(recentchanges|userlogin|search|whatlinkshere|recentchangeslinked|contributions|log|export|random|preferences|watchlist|undelete|booksources|emailuser)'
            . '|/(posting|profile|memberlist|search|login|ucp|groupcp|viewonline|privmsg|report|mcp|faq|register)\.php'
            . '|[?&]mode=(register|sendpassword|editprofile|viewprofile|reply|quote|newtopic|post)'
            . '|[?&]host=\d+(&|$)|[?&]view=(next|previous|print)|[?&]highlight=|[?&]printertopic=|/feed/?$|/trackback/?$|/wp-login\.php|/xmlrpc\.php)#',
            $p
        );
    }

    /** Session-IDs aus Adressen entfernen (phpBB sid=, PHPSESSID …) – sonst tausendfach dieselbe Seite. */
    public static function stripSession(string $path): string
    {
        if (! str_contains($path, '?')) {
            return $path;
        }
        [$base, $q] = explode('?', $path, 2);
        // In HTML-Links steht oft &amp; – der Browser fragt aber mit & an
        $q = str_ireplace('&amp;', '&', $q);
        $parts = array_filter(explode('&', $q), fn ($kv) => ! preg_match('/^(sid|phpsessid|s|sessionid|osCsid|jsessionid)=/i', $kv));

        return $base . ($parts ? '?' . implode('&', $parts) : '');
    }

    public static function hash(string $host, string $path): string
    {
        return sha1(strtolower($host . self::stripSession($path)));
    }
}
