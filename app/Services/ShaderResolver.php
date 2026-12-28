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
            "shaders:map:{$fileId}:v4",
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
            "shaders:pool:{$folder}:v4",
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

    /** Auflösung für reine Farb-Shader ("map $whiteimage" + "rgbGen const"): "color:rrggbb". */
    public const COLOR_PREFIX = 'color:';

    /** "color:2a4e82" -> [42, 78, 130], sonst null. */
    public static function colorOf(?string $resolved): ?array
    {
        if ($resolved === null || ! preg_match('/^color:([0-9a-f]{6})$/', $resolved, $m)) return null;

        return array_map('hexdec', str_split($m[1], 2));
    }

    public static function parseShaderFile(string $content): array
    {
        // Beide Kommentarformen in EINEM Durchgang (wie COM_Parse im Spiel): sonst gilt das "/*"
        // in Trennzeilen wie "//*****" als Blockanfang und verschluckt alles bis zum nächsten "*/".
        $content = preg_replace('!//[^\n]*|/\*.*?(\*/|$)!s', '', $content);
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
        $sky = null;
        $color = null;
        $stageWhite = false;
        $stageConst = null;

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
                    $sky = null;
                    $color = null;
                }
                if ($depth === 1) {
                    $stageWhite = false;
                    $stageConst = null;
                }
                $depth++;
                continue;
            }
            if ($l === '}') {
                $depth = max(0, $depth - 1);
                if ($depth === 1 && $color === null && $stageWhite && $stageConst !== null) {
                    $color = self::COLOR_PREFIX . $stageConst;
                }
                if ($depth === 0 && $name !== null) {
                    // Himmel: im Spiel zählt die Skybox (skyparms), nicht das Editorbild.
                    // Farb-Shader: im Spiel nur Farbe, das Editorbild fehlt meist in der Map.
                    $resolved = $stageMap ?? $implicit ?? ($nodraw ? self::NODRAW : null) ?? $sky ?? $color ?? $editorImage;
                    $key = strtolower(preg_replace('/\.[^.\/]+$/', '', $name));
                    if ($resolved !== null && $key !== '' && ! isset($shaders[$key])) {
                        $shaders[$key] = str_starts_with($resolved, self::COLOR_PREFIX) ? $resolved : preg_replace('/\.[^.\/]+$/', '', $resolved);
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
            if ($depth === 1 && $editorImage === null && isset($t[1]) && $t[1] !== '-' && $kw === 'qer_editorimage') {
                $editorImage = $t[1];
            }
            if ($depth === 1 && $sky === null && isset($t[1]) && $t[1] !== '-' && $kw === 'skyparms') {
                $sky = $t[1] . '_ft'; // vordere Seite des Skybox-Würfels
            }
            if ($depth === 1 && $implicit === null && isset($t[1])
                && in_array($kw, ['implicitmap', 'implicitmask', 'implicitblend'], true)) {
                $implicit = $t[1] === '-' ? $name : $t[1];
            }
            if ($depth === 1 && $kw === 'surfaceparm' && isset($t[1]) && in_array(strtolower($t[1]), ['nodraw', 'fog'], true)) {
                $nodraw = true;
            }
            if ($depth === 2 && ($kw === 'map' || $kw === 'clampmap') && isset($t[1]) && strtolower($t[1]) === '$whiteimage') {
                $stageWhite = true;
            }
            if ($depth === 2 && $kw === 'rgbgen' && isset($t[1]) && strtolower($t[1]) === 'const'
                && preg_match('/\(\s*([\d.]+)\s+([\d.]+)\s+([\d.]+)\s*\)/', $l, $c)) {
                $stageConst = vsprintf('%02x%02x%02x', array_map(fn ($v) => (int) round(min(1, max(0, (float) $v)) * 255), array_slice($c, 1, 3)));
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
