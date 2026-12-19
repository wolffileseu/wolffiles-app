<?php

namespace App\Services\Tracker;

use Illuminate\Support\Facades\DB;

/**
 * Letzter bekannter Rohname (mit ^-Farbcodes) je Spieler.
 *
 * Vorher: eine korrelierte Unterabfrage (polled_at = MAX(polled_at) ...) über
 * tracker_player_snapshots (26 Mio. Zeilen) – 6,7 s für 50 Spieler.
 * Jetzt: pro Spieler ein "ORDER BY polled_at DESC LIMIT 1" über den Index
 * (player_id, polled_at), alle in einer UNION-ALL-Abfrage.
 */
class LatestPlayerNames
{
    /**
     * @param  array<int, int|string|null>  $playerIds
     * @return array<int, string>  player_id => Rohname
     */
    public static function forPlayers(array $playerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $playerIds))));
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach (array_chunk($ids, 200) as $chunk) {
            $names += self::fetch($chunk);
        }

        return $names;
    }

    /** @param  array<int, int>  $ids */
    private static function fetch(array $ids): array
    {
        $query = null;
        foreach ($ids as $id) {
            $part = DB::table('tracker_player_snapshots')
                ->select('player_id', 'name')
                ->where('player_id', $id)
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderByDesc('polled_at')
                ->limit(1);

            $query = $query === null ? $part : $query->unionAll($part);
        }

        $names = [];
        foreach ($query->get() as $row) {
            $names[(int) $row->player_id] ??= $row->name;
        }

        return $names;
    }
}
