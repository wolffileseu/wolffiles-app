<?php

namespace App\Services\Tracker;

use Illuminate\Cache\Repository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Lebenszeit-Statistiken eines Enhanced-Tracker-Servers für /servers/{id}:
 * Hall of Fame (5 Bestenlisten), bester Spieler je Map, Waffen-Meta.
 *
 * Vorher 7 Abfragen mit WHERE match_id IN (<tausende IDs>) – ~20 s pro Aufruf.
 * Jetzt: eine Aggregation (Map × Spieler) über den Index tracker_matches.server_id,
 * Rest in PHP, Ergebnis gecacht (10 min frisch, danach Neuberechnung im Hintergrund).
 */
class ServerLifetimeStats
{
    public const CACHE_VERSION = 1;
    public const FRESH_SECONDS = 600;
    public const STALE_SECONDS = 86400;

    public static function cacheKey(int $serverId): string
    {
        return 'tracker:server:' . $serverId . ':lifetime:v' . self::CACHE_VERSION;
    }

    /** @return array{hallOfFame: array<string, Collection>, serverMapBest: Collection, serverWeaponMeta: Collection} */
    public static function get(int $serverId): array
    {
        return Cache::flexible(
            self::cacheKey($serverId),
            [self::FRESH_SECONDS, self::STALE_SECONDS],
            fn () => self::compute($serverId)
        );
    }

    /** Neu berechnen und in den Cache schreiben (Warm-up per Scheduler). */
    public static function refresh(int $serverId): array
    {
        $stats = self::compute($serverId);
        // Gleiches Format wie Cache::flexible(): Wert + Erstellungszeitpunkt
        Cache::putMany([
            self::cacheKey($serverId) => $stats,
            Repository::FLEXIBLE_CREATED_KEY_PREFIX . self::cacheKey($serverId) => now()->getTimestamp(),
        ], self::STALE_SECONDS);

        return $stats;
    }

    /** @return array{hallOfFame: array<string, Collection>, serverMapBest: Collection, serverWeaponMeta: Collection} */
    public static function compute(int $serverId): array
    {
        // Eine Zeile je (Map, Spieler) über alle Matches >= 30 s dieses Servers.
        $rows = DB::table('tracker_matches as m')
            ->join('tracker_player_match_stats as ms', 'ms.match_id', '=', 'm.id')
            ->join('tracker_players as p', 'p.id', '=', 'ms.player_id')
            ->where('m.server_id', $serverId)
            ->where('m.duration_seconds', '>=', 30)
            ->where('p.is_bot', false)
            ->groupBy('m.map_name', 'p.id', 'p.name_clean', 'p.name_html', 'p.country_code')
            ->select(
                'm.map_name', 'p.id', 'p.name_clean', 'p.name_html', 'p.country_code',
                DB::raw('SUM(ms.kills) as kills'),
                DB::raw('SUM(ms.deaths) as deaths'),
                DB::raw('SUM(ms.objectives_taken) as objectives'),
                DB::raw('SUM(ms.revives_given) as revives'),
                DB::raw('SUM(ms.team_kills) as team_kills'),
                DB::raw('SUM(CASE WHEN ms.accuracy_pct > 0 THEN ms.accuracy_pct ELSE 0 END) as acc_sum'),
                DB::raw('SUM(CASE WHEN ms.accuracy_pct > 0 THEN 1 ELSE 0 END) as acc_n'),
                DB::raw('COUNT(*) as rows_n'),
                DB::raw('COUNT(DISTINCT m.id) as times_played')
            )
            ->get();

        return [
            'hallOfFame'       => $rows->isEmpty() ? [] : self::hallOfFame($rows),
            'serverMapBest'    => self::mapBest($rows),
            'serverWeaponMeta' => self::weaponMeta($serverId),
        ];
    }

    /** @return array<string, Collection> */
    private static function hallOfFame(Collection $rows): array
    {
        $players = [];
        foreach ($rows as $r) {
            $p = $players[$r->id] ??= (object) [
                'id' => (int) $r->id, 'name_clean' => $r->name_clean, 'name_html' => $r->name_html,
                'country_code' => $r->country_code,
                'kills' => 0, 'deaths' => 0, 'objectives' => 0, 'revives' => 0, 'team_kills' => 0,
                'acc_sum' => 0.0, 'acc_n' => 0, 'rows_n' => 0,
            ];
            $p->kills      += (int) $r->kills;
            $p->deaths     += (int) $r->deaths;
            $p->objectives += (int) $r->objectives;
            $p->revives    += (int) $r->revives;
            $p->team_kills += (int) $r->team_kills;
            $p->acc_sum    += (float) $r->acc_sum;
            $p->acc_n      += (int) $r->acc_n;
            $p->rows_n     += (int) $r->rows_n;
        }
        $players = collect($players);

        $board = function (string $field) use ($players): Collection {
            return $players->filter(fn ($p) => $p->{$field} > 0)
                ->sortByDesc($field)->take(10)
                ->map(fn ($p) => self::entry($p, $p->{$field}, $p->rows_n))
                ->values();
        };

        return [
            'killers' => $players->filter(fn ($p) => $p->kills > 0)->sortByDesc('kills')->take(10)
                ->map(fn ($p) => self::entry($p, $p->kills, $p->rows_n, ['deaths_total' => $p->deaths]))
                ->values(),
            'accuracy' => $players->filter(fn ($p) => $p->acc_n >= 3)
                ->map(fn ($p) => self::entry($p, $p->acc_sum / $p->acc_n, $p->acc_n))
                ->sortByDesc('v')->take(10)->values(),
            'objectives'  => $board('objectives'),
            'revivers'    => $board('revives'),
            'teamkillers' => $board('team_kills'),
        ];
    }

    private static function entry(object $p, int|float $v, int $matches, array $extra = []): object
    {
        return (object) array_merge([
            'id' => $p->id, 'name_clean' => $p->name_clean, 'name_html' => $p->name_html,
            'country_code' => $p->country_code, 'v' => $v, 'matches_played' => $matches,
        ], $extra);
    }

    private static function mapBest(Collection $rows): Collection
    {
        return $rows->filter(fn ($r) => $r->map_name !== null)
            ->groupBy('map_name')
            ->map(fn (Collection $g) => $g->sortByDesc(fn ($r) => (int) $r->kills)->first())
            ->map(fn ($r) => (object) [
                'map_name' => $r->map_name, 'player_id' => (int) $r->id,
                'name_clean' => $r->name_clean, 'name_html' => $r->name_html, 'country_code' => $r->country_code,
                'total_kills' => (int) $r->kills, 'total_deaths' => (int) $r->deaths,
                'times_played' => (int) $r->times_played,
            ])
            ->sortByDesc('total_kills')->take(8)->values();
    }

    private static function weaponMeta(int $serverId): Collection
    {
        return DB::table('tracker_match_player_weapon_stats as w')
            ->join('tracker_matches as m', 'm.id', '=', 'w.match_id')
            ->where('m.server_id', $serverId)
            ->select(
                'w.weapon_bit',
                DB::raw('SUM(w.kills) as total_kills'),
                DB::raw('SUM(w.deaths) as total_deaths'),
                DB::raw('SUM(w.hits) as total_hits'),
                DB::raw('SUM(w.atts) as total_atts'),
                DB::raw('SUM(w.headshots) as total_headshots'),
                DB::raw('COUNT(DISTINCT w.player_id) as users')
            )
            ->groupBy('w.weapon_bit')
            ->orderByDesc('total_kills')
            ->limit(6)
            ->get();
    }
}
