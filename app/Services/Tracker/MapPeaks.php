<?php

namespace App\Services\Tracker;

use App\Models\Setting;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Meiste gleichzeitige Spieler je Map und Server (alle Zeiten), gespeichert in tracker_map_peaks.
 *
 * Früher las jede Dateiseite dafür alle Sitzungen (1,6 s). Der Wert kann nur steigen, wenn eine Sitzung beginnt;
 * update() rechnet deshalb nur den Zeitraum neuer Sitzungen nach. rebuild() rechnet alles neu, Server für Server,
 * und gleicht damit auch gelöschte Sitzungen (Bots, entfernte Server) wieder ab.
 */
class MapPeaks
{
    /** Bis zu dieser Sitzung ist alles eingerechnet; fehlt der Wert, gab es noch keinen vollen Lauf. */
    public const LAST_ID = 'tracker_map_peaks_last_id';

    /** Nummern werden nicht immer in ihrer Reihenfolge gespeichert, darum ein Stück doppelt lesen. */
    private const OVERLAP = 500;

    /** Spitzenwert einer Map über alle Server; null, solange noch nie alles gerechnet wurde. */
    public static function peak(string $map): ?int
    {
        if (self::lastId() === null) {
            return null;
        }

        return (int) DB::table('tracker_map_peaks')->where('map_name', $map)->max('peak');
    }

    /** Neue Sitzungen einrechnen. Gibt die Zahl der betroffenen Server zurück; null = zuerst rebuild(), oder es läuft gerade einer. */
    public static function update(): ?int
    {
        return self::exclusive(function () {
            $last = self::lastId();
            if ($last === null) {
                return null;
            }
            $max = (int) DB::table('tracker_player_sessions')->max('id');
            $since = DB::table('tracker_player_sessions')
                ->where('id', '>', $last - self::OVERLAP)->where('id', '<=', $max)->whereNotNull('map_name')
                ->groupBy('server_id')->selectRaw('server_id, MIN(started_at) AS since')->pluck('since', 'server_id');

            foreach ($since as $server => $from) {
                // Wer vor dem Zeitraum gegangen ist, zählt darin nicht mit (2 Stunden Reserve für Zeitumstellungen)
                $from = date('Y-m-d H:i:s', strtotime($from) - 7200);
                self::store($server, self::sweep(fn ($q) => $q->where('server_id', $server)
                    ->where(fn ($w) => $w->whereNull('ended_at')->orWhere('ended_at', '>=', $from))));
            }
            self::remember($max);

            return $since->count();
        });
    }

    /** Alles neu rechnen, ein Server nach dem anderen. */
    public static function rebuild(?callable $progress = null): ?int
    {
        return self::exclusive(function () use ($progress) {
            $max = (int) DB::table('tracker_player_sessions')->max('id');
            $servers = DB::table('tracker_servers')->orderBy('id')->pluck('id');
            foreach ($servers as $server) {
                $peaks = self::sweep(fn ($q) => $q->where('server_id', $server));
                DB::transaction(function () use ($server, $peaks) {
                    DB::table('tracker_map_peaks')->where('server_id', $server)->update(['peak' => 0]);
                    self::store($server, $peaks);
                });
                $progress && $progress($server, count($peaks));
            }
            self::remember($max);

            return $servers->count();
        });
    }

    /**
     * Kommen und Gehen der Reihe nach zusammenzählen; bei gleicher Sekunde zählt das Kommen zuerst.
     * Offene Sitzungen brauchen kein Ende: es läge nach allem anderen und ändert den Höchstwert nicht.
     *
     * @return array<string, int> Map => Spitze
     */
    private static function sweep(callable $where): array
    {
        $sessions = fn (): Builder => tap(DB::table('tracker_player_sessions')->whereNotNull('map_name'), $where);
        $events = $sessions()->selectRaw('map_name, started_at AS ts, 1 AS d, id AS sid')
            ->unionAll($sessions()->whereNotNull('ended_at')->selectRaw('map_name, ended_at AS ts, -1 AS d, id AS sid'));
        $running = DB::query()->fromSub($events, 'ev')
            ->selectRaw('map_name, SUM(d) OVER (PARTITION BY map_name ORDER BY ts, d DESC, sid ROWS UNBOUNDED PRECEDING) AS c');

        return DB::query()->fromSub($running, 'sweep')->groupBy('map_name')
            ->selectRaw('map_name, MAX(c) AS peak')->pluck('peak', 'map_name')->map(fn ($peak) => (int) $peak)->all();
    }

    /** Ein gespeicherter höherer Wert bleibt stehen. */
    private static function store(int $server, array $peaks): void
    {
        $higher = DB::getDriverName() === 'sqlite' ? 'MAX(peak, excluded.peak)' : 'GREATEST(peak, VALUES(peak))';
        $rows = [];
        foreach ($peaks as $map => $peak) {
            $rows[] = ['map_name' => (string) $map, 'server_id' => $server, 'peak' => max(0, $peak)];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('tracker_map_peaks')->upsert($chunk, ['server_id', 'map_name'], ['peak' => DB::raw($higher)]);
        }
    }

    private static function lastId(): ?int
    {
        return Setting::get(self::LAST_ID);
    }

    private static function remember(int $id): void
    {
        if (self::lastId() !== $id) {
            Setting::set(self::LAST_ID, $id, 'integer', 'tracker');
        }
    }

    private static function exclusive(callable $fn): mixed
    {
        $result = Cache::lock('tracker:map-peaks', 3600)->get($fn);

        return $result === false ? null : $result;
    }
}
