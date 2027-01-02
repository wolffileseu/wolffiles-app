<?php

namespace App\Http\Middleware;

use App\Support\ApiDocs;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zwischenspeicher für öffentliche GET-Antworten. Wie lange, steht bei der Adresse in resources/docs/api.php ("cache"),
 * damit die Doku immer stimmt; 0 heißt nie (z. B. die zufällige Datei). Der Header Age sagt, wie alt eine Antwort
 * schon ist; mit max-age zusammen wird nichts älter als angegeben.
 * Nebenbei weist er Parameter ab, die kein Text sind.
 */
class PublicApiCache
{
    /** Gepackt größere Antworten werden nicht gespeichert, nur mit Headern versehen. */
    private const MAX_BYTES = 256 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $seconds = ApiDocs::cacheSeconds('/'.$request->route()->uri());
        if (! $request->isMethodCacheable()) {
            return $next($request);
        }
        // Alle Parameter sind einfache Texte; Listen (?q[]=x) und kaputte Zeichen wären sonst ein Fehler 500
        foreach ($request->query() as $name => $value) {
            if (! mb_check_encoding((string) $name, 'UTF-8') || ($value !== null && ! (is_string($value) && mb_check_encoding($value, 'UTF-8')))) {
                $name = mb_scrub((string) $name);

                return response()->json(['message' => "The {$name} field must be a string.", 'errors' => [$name => ["The {$name} field must be a string."]]], 422);
            }
        }
        if ($seconds <= 0) {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }

        $key = self::key($request);
        $age = 0;
        $hit = Cache::get($key);
        if (is_array($hit)) {
            $age = max(0, min($seconds, time() - $hit['at']));
            $response = JsonResponse::fromJsonString(gzuncompress(base64_decode($hit['body'])));
        } else {
            $response = $next($request);
            if (! $response instanceof JsonResponse || $response->getStatusCode() !== 200) {
                return $response;
            }
            // JSON schrumpft auf etwa ein Achtel; base64, weil nicht jeder Speicher rohe Bytes verträgt
            $body = base64_encode(gzcompress($response->getContent(), 1));
            if (strlen($body) <= self::MAX_BYTES) {
                Cache::put($key, ['body' => $body, 'at' => time()], $seconds);
            }
        }

        $response->setEtag(hash('xxh128', $response->getContent()));
        $response->setCache(['public' => true, 'max_age' => $seconds]);
        $response->headers->set('Age', (string) $age);
        $response->isNotModified($request);

        return $response;
    }

    /** Gleiche Adresse, gleiche Parameter (egal in welcher Reihenfolge) = gleiche Antwort. Der Host steht in den Links. */
    private static function key(Request $request): string
    {
        $query = $request->query();
        ksort($query);

        return 'api:v1:'.hash('xxh128', $request->getSchemeAndHttpHost().'|'.$request->path().'|'.http_build_query($query));
    }
}
