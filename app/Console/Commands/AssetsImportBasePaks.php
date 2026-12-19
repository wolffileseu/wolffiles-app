<?php

namespace App\Console\Commands;

use App\Services\BspExtractorService;
use App\Services\GameAssetMapper;
use App\Services\TextureResolutionChecker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/**
 * Füllt den Basis-Texturen-Pool (public/et-assets) aus den Original-Paketen
 * pak0/pak1/pak2.pk3 von Enemy Territory. Ohne --path werden sie vom
 * offiziellen ET:Legacy-Mirror geladen (dieselbe Quelle wie der ETL-Installer).
 * Vorhandene Dateien werden nicht überschrieben (außer mit --force).
 */
class AssetsImportBasePaks extends Command
{
    protected $signature = 'assets:import-base-paks
        {--path=* : Lokale pak*.pk3 statt Download}
        {--force : Vorhandene Dateien überschreiben}
        {--no-recheck : Fehlende Texturen danach nicht neu prüfen}';

    protected $description = 'ET-Basis-Texturen (pak0-2) in den Texturen-Pool des 3D-Viewers importieren';

    private const MIRROR = 'https://mirror.etlegacy.com/etmain/';
    private const PAKS = ['pak0.pk3', 'pak1.pk3', 'pak2.pk3'];

    public function handle(TextureResolutionChecker $checker): int
    {
        @set_time_limit(0);
        $poolDir = public_path(GameAssetMapper::DEFAULT_FOLDER);
        $paks = $this->option('path') ?: $this->download();
        if ($paks === []) {
            return self::FAILURE;
        }

        $written = 0;
        $skipped = 0;
        foreach ($paks as $pak) {
            $zip = new ZipArchive();
            if ($zip->open($pak) !== true) {
                $this->error("Kann {$pak} nicht öffnen");
                continue;
            }
            $this->info(basename($pak) . ": {$zip->numFiles} Einträge");
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rel = BspExtractorService::assetRelativePath(str_replace('\\', '/', $zip->getNameIndex($i)));
                if ($rel === null || ! preg_match('/\.(jpe?g|png|tga|shader)$/i', $rel)) continue;

                $target = $poolDir . '/' . $rel;
                if (is_file($target) && ! $this->option('force')) {
                    $skipped++;
                    continue;
                }
                is_dir(dirname($target)) || mkdir(dirname($target), 0755, true);
                $data = $zip->getFromIndex($i);
                if ($data === false) continue;
                file_put_contents($target, $data);
                $written++;
            }
            $zip->close();
        }
        $this->info("Pool: {$written} Dateien neu, {$skipped} schon vorhanden");

        if (! $this->option('no-recheck')) {
            $this->info('Prüfe fehlende Texturen neu …');
            $r = $checker->recheckAll();
            $this->info("{$r['resolved']} von {$r['checked']} offenen Texturen jetzt gefunden");
        }

        return self::SUCCESS;
    }

    /** @return array<int, string> lokale Pfade */
    private function download(): array
    {
        $dir = storage_path('app/base-paks/et');
        is_dir($dir) || mkdir($dir, 0755, true);
        $out = [];
        foreach (self::PAKS as $pak) {
            $target = "{$dir}/{$pak}";
            if (! is_file($target) || filesize($target) === 0) {
                $this->info("Lade {$pak} …");
                $resp = Http::timeout(1800)->withOptions(['sink' => $target])->get(self::MIRROR . $pak);
                if (! $resp->successful()) {
                    @unlink($target);
                    $this->error("Download von {$pak} fehlgeschlagen (HTTP {$resp->status()})");

                    return [];
                }
            }
            $out[] = $target;
        }

        return $out;
    }
}
