<?php

namespace App\Console\Commands;

use App\Services\StorageStats;
use Illuminate\Console\Command;

class MeasureStorage extends Command
{
    protected $signature = 'stats:storage';

    protected $description = 'Größe von Datenbank und Dateispeicher für die Statistik-Seite zählen';

    public function handle(StorageStats $storage): int
    {
        $s = $storage->measure();
        $this->info(sprintf('Datenbank %s, Dateispeicher %s in %d Dateien', StorageStats::format($s['database']), StorageStats::format($s['total']), $s['objects']));

        return self::SUCCESS;
    }
}
