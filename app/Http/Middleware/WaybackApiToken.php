<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Zugang zur Wayback-API: "Authorization: Bearer <Token>". In der .env steht nur der SHA-256-Hash; ohne Eintrag ist die API aus. */
class WaybackApiToken
{
    public function handle(Request $request, Closure $next)
    {
        if (! self::valid((string) config('services.wayback_api.token_hash'), (string) $request->bearerToken())) {
            return response()->json(['error' => 'Zugang fehlt oder ist ungültig'], 401)->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }

    public static function valid(string $hash, string $token): bool
    {
        return strlen($hash) === 64 && strlen($token) >= 32 && hash_equals(strtolower($hash), hash('sha256', $token));
    }
}
