<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Map-übergreifender Shader-Index.
 *
 * Viele Maps verweisen auf Shader, deren Definition (.shader) nicht in der Map selbst
 * steckt, sondern in einer anderen Map oder einem Textur-Paket. Hier liegt für jeden
 * Shader-Namen das Bild, das er in jeder Quelle zeigt. Beim Nachschlagen gewinnt die
 * älteste Quelle, deren Bild wir auch wirklich haben (Map, Pool oder gemeinsamer Index).
 */
class SharedShaderIndex
{
    private const SCANNED_KEY = 'shared_shaders_scanned';

    public static function stem(string $path): string
    {
        return SharedAssetIndex::stem($path);
    }

    /** Bild-Stem für einen Shader-Namen aus einer anderen Quelle, oder null. */
    public static function resolve(int $fileId, string $path, ?string $game): ?string
    {
        $stem = self::stem($path);
        if ($stem === '' || strlen($stem) > 255) {
            return null;
        }
        $rows = Cache::remember(self::cacheKey($stem), 3600, fn () => DB::table('shared_shaders')
            ->where('stem', $stem)->orderBy('file_id')->limit(50)->get(['file_id', 'image_stem'])
            ->map(fn ($r) => [(int) $r->file_id, $r->image_stem])->all());

        foreach ($rows as [$src, $image]) {
            if ($src === $fileId || $image === $stem) {
                continue; // eigene Map prüft ShaderResolver schon; Selbstverweis hilft nicht
            }
            if (MapAssetIndex::find($fileId, $image) !== null
                || PoolAssetIndex::find($game, $image) !== null
                || SharedAssetIndex::find($image) !== null) {
                return $image;
            }
        }

        return null;
    }

    private static function cacheKey(string $stem): string
    {
        return 'shared-shader:' . (int) Cache::get('shared-shader:gen', 0) . ':' . md5($stem);
    }

    public static function bumpCache(): void
    {
        Cache::forever('shared-shader:gen', (int) Cache::get('shared-shader:gen', 0) + 1);
    }

    /** Shader einer Quelle (Map oder Paket) eintragen; ersetzt deren bisherige Einträge. */
    public static function replaceForFile(int $fileId, array $shaders): int
    {
        $rows = [];
        foreach ($shaders as $name => $image) {
            $stem = self::stem($name);
            $img = self::stem($image);
            if ($stem === '' || $img === '' || strlen($stem) > 255 || strlen($img) > 255) continue;
            $rows[$stem] = ['stem' => $stem, 'file_id' => $fileId, 'image_stem' => $img];
        }
        DB::transaction(function () use ($fileId, $rows) {
            DB::table('shared_shaders')->where('file_id', $fileId)->delete();
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('shared_shaders')->insertOrIgnore($chunk);
            }
        });

        return count($rows);
    }

    /**
     * Alle .shader unter bsp/{id}/assets/scripts/ einlesen.
     * Ohne $full nur Quellen, die noch nicht eingelesen wurden.
     *
     * @return array{files:int, shaders:int}
     */
    public static function build(bool $full = false, ?callable $progress = null): array
    {
        $client = Storage::disk('s3')->getClient();
        $bucket = config('filesystems.disks.s3.bucket');
        $s3 = Storage::disk('s3');

        $byFile = [];
        foreach ($client->getPaginator('ListObjectsV2', ['Bucket' => $bucket, 'Prefix' => 'bsp/']) as $page) {
            foreach ($page['Contents'] ?? [] as $o) {
                if (preg_match('#^bsp/(\d+)/assets/scripts/[^/]+\.shader$#i', $o['Key'], $m)) {
                    $byFile[(int) $m[1]][] = $o['Key'];
                }
            }
        }
        ksort($byFile);

        $scanned = $full ? [] : Setting::get(self::SCANNED_KEY, []);
        $scanned = is_array($scanned) ? array_flip(array_map('intval', $scanned)) : [];
        if ($full) {
            DB::table('shared_shaders')->whereNotIn('file_id', array_keys($byFile) ?: [0])->delete();
        }

        $files = 0;
        $shaders = 0;
        $todo = array_diff_key($byFile, $scanned);
        foreach ($todo as $fileId => $keys) {
            $parsed = [];
            foreach ($keys as $key) {
                try {
                    $content = $s3->get($key);
                } catch (Throwable $e) {
                    $content = null;
                }
                if ($content !== null) {
                    // erste Definition gewinnt (wie im Spiel)
                    $parsed += ShaderResolver::parseShaderFile($content);
                }
            }
            $shaders += self::replaceForFile($fileId, $parsed);
            $scanned[$fileId] = true;
            $files++;
            if ($files % 100 === 0) {
                Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');
                $progress && $progress($files, count($todo));
            }
        }
        Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');
        self::bumpCache();

        return ['files' => $files, 'shaders' => $shaders];
    }
}
