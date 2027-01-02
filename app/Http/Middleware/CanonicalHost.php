<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eine Adresse je Seite: www.<Hauptadresse> und /index.php/… führen dauerhaft zur Hauptadresse.
 * Nur Aufrufe (GET, HEAD) von genau diesen beiden Hosts. Admin, dl, bug, API, Webhooks und Formulare bleiben unberührt.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $base = rtrim((string) config('app.url'), '/');
        $main = strtolower((string) parse_url($base, PHP_URL_HOST));
        $host = strtolower($request->getHost());
        $www = $main !== '' && $host === "www.{$main}";

        if ($request->isMethodSafe() && ($www || $host === $main) && ! $request->query->has('signature')) {
            // Die Adresse, wie sie aufgerufen wurde: Laravel selbst rechnet /index.php schon heraus
            $uri = (string) $request->server('REQUEST_URI', '/');
            $path = preg_replace('~^/index\.php(?=[/?]|$)/?~i', '/', $uri, 1, $index);
            if (($www || $index) && ! preg_match('~^/+(api|livewire[^/]*)(/|$)~i', (string) parse_url("http://x{$path}", PHP_URL_PATH))) {
                return redirect()->away($base.'/'.ltrim((string) $path, '/'), 301);
            }
        }

        return $next($request);
    }
}
