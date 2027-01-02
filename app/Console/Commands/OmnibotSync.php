<?php

namespace App\Console\Commands;

use App\Services\Omnibot\Library;
use App\Services\OmnibotWaypointService;
use App\Support\WaypointFiles;
use Illuminate\Console\Command;
use Throwable;

class OmnibotSync extends Command
{
    protected $signature = 'omnibot:sync
        {--scan-all : Alle freigegebenen Uploads nach Wegpunkten durchsuchen (Funde gehen an den Admin)}
        {--pull : Änderungen von GitHub holen}
        {--rebuild : Nur das Verzeichnis neu bauen}';

    protected $description = 'Gleicht die Omni-Bot-Wegpunkte mit GitHub ab';

    public function handle(OmnibotWaypointService $service, Library $library): int
    {
        $failed = false;
        try {
            if ($this->option('pull')) {
                $r = $service->sync();
                $this->info("GitHub: {$r['added']} neu, {$r['changed']} geändert, {$r['deleted']} gelöscht, {$r['waiting']} nur hier vorhandene Maps warten auf Freigabe.");
                $this->info('Uploads mit Wegpunkten: '.WaypointFiles::rebuild());
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            $failed = true;
        }
        if ($this->option('scan-all')) {
            $r = $service->scanAll(fn ($file) => $this->line("  {$file->id} {$file->file_name}", null, 'v'));
            $this->info(implode(', ', array_map(fn ($k) => "{$k}: ".count($r[$k]), array_keys($r))));
        }
        foreach (Library::GAMES as $game) {
            $maps = $service->rebuildIndex($game)['maps'];
            $states = array_count_values(array_column($maps, 'state'));
            $this->info(strtoupper($game).': '.count($maps).' Maps ('.implode(', ', array_map(fn ($s, $n) => "{$s} {$n}", array_keys($states), $states)).')');
            $library->fullZip($game); // damit der erste Besucher nicht wartet
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
