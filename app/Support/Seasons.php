<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Saisonale Effekte auf der Website. Schalten sich nach Datum automatisch ein und aus.
 */
class Seasons
{
    /** key => [Effekt, Bezeichnung] in Prioritätsreihenfolge (erster Treffer gewinnt) */
    public const SEASONS = [
        'newyear' => ['fireworks', 'New Year (Dec 31 – Jan 1): fireworks'],
        'et_birthday' => ['confetti', 'Enemy Territory birthday (May 29): confetti'],
        'rtcw_birthday' => ['confetti', 'RtCW birthday (Nov 20): confetti'],
        'easter' => ['eggs', 'Easter (Good Friday – Easter Monday): Easter eggs'],
        'halloween' => ['halloween', 'Halloween (Oct 24 – 31): bats & pumpkins'],
        'christmas' => ['snow', 'Christmas & winter (Dec 1 – Jan 6): snow'],
    ];

    /** Verfügbare Effekte und Logo-Dekos (auch für eigene Anlässe). */
    public const EFFECTS = [
        'snow' => 'Snow', 'fireworks' => 'Fireworks', 'confetti' => 'Confetti', 'eggs' => 'Easter eggs',
        'halloween' => 'Bats & pumpkins', 'hearts' => 'Hearts', 'leaves' => 'Autumn leaves', 'stars' => 'Twinkling stars',
        'balloons' => 'Balloons', 'none' => 'No effect (greeting/logo only)',
    ];

    public const LOGOS = [
        'santa' => 'Santa hat', 'bunny' => 'Bunny ears & egg', 'witch' => 'Witch hat', 'party' => 'Party hat',
        'crown' => 'Crown', 'heart' => 'Heart', 'helmet' => 'Army helmet',
    ];

    /** Standard-Logo-Deko je Effekt */
    private const LOGO_FOR = ['snow' => 'santa', 'eggs' => 'bunny', 'halloween' => 'witch', 'fireworks' => 'party', 'confetti' => 'party'];

    public static function window(string $key, int $year): array
    {
        return match ($key) {
            'newyear' => [Carbon::create($year, 12, 31), Carbon::create($year + 1, 1, 1)->endOfDay()],
            'et_birthday' => [Carbon::create($year, 5, 29), Carbon::create($year, 5, 29)->endOfDay()],
            'rtcw_birthday' => [Carbon::create($year, 11, 20), Carbon::create($year, 11, 20)->endOfDay()],
            'easter' => (function () use ($year) {
                $e = Carbon::createFromTimestamp(easter_date($year), 'UTC')->setTimezone(config('app.timezone'))->startOfDay();

                return [$e->copy()->subDays(2), $e->copy()->addDay()->endOfDay()];
            })(),
            'halloween' => [Carbon::create($year, 10, 24), Carbon::create($year, 10, 31)->endOfDay()],
            'christmas' => [Carbon::create($year, 12, 1), Carbon::create($year + 1, 1, 6)->endOfDay()],
        };
    }

    public static function enabled(string $key): bool
    {
        return (bool) Setting::get('seasons_enabled', true) && (bool) Setting::get('season_' . $key, true);
    }

    /** Aktive Saison (Effekt-Key) für ein Datum, oder null. */
    public static function active(?Carbon $now = null): ?array
    {
        $now ??= now();
        if ($preview = request()?->query('season')) {
            if (isset(self::SEASONS[$preview])) {
                return self::payload($preview, $now);
            }
            if (preg_match('/^custom-(\d+)$/', $preview, $m) && ($ev = \App\Models\SeasonalEvent::find($m[1]))) {
                return self::customPayload($ev);
            }
        }
        if (! (bool) Setting::get('seasons_enabled', true)) {
            return null;
        }
        // Geburtstag des angemeldeten Mitglieds geht vor
        $user = auth()->user();
        if ($user && (bool) Setting::get('season_member_birthday', true) && $user->hasBirthdayToday()) {
            return ['key' => 'member_birthday', 'effect' => 'confetti', 'message' => __('seasonal.birthday_greeting', ['name' => $user->name]), 'logo' => 'party', 'intensity' => 2, 'link' => null];
        }
        // Eigene Anlässe (Admin) haben Vorrang vor den eingebauten
        $events = \Illuminate\Support\Facades\Cache::remember('seasonal_events', 300, fn () => \App\Models\SeasonalEvent::where('is_active', true)->orderByDesc('priority')->orderBy('id')->get());
        foreach ($events as $ev) {
            if ($ev->audience === 'members' && ! $user) {
                continue;
            }
            if ($ev->audience === 'guests' && $user) {
                continue;
            }
            if ($ev->isActiveOn($now)) {
                return self::customPayload($ev);
            }
        }
        foreach (array_keys(self::SEASONS) as $key) {
            if (! self::enabled($key)) {
                continue;
            }
            // Zeitraum kann über den Jahreswechsel gehen → auch Vorjahr prüfen
            foreach ([$now->year, $now->year - 1] as $y) {
                [$from, $to] = self::window($key, $y);
                if ($now->between($from, $to)) {
                    return self::payload($key, $now);
                }
            }
        }

        return null;
    }

    private static function payload(string $key, Carbon $now): array
    {
        $message = match ($key) {
            'et_birthday' => __('seasonal.et_birthday', ['n' => $now->year - 2003]),
            'rtcw_birthday' => __('seasonal.rtcw_birthday', ['n' => $now->year - 2001]),
            'newyear' => __('seasonal.newyear', ['year' => $now->month === 12 ? $now->year + 1 : $now->year]),
            'christmas' => $now->month === 12 && $now->day >= 24 && $now->day <= 26 ? __('seasonal.christmas') : null,
            'easter' => __('seasonal.easter'),
            'halloween' => $now->month === 10 && $now->day === 31 ? __('seasonal.halloween') : null,
            default => null,
        };

        $effect = self::SEASONS[$key][0];

        return ['key' => $key, 'effect' => $effect, 'message' => $message, 'logo' => self::LOGO_FOR[$effect] ?? null, 'intensity' => 2, 'link' => null];
    }

    private static function customPayload(\App\Models\SeasonalEvent $ev): array
    {
        return [
            'key' => 'custom-' . $ev->id . '-' . $ev->updated_at?->timestamp,
            'effect' => $ev->effect,
            'message' => $ev->message(),
            'logo' => $ev->logo,
            'intensity' => (int) $ev->intensity,
            'link' => $ev->link_url,
        ];
    }
}
