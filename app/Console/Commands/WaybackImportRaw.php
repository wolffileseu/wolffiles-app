<?php

namespace App\Console\Commands;

use App\Models\WaybackPage;
use App\Models\WaybackSite;
use App\Services\Wayback\WaybackArchive;
use App\Services\Wayback\WaybackUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Übernimmt Originalseiten (…/web/<zeit>id_/…), die ein anderes eigenes Programm schon geladen hat.
 * Liste: eine JSON-Zeile je Seite mit original, timestamp, file (relativ zur Liste) und mime.
 * Der Virenscan läuft danach wie bei jeder neuen Seite.
 */
class WaybackImportRaw extends Command
{
    protected $signature = 'wayback:import-raw {liste : JSONL-Datei} {--dry-run : nur zählen}';

    protected $description = 'Bereits geladene Originalseiten ins Wayback-Archiv übernehmen';

    public function handle(WaybackArchive $archive): int
    {
        $list = realpath((string) $this->argument('liste'));
        if (! $list || ! is_file($list)) {
            $this->error('Liste nicht gefunden');

            return self::FAILURE;
        }
        $root = dirname($list);
        $sites = WaybackSite::where('source', 'archive.org')->get()->sortByDesc(fn ($s) => strlen($s->domain));
        $disk = Storage::disk('s3');
        $n = ['neu' => 0, 'schon da' => 0, 'keine Website' => 0, 'außerhalb der Zeitgrenze' => 0, 'unbrauchbar' => 0];
        $touched = [];
        foreach (new \SplFileObject($list) as $line) {
            $r = json_decode(trim((string) $line), true);
            if (! is_array($r)) {
                continue;
            }
            $file = realpath($root . '/' . ($r['file'] ?? ''));
            if (! $file || ! str_starts_with($file, $root . '/') || ! preg_match('/^\d{14}$/', (string) ($r['timestamp'] ?? ''))
                || ! preg_match('#^https?://#i', (string) ($r['original'] ?? '')) || ! filesize($file) || filesize($file) > 20 * 1024 * 1024) {
                $n['unbrauchbar']++;

                continue;
            }
            [$host, $path] = WaybackUrl::split($r['original']);
            $site = $sites->first(fn ($s) => $s->include_subdomains ? WaybackArchive::ownHost($s, $host) : $s->domain === $host);
            if (! $site) {
                $n['keine Website']++;

                continue;
            }
            if (($site->snapshot_to && $r['timestamp'] > $site->snapshot_to->format('Ymd') . '235959')
                || ($site->snapshot_from && $r['timestamp'] < $site->snapshot_from->format('Ymd') . '000000')) {
                $n['außerhalb der Zeitgrenze']++;

                continue;
            }
            $body = (string) file_get_contents($file);
            if (\App\Services\Wayback\SiteClassifier::isArchiveError(mb_strcut($body, 0, 20000))) {
                $n['unbrauchbar']++;

                continue;
            }
            $hash = WaybackUrl::hash($host, $path);
            $page = WaybackPage::firstOrNew(['site_id' => $site->id, 'url_hash' => $hash]);
            if ($page->status === 'done') {
                $n['schon da']++;

                continue;
            }
            $n['neu']++;
            if ($this->option('dry-run')) {
                continue;
            }
            $digest = self::digest($body);
            $key = 'wayback/' . $site->domain . '/' . strtolower($digest);
            $mime = mb_substr((string) ($r['mime'] ?? 'text/html'), 0, 120);
            $html = str_contains($mime, 'html');
            $disk->put($key, $body, ['ContentType' => $mime, 'visibility' => 'private']);
            $page->forceFill([
                'host' => $host, 'path' => mb_substr($path, 0, 4000), 'original' => mb_substr($r['original'], 0, 4000),
                'timestamp' => $r['timestamp'], 'digest' => $digest, 'mime' => $mime, 's3_key' => $key, 'size' => strlen($body),
                'status' => 'done', 'error' => null, 'low_priority' => WaybackUrl::isJunk($path), 'scan_status' => null, 'scanned_at' => null,
                'title' => $html ? WaybackArchive::titleOf(substr($body, 0, 200000)) : null,
            ])->save();
            if ($html) {
                $page->setRelation('site', $site);
                $archive->discover($page, substr($body, 0, 3_000_000), true);
            }
            $touched[$site->id] = $site;
        }
        foreach ($touched as $site) {
            $archive->refreshStats($site);
        }
        Cache::forget('wayback:sites');
        Cache::forget('wayback:hosts');
        foreach ($n as $what => $count) {
            $this->line("{$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /** Prüfsumme wie bei archive.org: SHA-1 in Base32 */
    public static function digest(string $body): string
    {
        $bits = '';
        foreach (str_split(sha1($body, true)) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec($b)], str_split($bits, 5)));
    }
}
