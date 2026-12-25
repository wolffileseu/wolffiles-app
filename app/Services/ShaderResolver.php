<?php

namespace App\Services;

use Throwable;
use App\Services\GameAssetMapper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Parses Q3-engine .shader files and resolves shader-name references to
 * the underlying texture asset.
 *
 * Q3 BSPs reference logical "shader names" like:
 *     textures/et_austria_lights/light_xlight_1000
 *
 * The shader name does NOT map to a file. Instead, a .shader file contains:
 *
 *     textures/et_austria_lights/light_xlight_1000
 *     {
 *         qer_editorimage textures/effects/light_glow.jpg
 *         {
 *             map textures/effects/xlight_1000.tga
 *             ...
 *         }
 *     }
 *
 * We pick the first `map` directive in the first stage block, or fall back
 * to qer_editorimage. This is "good enough for 80%" — full shader semantics
 * (animMap, multi-stage blending, alphaGen, etc.) would require a real
 * shader renderer in the viewer JS.
 *
 * Caching strategy:
 *   - Per file_id: parse all shaders in S3 (bsp/{id}/assets/scripts/) ONCE,
 *     cache the resulting map in Redis for 1 hour.
 *   - Per game: parse pool's scripts/ folder ONCE, cache for 24 hours.
 *
 * On miss, returns null - caller falls through to placeholder.
 */
class ShaderResolver
{
    private const MAP_CACHE_TTL = 3600;
    private const POOL_CACHE_TTL = 86400;

    /**
     * Resolve a shader-name path to a real texture path.
     *
     * @return string|null  Resolved texture path (without extension), or null
     */
    public function resolve(int $fileId, string $path, ?string $game): ?string
    {
        // Shader-Namen sind im Spiel unabhängig von Groß/klein
        $stem = strtolower(preg_replace('/\.[^.\/]+$/', '', ltrim($path, '/')));

        // 1. Try map-specific shaders
        $mapShaders = $this->loadMapShaders($fileId);
        if (isset($mapShaders[$stem])) {
            return $mapShaders[$stem];
        }

        // 2. Try game pool shaders
        $poolShaders = $this->loadPoolShaders($game);
        if (isset($poolShaders[$stem])) {
            return $poolShaders[$stem];
        }

        // 3. Shader-Definition aus einer anderen Map / einem Textur-Paket
        try {
            return SharedShaderIndex::resolve($fileId, $path, $game);
        } catch (Throwable $e) {
            Log::warning("ShaderResolver shared lookup failed [{$fileId}]: {$e->getMessage()}");
            return null;
        }
    }

    /**
     * Load and parse all shader files in S3 for a given file.
     */
    private function loadMapShaders(int $fileId): array
    {
        return Cache::remember(
            "shaders:map:{$fileId}:v3",
            self::MAP_CACHE_TTL,
            function () use ($fileId) {
                try {
                    $s3 = Storage::disk('s3');
                    $files = $s3->allFiles("bsp/{$fileId}/assets/scripts");
                    $merged = [];
                    foreach ($files as $f) {
                        if (!str_ends_with(strtolower($f), '.shader')) continue;
                        $content = $s3->get($f);
                        if ($content === null) continue;
                        $merged += self::parseShaderFile($content);
                    }
                    return $merged;
                } catch (Throwable $e) {
                    Log::warning("ShaderResolver loadMapShaders failed [{$fileId}]: {$e->getMessage()}");
                    return [];
                }
            }
        );
    }

    /**
     * Load and parse all shader files in the game's local pool.
     */
    private function loadPoolShaders(?string $game): array
    {
        $merged = [];
        // Fallback-Pools zuerst, damit der spezifischste Pool gleichnamige Shader überschreibt
        foreach (array_reverse(GameAssetMapper::foldersFor($game)) as $folder) {
            $merged = array_merge($merged, $this->loadFolderShaders($folder));
        }

        return $merged;
    }

    private function loadFolderShaders(string $folder): array
    {
        return Cache::remember(
            "shaders:pool:{$folder}:v3",
            self::POOL_CACHE_TTL,
            function () use ($folder) {
                $dir = public_path($folder . '/scripts');
                if (!is_dir($dir)) return [];

                $merged = [];
                $files = glob($dir . '/*.shader');
                if (!$files) return [];

                foreach ($files as $f) {
                    $content = @file_get_contents($f);
                    if ($content === false) continue;
                    $merged += self::parseShaderFile($content);
                }
                return $merged;
            }
        );
    }

    /**
     * Parse a single .shader file. Returns [shaderName (klein, ohne Endung) => texturePath ohne Endung].
     *
     * Q3 shader grammar (simplified):
     *
     *     shaderName
     *     {
     *         // outer directives (qer_editorimage, surfaceparm, ...)
     *         {
     *             map textures/effects/glow.tga
     *             // ...stage stuff
     *         }
     *     }
     *
     * Klammern dürfen auch in derselben Zeile stehen ("name {", "{ map x }").
     * Erste Stage-Textur gewinnt; $lightmap/$whiteimage und externe Lightmaps
     * (maps/<map>/lm_0001) zählen nicht. Dann implicitMap/-Mask/-Blend (q3map2/ET, "-" = eigener Name),
     * dann Shader ohne Stage mit "surfaceparm nodraw" bzw. "fog" (im Spiel unsichtbar → NODRAW),
     * sonst qer_editorimage bzw. skyparms.
     */
    /** Auflösung für Shader, die im Spiel nie gezeichnet werden (gilt als Werkzeugtextur). */
    public const NODRAW = 'textures/common/nodraw';

    public static function parseShaderFile(string $content): array
    {
        $content = preg_replace('!/\*.*?\*/!s', '', $content);
        $content = preg_replace('!//[^\n]*!', '', $content);
        // Jede Klammer in eine eigene Zeile
        $content = preg_replace('/([{}])/', "\n$1\n", $content);

        $shaders = [];
        $depth = 0;
        $name = null;
        $prev = null;
        $editorImage = null;
        $stageMap = null;
        $implicit = null;
        $nodraw = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) as $raw) {
            $l = trim($raw);
            if ($l === '') continue;

            if ($l === '{') {
                if ($depth === 0) {
                    $name = $prev;
                    $editorImage = null;
                    $stageMap = null;
                    $implicit = null;
                    $nodraw = false;
                }
                $depth++;
                continue;
            }
            if ($l === '}') {
                $depth = max(0, $depth - 1);
                if ($depth === 0 && $name !== null) {
                    $resolved = $stageMap ?? $implicit ?? ($nodraw ? self::NODRAW : null) ?? $editorImage;
                    $key = strtolower(preg_replace('/\.[^.\/]+$/', '', $name));
                    if ($resolved !== null && $key !== '' && ! isset($shaders[$key])) {
                        $shaders[$key] = preg_replace('/\.[^.\/]+$/', '', $resolved);
                    }
                    $name = null;
                }
                continue;
            }
            if ($depth === 0) {
                $prev = preg_split('/\s+/', $l)[0];
                continue;
            }

            $t = preg_split('/\s+/', $l);
            $kw = strtolower($t[0]);
            if ($depth === 1 && $editorImage === null && isset($t[1]) && $t[1] !== '-'
                && ($kw === 'qer_editorimage' || $kw === 'skyparms')) {
                $editorImage = $t[1];
            }
            if ($depth === 1 && $implicit === null && isset($t[1])
                && in_array($kw, ['implicitmap', 'implicitmask', 'implicitblend'], true)) {
                $implicit = $t[1] === '-' ? $name : $t[1];
            }
            if ($depth === 1 && $kw === 'surfaceparm' && isset($t[1]) && in_array(strtolower($t[1]), ['nodraw', 'fog'], true)) {
                $nodraw = true;
            }
            if ($depth === 2 && $stageMap === null) {
                $tex = null;
                if (($kw === 'map' || $kw === 'clampmap') && isset($t[1])) $tex = $t[1];
                if ($kw === 'animmap' && isset($t[2])) $tex = $t[2];
                if ($tex !== null && $tex[0] !== '$' && $tex[0] !== '*'
                    && ! preg_match('#^maps/[^/]+/lm_\d+(\.[a-z]+)?$#i', $tex)) {
                    $stageMap = $tex;
                }
            }
        }

        return $shaders;
    }
}
