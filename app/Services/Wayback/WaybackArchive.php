<?php

namespace App\Services\Wayback;

use App\Models\WaybackPage;
use App\Models\WaybackSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Holt Seiten einer Domain aus der Internet Archive Wayback Machine und legt sie
 * dauerhaft im S3 ab (wayback/<domain>/<digest>).
 */
class WaybackArchive
{
    public const UA = 'WolffilesWayback/1.0 (+https://wayback.wolffiles.eu; game community archive)';
    public const MAX_BYTES = 600 * 1024 * 1024;

    /** Liste aller Adressen (CDX) holen, je Adresse den letzten Stand im Zeitraum. */
    public function index(WaybackSite $site, ?callable $log = null): int
    {
        $params = [
            'url' => $site->domain,
            'matchType' => $site->include_subdomains ? 'domain' : 'host',
            'output' => 'json',
            'fl' => 'urlkey,timestamp,original,mimetype,statuscode,digest,length',
            // Auch Weiterleitungen: hat eine Seite später nur noch weitergeleitet, zeigen wir das Ziel
            'filter' => 'statuscode:[23]..',
            'collapse' => 'digest',
            'limit' => 25000,
            'showResumeKey' => 'true',
        ];
        if ($site->snapshot_from) {
            $params['from'] = $site->snapshot_from->format('Ymd');
        }
        if ($site->snapshot_to) {
            $params['to'] = $site->snapshot_to->format('Ymd') . '235959';
        }

        $caps = [];
        $resume = null;
        do {
            $q = $params + ($resume ? ['resumeKey' => $resume] : []);
            $res = Http::withUserAgent(self::UA)->timeout(180)->retry(4, 15000)
                ->get('https://web.archive.org/cdx/search/cdx', $q);
            $body = trim($res->body());
            $rows = $body === '' ? [] : json_decode($body, true);
            if (! $res->successful() || ! is_array($rows)) {
                // Ausfall-/Wartungsseite statt Liste → abbrechen statt unvollständigen Index speichern
                throw new \Illuminate\Http\Client\ConnectionException('archive.org CDX nicht verfügbar (HTTP ' . $res->status() . ')');
            }
            $resume = null;
            foreach ($rows as $i => $row) {
                if ($i === 0 && ($row[0] ?? null) === 'urlkey') {
                    continue;
                }
                if (count($row) === 1) {
                    $resume = $row[0] ?: null;

                    continue;
                }
                if ($row === []) {
                    continue;
                }
                [$urlkey, $ts, $original, $mime, $code, $digest, $length] = $row + array_fill(0, 7, null);
                [$host, $path] = WaybackUrl::split($original);
                $h = WaybackUrl::hash($host, $path);
                $redirect = str_starts_with((string) $code, '3');
                $bucket = $redirect ? 'r' : 'ok';
                if (! isset($caps[$h][$bucket]) || $caps[$h][$bucket]['timestamp'] < $ts) {
                    $caps[$h][$bucket] = compact('host', 'path', 'original', 'mime', 'digest') + ['timestamp' => $ts, 'length' => $length];
                }
            }
            $log && $log('CDX: ' . count($caps) . ' Adressen');
        } while ($resume);

        // Je Adresse den neuesten Stand; ist das eine Weiterleitung, bleibt der letzte normale Stand als Rückfall
        $latest = [];
        foreach ($caps as $h => $c) {
            $ok = $c['ok'] ?? null;
            $r = $c['r'] ?? null;
            if ($r && (! $ok || $r['timestamp'] > $ok['timestamp'])) {
                $latest[$h] = ['mime' => 'redirect', 'fallback_timestamp' => $ok['timestamp'] ?? null, 'fallback_digest' => $ok['digest'] ?? null] + $r;
            } else {
                $latest[$h] = $ok + ['fallback_timestamp' => null, 'fallback_digest' => null];
            }
        }

        $now = now();
        foreach (array_chunk($latest, 500, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $h => $r) {
                $rows[] = [
                    'site_id' => $site->id, 'url_hash' => $h, 'host' => $r['host'], 'path' => mb_substr($r['path'], 0, 4000),
                    'original' => mb_substr($r['original'], 0, 4000), 'timestamp' => $r['timestamp'], 'mime' => mb_substr((string) $r['mime'], 0, 120),
                    'digest' => $r['digest'], 'fallback_timestamp' => $r['fallback_timestamp'], 'fallback_digest' => $r['fallback_digest'],
                    'status' => 'pending', 'low_priority' => WaybackUrl::isJunk($r['path']),
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
            // Neuer Stand → erneut holen; gleicher Stand bleibt erhalten
            DB::table('wayback_pages')->upsert($rows, ['site_id', 'url_hash'], [
                // status zuerst: vergleicht noch den alten Zeitstempel
                'status' => DB::raw("IF(`timestamp` = VALUES(`timestamp`) AND `status` <> 'failed', `status`, 'pending')"),
                'attempts' => DB::raw("IF(`timestamp` = VALUES(`timestamp`), `attempts`, 0)"),
                'timestamp', 'original', 'mime', 'digest', 'fallback_timestamp', 'fallback_digest', 'low_priority', 'updated_at',
            ]);
        }

        $stamps = array_column($latest, 'timestamp');
        $site->forceFill([
            'pages_total' => $site->pages()->count(),
            'first_capture' => $stamps ? min($stamps) : null,
            'last_capture' => $stamps ? max($stamps) : null,
        ])->save();

        return count($latest);
    }

    /**
     * Mehrere Seiten parallel holen und im S3 ablegen.
     * Gibt false zurück, wenn archive.org drosselt (429/503).
     *
     * @param  \Illuminate\Support\Collection<int, WaybackPage>  $pages
     */
    /** Hängende Downloads werden immer wieder versucht (zuletzt); erst danach als Fehler markiert */
    public const MAX_ATTEMPTS = 10;

    /** archive.org sperrt die IP ab ca. 15 Anfragen/Minute → höchstens eine Anfrage alle 4,5 s */
    public const MIN_GAP = 4.5;

    /** Wartet, bis die nächste Anfrage an archive.org erlaubt ist (gilt für alle Crawler-Prozesse). */
    public static function pace(int $requests = 1): void
    {
        // Zeitfenster unter Sperre reservieren (mehrere Crawler-Prozesse), dann außerhalb der Sperre warten
        $slot = \Illuminate\Support\Facades\Cache::lock('wayback:pace-lock', 5)->block(10, function () use ($requests) {
            $next = (float) \Illuminate\Support\Facades\Cache::get('wayback:next-request', 0);
            $slot = max(microtime(true), $next);
            \Illuminate\Support\Facades\Cache::put('wayback:next-request', $slot + self::MIN_GAP * $requests, 600);

            return $slot;
        });
        $wait = $slot - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
    }

    public function fetchMany($pages): bool
    {
        $disk = Storage::disk('s3');
        $todo = [];
        foreach ($pages as $page) {
            $key = 'wayback/' . $page->site->domain . '/' . strtolower($page->digest ?: sha1($page->original . $page->timestamp));
            // Weiterleitungen haben alle denselben Digest (leerer Inhalt) → nie aus vorhandener Datei übernehmen
            if ($page->mime !== 'redirect' && $disk->exists($key)) {
                $page->forceFill(['s3_key' => $key, 'size' => $disk->size($key), 'status' => 'done', 'error' => null])->save();
                if ($page->isHtml() && ! $page->title) {
                    $page->forceFill(['title' => self::titleOf((string) $disk->get($key))])->save();
                }

                continue;
            }
            $todo[] = ['page' => $page, 'key' => $key, 'tmp' => tempnam(sys_get_temp_dir(), 'wb')];
        }
        if (! $todo) {
            return true;
        }

        // Entdeckte Dateien (kein Digest): "im_" liefert den zeitlich nächsten Stand
        self::pace(count($todo));
        $responses = Http::pool(fn ($pool) => array_map(fn ($t) => $pool->withUserAgent(self::UA)->timeout(600)->connectTimeout(20)
            ->withOptions(['sink' => $t['tmp'], 'allow_redirects' => $t['page']->mime === 'redirect' ? false : ['max' => 8]])
            ->get('https://web.archive.org/web/' . $t['page']->timestamp . ($t['page']->digest ? 'id_' : 'im_') . '/' . $t['page']->original), $todo));

        $throttled = false;
        $stalled = 0;
        foreach ($todo as $i => $t) {
            $page = $t['page'];
            $res = $responses[$i] ?? null;
            try {
                if ($res instanceof \Throwable) {
                    // archive.org lehnt Verbindungen ab, wenn wir zu schnell sind → Pause, kein Fehlversuch
                    // Verbindung verweigert → archive.org bremst uns: Pause, kein Fehlversuch
                    if ($res instanceof \Illuminate\Http\Client\ConnectionException && str_contains($res->getMessage(), 'cURL error 7:')) {
                        $throttled = true;

                        continue;
                    }
                    if ($res instanceof \Illuminate\Http\Client\ConnectionException && preg_match('/cURL error (28|35|56)/', $res->getMessage(), $cm)) {
                        // Einzelne kaputte Datei darf nicht alles blockieren
                        $tries = $page->attempts + 1;
                        $page->forceFill(['attempts' => $tries, 'error' => 'cURL ' . $cm[1], 'status' => $tries >= self::MAX_ATTEMPTS ? 'failed' : 'pending'])->save();
                        $stalled++;

                        continue;
                    }
                    throw $res;
                }
                if ($page->mime === 'redirect' && ! in_array($res->status(), [429, 502, 503, 504], true)) {
                    $this->storeRedirect($page, $res);

                    continue;
                }
                if (in_array($res->status(), [429, 502, 503, 504], true)) {
                    $throttled = true;

                    continue;
                }
                if (in_array($res->status(), [404, 410], true)) {
                    // Dieser Stand fehlt bei archive.org → anderen Speicherstand derselben Adresse versuchen
                    $alt = $this->otherCapture($page);
                    if ($alt === false) {
                        $throttled = true;

                        continue;
                    }
                    if ($alt) {
                        $page->forceFill(['timestamp' => $alt[0], 'digest' => $alt[1], 'attempts' => $page->attempts + 1,
                            'error' => 'HTTP ' . $res->status() . ' → anderer Stand ' . $alt[0]])->save();
                    } else {
                        $page->forceFill(['status' => 'failed', 'attempts' => $page->attempts + 1, 'error' => 'HTTP ' . $res->status() . ' (bei archive.org in keinem Stand vorhanden)'])->save();
                    }

                    continue;
                }
                if (! $res->successful()) {
                    throw new \RuntimeException('HTTP ' . $res->status());
                }
                $size = filesize($t['tmp']);
                if ($size > self::MAX_BYTES) {
                    throw new \RuntimeException('zu groß (' . round($size / 1048576) . ' MB)');
                }
                $mime = $page->mime && $page->mime !== 'unk' ? $page->mime : ($res->header('Content-Type') ?: 'application/octet-stream');

                // Downloads: haben wir die Datei schon auf Wolffiles? Dann unseren Link nutzen statt Kopie
                if ($page->isDownload()) {
                    $sha = hash_file('sha256', $t['tmp']);
                    $fileId = DB::table('files')->where('file_hash', $sha)->value('id');
                    $page->forceFill(['sha256' => $sha, 'file_id' => $fileId])->save();
                    if ($fileId) {
                        $page->forceFill(['s3_key' => null, 'size' => $size, 'status' => 'done', 'error' => null,
                            'mime' => mb_substr(explode(';', $mime)[0], 0, 120)])->save();

                        continue;
                    }
                }

                $fh = fopen($t['tmp'], 'rb');
                $disk->writeStream($t['key'], $fh, ['ContentType' => explode(';', $mime)[0], 'visibility' => 'private']);
                is_resource($fh) && fclose($fh);

                $isHtml = str_contains($mime, 'html');
                $head = ($isHtml || str_contains($mime, 'css')) ? (string) file_get_contents($t['tmp'], false, null, 0, 3_000_000) : '';
                if ($page->isDownload() && ! $page->file_id) {
                    $this->importToFilebase($page, $t['key'], $size, (string) $page->sha256);
                }

                $page->forceFill([
                    's3_key' => $t['key'], 'size' => $size, 'status' => 'done', 'error' => null,
                    'mime' => mb_substr(explode(';', $mime)[0], 0, 120),
                    'title' => $isHtml ? self::titleOf(substr($head, 0, 200000)) : null,
                ])->save();
                if ($head !== '') {
                    $this->discover($page, $head, $isHtml);
                }
            } catch (\Throwable $e) {
                $page->forceFill([
                    'attempts' => $page->attempts + 1,
                    'status' => $page->attempts + 1 >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
                    'error' => mb_substr($e->getMessage(), 0, 300),
                ])->save();
            } finally {
                @unlink($t['tmp']);
            }
        }

        // Nur pausieren, wenn gar nichts mehr durchkommt
        return ! ($throttled || ($stalled > 0 && $stalled === count($todo)));
    }

    /** Weiterleitung merken (Ziel als Adresse); zeigt sie ins Leere/auf sich selbst → letzten normalen Stand holen. */
    private function storeRedirect(WaybackPage $page, $res): void
    {
        $loc = $res->header('Location');
        $target = null;
        if ($loc && $res->status() >= 300 && $res->status() < 400) {
            $target = self::unwrap(self::resolve($page->original, $loc) ?? $loc);
            // archive.org leitet manchmal nur auf einen anderen Zeitstempel derselben Adresse
            [$th, $tp] = WaybackUrl::split($target);
            // Weiterleitung auf Login/Formular o. Ä. → lieber den letzten echten Inhalt zeigen
            if (WaybackUrl::hash($th, $tp) === $page->url_hash || ! preg_match('#^https?://#i', $target) || WaybackUrl::isJunk($tp)) {
                $target = null;
            }
            // Ziel ist eine fremde Website (Umzug, Domain verkauft) → lieber den letzten eigenen Inhalt zeigen
            if ($target && $page->fallback_timestamp && ! self::ownHost($page->site, $th)) {
                $target = null;
            }
        }
        if ($target) {
            $page->forceFill(['status' => 'done', 'redirect_to' => mb_substr($target, 0, 4000), 'error' => null, 'size' => 0])->save();
            // Ziel mit archivieren (falls noch unbekannt)
            DB::table('wayback_pages')->insertOrIgnore([
                'site_id' => $page->site_id, 'url_hash' => WaybackUrl::hash($th, $tp), 'host' => $th, 'path' => mb_substr($tp, 0, 4000),
                'original' => mb_substr($target, 0, 4000), 'timestamp' => $page->timestamp, 'mime' => null, 'digest' => null,
                'status' => 'pending', 'low_priority' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return;
        }
        if ($page->fallback_timestamp) {
            $page->forceFill(['timestamp' => $page->fallback_timestamp, 'digest' => $page->fallback_digest, 'mime' => null,
                'fallback_timestamp' => null, 'fallback_digest' => null, 'status' => 'pending'])->save();
        } else {
            $page->forceFill(['status' => 'failed', 'attempts' => $page->attempts + 1, 'error' => 'Weiterleitung ohne Ziel'])->save();
        }
    }

    /**
     * Fehlt eine Datei (Map, Mod …) auf Wolffiles, kommt sie als wartender Upload in die
     * Filebase – mit Analyse und Virenscan wie jeder Upload.
     */
    public function importToFilebase(WaybackPage $page, string $waybackKey, int $size, string $sha): void
    {
        $site = $page->site;
        $name = rawurldecode(basename(parse_url($page->path, PHP_URL_PATH) ?: 'download'));
        if (! $site->import_files || $size < 1024 || ! preg_match('/\.(zip|pk3|pk4|rar|7z|exe|tar|gz|tgz|bz2|run)$/i', $name)) {
            return;
        }
        $categoryId = $site->import_category_id ?: 22; // ET › Stuff, Moderatoren sortieren bei der Freigabe
        $userId = \App\Models\User::role('super_admin')->orderBy('id')->value('id');
        if (! $userId || ! \App\Models\Category::whereKey($categoryId)->exists()) {
            return;
        }
        try {
            $key = 'files/' . now()->format('Y/m') . '/' . \Illuminate\Support\Str::uuid() . '/'
                . (\Illuminate\Support\Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'file') . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
            Storage::disk('s3')->copy($waybackKey, $key);
            $cat = \App\Models\Category::find($categoryId);
            $root = $cat->parent_id ? \App\Models\Category::find($cat->parent_id) : $cat;
            $file = app(\App\Services\FileUploadService::class)->uploadFromS3($key, $name, $size, $sha, 'application/octet-stream', [
                'category_id' => $categoryId,
                'title' => trim(preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', pathinfo($name, PATHINFO_FILENAME)))),
                'description' => 'Archived from ' . $page->host . ' (Wolffiles Wayback, ' . $page->capturedAt()->format('Y-m-d') . '): ' . WaybackUrl::to($page->host, $page->path),
                'game' => $root?->name,
            ], $userId);
            $page->forceFill(['file_id' => $file->id])->save();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Wayback-Import fehlgeschlagen', ['page' => $page->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Bilder, Styles und Skripte einer Seite einsammeln – auch von fremden Servern
     * (Bilder-Hoster usw.), damit die Seite vollständig aussieht.
     */
    /** Gehört der Host zur Website (Domain, www, ggf. Subdomains)? */
    public static function ownHost(?WaybackSite $site, string $host): bool
    {
        if (! $site) {
            return true;
        }
        $host = WaybackUrl::cleanDomain($host);

        return $host === $site->domain || ($site->include_subdomains && str_ends_with($host, '.' . $site->domain));
    }

    public function discover(WaybackPage $page, string $body, bool $isHtml): void
    {
        $urls = [];
        if ($isHtml) {
            preg_match_all('/<(?:img|input|embed|script|source|video|audio|frame)\b[^>]*?\bsrc\s*=\s*["\']?([^"\'\s>]+)/i', $body, $m1);
            preg_match_all('/\bbackground\s*=\s*["\']?([^"\'\s>]+)/i', $body, $m2);
            preg_match_all('/<link\b[^>]*?\bhref\s*=\s*["\']?([^"\'\s>]+)[^>]*>/i', $body, $m3, PREG_SET_ORDER);
            $urls = array_merge($m1[1], $m2[1]);
            foreach ($m3 as $l) {
                if (preg_match('/rel\s*=\s*["\']?[^"\'>]*(stylesheet|icon)/i', $l[0])) {
                    $urls[] = $l[1];
                }
            }
        }
        preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $body, $m4);
        $urls = array_merge($urls, $m4[1]);

        $base = $page->original;
        if ($isHtml && preg_match('/<base\b[^>]*href\s*=\s*["\']?([^"\'\s>]+)/i', $body, $b)) {
            $base = self::resolve($base, html_entity_decode($b[1])) ?? $base;
        }

        $rows = [];
        $now = now();
        foreach (array_unique($urls) as $u) {
            $abs = self::resolve($base, html_entity_decode(trim($u), ENT_QUOTES));
            if (! $abs) {
                continue;
            }
            [$host, $path] = WaybackUrl::split($abs);
            $low = WaybackUrl::isJunk($path);
            if ($host === '' || str_contains($host, 'archive.org') || strlen($abs) > 2000) {
                continue;
            }
            $h = WaybackUrl::hash($host, $path);
            $rows[$h] = [
                'site_id' => $page->site_id, 'url_hash' => $h, 'host' => $host, 'path' => $path,
                'original' => $abs, 'timestamp' => $page->timestamp, 'mime' => null, 'digest' => null,
                'status' => 'pending', 'low_priority' => $low, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if ($rows) {
            DB::table('wayback_pages')->insertOrIgnore(array_values($rows));
        }
    }

    /**
     * Alle Speicherstände einer Adresse bei archive.org, neueste zuerst; liefert den nächsten
     * nach dem gerade fehlgeschlagenen. Null, wenn es keinen weiteren gibt.
     */
    public function otherCapture(WaybackPage $page): array|false|null
    {
        try {
            self::pace();
            $res = Http::withUserAgent(self::UA)->timeout(60)->get('https://web.archive.org/cdx/search/cdx', [
                'url' => preg_replace('#^https?://#i', '', $page->original), 'output' => 'json',
                'fl' => 'timestamp,digest,statuscode', 'collapse' => 'digest', 'limit' => 200,
            ]);
            // Ausfall-/Wartungsseite (HTML, 5xx) ist kein "keine Stände" → später nochmal
            if (! $res->successful()) {
                return false;
            }
            $body = trim($res->body());
            $rows = $body === '' ? [] : json_decode($body, true);
        } catch (\Throwable) {
            return false; // archive.org nicht erreichbar → später nochmal
        }
        if (! is_array($rows)) {
            return false;
        }
        $caps = [];
        foreach ($rows as $i => $r) {
            if ($i === 0 || count($r) < 3 || ! in_array($r[2], ['200', '-'], true)) {
                continue;
            }
            $caps[$r[0]] = $r[1];
        }
        // Nur Stände im gewünschten Zeitraum (Domain kann später jemand anderem gehören), neueste zuerst
        $site = $page->site;
        $from = $site?->snapshot_from?->format('Ymd') . '000000';
        $to = $site?->snapshot_to ? $site->snapshot_to->format('Ymd') . '235959' : null;
        $ts = array_values(array_filter(array_map('strval', array_keys($caps)),
            fn ($t) => (! $site?->snapshot_from || $t >= $from) && (! $to || $t <= $to)));
        rsort($ts, SORT_STRING);
        $pos = array_search((string) $page->timestamp, $ts, true);
        $next = $pos === false ? ($ts[0] ?? null) : ($ts[$pos + 1] ?? null);
        if ($next === null || $next === $page->timestamp) {
            return null;
        }

        return [$next, $caps[$next] ?? null ?: null];
    }

    /** Relative Adresse gegen die Seitenadresse auflösen (nur http/https). */
    public static function resolve(string $base, string $rel): ?string
    {
        $out = self::resolveRaw($base, $rel);

        return $out === null ? null : self::unwrap($out);
    }

    /** "…/web/20110704020649im_/http://host/x.png" (archive.org-Link im archivierten HTML) → "http://host/x.png" */
    public static function unwrap(string $url): string
    {
        if (preg_match('#^(?:https?:)?(?://[^/]+)?/web/\d{4,14}[a-z_]*/((?:https?:/{1,2})?(?:www\.)?[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}(?::\d+)?(?:[/?].*)?)$#i', $url, $m)) {
            $inner = preg_replace('#^(https?):/(?!/)#i', '$1://', $m[1]);

            return preg_match('#^https?://#i', $inner) ? $inner : 'http://' . $inner;
        }

        return $url;
    }

    private static function resolveRaw(string $base, string $rel): ?string
    {
        if ($rel === '' || $rel[0] === '#' || preg_match('/^(data|javascript|mailto|about|blob):/i', $rel)) {
            return null;
        }
        if (preg_match('#^https?://#i', $rel)) {
            return $rel;
        }
        if (str_starts_with($rel, '//')) {
            return 'http:' . $rel;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $rel)) {
            return null;
        }
        if (! preg_match('#^(https?://[^/?\#]+)([^?\#]*)#i', preg_match('#^https?://#i', $base) ? $base : 'http://' . $base, $m)) {
            return null;
        }
        [$origin, $basePath] = [$m[1], $m[2] ?: '/'];
        if ($rel[0] === '/') {
            $path = $rel;
        } elseif ($rel[0] === '?') {
            return $origin . $basePath . $rel;
        } else {
            $path = substr($basePath, 0, strrpos($basePath, '/') + 1) . $rel;
        }
        $q = '';
        if (($p = strpos($path, '?')) !== false) {
            $q = substr($path, $p);
            $path = substr($path, 0, $p);
        }
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '..') {
                array_pop($out);
            } elseif ($seg !== '.') {
                $out[] = $seg;
            }
        }
        $path = implode('/', $out);

        return $origin . (str_starts_with($path, '/') ? '' : '/') . $path . $q;
    }

    public static function titleOf(string $html): ?string
    {
        if (! preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
            return null;
        }
        $t = trim(preg_replace('/\s+/', ' ', $m[1]));
        if (! mb_check_encoding($t, 'UTF-8')) {
            $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        }
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $t === '' ? null : mb_substr($t, 0, 300);
    }

    public function refreshStats(WaybackSite $site): void
    {
        $s = $site->pages()->selectRaw("count(*) total, sum(status='done') done, sum(status='failed') failed, coalesce(sum(case when status='done' then size end),0) bytes")->first();
        $site->forceFill([
            'pages_total' => (int) $s->total, 'pages_done' => (int) $s->done,
            'pages_failed' => (int) $s->failed, 'bytes' => (int) $s->bytes,
        ])->save();
    }
}
