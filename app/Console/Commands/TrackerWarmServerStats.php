<?php

namespace App\Console\Commands;

use App\Services\Tracker\ServerLifetimeStats;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hält die Lebenszeit-Statistiken (Hall of Fame usw.) aktiver Enhanced-Tracker-
 * Server im Cache vorgewärmt, damit /servers/{id} nie kalt berechnet werden muss.
 */
class TrackerWarmServerStats extends Command
{
    protected $signature = 'tracker:warm-server-stats {--hours=48 : Server mit Matches in diesem Zeitraum} {--server= : nur diese Server-ID}';

    protected $description = 'Lebenszeit-Statistiken aktiver Enhanced-Tracker-Server vorberechnen (Cache)';

    public function handle(): int
    {
        $start = microtime(true);
        $ids = $this->option('server')
            ? [(int) $this->option('server')]
            : DB::table('tracker_matches')
                ->where('started_at', '>=', now()->subHours((int) $this->option('hours')))
                ->groupBy('server_id')
                ->selectRaw('server_id, MAX(ended_at) AS last_end')
                ->pluck('last_end', 'server_id')
                ->filter(fn ($lastEnd, $id) => $this->isOutdated((int) $id, $lastEnd))
                ->keys()
                ->all();

        foreach ($ids as $id) {
            $t = microtime(true);
            ServerLifetimeStats::refresh((int) $id);
            $this->line(sprintf('Server %d: %.0f ms', $id, (microtime(true) - $t) * 1000), null, 'v');
        }

        $this->info(sprintf('%d Server vorberechnet in %.1f s', count($ids), microtime(true) - $start));

        return self::SUCCESS;
    }

    /** Nur rechnen, wenn seit dem letzten Mal ein Match zu Ende ging (5 Minuten für Nachzügler), sonst alle 6 Stunden. */
    private function isOutdated(int $serverId, ?string $lastEnd): bool
    {
        $computed = ServerLifetimeStats::computedAt($serverId);

        return $computed < now()->subHours(6)->getTimestamp()
            || ($lastEnd !== null && $computed < Carbon::parse($lastEnd)->addMinutes(5)->getTimestamp());
    }
}
