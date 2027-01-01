<?php

namespace App\Services\Wayback;

use Illuminate\Support\Facades\Cache;

/**
 * Gemeinsame Bremse aller Abrufe bei archive.org. Wer während einer Sperre alle paar Minuten
 * weiter anklopft, bleibt gesperrt. Deshalb merkt sich die Bremse, wie oft gesperrt wurde:
 * jede Sperre verlängert die Pause und den Abstand, erst viele gelungene Abrufe lockern beides wieder.
 */
class Throttle
{
    /** archive.org sperrt die IP ab ca. 15 Anfragen/Minute → höchstens eine Anfrage alle 4,5 s */
    public const MIN_GAP = 4.5;

    public const MAX_GAP = 40.0;

    public const FIRST_PAUSE = 600;

    public const MAX_PAUSE = 7200;

    /** so viele gelungene Abrufe lockern die Bremse um eine Stufe */
    public const RELAX_AFTER = 40;

    private const KEEP = 7 * 86400;

    public static function paused(): bool
    {
        return Cache::get('wayback:throttled-until', 0) > time();
    }

    public static function gap(): float
    {
        return max(self::MIN_GAP, min(self::MAX_GAP, (float) Cache::get('wayback:gap', self::MIN_GAP)));
    }

    /** Gesperrt (429/503, Verbindung verweigert). Liefert die Pause in Sekunden. */
    public static function hit(): int
    {
        // Mehrere Programme laufen in dieselbe Sperre: nur die erste Meldung zählt
        if (self::paused()) {
            return Cache::get('wayback:throttled-until', 0) - time();
        }
        $level = (int) Cache::get('wayback:throttle-level', 0);
        $pause = (int) min(self::MAX_PAUSE, self::FIRST_PAUSE * 2 ** min($level, 10));
        Cache::put('wayback:throttled-until', time() + $pause, $pause + 60);
        Cache::put('wayback:throttle-level', min($level + 1, 5), self::KEEP);
        Cache::put('wayback:gap', min(self::MAX_GAP, self::gap() * 1.6), self::KEEP);
        Cache::forget('wayback:throttle-ok');

        return $pause;
    }

    /** Abrufe sind durchgekommen */
    public static function ok(int $requests = 1): void
    {
        $n = (int) Cache::get('wayback:throttle-ok', 0) + $requests;
        if ($n < self::RELAX_AFTER) {
            Cache::put('wayback:throttle-ok', $n, self::KEEP);

            return;
        }
        Cache::forget('wayback:throttle-ok');
        Cache::put('wayback:throttle-level', max(0, (int) Cache::get('wayback:throttle-level', 0) - 1), self::KEEP);
        Cache::put('wayback:gap', max(self::MIN_GAP, self::gap() * 0.8), self::KEEP);
    }
}
