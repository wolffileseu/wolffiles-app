<?php

namespace App\Services;

use Throwable;
use App\Models\File;
use App\Models\MissingTexture;
use App\Services\GameAssetMapper;
use App\Services\ShaderResolver;
use App\Services\SkyboxResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Probes whether a previously-missing texture can now be resolved via any of
 * the fallback chains (S3 / pool / skybox / shader). Used to mark old
 * MissingTexture entries as resolved after pool updates or asset uploads.
 */
class TextureResolutionChecker
{
    public function __construct(
        private SkyboxResolver $skybox,
        private ShaderResolver $shader,
    ) {}

    public function canResolve(int $fileId, string $path, ?string $game = null): ?string
    {
        $game ??= Cache::remember("file-game:{$fileId}", 3600,
            fn () => File::where("id", $fileId)->value("game"));

        if (\App\Http\Controllers\TexProxyController::isToolTexture($path)) return "tool-texture";
        if ($this->existsInS3($fileId, $path)) return "s3";
        if ($this->existsInPool($game, $path))  return "pool";
        if ($this->skybox->resolve($fileId, $path, $game)) return "skybox";

        $shaderStem = $this->shader->resolve($fileId, $path, $game);
        if ($shaderStem && \App\Http\Controllers\TexProxyController::isToolTexture(ltrim($shaderStem, '/'))) return "shader-nodraw";
        if (ShaderResolver::colorOf($shaderStem)) return "shader-color";
        if ($shaderStem) {
            // verify it actually points to existing file
            foreach (["jpg","jpeg","png","tga"] as $ext) {
                if ($this->existsInS3($fileId, $shaderStem . "." . $ext)) return "shader-s3";
                if ($this->existsInPool($game, $shaderStem . "." . $ext)) return "shader-pool";
            }
            if (SharedAssetIndex::find($shaderStem, $fileId)) return "shader-shared";
        }
        if (SharedAssetIndex::find($path, $fileId)) return "shared";
        // Letzte Stufe: gleicher Dateiname in einem anderen Ordner
        if (\App\Services\PoolAssetIndex::findByName($game, $path)) return "name-pool";
        if (SharedAssetIndex::findByName($path)) return "name-shared";
        $alias = \App\Http\Controllers\TexProxyController::aliasPath($path);
        if ($alias !== null && $this->canResolve($fileId, $alias, $game) !== null) return "alias";
        if (\App\Http\Controllers\TexProxyController::isRootlessSkyFace($path)) return "sky-none";
        return null;
    }

    public function recheckMissingTexture(MissingTexture $m): bool
    {
        $source = $this->canResolve($m->file_id, $m->texture_path, $m->game);
        if ($source !== null) {
            $m->resolved = true;
            $m->notes = trim(($m->notes ?? "") . " [auto-resolved via " . $source . " on " . now()->toDateTimeString() . "]");
            $m->save();
            return true;
        }
        return false;
    }

    /**
     * Bulk recheck. Returns ["checked" => N, "resolved" => M].
     */
    public function recheckAll(?int $fileId = null): array
    {
        $query = MissingTexture::where("resolved", false);
        if ($fileId !== null) $query->where("file_id", $fileId);

        $checked = 0; $resolved = 0;
        $query->chunkById(200, function ($batch) use (&$checked, &$resolved) {
            foreach ($batch as $m) {
                $checked++;
                if ($this->recheckMissingTexture($m)) $resolved++;
            }
        });
        return ["checked" => $checked, "resolved" => $resolved];
    }

    private function existsInS3(int $fileId, string $path): bool
    {
        return MapAssetIndex::find($fileId, $path) !== null;
    }

    private function existsInPool(?string $game, string $path): bool
    {
        $full = GameAssetMapper::filesystemPath($game, $path);
        if (!$full) return \App\Services\PoolAssetIndex::find($game, $path) !== null;
        if (is_file($full)) return true;

        $base = preg_replace("/\\.[^.\/]+$/", "", $full);
        foreach (["jpg","jpeg","png","tga"] as $ext) {
            if (is_file($base . "." . $ext)) return true;
        }
        // Groß/klein egal (Pool-Index)
        return \App\Services\PoolAssetIndex::find($game, $path) !== null;
    }
}
