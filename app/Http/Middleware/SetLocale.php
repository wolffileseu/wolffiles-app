<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Locale priority:
     * 1. URL param ?lang=de (explicit switch)
     * 2. User DB preference (logged in)
     * 3. Cookie (returning guest)
     * 4. Session
     * 5. Browser Accept-Language (auto-detect)
     * 6. Default (en)
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = array_keys(config('languages', ['en' => [], 'de' => []]));

        // Suchmaschinen: nur die Adresse entscheidet, nie Cookie, Sitzung oder Accept-Language
        if (Locales::isCrawler($request->userAgent())) {
            $locale = $request->query('lang') ?? $request->query('locale');
            $locale = is_string($locale) && in_array($locale, $supportedLocales, true) ? $locale : Locales::MAIN;
            app()->setLocale($locale);
            $request->attributes->set('locale', $locale);

            return $next($request);
        }

        $locale = null;

        // 1. Explicit switch via URL param
        // ?locale= stand lange in der Seitenleiste des Wikis und steckt noch in geteilten Links
        $wanted = $request->get('lang') ?? $request->query('locale');
        if (is_string($wanted) && in_array($wanted, $supportedLocales, true)) {
            $locale = $wanted;

            cookie()->queue('locale', $locale, 60 * 24 * 365);
            session(['locale' => $locale]);

            if (auth()->check() && auth()->user()->locale !== $locale) {
                auth()->user()->update(['locale' => $locale]);
            }
        }

        // 2. User DB preference
        if (!$locale && auth()->check() && in_array(auth()->user()->locale, $supportedLocales)) {
            $locale = auth()->user()->locale;
        }

        // 3. Cookie
        if (!$locale && $request->cookie('locale') && in_array($request->cookie('locale'), $supportedLocales)) {
            $locale = $request->cookie('locale');
        }

        // 4. Session
        if (!$locale && session('locale') && in_array(session('locale'), $supportedLocales)) {
            $locale = session('locale');
        }

        // 5. Browser Accept-Language auto-detect
        if (!$locale) {
            $browserLocale = $request->getPreferredLanguage($supportedLocales);
            if ($browserLocale && in_array($browserLocale, $supportedLocales)) {
                $locale = $browserLocale;
                cookie()->queue('locale', $locale, 60 * 24 * 365);
                session(['locale' => $locale]);
            }
        }

        // 6. Default
        $locale = $locale ?? config('app.locale', 'en');

        app()->setLocale($locale);
        $request->attributes->set('locale', $locale);
        session(['locale' => $locale]);

        return $next($request);
    }
}
