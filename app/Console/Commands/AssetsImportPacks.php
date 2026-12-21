<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Models\MissingTexture;
use App\Models\Setting;
use App\Services\BspExtractorService;
use App\Services\SharedAssetIndex;
use App\Services\TextureResolutionChecker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Texturen aus Dateien OHNE Map (Textur-Pakete, Mods, Model-Packs …) für den 3D-Viewer nutzbar machen.
 *
 * Phase 1: noch nicht durchsuchte Pakete einmal herunterladen, ihr Textur-Verzeichnis in
 *          asset_pack_entries merken und nur Texturen hochladen, die eine Map gerade vermisst.
 * Phase 2: für fehlende Texturen, die laut Verzeichnis in einem schon durchsuchten Paket
 *          stecken, gezielt nur dieses Paket erneut öffnen (z. B. nach neuen Map-Uploads).
 * Hochgeladene Texturen landen unter bsp/{id}/assets/ und im gemeinsamen Index (SharedAssetIndex).
 */
class AssetsImportPacks extends Command
{
    private const SCANNED_KEY = 'asset_packs_scanned';

    protected $signature = 'assets:import-packs
        {--file=* : Nur diese File-IDs (auch wenn schon durchsucht)}
        {--rescan : Auch schon durchsuchte Dateien erneut durchsuchen}
        {--max-mb=2048 : Größere Dateien überspringen}
        {--limit=0 : Höchstens N Dateien in Phase 1}
        {--no-recheck : Fehlende Texturen danach nicht neu prüfen}';

    protected $description = 'Texturen aus Textur-Paketen (Dateien ohne Map) in den gemeinsamen Textur-Index übernehmen';

    public function handle(BspExtractorService $extractor, TextureResolutionChecker $checker): int
    {
        $missing = $this->missingStems();
        $this->info(count($missing) . ' fehlende Texturen gesucht');
        $uploaded = 0;

        // ---- Phase 1: neue Pakete durchsuchen ----
        $scanned = Setting::get(self::SCANNED_KEY, []);
        $scanned = is_array($scanned) ? array_flip(array_map('intval', $scanned)) : [];

        $query = File::query()
            ->where('status', 'approved')
            ->whereNull('bsp_path')
            ->whereIn(DB::raw('lower(file_extension)'), ['zip', 'pk3', 'rar', '7z'])
            ->where('file_size', '<=', (int) $this->option('max-mb') * 1048576)
            ->orderBy('id');
        if ($ids = $this->option('file')) {
            $query->whereIn('id', $ids);
        }
        $files = $query->get(['id', 'title', 'file_path', 'file_name', 'file_extension', 'file_size']);
        if (! $this->option('file') && ! $this->option('rescan')) {
            $files = $files->reject(fn ($f) => isset($scanned[$f->id]))->values();
        }
        if ((int) $this->option('limit') > 0) {
            $files = $files->take((int) $this->option('limit'));
        }

        $this->info('Phase 1: ' . count($files) . ' Pakete durchsuchen');
        foreach ($files as $i => $file) {
            $seen = [];
            try {
                $n = $extractor->extractAssets($file, null, $missing, $seen);
            } catch (Throwable $e) {
                $this->warn("#{$file->id} {$file->title}: {$e->getMessage()}");
                $n = 0;
            }
            $this->rememberEntries($file->id, array_keys($seen));
            if ($n > 0) {
                $uploaded += $n;
                $this->line(sprintf('[%d/%d] #%d %s: %d gesuchte Texturen übernommen (%d im Paket)', $i + 1, count($files), $file->id, $file->title, $n, count($seen)));
                foreach (array_keys(array_intersect_key($missing, $seen)) as $stem) {
                    unset($missing[$stem]);
                }
            } elseif (($i + 1) % 100 === 0) {
                $this->line(sprintf('[%d/%d] …', $i + 1, count($files)));
            }
            $scanned[$file->id] = true;
            if (($i + 1) % 25 === 0) {
                Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');
            }
        }
        Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');

        // ---- Phase 2: fehlende Texturen aus bekannten Paketen nachholen ----
        $missing = $this->missingStems();
        $wanted = [];
        foreach (array_chunk(array_keys($missing), 1000) as $chunk) {
            foreach (DB::table('asset_pack_entries')->whereIn('stem', $chunk)->orderBy('file_id')->get() as $row) {
                $wanted[$row->stem] ??= (int) $row->file_id; // ältestes Paket gewinnt
            }
        }
        $byPack = [];
        foreach ($wanted as $stem => $fileId) {
            $byPack[$fileId][$stem] = true;
        }
        $this->info('Phase 2: ' . count($wanted) . ' fehlende Texturen in ' . count($byPack) . ' bekannten Paketen');
        foreach ($byPack as $fileId => $stems) {
            $file = File::find($fileId);
            if (! $file) continue;
            try {
                $n = $extractor->extractAssets($file, null, $stems);
                $uploaded += $n;
                $this->line("#{$file->id} {$file->title}: {$n} Texturen übernommen");
            } catch (Throwable $e) {
                $this->warn("#{$file->id} {$file->title}: {$e->getMessage()}");
            }
        }

        $this->info("{$uploaded} Texturen übernommen");

        if (! $this->option('no-recheck') && $uploaded > 0) {
            $before = MissingTexture::where('resolved', false)->count();
            $r = $checker->recheckAll();
            $after = MissingTexture::where('resolved', false)->count();
            $this->info("Fehlende Texturen: {$before} → {$after} ({$r['resolved']} gelöst)");
        }

        return self::SUCCESS;
    }

    /** @return array<string,bool> Stems aller offenen fehlenden Texturen, die nicht schon im gemeinsamen Index sind */
    private function missingStems(): array
    {
        $stems = [];
        foreach (MissingTexture::where('resolved', false)->pluck('texture_path') as $path) {
            $stem = SharedAssetIndex::stem((string) $path);
            if ($stem !== '' && strlen($stem) <= 255) {
                $stems[$stem] = true;
            }
        }
        // Bilder, die Shader anderer Maps/Pakete für die fehlenden Texturen zeigen (SharedShaderIndex)
        foreach (array_chunk(array_keys($stems), 1000) as $chunk) {
            foreach (DB::table('shared_shaders')->whereIn('stem', $chunk)->pluck('image_stem') as $img) {
                if ($img !== '' && strlen($img) <= 255) {
                    $stems[$img] = true;
                }
            }
        }
        foreach (array_chunk(array_keys($stems), 1000) as $chunk) {
            foreach (DB::table('shared_map_assets')->whereIn('stem', $chunk)->pluck('stem') as $have) {
                unset($stems[$have]);
            }
        }

        return $stems;
    }

    private function rememberEntries(int $fileId, array $stems): void
    {
        $rows = [];
        foreach ($stems as $stem) {
            if (strlen($stem) <= 255) {
                $rows[] = ['stem' => $stem, 'file_id' => $fileId];
            }
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('asset_pack_entries')->insertOrIgnore($chunk);
        }
    }
}
