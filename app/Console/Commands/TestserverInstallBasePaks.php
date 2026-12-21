<?php

namespace App\Console\Commands;

use App\Models\Testserver;
use App\Services\TestserverService;
use Illuminate\Console\Command;

/** Legt fehlende Basis-Pakete (RtCW mp_pak*) auf den Testservern ab. */
class TestserverInstallBasePaks extends Command
{
    protected $signature = 'testserver:install-base-paks {server? : ID oder Slug, sonst alle RtCW-Server}';

    protected $description = 'RtCW-Basispakete per Pterodactyl-Pull auf die RtCW-Testserver legen';

    public function handle(TestserverService $service): int
    {
        $query = Testserver::query()->forGame('rtcw');
        if ($s = $this->argument('server')) {
            $query->where(fn ($q) => $q->where('id', $s)->orWhere('slug', $s));
        }
        $servers = $query->get();
        if ($servers->isEmpty()) {
            $this->warn('Kein RtCW-Testserver gefunden');

            return self::SUCCESS;
        }
        $ok = true;
        foreach ($servers as $server) {
            $r = $service->ensureBasePaks($server);
            $this->line(sprintf('%s: %s%s', $server->name, $r['pulled'] ? implode(', ', $r['pulled']) : 'alles vorhanden',
                $r['success'] ? '' : ' – FEHLER: ' . ($r['error'] ?? '')));
            $ok = $ok && $r['success'];
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
