<?php

namespace App\Console\Commands;

use App\Services\Tracker\ServerLifetimeStats;
use Illuminate\Console\Command;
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
        $ids = $this->option('server')
            ? [(int) $this->option('server')]
            : DB::table('tracker_matches')
                ->where('started_at', '>=', now()->subHours((int) $this->option('hours')))
                ->distinct()
                ->pluck('server_id')
                ->all();

        $start = microtime(true);
        foreach ($ids as $id) {
            $t = microtime(true);
            ServerLifetimeStats::refresh((int) $id);
            $this->line(sprintf('Server %d: %.0f ms', $id, (microtime(true) - $t) * 1000), null, 'v');
        }

        $this->info(sprintf('%d Server vorberechnet in %.1f s', count($ids), microtime(true) - $start));

        return self::SUCCESS;
    }
}
