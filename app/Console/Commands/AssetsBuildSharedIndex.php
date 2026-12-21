<?php

namespace App\Console\Commands;

use App\Models\MissingTexture;
use App\Services\SharedAssetIndex;
use App\Services\SharedShaderIndex;
use App\Services\TextureResolutionChecker;
use Illuminate\Console\Command;

class AssetsBuildSharedIndex extends Command
{
    protected $signature = 'assets:build-shared-index
        {--no-recheck : Fehlende Texturen danach nicht neu prüfen}
        {--full-shaders : Shader aller Maps neu einlesen (sonst nur neue)}';

    protected $description = 'Map-übergreifenden Textur- und Shader-Index aus allen bsp/*/assets aufbauen und fehlende Texturen neu prüfen';

    public function handle(TextureResolutionChecker $checker): int
    {
        $t = microtime(true);
        $n = SharedAssetIndex::rebuild();
        $this->info("{$n} Texturen im gemeinsamen Index (" . round(microtime(true) - $t, 1) . 's)');

        $t = microtime(true);
        $s = SharedShaderIndex::build((bool) $this->option('full-shaders'), fn ($i, $n) => $this->line("Shader: {$i}/{$n} Quellen"));
        $this->info("{$s['shaders']} Shader aus {$s['files']} Quellen eingelesen (" . round(microtime(true) - $t, 1) . 's)');

        if (! $this->option('no-recheck')) {
            $before = MissingTexture::where('resolved', false)->count();
            $r = $checker->recheckAll();
            $after = MissingTexture::where('resolved', false)->count();
            $this->info("Fehlende Texturen: {$before} → {$after} ({$r['resolved']} gelöst)");
        }

        return self::SUCCESS;
    }
}
