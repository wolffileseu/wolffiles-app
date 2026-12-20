<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Models\MissingTexture;
use App\Models\Setting;
use App\Services\BspExtractorService;
use App\Services\TextureResolutionChecker;
use Illuminate\Console\Command;
use Throwable;

/**
 * Texturen aus Dateien OHNE Map (Textur-Pakete, Model-Packs …) in den gemeinsamen
 * Textur-Index übernehmen: Assets landen wie bei Maps unter bsp/{id}/assets/ und
 * werden über SharedAssetIndex für alle Maps nutzbar.
 * Bereits durchsuchte Dateien werden gemerkt und beim nächsten Lauf übersprungen.
 */
class AssetsImportPacks extends Command
{
    private const SCANNED_KEY = 'asset_packs_scanned';

    protected $signature = 'assets:import-packs
        {--file=* : Nur diese File-IDs (auch wenn schon durchsucht)}
        {--rescan : Auch schon durchsuchte Dateien erneut durchsuchen}
        {--max-mb=1024 : Größere Dateien überspringen}
        {--limit=0 : Höchstens N Dateien}
        {--no-recheck : Fehlende Texturen danach nicht neu prüfen}';

    protected $description = 'Texturen aus Textur-Paketen (Dateien ohne Map) in den gemeinsamen Textur-Index übernehmen';

    public function handle(BspExtractorService $extractor, TextureResolutionChecker $checker): int
    {
        $scanned = Setting::get(self::SCANNED_KEY, []);
        $scanned = is_array($scanned) ? array_flip(array_map('intval', $scanned)) : [];

        $query = File::query()
            ->where('status', 'approved')
            ->whereNull('bsp_path')
            ->whereIn('file_extension', ['zip', 'pk3', 'rar', '7z', 'ZIP', 'PK3', 'RAR', '7Z'])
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

        $this->info(count($files) . ' Dateien zu durchsuchen');
        $withAssets = 0;
        $total = 0;
        foreach ($files as $i => $file) {
            try {
                $n = $extractor->extractAssets($file);
            } catch (Throwable $e) {
                $this->warn("#{$file->id} {$file->title}: {$e->getMessage()}");
                $n = 0;
            }
            if ($n > 0) {
                $withAssets++;
                $total += $n;
                $this->line(sprintf('[%d/%d] #%d %s: %d Assets', $i + 1, count($files), $file->id, $file->title, $n));
            }
            $scanned[$file->id] = true;
            if (($i + 1) % 25 === 0) {
                Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');
            }
        }
        Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');
        $this->info("{$withAssets} Dateien mit Texturen, {$total} Assets übernommen");

        if (! $this->option('no-recheck') && $total > 0) {
            $before = MissingTexture::where('resolved', false)->count();
            $r = $checker->recheckAll();
            $after = MissingTexture::where('resolved', false)->count();
            $this->info("Fehlende Texturen: {$before} → {$after} ({$r['resolved']} gelöst)");
        }

        return self::SUCCESS;
    }
}
