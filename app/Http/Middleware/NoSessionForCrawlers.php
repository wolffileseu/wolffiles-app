<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;

/** Suchroboter schicken nie ein Cookie zurück: Ihre Sitzung bleibt im Speicher, sonst liegen bald Millionen Dateien herum. */
class NoSessionForCrawlers
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->isMethodSafe() && ! $request->cookies->has(config('session.cookie')) && Locales::isCrawler($request->userAgent())) {
            config(['session.driver' => 'array']);
        }

        return $next($request);
    }
}
