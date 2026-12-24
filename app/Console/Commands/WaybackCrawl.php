<?php

namespace App\Console\Commands;

use App\Models\WaybackPage;
use App\Models\WaybackSite;
use App\Services\Wayback\WaybackArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Archiviert Websites für wayback.wolffiles.eu. Läuft minütlich mit Zeitbudget:
 * neue Domains → Adressliste (CDX) holen, danach Seiten nach und nach laden.
 */
class WaybackCrawl extends Command
{
    protected $signature = 'wayback:crawl
        {domain? : Nur diese Domain}
        {--budget=50 : Sekunden Laufzeit}
        {--delay=0 : Pause zwischen Abrufen in ms}
        {--parallel=1 : Gleichzeitige Downloads}
        {--workers=1 : Anzahl paralleler Crawler (teilen sich die archive.org-Taktung)}
        {--worker=0 : Nummer dieses Crawlers (0 … workers-1)}
        {--discover : Bilder/Styles aus bereits geladenen Seiten nachträglich einsammeln}
        {--prune : Adressen bereinigen und Übersprungenes/Fehlgeschlagenes wieder einreihen}';

    protected $description = 'Websites aus der Wayback Machine ins Wolffiles-Archiv übernehmen';

    public function handle(WaybackArchive $archive): int
    {
        if ($this->option('prune')) {
            // Alte Einträge mit Session-ID auf die bereinigte Adresse umstellen (Duplikate fallen weg)
            $fixed = 0;
            WaybackPage::where(fn ($q) => $q->where('path', 'like', '%sid=%')->orWhere('path', 'like', '%PHPSESSID=%')->orWhere('path', 'like', '%s=%')->orWhere('path', 'like', '%&amp;%'))
                ->select(['id', 'site_id', 'host', 'path', 'status'])->chunkById(1000, function ($pages) use (&$fixed) {
                    foreach ($pages as $p) {
                        $clean = \App\Services\Wayback\WaybackUrl::stripSession($p->path);
                        if ($clean === $p->path) {
                            continue;
                        }
                        $hash = \App\Services\Wayback\WaybackUrl::hash($p->host, $clean);
                        $dup = WaybackPage::where('site_id', $p->site_id)->where('url_hash', $hash)->where('id', '!=', $p->id)->exists();
                        if ($dup) {
                            $p->status === 'pending' ? $p->delete() : null;
                        } else {
                            $p->forceFill(['path' => $clean, 'url_hash' => $hash])->save();
                        }
                        $fixed++;
                    }
                });
            $this->info("{$fixed} Adressen mit Session-ID bereinigt");

            // Archive.org-Links (/web/2011…im_/http://…) auf die echte Adresse umstellen
            $unwrapped = 0;
            WaybackPage::where('path', 'like', '/web/%')->whereIn('status', ['pending', 'failed'])
                ->select(['id', 'site_id', 'host', 'path', 'original', 'status'])->chunkById(1000, function ($pages) use (&$unwrapped) {
                    foreach ($pages as $p) {
                        $url = WaybackArchive::unwrap('http://' . $p->host . $p->path);
                        if (! preg_match('#^https?://#', $url) || str_contains($url, '/web/')) {
                            continue;
                        }
                        [$host, $path] = \App\Services\Wayback\WaybackUrl::split($url);
                        $hash = \App\Services\Wayback\WaybackUrl::hash($host, $path);
                        if (WaybackPage::where('site_id', $p->site_id)->where('url_hash', $hash)->where('id', '!=', $p->id)->exists()) {
                            $p->delete();
                        } else {
                            $p->forceFill(['host' => $host, 'path' => $path, 'url_hash' => $hash, 'original' => $url,
                                'digest' => null, 'status' => 'pending', 'attempts' => 0, 'error' => null])->save();
                        }
                        $unwrapped++;
                    }
                });
            $this->info("{$unwrapped} archive.org-Links ausgepackt");

            // Nichts auslassen: Übersprungenes und Fehlgeschlagenes wieder einreihen (Unwichtiges zuletzt)
            $n = 0;
            WaybackPage::whereIn('status', ['pending', 'skipped'])->select(['id', 'path'])->chunkById(1000, function ($pages) use (&$n) {
                $low = $pages->filter(fn ($p) => \App\Services\Wayback\WaybackUrl::isJunk($p->path))->pluck('id');
                WaybackPage::whereIn('id', $low)->update(['status' => 'pending', 'low_priority' => true]);
                $n += $low->count();
            });
            $f = WaybackPage::where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0]);
            WaybackSite::where('status', 'done')->whereHas('pages', fn ($q) => $q->where('status', 'pending'))->update(['status' => 'crawling']);
            $this->info("{$n} unwichtige Adressen (kommen zuletzt), {$f} fehlgeschlagene wieder eingereiht");

            return self::SUCCESS;
        }
        if ($this->option('discover')) {
            $n = 0;
            WaybackPage::with('site')->where('status', 'done')->whereNotNull('s3_key')
                ->when($this->argument('domain'), fn ($q, $d) => $q->whereHas('site', fn ($s) => $s->where('domain', $d)))
                ->where(fn ($q) => $q->where('mime', 'like', '%html%')->orWhere('mime', 'like', '%css%'))
                ->chunkById(200, function ($pages) use ($archive, &$n) {
                    foreach ($pages as $p) {
                        $body = (string) \Illuminate\Support\Facades\Storage::disk('s3')->get($p->s3_key);
                        $archive->discover($p, $body, $p->isHtml());
                        $n++;
                    }
                });
            $this->info("{$n} Seiten durchsucht");

            return self::SUCCESS;
        }

        $until = microtime(true) + (int) $this->option('budget');
        if (Cache::get('wayback:throttled-until', 0) > time()) {
            $this->line('archive.org drosselt gerade – später weiter.');

            return self::SUCCESS;
        }

        $sites = WaybackSite::query()
            ->when($this->argument('domain'), fn ($q, $d) => $q->where('domain', $d))
            // Auch "fertige" Websites mit offenen Adressen: z. B. Live-Websites, deren alte Seiten archive.org holt,
            // oder nachträglich neu einzureihende Startseiten
            ->where(fn ($q) => $q->whereIn('status', ['queued', 'crawling'])
                ->orWhere(fn ($q) => $q->where('status', 'done')->whereHas('pages', fn ($p) => $p->where('status', 'pending'))))
            ->withCount(['pages as done_count' => fn ($q) => $q->where('status', 'done')])
            ->get()
            // Neue zuerst, dann reihum: wer am wenigsten fertige Seiten hat, ist dran –
            // so bekommt jede Website schnell Startseite und Design, große laufen nebenher weiter
            ->values();
        // Websites ohne fertige Startseite (neu oder nach geänderter Grenze neu eingelesen) zuerst –
        // sonst zeigt die Übersicht dort eine 404, bis alle anderen aufgeholt haben
        $rootless = WaybackPage::where('status', 'pending')->whereIn('site_id', $sites->pluck('id'))
            ->whereIn('path', ['/', '/index.html', '/index.htm', '/index.php'])
            ->distinct()->pluck('site_id')->flip();
        $sites = $sites->sortBy(fn ($s) => $s->status === 'queued' ? -2 : (isset($rootless[$s->id]) ? -1 : $s->done_count))
            ->values();

        // Mehrere Crawler: jeder nimmt nur "seine" Adressen (id modulo workers), Index macht nur Crawler 0.
        // archive.org antwortet oft erst nach Sekunden – so laufen Downloads überlappend, die Taktung (pace) bleibt global.
        $workers = max(1, (int) $this->option('workers'));
        $worker = (int) $this->option('worker') % $workers;

        foreach ($sites as $site) {
            if ($site->source === 'live' && $site->status === 'queued') {
                continue; // startet wayback:live
            }
            if ($site->status === 'queued' && $worker !== 0) {
                continue;
            }
            if ($site->status === 'queued') {
                try {
                    $n = $archive->index($site, fn ($m) => $this->line("{$site->domain}: {$m}"));
                    $site->forceFill(['status' => $n ? 'crawling' : 'done', 'last_error' => $n ? null : 'Keine Seiten bei archive.org gefunden'])->save();
                } catch (\Throwable $e) {
                    // archive.org offline/überlastet → in der Warteschlange lassen und später erneut versuchen
                    $offline = $e instanceof \Illuminate\Http\Client\ConnectionException
                        || ($e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [429, 502, 503, 504], true));
                    if ($offline) {
                        $site->forceFill(['last_error' => 'archive.org gerade nicht erreichbar – neuer Versuch folgt automatisch'])->save();
                        Cache::put('wayback:throttled-until', time() + 900, 960);
                        $this->warn("{$site->domain}: archive.org offline – später erneut");

                        return self::SUCCESS;
                    }
                    $site->forceFill(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
                    $this->error("{$site->domain}: {$e->getMessage()}");

                    continue;
                }
            }

            // Startseite, Styles und Hauptseiten zuerst, dann Skripte und Bilder, dann der Rest
            while (microtime(true) < $until) {
                if (Cache::get('wayback:throttled-until', 0) > time()) {
                    return self::SUCCESS; // ein anderer Crawler wurde gebremst → alle pausieren
                }
                $pages = WaybackPage::with('site')->where('site_id', $site->id)->where('status', 'pending')
                    // Live-Websites: nur, was live nicht mehr zu bekommen ist (den Rest holt wayback:live)
                    ->when($site->source === 'live', fn ($q) => $q->where('error', \App\Services\Wayback\LiveCrawler::MISS))
                    ->when($workers > 1, fn ($q) => $q->whereRaw('id % ? = ?', [$workers, $worker]))
                    ->crawlOrder()
                    ->limit(max(1, (int) $this->option('parallel')))->get();
                if ($pages->isEmpty() && $site->source === 'live') {
                    break; // Status setzt wayback:live
                }
                if ($pages->isEmpty() && $workers > 1 && $site->pages()->where('status', 'pending')->exists()) {
                    break; // Rest gehört anderen Crawlern
                }
                if ($pages->isEmpty()) {
                    $archive->refreshStats($site);
                    $site->forceFill(['status' => 'done', 'crawled_at' => now()])->save();
                    Cache::forget('wayback:hosts');
                    $this->info("{$site->domain}: fertig");
                    break;
                }
                if (! $archive->fetchMany($pages)) {
                    // Gesperrt: Pause wird bei jeder weiteren Sperre länger (5, 10, 20, max. 30 Min.)
                    $streak = (int) Cache::get('wayback:throttle-streak', 0) + 1;
                    Cache::put('wayback:throttle-streak', $streak, 7200);
                    $pause = min(1800, 300 * 2 ** ($streak - 1));
                    Cache::put('wayback:throttled-until', time() + $pause, $pause + 60);
                    $this->warn('archive.org sperrt – Pause ' . round($pause / 60) . ' Minuten');
                    $archive->refreshStats($site);

                    return self::SUCCESS;
                }
                Cache::forget('wayback:throttle-streak');
                usleep((int) $this->option('delay') * 1000);
            }
            $archive->refreshStats($site);
            Cache::forget('wayback:hosts');
            if (microtime(true) >= $until) {
                break;
            }
        }
        Cache::forget('wayback:sites');

        return self::SUCCESS;
    }
}
