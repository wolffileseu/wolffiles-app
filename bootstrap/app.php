<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(\App\Http\Middleware\CanonicalHost::class);
        $middleware->validateCsrfTokens(except: [
            'donate/paypal-ipn',
        ]);
        $middleware->alias(['api.cache' => \App\Http\Middleware\PublicApiCache::class]);
        $middleware->api(append: [
            \App\Http\Middleware\LogApiRequests::class,
        ]);
        $middleware->web(prepend: [\App\Http\Middleware\NoSessionForCrawlers::class], append: [
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\LogoutBlockedUsers::class,
            \App\Http\Middleware\TrackUserActivity::class,
            \App\Http\Middleware\SetLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Die API antwortet auch bei Fehlern mit JSON, selbst wenn der Client kein Accept schickt
        // (sonst: Weiterleitung zur Startseite bei einem falschen Parameter, HTML bei 404 und 429).
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Unbekannte Adressen und zu große Uploads kommen nicht bis SetLocale: Sprache aus Cookie oder Browser.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException|\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request): void {
            if (! $request->attributes->has('locale')) {
                $locales = array_keys(config('languages', ['en' => []]));
                $cookie = $request->cookie('locale');
                if (is_string($cookie) && ! in_array($cookie, $locales, true)) {
                    // Ohne passende Route lief EncryptCookies nicht, der Wert ist noch verschlüsselt.
                    try {
                        $cookie = \Illuminate\Cookie\CookieValuePrefix::validate('locale', app('encrypter')->decrypt($cookie, false), app('encrypter')->getAllKeys());
                    } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                        $cookie = null;
                    }
                }
                app()->setLocale(in_array($cookie, $locales, true) ? $cookie : $request->getPreferredLanguage($locales));
            }
        });

        // Jede Fehlermeldung im Log mit URL und (bei Livewire) aufgerufener Komponente/Methode,
        // damit Fehler wie "Error while loading page" einer Seite/Aktion zugeordnet werden können.
        $exceptions->context(function (): array {
            if (app()->runningInConsole()) {
                return [];
            }
            try {
                $request = request();
                $ctx = ['url' => $request->method() . ' ' . $request->fullUrl()];
                if ($request->headers->has('X-Livewire') || str_contains($request->path(), 'livewire')) {
                    $ctx['referer'] = $request->headers->get('referer');
                    foreach ((array) $request->input('components', []) as $c) {
                        $name = json_decode($c['snapshot'] ?? '{}', true)['memo']['name'] ?? '?';
                        $calls = array_map(
                            fn ($call) => ($call['method'] ?? '?') . '(' . mb_substr(json_encode($call['params'] ?? []), 0, 300) . ')',
                            (array) ($c['calls'] ?? [])
                        );
                        $ctx['livewire'][] = $name . ': ' . implode(', ', $calls);
                    }
                }

                return $ctx;
            } catch (\Throwable) {
                return [];
            }
        });
    })->create();
