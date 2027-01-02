<?php

namespace App\Console\Commands;

use App\Models\WaybackSite;
use App\Services\Wayback\LiveCrawler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WaybackLive extends Command
{
    protected $signature = 'wayback:live
        {domain? : Nur diese Website}
        {--budget=55 : Sekunden Laufzeit}';

    protected $description = 'Websites, die noch online sind, direkt vom Original-Server archivieren';

    public function handle(LiveCrawler $crawler): int
    {
        $until = microtime(true) + (int) $this->option('budget');
        $sites = WaybackSite::query()
            ->where('source', 'live')
            ->whereIn('status', ['queued', 'crawling'])
            ->when($this->argument('domain'), fn ($q, $d) => $q->where('domain', $d))
            ->get();
        $counts = $sites->count() > 1 ? WaybackSite::pageCounts() : [];
        $sites = $sites->sortBy(fn ($s) => $s->status === 'queued' ? -1 : ($counts[$s->id]['done'] ?? 0))
            ->values();

        // Jede Website liegt auf einem eigenen Server → parallel (je Server weiter höchstens 1 Anfrage/s)
        if (! $this->argument('domain') && $sites->count() > 1) {
            $budget = (int) $this->option('budget');
            $pool = \Illuminate\Support\Facades\Process::pool(function ($pool) use ($sites, $budget) {
                foreach ($sites->take(12) as $site) {
                    $pool->path(base_path())->timeout($budget + 120)
                        ->command([PHP_BINARY, 'artisan', 'wayback:live', $site->domain, '--budget=' . $budget]);
                }
            })->start();
            foreach ($pool->wait() as $result) {
                $this->line(trim($result->output()));
            }

            return self::SUCCESS;
        }

        foreach ($sites as $i => $site) {
            $left = $until - microtime(true);
            if ($left < 2) {
                break;
            }
            if ($site->status === 'queued') {
                $crawler->start($site);
                Cache::forget('wayback:sites');
                $this->line("{$site->domain}: gestartet");
            }
            // Zeit gerecht auf die Websites verteilen (jede eigener Server, je 1 Anfrage/s)
            $slice = max(10, $left / max(1, $sites->count() - $i));
            $more = $crawler->crawl($site, min($until, microtime(true) + $slice));
            $this->line("{$site->domain}: " . ($more ? 'läuft' : 'fertig') . ' (' . $site->pages()->where('status', 'done')->count() . ' fertig)');
        }

        return self::SUCCESS;
    }
}
