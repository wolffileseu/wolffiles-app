<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Top-8-Spieler aller Zeiten je Server (/servers/{id}).
 *
 * Normal nur Server, auf denen seit dem letzten Lauf gespielt wurde; bei allen anderen ändert sich nichts.
 * Einmal täglich alle (--all), damit auch Umbenennungen und zusammengeführte Spieler ankommen.
 */
class RebuildServerTopPlayers extends Command
{
    private const LAST_RUN = 'tracker:top-players:last-run';

    protected $signature = 'tracker:rebuild-top-players {--all : Alle Server neu rechnen}';
    protected $description = 'Rebuild materialized top-8 players snapshot per server';

    public function handle(): int
    {
        $start = microtime(true);
        $now = now();
        $last = $this->option('all') ? null : Cache::get(self::LAST_RUN);

        // Only servers with >= 10 sessions (otherwise not worth ranking)
        $serverIds = DB::table('tracker_player_sessions')
            ->when($last, fn ($q) => $q->whereIn('server_id', $this->playedSince(Carbon::createFromTimestamp($last))))
            ->groupBy('server_id')
            ->havingRaw('COUNT(*) >= 10')
            ->pluck('server_id');

        $inserted = 0;
        foreach ($serverIds as $serverId) {
            $rows = $this->top((int) $serverId, $now);
            DB::transaction(function () use ($serverId, $rows) {
                DB::table('tracker_server_top_players')->where('server_id', $serverId)->delete();
                DB::table('tracker_server_top_players')->insert($rows);
            });
            $inserted += count($rows);
        }
        if (! $last) {
            DB::table('tracker_server_top_players')->where('computed_at', '<', $now->format('Y-m-d H:i:s'))->delete();
        }
        Cache::put(self::LAST_RUN, $now->getTimestamp(), 86400);

        $this->info(sprintf('Done: %d top-player rows for %d servers in %d ms', $inserted, $serverIds->count(), (microtime(true) - $start) * 1000));

        return self::SUCCESS;
    }

    /** Server mit offenen oder seitdem beendeten Sitzungen (5 Minuten Überlappung). */
    private function playedSince(Carbon $last): array
    {
        return DB::table('tracker_player_sessions')->where('ended_at', '>=', $last->subMinutes(5))->select('server_id')
            ->union(DB::table('tracker_player_sessions')->whereNull('ended_at')->select('server_id'))
            ->pluck('server_id')->all();
    }

    private function top(int $serverId, Carbon $now): array
    {
        // Count playtime including currently-live sessions
        // (ended_at IS NULL means still playing → calculate from started_at to now)
        $live = DB::getDriverName() === 'sqlite'
            ? "MAX(CAST((strftime('%s', ?) - strftime('%s', started_at)) / 60 AS INTEGER), 0)"
            : 'GREATEST(TIMESTAMPDIFF(MINUTE, started_at, ?), 0)';
        // Erst die acht Spieler bestimmen, dann ihre Namen holen: mit Namen in der Gruppierung dauert es ein Vielfaches
        $top = DB::table('tracker_player_sessions')
            ->where('server_id', $serverId)
            ->groupBy('player_id')
            ->selectRaw("player_id, MAX(COALESCE(xp, 0)) AS total_xp,
                SUM(CASE WHEN ended_at IS NULL THEN {$live} ELSE COALESCE(duration_minutes, 0) END) AS total_min", [$now->format('Y-m-d H:i:s')])
            // Primary: XP (when Enhanced Tracker is active)
            // Secondary: total playtime (fallback for servers without XP tracking)
            ->orderByDesc('total_xp')
            ->orderByDesc('total_min')
            ->limit(8)
            ->get();
        $players = DB::table('tracker_players')->whereIn('id', $top->pluck('player_id'))->get(['id', 'name_clean', 'name_html'])->keyBy('id');

        return $top->filter(fn ($p) => $players->has($p->player_id))->values()->map(fn ($p, $i) => [
            'server_id'     => $serverId,
            'player_id'     => $p->player_id,
            'rank'          => $i + 1,
            'name_clean'    => $players[$p->player_id]->name_clean,
            'name_html'     => $players[$p->player_id]->name_html,
            'total_xp'      => (int) $p->total_xp,
            'total_minutes' => (int) $p->total_min,
            'computed_at'   => $now,
        ])->all();
    }
}
