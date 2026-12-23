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
            ->withCount(['pages as done_count' => fn ($q) => $q->where('status', 'done')])
            ->get()
            ->sortBy(fn ($s) => $s->status === 'queued' ? -1 : $s->done_count)
            ->values();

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
