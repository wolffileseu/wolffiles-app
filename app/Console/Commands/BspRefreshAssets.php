<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Models\MissingTexture;
use App\Services\BspExtractorService;
use App\Services\TextureResolutionChecker;
use Illuminate\Console\Command;

/**
 * Extrahiert Texturen/Shader der Maps neu (alle pk3s im Archiv, TGA mit Alpha
 * als PNG) und prüft danach die fehlenden Texturen erneut.
 *
 * Standard: alle Maps mit offenen fehlenden Texturen, meistgesehene zuerst.
 */
class BspRefreshAssets extends Command
{
    protected $signature = 'bsp:refresh-assets
        {--file=* : Nur diese File-IDs}
        {--all : Alle Maps mit 3D-Vorschau, nicht nur die mit fehlenden Texturen}
        {--light : Nur Lichtkarten, Modelle und Shader, keine Texturen (geht viel schneller)}
        {--limit=0 : Höchstens N Dateien}';

    protected $description = 'Map-Texturen für den 3D-Viewer neu extrahieren und fehlende Texturen neu prüfen';

    public function handle(BspExtractorService $extractor, TextureResolutionChecker $checker): int
    {
        if ($ids = $this->option('file')) {
            $fileIds = collect($ids)->map(fn ($id) => (int) $id);
        } elseif ($this->option('all')) {
            $fileIds = File::whereNotNull('bsp_path')->orderBy('id')->pluck('id');
        } else {
            $fileIds = MissingTexture::where('resolved', false)
                ->whereNotNull('file_id')
                ->groupBy('file_id')
                ->orderByRaw('SUM(request_count) DESC')
                ->pluck('file_id');
        }
        if ((int) $this->option('limit') > 0) {
            $fileIds = $fileIds->take((int) $this->option('limit'));
        }

        $before = MissingTexture::where('resolved', false)->count();
        $this->info(count($fileIds) . " Dateien, {$before} offene fehlende Texturen");

        $bar = $this->output->createProgressBar(count($fileIds));
        foreach ($fileIds as $id) {
            $file = File::find($id);
            if ($file) {
                @set_time_limit(0);
                try {
                    $n = $extractor->extractAssets($file, null, $this->option('light') ? [] : null);
                    $r = $checker->recheckAll($file->id);
                    $this->newLine();
                    $this->line("#{$file->id} {$file->title}: {$n} Assets, {$r['resolved']}/{$r['checked']} gelöst");
                } catch (\Throwable $e) {
                    $this->newLine();
                    $this->warn("#{$id}: {$e->getMessage()}");
                }
            }
            $bar->advance();
        }
        $bar->finish();

        $after = MissingTexture::where('resolved', false)->count();
        $this->newLine(2);
        $this->info("Offene fehlende Texturen: {$before} -> {$after}");

        return self::SUCCESS;
    }
}
