<?php

namespace App\Console\Commands;

use App\Support\SymbolGroups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Fast gleiche Bilder der Symbol-Prüfung zu Stapeln zusammenfassen. Entscheidungen bleiben unberührt. */
class SymbolsGroup extends Command
{
    protected $signature = 'symbols:group {--fresh : Abdrücke und Stapel aller Bilder neu berechnen}';

    protected $description = 'Fast gleiche Bilder der Symbol-Prüfung zusammenfassen';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            DB::table('symbol_scan_images')->update(['fingerprint' => null, 'group_id' => null]);
        }
        $done = SymbolGroups::assign();
        $this->info("{$done['images']} Bilder eingeordnet, {$done['joined']} davon zu einem anderen gelegt");

        return self::SUCCESS;
    }
}
