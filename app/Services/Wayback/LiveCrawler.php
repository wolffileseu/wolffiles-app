<?php

namespace App\Services\Wayback;

use App\Models\WaybackPage;
use App\Models\WaybackSite;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Archiviert Websites, die noch online sind, direkt vom Original-Server
 * (statt über archive.org). Höflich: robots.txt, höchstens 1 Anfrage/Sekunde je Website.
 */
class LiveCrawler
{
    public const UA = 'WolffilesArchive/1.0 (+https://wayback.wolffiles.eu; game community archive)';

    /** Sicherheitsgrenze gegen endlose Kalender/Filter-Seiten */
    public const MAX_PAGES = 30000;

    /** Live nicht (mehr) da, aber archive.org kennt die Adresse → der archive.org-Crawler übernimmt */
    public const MISS = 'live-miss';

    private array $lastRequest = [];

    public function __construct(private WaybackArchive $archive) {}

    /** Neu (oder erneut) archivieren: alles wieder einreihen und mit der Startseite beginnen. */
    public function start(WaybackSite $site): void
    {
        // Nur selbst Geholtes erneuern; Seiten aus archive.org bleiben, bis der Live-Abruf sie ersetzt
        $site->pages()->where('s3_key', 'like', '%/live-%')->update(['status' => 'pending', 'attempts' => 0, 'error' => null]);
        $site->pages()->where('status', 'failed')->where('error', 'not like', 'robots%')->update(['status' => 'pending', 'attempts' => 0, 'error' => null]);
        $this->enqueue($site, 'https://' . $site->domain . '/', false);
        // Startseite immer frisch holen – von ihr aus wird die Website durchsucht
        [$rh, $rp] = WaybackUrl::split('https://' . $site->domain . '/');
        $site->pages()->where('url_hash', WaybackUrl::hash($rh, $rp))->update(['status' => 'pending', 'attempts' => 0, 'error' => null,
            'original' => 'https://' . $site->domain . '/']);
        Cache::forget("wayback:live-robots:{$site->domain}");
        $site->forceFill(['status' => 'crawling', 'last_error' => null])->save();
    }

    /** Arbeitet bis $until; true = es gibt noch Arbeit. */
    public function crawl(WaybackSite $site, float $until): bool
    {
        while (microtime(true) < $until) {
            if (Cache::get("wayback:live-pause:{$site->id}", 0) > time()) {
                return true;
            }
            $page = WaybackPage::with('site')->where('site_id', $site->id)->where('status', 'pending')
                ->where(fn ($q) => $q->whereNull('error')->orWhere('error', '!=', self::MISS))->crawlOrder()->first();
            if (! $page) {
                $this->archive->refreshStats($site);
                $site->forceFill(['status' => 'done', 'crawled_at' => now()])->save();
                Cache::forget('wayback:hosts');

                return false;
            }
            $this->fetch($site, $page);
        }

        return true;
    }

    public function fetch(WaybackSite $site, WaybackPage $page): void
    {
        $own = $this->isOwn($site, $page->host);
        if ($own && ! $this->allowed($page->host, $page->path)) {
            $this->miss($page, 'robots.txt verbietet den Abruf');

            return;
        }
        // Host war mehrfach gar nicht erreichbar (DNS weg, Timeout) → nicht jede Seite einzeln abwarten
        if (Cache::get('wayback:live-dead:' . $page->host, 0) >= 3) {
            $this->miss($page, 'Server nicht erreichbar');

            return;
        }
        $this->pace($page->host);
        $tmp = tempnam(sys_get_temp_dir(), 'wl');
        try {
            try {
                $res = Http::withUserAgent(self::UA)->timeout(180)->connectTimeout(15)
                    ->withOptions(['sink' => $tmp, 'allow_redirects' => ['max' => 6, 'track_redirects' => true]])
                    ->get($page->original);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                // https geht nicht (altes Zertifikat, kein TLS) → einmal mit http versuchen
                if (str_starts_with($page->original, 'https://') && $page->attempts === 0) {
                    // Gleich erneut versuchen, nicht erst nach allen anderen Adressen (Startseite!)
                    $page->forceFill(['original' => 'http://' . substr($page->original, 8), 'error' => 'https nicht erreichbar'])->save();
                    $page->attempts = 1;
                    $this->fetch($site, $page);

                    return;
                }
                Cache::put('wayback:live-dead:' . $page->host, Cache::get('wayback:live-dead:' . $page->host, 0) + 1, 86400);
                throw $e;
            }
            Cache::forget('wayback:live-dead:' . $page->host);

            if (in_array($res->status(), [429, 503], true)) {
                if ($own) {
                    // Eigener Server möchte langsamer: Website 10 Minuten in Ruhe lassen
                    Cache::put("wayback:live-pause:{$site->id}", time() + 600, 660);
                }
                // Zählt als Versuch, sonst blockiert eine einzelne Adresse die Website für immer
                throw new \RuntimeException('HTTP ' . $res->status());
            }
            if (in_array($res->status(), [404, 410], true)) {
                $this->miss($page, 'HTTP ' . $res->status());

                return;
            }
            if (! $res->successful()) {
                throw new \RuntimeException('HTTP ' . $res->status());
            }

            $history = $res->header('X-Guzzle-Redirect-History');
            $history = $history ? array_map('trim', explode(',', $history)) : [];
            $final = $history ? end($history) : $page->original;
            [$fh, $fp] = WaybackUrl::split($final);
            if (! $this->isOwn($site, $fh) && $own) {
                // Leitet auf eine fremde Website weiter → nur die Weiterleitung merken
                $page->forceFill(['status' => 'done', 'redirect_to' => mb_substr($final, 0, 4000), 'size' => 0, 's3_key' => null,
                    'timestamp' => now()->format('YmdHis'), 'error' => null])->save();

                return;
            }

            $size = filesize($tmp);
            if ($size > WaybackArchive::MAX_BYTES) {
                throw new \RuntimeException('zu groß (' . round($size / 1048576) . ' MB)');
            }
            $mime = mb_substr(explode(';', $res->header('Content-Type') ?: 'application/octet-stream')[0], 0, 120);
            $page->forceFill(['mime' => $mime, 'original' => mb_substr($final, 0, 4000), 'timestamp' => now()->format('YmdHis'), 'redirect_to' => null]);

            // Downloads, die Wolffiles schon hat → unser Link statt Kopie
            if ($page->isDownload()) {
                $sha = hash_file('sha256', $tmp);
                $fileId = DB::table('files')->where('file_hash', $sha)->value('id');
                $page->forceFill(['sha256' => $sha, 'file_id' => $fileId]);
                if ($fileId) {
                    $page->forceFill(['s3_key' => null, 'size' => $size, 'status' => 'done', 'error' => null])->save();

                    return;
                }
            }

            $key = 'wayback/' . $site->domain . '/live-' . sha1_file($tmp);
            $disk = Storage::disk('s3');
            if (! $disk->exists($key)) {
                $stream = fopen($tmp, 'rb');
                $disk->writeStream($key, $stream, ['ContentType' => $mime, 'visibility' => 'private']);
                is_resource($stream) && fclose($stream);
            }
            $isHtml = str_contains($mime, 'html');
            $head = ($isHtml || str_contains($mime, 'css')) ? (string) file_get_contents($tmp, false, null, 0, 3_000_000) : '';
            $page->forceFill([
                's3_key' => $key, 'size' => $size, 'status' => 'done', 'error' => null, 'scan_status' => null, 'scanned_at' => null,
                'title' => $isHtml ? WaybackArchive::titleOf(substr($head, 0, 200000)) : null,
            ])->save();

            if ($page->isDownload() && ! $page->file_id) {
                $this->archive->importToFilebase($page, $key, $size, (string) $page->sha256);
            }
            if ($head !== '') {
                $this->archive->discover($page, $head, $isHtml); // Bilder, Styles, Skripte
                if ($isHtml && $own) {
                    $this->discoverLinks($site, $page, $head);
                }
            }
        } catch (\Throwable $e) {
            $tries = $page->attempts + 1;
            if ($tries >= 4) {
                $this->miss($page->fresh() ?? $page, mb_substr($e->getMessage(), 0, 300));
            } else {
                $page->forceFill(['attempts' => $tries, 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
            }
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Live nicht zu bekommen: Kennt archive.org die Adresse, holt sie der archive.org-Crawler;
     * gibt es schon einen archivierten Stand, bleibt der; sonst Fehler.
     */
    private function miss(WaybackPage $page, string $why): void
    {
        if ($page->digest) {
            $page->forceFill(['status' => 'pending', 'attempts' => 0, 'error' => self::MISS])->save();
        } elseif ($page->s3_key || $page->redirect_to) {
            $page->forceFill(['status' => 'done', 'error' => 'live: ' . $why])->save();
        } else {
            $page->forceFill(['status' => 'failed', 'attempts' => $page->attempts + 1, 'error' => $why])->save();
        }
    }

    /** Links und Frames auf derselben Website einreihen. */
    private function discoverLinks(WaybackSite $site, WaybackPage $page, string $body): void
    {
        if ($site->pages()->count() >= self::MAX_PAGES) {
            return;
        }
        preg_match_all('/<(?:a|area|frame|iframe)\b[^>]*?\b(?:href|src)\s*=\s*["\']?([^"\'\s>]+)/i', $body, $m);
        $base = $page->original;
        if (preg_match('/<base\b[^>]*href\s*=\s*["\']?([^"\'\s>]+)/i', $body, $b)) {
            $base = WaybackArchive::resolve($base, html_entity_decode($b[1])) ?? $base;
        }
        $rows = [];
        $now = now();
        foreach (array_unique($m[1]) as $u) {
            $abs = WaybackArchive::resolve($base, html_entity_decode(trim($u), ENT_QUOTES));
            if (! $abs || ! preg_match('#^https?://#i', $abs) || strlen($abs) > 2000) {
                continue;
            }
            $abs = explode('#', $abs)[0];
            [$host, $path] = WaybackUrl::split($abs);
            if (! $this->isOwn($site, $host)) {
                continue;
            }
            $h = WaybackUrl::hash($host, $path);
            $rows[$h] = [
                'site_id' => $site->id, 'url_hash' => $h, 'host' => $host, 'path' => mb_substr($path, 0, 4000),
                'original' => $abs, 'timestamp' => $page->timestamp, 'mime' => null, 'digest' => null,
                'status' => 'pending', 'low_priority' => WaybackUrl::isJunk($path), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if ($rows) {
            DB::table('wayback_pages')->insertOrIgnore(array_values($rows));
        }
    }

    private function enqueue(WaybackSite $site, string $url, bool $low): void
    {
        [$host, $path] = WaybackUrl::split($url);
        $now = now();
        DB::table('wayback_pages')->insertOrIgnore([
            'site_id' => $site->id, 'url_hash' => WaybackUrl::hash($host, $path), 'host' => $host, 'path' => $path,
            'original' => $url, 'timestamp' => $now->format('YmdHis'), 'mime' => null, 'digest' => null,
            'status' => 'pending', 'low_priority' => $low, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function isOwn(WaybackSite $site, string $host): bool
    {
        $host = WaybackUrl::cleanDomain($host);

        return $host === $site->domain || ($site->include_subdomains && str_ends_with($host, '.' . $site->domain));
    }

    /** Abstand je Server: 1 s, oder mehr, wenn robots.txt ein Crawl-delay verlangt (max. 10 s). */
    private function pace(string $host): void
    {
        $gap = min(10.0, max(1.0, (float) ($this->robots($host)['delay'] ?? 1)));
        $wait = ($this->lastRequest[$host] ?? 0) + $gap - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
        $this->lastRequest[$host] = microtime(true);
    }

    public function allowed(string $host, string $path): bool
    {
        foreach ($this->robots($host)['disallow'] ?? [] as $rule) {
            if (preg_match($rule, $path)) {
                return false;
            }
        }

        return true;
    }

    /** robots.txt-Regeln für "*" und uns, einen Tag gemerkt. */
    private function robots(string $host): array
    {
        return Cache::remember("wayback:live-robots:{$host}", 86400, function () use ($host) {
            try {
                $res = Http::withUserAgent(self::UA)->timeout(20)->connectTimeout(10)->get('https://' . $host . '/robots.txt');
                if (! $res->successful()) {
                    $res = Http::withUserAgent(self::UA)->timeout(20)->connectTimeout(10)->get('http://' . $host . '/robots.txt');
                }
                $txt = $res->successful() && ! str_contains((string) $res->header('Content-Type'), 'html') ? $res->body() : '';
            } catch (\Throwable) {
                $txt = '';
            }

            return self::parseRobots($txt);
        });
    }

    public static function parseRobots(string $txt): array
    {
        $groups = [];
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\R/', $txt) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($v);

                continue;
            }
            $inRules = true;
            foreach ($agents as $a) {
                $groups[$a][] = [$k, $v];
            }
        }
        // Eigene Gruppe hat Vorrang vor "*"
        $mine = null;
        foreach ($groups as $a => $rules) {
            if ($a !== '*' && (str_contains('wolffilesarchive', $a) || str_contains($a, 'wolffiles'))) {
                $mine = $rules;
            }
        }
        $rules = $mine ?? ($groups['*'] ?? []);
        $out = ['disallow' => [], 'delay' => 1];
        foreach ($rules as [$k, $v]) {
            if ($k === 'disallow' && $v !== '') {
                $re = preg_quote($v, '#');
                $re = str_replace(['\*', '\$'], ['.*', '$'], $re);
                $out['disallow'][] = '#^' . $re . '#';
            } elseif ($k === 'crawl-delay' && is_numeric($v)) {
                $out['delay'] = (float) $v;
            }
        }

        return $out;
    }
}
