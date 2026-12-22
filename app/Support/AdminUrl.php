<?php

namespace App\Support;

/**
 * URLs in den Admin-Bereich. Mit ADMIN_DOMAIN (z.B. admin.wolffiles.eu) läuft
 * das Panel auf der Subdomain, sonst unter /admin.
 */
class AdminUrl
{
    public static function domain(): ?string
    {
        $d = config('app.admin_domain');

        return is_string($d) && $d !== '' ? $d : null;
    }

    public static function to(string $path = ''): string
    {
        $path = ltrim($path, '/');

        if ($domain = self::domain()) {
            return 'https://' . $domain . ($path !== '' ? '/' . $path : '');
        }

        return url('/admin' . ($path !== '' ? '/' . $path : ''));
    }

    /** Öffentliche Website (immer die Hauptdomain, auch auf der Admin-Subdomain). */
    public static function website(string $path = ''): string
    {
        return rtrim((string) config('app.url'), '/') . '/' . ltrim($path, '/');
    }
}
