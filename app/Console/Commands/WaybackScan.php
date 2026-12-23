<?php

namespace App\Console\Commands;

use App\Models\WaybackFinding;
use App\Models\WaybackPage;
use App\Models\WaybackSite;
use App\Services\Wayback\MalwareScanner;
use App\Support\ClamAv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Prüft archivierte Seiten auf Schadsoftware:
 *  - HTML/JS: Muster gehackter Altseiten (Miner, verschleierter Code, versteckte iframes) → beim Ausliefern entfernt
 *  - alle übrigen Dateien (Downloads, Archive, Programme): ClamAV → gesperrt
 */
class WaybackScan extends Command
{
    protected $signature = 'wayback:scan {--site= : nur diese Domain} {--limit=400 : Seiten pro Lauf} {--budget=50 : Sekunden} {--rescan : alles neu prüfen}';

    protected $description = 'Archivierte Wayback-Seiten auf Schadsoftware prüfen';

    public function handle(): int
    {
        $start = microtime(true);
        if ($this->option('rescan')) {
            WaybackPage::query()->when($this->siteId(), fn ($q, $id) => $q->where('site_id', $id))
                ->where(fn ($q) => $q->whereNull('scan_status')->orWhere('scan_status', '!=', 'allowed'))->update(['scanned_at' => null]);
        }
        $hosts = WaybackPage::query()->distinct()->pluck('host')->all();
        $pages = WaybackPage::query()
            ->where('status', 'done')->whereNotNull('s3_key')->whereNull('scanned_at')
            ->when($this->siteId(), fn ($q, $id) => $q->where('site_id', $id))
            ->orderBy('id')->limit((int) $this->option('limit'))->get();

        $binary = [];
        $n = ['clean' => 0, 'cleaned' => 0, 'blocked' => 0];
        foreach ($pages as $p) {
            if (microtime(true) - $start > (int) $this->option('budget')) {
                break;
            }
            $mime = (string) $p->mime;
            if ($p->isHtml() || str_contains($mime, 'javascript')) {
                $body = (string) Storage::disk('s3')->get($p->s3_key);
                $scanner = new MalwareScanner($hosts, (string) $p->timestamp);
                [, $found] = $p->isHtml() ? $scanner->cleanHtml($body) : $scanner->cleanJs($body);
                $this->record($p, $found, 'cleaned');
                $n[$found ? 'cleaned' : 'clean']++;
            } elseif (str_starts_with($mime, 'image/') || str_contains($mime, 'css') || str_starts_with($mime, 'text/')) {
                $this->mark($p, 'clean');
                $n['clean']++;
            } else {
                $binary[] = $p;
            }
        }

        if ($binary) {
            foreach ($this->clamav($binary) as $id => $sig) {
                $p = collect($binary)->firstWhere('id', $id);
                if ($sig === null) {
                    $this->mark($p, 'clean');
                    $n['clean']++;
                } else {
                    $this->record($p, [['rule' => 'clamav', 'snippet' => $sig]], 'blocked');
                    $n['blocked']++;
                }
            }
        }

        $this->info(sprintf('geprüft: %d sauber, %d entschärft, %d gesperrt', $n['clean'], $n['cleaned'], $n['blocked']));

        return self::SUCCESS;
    }

    private function siteId(): ?int
    {
        $d = $this->option('site');

        return $d ? WaybackSite::where('domain', $d)->value('id') : null;
    }

    private function mark(WaybackPage $p, string $status): void
    {
        $p->forceFill(['scan_status' => $status, 'scanned_at' => now()])->saveQuietly();
    }

    private function record(WaybackPage $p, array $found, string $action): void
    {
        foreach ($found as $f) {
            WaybackFinding::updateOrCreate(
                ['page_id' => $p->id, 'rule' => $f['rule']],
                ['site_id' => $p->site_id, 'action' => $action, 'snippet' => $f['snippet']]
            );
        }
        $this->mark($p, $found ? $action : 'clean');
    }

    /**
     * Ein clamscan-Aufruf für viele Dateien (Laden der Signaturen dauert ~10 s).
     *
     * @param  WaybackPage[]  $pages
     * @return array<int, string|null> page_id => Signaturname oder null (sauber); fehlende Seiten = nicht geprüft
     */
    private function clamav(array $pages): array
    {
        $dir = storage_path('app/wayback-scan-' . getmypid());
        @mkdir($dir, 0700, true);
        $map = [];
        $bytes = 0;
        foreach ($pages as $p) {
            if ($bytes > 400 * 1024 * 1024) {
                break; // Rest im nächsten Lauf
            }
            $stream = Storage::disk('s3')->readStream($p->s3_key);
            if (! $stream) {
                continue;
            }
            $file = $dir . '/' . $p->id;
            $out = fopen($file, 'wb');
            stream_copy_to_stream($stream, $out);
            fclose($out);
            is_resource($stream) && fclose($stream);
            $bytes += filesize($file);
            $map[$p->id] = null;
        }
        if (! $map) {
            @rmdir($dir);

            return [];
        }
        exec('clamscan' . ClamAv::dbArg() . ' --no-summary --infected --max-filesize=500M --max-scansize=500M -r ' . escapeshellarg($dir) . ' 2>&1', $out, $code);
        if ($code > 1) {
            $this->warn('clamscan Fehler: ' . implode(' | ', array_slice($out, -3)));
            $map = []; // nichts als geprüft markieren
        } else {
            foreach ($out as $line) {
                if (preg_match('#/(\d+): (.+) FOUND$#', $line, $m) && array_key_exists((int) $m[1], $map)) {
                    $map[(int) $m[1]] = $m[2];
                }
            }
        }
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);

        return $map;
    }
}
