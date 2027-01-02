<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Tracker\MapPeaks;
use Illuminate\Console\Command;

class TrackerMapPeaks extends Command
{
    protected $signature = 'tracker:map-peaks {--all : Alles neu rechnen statt nur neuer Sitzungen}';

    protected $description = 'Meiste gleichzeitige Spieler je Map für die Dateiseiten fortschreiben';

    public function handle(): int
    {
        $start = microtime(true);
        // Beim allerersten Mal gibt es noch nichts zum Fortschreiben
        $all = $this->option('all') || Setting::get(MapPeaks::LAST_ID) === null;
        $servers = $all
            ? MapPeaks::rebuild(fn ($server, $maps) => $this->line("Server {$server}: {$maps} Maps", null, 'v'))
            : MapPeaks::update();

        $this->info($servers === null
            ? 'Es läuft schon eine Berechnung.'
            : sprintf('%d Server %s in %.1f s', $servers, $all ? 'neu gerechnet' : 'fortgeschrieben', microtime(true) - $start));

        return self::SUCCESS;
    }
}
