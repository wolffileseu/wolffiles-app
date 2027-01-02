<?php

namespace App\Console\Commands;

use App\Models\SymbolScanImage;
use App\Support\SymbolGroups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ergebnisse des (lokal laufenden) Bild-Scans übernehmen. Eine Zeile JSON pro Bild:
 * {"hash","path","score","geo","clip","label","source","thumb":"<base64 jpg>","occ":[[file_id,"pfad"],...]}
 * Bereits geprüfte Bilder behalten ihre Entscheidung; neue Vorkommen werden ergänzt.
 */
class SymbolsImport extends Command
{
    protected $signature = 'symbols:import {path : JSONL-Datei}';

    protected $description = 'Kandidaten aus dem Symbol-Bild-Scan in die Prüfliste übernehmen';

    public function handle(): int
    {
        $fh = fopen($this->argument('path'), 'r');
        if (! $fh) {
            $this->error('Datei nicht lesbar');
            return self::FAILURE;
        }
        $validFiles = array_flip(DB::table('files')->pluck('id')->all());
        $new = $upd = $occ = 0;
        $touched = [];

        while (($line = fgets($fh)) !== false) {
            $r = json_decode($line, true);
            if (! is_array($r) || empty($r['hash'])) continue;

            $img = SymbolScanImage::firstOrNew(['hash' => $r['hash']]);
            $img->exists ? $upd++ : $new++;
            $img->fill([
                'sample_path' => mb_substr((string) ($r['path'] ?? ''), 0, 500),
                'score' => (float) ($r['score'] ?? 0),
                'geo_score' => (float) ($r['geo'] ?? 0),
                'clip_score' => (float) ($r['clip'] ?? 0),
                'label' => isset($r['label']) ? mb_substr((string) $r['label'], 0, 100) : null,
                'source' => $r['source'] ?? 'image',
            ]);
            if (! empty($r['thumb'])) {
                $thumb = base64_decode($r['thumb']);
                if ($img->exists && $img->thumb !== $thumb) {
                    // Neues Vorschaubild: das Bild und alles, was mit ihm verglichen wurde, neu einordnen
                    SymbolScanImage::where('group_id', $img->id)->update(['group_id' => null]);
                    $img->fingerprint = $img->group_id = null;
                }
                $img->thumb = $thumb;
            }
            if (! empty($r['preview'])) {
                $img->preview = base64_decode($r['preview']);
            }
            $img->save();

            $rows = [];
            foreach ($r['occ'] ?? [] as [$fid, $path]) {
                if (! isset($validFiles[(int) $fid])) continue;
                $rows[] = ['image_id' => $img->id, 'file_id' => (int) $fid, 'path' => mb_substr((string) $path, 0, 500)];
                $touched[(int) $fid] = true;
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                $occ += DB::table('symbol_scan_occurrences')->insertOrIgnore($chunk);
            }
        }
        fclose($fh);

        if ($img ?? null) {
            SymbolScanImage::syncFileFlags(array_keys($touched));
            SymbolGroups::assign();
        }
        $this->info("Bilder: {$new} neu, {$upd} aktualisiert; Vorkommen: {$occ} neu");

        return self::SUCCESS;
    }
}
