<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HMAC-Pruefung fuer Requests des Discord-Bots.
 * Signiert wird "<timestamp>.<raw body>" -- der Timestamp verhindert Replays.
 */
class VerifySupportBotSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('support.bot_secret');

        if (empty($secret)) {
            return response()->json(['error' => 'Support bot secret not configured'], 503);
        }

        $signature = (string) $request->header('X-Support-Signature');
        $timestamp = (string) $request->header('X-Support-Timestamp');

        if ($signature === '' || $timestamp === '') {
            return response()->json(['error' => 'Missing signature headers'], 401);
        }

        if (! ctype_digit($timestamp)
            || abs(time() - (int) $timestamp) > (int) config('support.signature_ttl', 300)) {
            return response()->json(['error' => 'Signature expired'], 401);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        $provided = str_starts_with($signature, 'sha256=')
            ? substr($signature, 7)
            : $signature;

        if (! hash_equals($expected, $provided)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        return $next($request);
    }
}
