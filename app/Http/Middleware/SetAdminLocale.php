<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprache des Admin-Bereichs (DE/EN/FR), unabhängig von der Website-Sprache.
 * Reihenfolge: ?admin_lang= → Cookie admin_locale → Profil-Sprache → Browser → Deutsch.
 */
class SetAdminLocale
{
    public const LOCALES = [
        'de' => ['Deutsch', 'DE'],
        'en' => ['English', 'EN'],
        'fr' => ['Français', 'FR'],
    ];

    public const COOKIE = 'admin_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(self::LOCALES);

        $switch = $request->query('admin_lang');
        if (is_string($switch) && in_array($switch, $supported, true) && $request->isMethod('GET')) {
            cookie()->queue(self::COOKIE, $switch, 60 * 24 * 365);
            app()->setLocale($switch);

            // Saubere URL ohne den Parameter
            $query = $request->query();
            unset($query['admin_lang']);
            $url = $request->url() . ($query ? '?' . http_build_query($query) : '');

            return redirect()->to($url);
        }

        $locale = $request->cookie(self::COOKIE);

        if (! in_array($locale, $supported, true)) {
            $userLocale = $request->user()?->locale;
            $locale = in_array($userLocale, $supported, true)
                ? $userLocale
                : ($request->getPreferredLanguage($supported) ?? 'de');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
