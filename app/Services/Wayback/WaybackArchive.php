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
            'filter' => 'statuscode:200',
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

        $latest = [];
        $resume = null;
        do {
            $q = $params + ($resume ? ['resumeKey' => $resume] : []);
            $res = Http::withUserAgent(self::UA)->timeout(180)->retry(4, 15000)
                ->get('https://web.archive.org/cdx/search/cdx', $q);
            $rows = $res->json() ?? [];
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
                [$urlkey, $ts, $original, $mime, , $digest, $length] = $row + array_fill(0, 7, null);
                [$host, $path] = WaybackUrl::split($original);
                $h = WaybackUrl::hash($host, $path);
                if (! isset($latest[$h]) || $latest[$h]['timestamp'] < $ts) {
                    $latest[$h] = compact('host', 'path', 'original', 'mime', 'digest') + ['timestamp' => $ts, 'length' => $length];
                }
            }
            $log && $log('CDX: ' . count($latest) . ' Adressen');
        } while ($resume);

        $now = now();
        foreach (array_chunk($latest, 500, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $h => $r) {
                $rows[] = [
                    'site_id' => $site->id, 'url_hash' => $h, 'host' => $r['host'], 'path' => mb_substr($r['path'], 0, 4000),
                    'original' => mb_substr($r['original'], 0, 4000), 'timestamp' => $r['timestamp'], 'mime' => mb_substr((string) $r['mime'], 0, 120),
                    'digest' => $r['digest'], 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            // Neuer Stand → erneut holen; gleicher Stand bleibt erhalten
            DB::table('wayback_pages')->upsert($rows, ['site_id', 'url_hash'], [
                // status zuerst: vergleicht noch den alten Zeitstempel
                'status' => DB::raw("IF(`timestamp` = VALUES(`timestamp`) AND `status` <> 'failed', `status`, 'pending')"),
                'attempts' => DB::raw("IF(`timestamp` = VALUES(`timestamp`), `attempts`, 0)"),
                'timestamp', 'original', 'mime', 'digest', 'updated_at',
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
    public function fetchMany($pages): bool
    {
        $disk = Storage::disk('s3');
        $todo = [];
        foreach ($pages as $page) {
            $key = 'wayback/' . $page->site->domain . '/' . strtolower($page->digest ?: sha1($page->original . $page->timestamp));
            if ($disk->exists($key)) {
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

        $responses = Http::pool(fn ($pool) => array_map(fn ($t) => $pool->withUserAgent(self::UA)->timeout(600)->connectTimeout(20)
            ->withOptions(['sink' => $t['tmp'], 'allow_redirects' => ['max' => 5]])
            ->get('https://web.archive.org/web/' . $t['page']->timestamp . 'id_/' . $t['page']->original), $todo));

        $throttled = false;
        foreach ($todo as $i => $t) {
            $page = $t['page'];
            $res = $responses[$i] ?? null;
            try {
                if ($res instanceof \Throwable) {
                    throw $res;
                }
                if (in_array($res->status(), [429, 503], true)) {
                    $throttled = true;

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
                $fh = fopen($t['tmp'], 'rb');
                $disk->writeStream($t['key'], $fh, ['ContentType' => explode(';', $mime)[0], 'visibility' => 'private']);
                is_resource($fh) && fclose($fh);

                $page->forceFill([
                    's3_key' => $t['key'], 'size' => $size, 'status' => 'done', 'error' => null,
                    'title' => str_contains($mime, 'html') ? self::titleOf((string) file_get_contents($t['tmp'], false, null, 0, 200000)) : null,
                ])->save();
            } catch (\Throwable $e) {
                $page->forceFill([
                    'attempts' => $page->attempts + 1,
                    'status' => $page->attempts + 1 >= 3 ? 'failed' : 'pending',
                    'error' => mb_substr($e->getMessage(), 0, 300),
                ])->save();
            } finally {
                @unlink($t['tmp']);
            }
        }

        return ! $throttled;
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
