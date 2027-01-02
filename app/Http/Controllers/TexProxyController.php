<?php

namespace App\Http\Controllers;

use Throwable;
use App\Models\File;
use App\Models\MissingTexture;
use App\Services\BspExtractorService;
use App\Services\GameAssetMapper;
use App\Services\PoolAssetIndex;
use App\Services\ShaderResolver;
use App\Services\SkyboxResolver;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use App\Services\MapAssetIndex;
use App\Services\SharedAssetIndex;

/**
 * Serves texture files for the 3D BSP viewer with a layered fallback chain.
 *
 * Fallback order:
 *   1. S3 map-specific assets: bsp/{file_id}/assets/{path} (case-insensitive)
 *   2. Game-specific local asset pool: public/{et|rtcw}-assets/{path}
 *      with extension probing (.jpg .png .tga)
 *   3. Skybox cubemap detection: try {path}_ft.jpg etc. (Q3 sky convention)
 *   4. Shader resolver: parse .shader files, map shader-name to real texture
 *   5. Placeholder PNG (HTTP 200, X-Texture-Missing: 1) + missing_textures log
 */
class TexProxyController extends Controller
{
    private const HIT_CACHE_TTL = 604800;      // 1 week for found textures
    private const MISS_LOG_DEDUP_TTL = 86400;  // log each (file,path) miss only once per day

    private const MIME = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'tga'  => 'image/x-tga',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private SkyboxResolver $skyboxResolver,
        private ShaderResolver $shaderResolver,
    ) {}

    public function __invoke(int $fileId, string $path)
    {
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            abort(400, 'invalid path');
        }
        $path = ltrim($path, '/');

        // Modelle (Lampen, Fahrzeuge …) und ihre Texturlisten: nur genau diese Datei, sonst 404
        if (preg_match('#^models/[^\\\\]+\.(md3|skin)$#i', $path)) {
            return $this->model($fileId, $path);
        }

        // Lichtkarten passen nur zur eigenen Map: nie die gleichnamige Datei einer anderen nehmen
        if (BspExtractorService::isLightmap($path)) {
            return $this->tryS3($fileId, $path) ?? $this->tryGamePool($fileId, $path) ?? $this->placeholder();
        }

        // 0. Editor-Werkzeugtexturen (caulk, clip, nodraw …) werden im Spiel nie
        //    gezeichnet -> transparent ausliefern, nicht als "fehlend" loggen.
        if (self::isToolTexture($path)) {
            return $this->transparent();
        }

        // 1. S3 (map-specific)
        if ($response = $this->tryS3($fileId, $path)) {
            return $response;
        }

        // 2. Game pool
        if ($response = $this->tryGamePool($fileId, $path)) {
            return $response;
        }

        $game = $this->resolveGameForFile($fileId);

        // 3. Skybox cubemap detection (returns one of the 6 faces)
        if ($response = $this->trySkybox($fileId, $path, $game)) {
            return $response;
        }

        // 4. Shader resolver (parses .shader files)
        if ($response = $this->tryShader($fileId, $path, $game)) {
            return $response;
        }

        // 5. Textur aus einer anderen Map (gemeinsamer Index, siehe SharedAssetIndex)
        if ($response = $this->tryShared($fileId, $path, $game)) {
            return $response;
        }

        // 6. Fuzzy-Resolver: Format-/Schreibweise-tolerant (jpg/png/tga; tga->png)
        if ($response = $this->tryFuzzy($fileId, $path)) {
            $this->autoResolveMiss($fileId, $path, 'fuzzy');
            return $response;
        }

        // 7. Gleicher Dateiname in einem anderen Ordner (Pool, dann andere Maps)
        if ($response = $this->tryNameMatch($fileId, $path, $game)) {
            return $response;
        }

        // 7b. Shadername mit falschem Präfix ("textures/models/…" → "models/…")
        if (($alias = self::aliasPath($path)) !== null) {
            $response = $this->tryS3($fileId, $alias) ?? $this->tryGamePool($fileId, $alias)
                ?? $this->tryShared($fileId, $alias, $game) ?? $this->tryNameMatch($fileId, $alias, $game);
            if ($response) {
                $this->autoResolveMiss($fileId, $path, 'alias');
                return $response;
            }
        }

        // 7c. Skybox-Seite ohne Ordner (z. B. "skyparms full 512 -"): gibt es auch im Spiel
        //     nicht – der Himmel bleibt dort leer, also transparent statt Platzhalter
        if (self::isRootlessSkyFace($path)) {
            return $this->transparent();
        }

        // 8. Placeholder + log
        $this->logMissing($fileId, $path, $game);
        return $this->placeholder();
    }

    private function model(int $fileId, string $path): SymfonyResponse
    {
        $headers = [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=' . self::HIT_CACHE_TTL,
        ];
        try {
            $key = MapAssetIndex::find($fileId, $path);
            $data = $key === null ? null : $this->s3Get($key);
            if ($data !== null) {
                return response($data, 200, $headers);
            }
        } catch (Throwable $e) {
            Log::warning("TexProxy model [{$fileId}/{$path}]: {$e->getMessage()}");
        }
        foreach (GameAssetMapper::foldersFor($this->resolveGameForFile($fileId)) as $folder) {
            foreach ([$path, strtolower($path)] as $name) {
                $full = public_path("{$folder}/{$name}");
                if (is_file($full)) {
                    return response()->file($full, $headers);
                }
            }
        }
        abort(404);
    }

    private function tryS3(int $fileId, string $path): ?SymfonyResponse
    {
        try {
            // Groß/klein + Endung egal, Dateiliste gecacht (siehe MapAssetIndex)
            $key = MapAssetIndex::find($fileId, $path);
            if ($key === null) return null;

            $data = $this->s3Get($key);
            if ($data === null) return null;

            $this->autoResolveMiss($fileId, $path, 's3');

            return $this->serveImageData($data, strtolower(pathinfo($key, PATHINFO_EXTENSION)), $key, 's3');
        } catch (Throwable $e) {
            Log::warning("TexProxy S3 lookup failed [{$fileId}/{$path}]: {$e->getMessage()}");
            return null;
        }
    }

    /**
     * S3-Objekt mit lokalem Plattencache (1 Tag). Ein S3-GET kostet ~250 ms; ein Viewer
     * lädt hunderte Texturen, und neu extrahierte Assets ändern sich praktisch nie.
     */
    private function s3Get(string $key): ?string
    {
        $file = storage_path('app/tex-cache/' . substr($h = md5($key), 0, 2) . '/' . $h);
        if (is_file($file) && filemtime($file) > time() - 86400) {
            $data = @file_get_contents($file);
            if ($data !== false) return $data;
        }
        $data = Storage::disk('s3')->get($key);
        if ($data !== null) {
            @mkdir(dirname($file), 0775, true);
            @file_put_contents($file . '.tmp' . getmypid(), $data) && @rename($file . '.tmp' . getmypid(), $file);
        }

        return $data;
    }

    private function tryShared(int $fileId, string $path, ?string $game): ?SymfonyResponse
    {
        try {
            $key = SharedAssetIndex::find($path, $fileId);
            if ($key === null) {
                $stem = $this->shaderResolver->resolve($fileId, $path, $game);
                $key = $stem ? SharedAssetIndex::find($stem, $fileId) : null;
            }
            if ($key === null) return null;

            $data = $this->s3Get($key);
            if ($data === null) return null;

            $this->autoResolveMiss($fileId, $path, 'shared');

            return $this->serveImageData($data, strtolower(pathinfo($key, PATHINFO_EXTENSION)), $key, 'shared');
        } catch (Throwable $e) {
            Log::warning("TexProxy shared lookup failed [{$fileId}/{$path}]: {$e->getMessage()}");
            return null;
        }
    }

    private function tryNameMatch(int $fileId, string $path, ?string $game): ?SymfonyResponse
    {
        try {
            if ($full = PoolAssetIndex::findByName($game, $path)) {
                $this->autoResolveMiss($fileId, $path, 'name-pool');

                return $this->serveImageData(file_get_contents($full), strtolower(pathinfo($full, PATHINFO_EXTENSION)), $full, 'name-pool');
            }
            if ($key = SharedAssetIndex::findByName($path)) {
                $data = $this->s3Get($key);
                if ($data === null) return null;
                $this->autoResolveMiss($fileId, $path, 'name-shared');

                return $this->serveImageData($data, strtolower(pathinfo($key, PATHINFO_EXTENSION)), $key, 'name-shared');
            }
        } catch (Throwable $e) {
            Log::warning("TexProxy name match failed [{$fileId}/{$path}]: {$e->getMessage()}");
        }

        return null;
    }

    private function tryGamePool(int $fileId, string $path): ?SymfonyResponse
    {
        $game = $this->resolveGameForFile($fileId);

        $fullPath = GameAssetMapper::filesystemPath($game, $path);
        $resolved = $fullPath && is_file($fullPath) ? $fullPath : null;

        if (!$resolved && $fullPath) {
            $base = preg_replace('/\.[^.\/]+$/', '', $fullPath);
            foreach (['jpg', 'png', 'tga'] as $ext) {
                $try = $base . '.' . $ext;
                if (is_file($try)) {
                    $resolved = $try;
                    break;
                }
            }
        }

        // Groß/klein egal (z. B. "textures/TwY_concrete/…" vs. Pool "twy_concrete")
        $resolved ??= PoolAssetIndex::find($game, $path);

        if (!$resolved) return null;

        $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
        $this->autoResolveMiss($fileId, $path, 'pool-');

        if ($ext === 'tga') {
            return $this->serveImageData(file_get_contents($resolved), 'tga', $resolved, 'pool-' . GameAssetMapper::folderFor($game));
        }

        $mime = self::MIME[$ext] ?? 'application/octet-stream';
        return response()->file($resolved, [
            'Content-Type'     => $mime,
            'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
            'X-Texture-Source' => 'pool-' . GameAssetMapper::folderFor($game),
        ]);
    }

    private function tryFuzzy(int $fileId, string $path): ?SymfonyResponse
    {
        $pathNoExt = strtolower(preg_replace('/\\.[^.\\/]+$/', '', $path));
        $exts = ['png', 'jpg', 'jpeg', 'tga'];

        // a) S3 (map-spezifisch) – bereits in tryS3 über MapAssetIndex abgedeckt

        // b) Game-Pool (Basis-Texturen) – case-insensitive
        try {
            $game = $this->resolveGameForFile($fileId);
            $fullPath = GameAssetMapper::filesystemPath($game, $path);
            if ($fullPath) {
                $dir = dirname($fullPath);
                $baseLower = strtolower(pathinfo($fullPath, PATHINFO_FILENAME));
                if (is_dir($dir)) {
                    foreach (scandir($dir) as $entry) {
                        if ($entry === '.' || $entry === '..') continue;
                        $entryNoExt = strtolower(pathinfo($entry, PATHINFO_FILENAME));
                        $entryExt = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                        if ($entryNoExt === $baseLower && in_array($entryExt, $exts, true)) {
                            $abs = $dir . '/' . $entry;
                            return $this->serveImageData(file_get_contents($abs), $entryExt, $abs, 'pool-fuzzy');
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning("TexProxy fuzzy pool [{$fileId}/{$path}]: {$e->getMessage()}");
        }

        return null;
    }

    private function serveImageData(string $data, string $ext, string $cacheKey, string $source): SymfonyResponse
    {
        if ($ext === 'tga') {
            $png = $this->tgaToPngCached($cacheKey, $data);
            if ($png !== null) {
                return response($png, 200, [
                    'Content-Type'     => 'image/png',
                    'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
                    'X-Texture-Source' => $source . '-tga2png',
                ]);
            }
        }
        $mime = self::MIME[$ext] ?? 'application/octet-stream';
        return response($data, 200, [
            'Content-Type'     => $mime,
            'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
            'X-Texture-Source' => $source,
        ]);
    }

    private function tgaToPngCached(string $cacheKey, string $tgaData): ?string
    {
        $cacheFile = storage_path('app/texcache/' . md5($cacheKey) . '.png');
        if (!is_file($cacheFile)) {
            @mkdir(dirname($cacheFile), 0775, true);
            $tmp = tempnam(sys_get_temp_dir(), 'tga');
            file_put_contents($tmp, $tgaData);
            // "TGA:" erzwingen: TGA hat keine Signatur, ohne Endung erkennt ImageMagick das Format nicht
            @exec('convert TGA:' . escapeshellarg($tmp) . ' PNG32:' . escapeshellarg($cacheFile) . ' 2>/dev/null', $o, $rc);
            if (($rc ?? 1) !== 0 || !is_file($cacheFile)) {
                @exec('ffmpeg -y -f image2 -c:v targa -i ' . escapeshellarg($tmp) . ' -pix_fmt rgba -frames:v 1 ' . escapeshellarg($cacheFile) . ' 2>/dev/null');
            }
            @unlink($tmp);
            if (!is_file($cacheFile)) return null;
        }
        $bytes = @file_get_contents($cacheFile);
        return $bytes !== false ? $bytes : null;
    }

    private function trySkybox(int $fileId, string $path, ?string $game)
    {
        $result = $this->skyboxResolver->resolve($fileId, $path, $game);
        if (!$result) return null;

        $mime = self::MIME[$result['ext']] ?? 'application/octet-stream';

        if ($result['source'] === 's3') {
            $data = $this->s3Get($result['path']);
            if ($data === null) return null;
            $this->autoResolveMiss($fileId, $path, 'skybox-s3');

            return response($data, 200, [
                'Content-Type'     => $mime,
                'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
                'X-Texture-Source' => 'skybox-s3',
            ]);
        }

        $this->autoResolveMiss($fileId, $path, 'skybox-pool');


        return response()->file($result['path'], [
            'Content-Type'     => $mime,
            'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
            'X-Texture-Source' => 'skybox-pool',
        ]);
    }

    private function tryShader(int $fileId, string $path, ?string $game)
    {
        $resolvedStem = $this->shaderResolver->resolve($fileId, $path, $game);
        if (!$resolvedStem) return null;

        $resolvedStem = ltrim($resolvedStem, '/');
        if (self::isToolTexture($resolvedStem)) {
            return $this->transparent(); // z. B. Nebel- oder nodraw-Shader
        }
        if ($rgb = ShaderResolver::colorOf($resolvedStem)) {
            $this->autoResolveMiss($fileId, $path, 'shader-color');

            return response(self::solidPng(...$rgb), 200, [
                'Content-Type'     => 'image/png',
                'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
                'X-Texture-Source' => 'shader-color',
            ]);
        }
        $requestStem  = preg_replace('/\.[^.\/]+$/', '', $path);
        $isSelfRef    = (strtolower($resolvedStem) === strtolower($requestStem));

        // Try S3 + pool with all common extensions (case-insensitive on S3)
        $candidates = [];
        foreach (['jpg', 'jpeg', 'png', 'tga'] as $ext) {
            $candidates[] = $resolvedStem . '.' . $ext;
        }

        // 1) S3 case-insensitive lookup
        try {
            $s3 = Storage::disk('s3');
            $lowerMap = MapAssetIndex::all($fileId);

            foreach ($candidates as $cand) {
                $key = strtolower($cand);
                if (isset($lowerMap[$key])) {
                    $ext = strtolower(pathinfo($lowerMap[$key], PATHINFO_EXTENSION));
                    return $this->serveImageData($this->s3Get($lowerMap[$key]), $ext, $lowerMap[$key], $isSelfRef ? 'shader-s3-selfref' : 'shader-s3');
                }
            }
        } catch (Throwable $e) {
            // continue to pool
        }

        // 2) Game pool (Groß/klein + Endung egal)
        foreach ([PoolAssetIndex::find($game, $resolvedStem)] as $full) {
            if ($full && is_file($full)) {
                $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
                if ($ext === 'tga') {
                    return $this->serveImageData(file_get_contents($full), 'tga', $full, $isSelfRef ? 'shader-pool-selfref' : 'shader-pool');
                }
                $mime = self::MIME[$ext] ?? 'application/octet-stream';
                return response()->file($full, [
                    'Content-Type'     => $mime,
                    'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
                    'X-Texture-Source' => $isSelfRef ? 'shader-pool-selfref' : 'shader-pool',
                ]);
            }
        }

        return null;
    }

    /** Werkzeugtexturen aus textures/common/ bzw. Platzhalter-Shader, die nie sichtbar sind. */
    /** "textures/models/mapobjects/x" → "models/mapobjects/x" (Mapper-Fehler, im Spiel per Shader gelöst). */
    public static function aliasPath(string $path): ?string
    {
        $p = ltrim($path, '/');
        if (preg_match('#^textures/((models|env|gfx)/.+)$#i', $p, $m)) {
            return $m[1];
        }

        return null;
    }

    /** "full_ft.jpg": Himmel-Seite ohne Ordner. */
    public static function isRootlessSkyFace(string $path): bool
    {
        return (bool) preg_match('#^[^/]+_(ft|bk|lf|rt|up|dn)(\.[a-z]+)?$#i', ltrim($path, '/'));
    }

    public static function isToolTexture(string $path): bool
    {
        $p = strtolower(MapAssetIndex::stem(ltrim($path, '/')));
        if (in_array($p, ['noshader', 'textures/null', 'null', 'textures/common/null'], true)) {
            return true;
        }

        return (bool) preg_match('#^textures/common/(caulk|nodraw|nodrawnonsolid|nodrawwater|clip|clipmissile|clipweap|clipshot|full_clip|playerclip|botclip|weapclip|monsterclip|nonsolid|trigger|hint|hintskip|skip|origin|areaportal|clusterportal|donotenter|donotenter_large|nodrop|lightgrid|invisible|slick|ladder|nodamage|noimpact|nomarks|nolightmap|metalsteps|woodsteps|roofsteps|grasssteps|gravelsteps|snowsteps|glasssteps|carpetsteps|splashsteps)$#', $p);
    }

    /** Einfarbiges 4x4-PNG (für Farb-Shader ohne Bild), ohne GD. */
    public static function solidPng(int $r, int $g, int $b): string
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $row = "\0" . str_repeat(chr($r) . chr($g) . chr($b), 4);

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', 4, 4, 8, 2, 0, 0, 0))
            . $chunk('IDAT', gzcompress(str_repeat($row, 4)))
            . $chunk('IEND', '');
    }

    private function transparent(): SymfonyResponse
    {
        // 1x1 transparentes PNG
        return response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='), 200, [
            'Content-Type'     => 'image/png',
            'Cache-Control'    => 'public, max-age=' . self::HIT_CACHE_TTL,
            'X-Texture-Source' => 'tool-texture',
        ]);
    }

    private function placeholder(): BinaryFileResponse
    {
        return response()->file(public_path('img/missing-texture.png'), [
            'Content-Type'      => 'image/png',
            'Cache-Control'     => 'public, max-age=300',
            'X-Texture-Missing' => '1',
        ]);
    }

    private function logMissing(int $fileId, string $path, ?string $game): void
    {
        $cacheKey = "miss:{$fileId}:" . sha1($path);
        if (Cache::has($cacheKey)) return;
        Cache::put($cacheKey, 1, self::MISS_LOG_DEDUP_TTL);

        try {
            $row = MissingTexture::firstOrNew(['file_id' => $fileId, 'texture_path' => $path]);
            if (!$row->exists) {
                $row->game = $game;
                $row->first_seen_at = now();
                $row->request_count = 1;
            } else {
                $row->request_count = $row->request_count + 1;
            }
            $row->last_seen_at = now();
            $row->save();
        } catch (Throwable $e) {
            Log::warning("TexProxy miss-log failed [{$fileId}/{$path}]: {$e->getMessage()}");
        }
    }

    private function resolveGameForFile(int $fileId): ?string
    {
        return Cache::remember("file-game:{$fileId}", 3600, function () use ($fileId) {
            return File::where('id', $fileId)->value('game');
        });
    }

    /**
     * If a previously-logged MissingTexture entry exists for this (file,path),
     * mark it as resolved with a note about which fallback succeeded.
     */
    private function autoResolveMiss(int $fileId, string $path, string $sourceLabel): void
    {
        try {
            $m = MissingTexture::where('file_id', $fileId)
                ->where('texture_path', $path)
                ->where('resolved', false)
                ->first();
            if ($m) {
                $m->resolved = true;
                $m->notes = trim(($m->notes ?? '') . ' [auto-resolved via ' . $sourceLabel . ' on ' . now()->toDateTimeString() . ']');
                $m->save();
            }
        } catch (Throwable $e) {
            Log::warning("TexProxy auto-resolve failed [{$fileId}/{$path}]: {$e->getMessage()}");
        }
    }
}
