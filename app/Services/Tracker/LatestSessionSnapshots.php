<?php

namespace App\Services\Tracker;

use Illuminate\Support\Facades\DB;

/**
 * ID des neuesten Snapshots je Spieler-Sitzung.
 *
 * Vorher überall: polled_at = (SELECT MAX(polled_at) ... WHERE session_id = s.session_id),
 * eine korrelierte Unterabfrage je Zeile über tracker_player_snapshots (26 Mio. Zeilen).
 * Jetzt: MAX(id) GROUP BY session_id – der Index auf session_id enthält die id
 * bereits, MariaDB liest also nur den Index. Snapshots werden beim Pollen in
 * zeitlicher Reihenfolge eingefügt, die größte id ist damit der neueste Snapshot.
 */
class LatestSessionSnapshots
{
    /**
     * @param  array<int, int|string|null>  $sessionIds
     * @return array<int, int>  Snapshot-IDs
     */
    public static function ids(array $sessionIds): array
    {
        $sessionIds = array_values(array_unique(array_filter(array_map('intval', $sessionIds))));
        if ($sessionIds === []) {
            return [];
        }

        $ids = [];
        foreach (array_chunk($sessionIds, 500) as $chunk) {
            array_push($ids, ...DB::table('tracker_player_snapshots')
                ->whereIn('session_id', $chunk)
                ->groupBy('session_id')
                ->pluck(DB::raw('MAX(id)'))
                ->map(fn ($id) => (int) $id)
                ->all());
        }

        return $ids;
    }
}
