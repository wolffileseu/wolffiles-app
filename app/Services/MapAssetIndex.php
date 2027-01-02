<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Nachschlagen extrahierter Map-Assets in S3 (bsp/{file_id}/assets/...).
 *
 * Groß/klein und Dateiendung egal: Shader/BSP verweisen oft auf .tga oder
 * ganz ohne Endung, gespeichert ist .jpg/.png (TGA wird beim Extrahieren
 * umgewandelt). Die Dateiliste wird gecacht (ein S3-List-Request statt einem
 * pro Textur).
 */
class MapAssetIndex
{
    public const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'tga'];

    public static function prefix(int $fileId): string
    {
        return "bsp/{$fileId}/assets/";
    }

    public static function cacheKey(int $fileId): string
    {
        return "map-assets:{$fileId}:v2";
    }

    /** @return array<string, string> lowercase rel. Pfad -> S3-Key */
    public static function all(int $fileId): array
    {
        return Cache::remember(self::cacheKey($fileId), 600, function () use ($fileId) {
            $prefix = self::prefix($fileId);
            $map = [];
            try {
                foreach (Storage::disk('s3')->allFiles(rtrim($prefix, '/')) as $key) {
                    $map[strtolower(substr($key, strlen($prefix)))] = $key;
                }
            } catch (Throwable $e) {
                report($e);
            }

            return $map;
        });
    }

    public static function forget(int $fileId): void
    {
        Cache::forget(self::cacheKey($fileId));
        Cache::forget("s3-list:{$fileId}");
    }

    /** S3-Key zu einem Pfad: exakt (ohne Groß/klein), sonst gleicher Name mit anderer Bild-Endung. */
    public static function find(int $fileId, string $path): ?string
    {
        $all = self::all($fileId);
        if ($all === []) {
            return null;
        }
        $lower = strtolower(ltrim($path, '/'));
        if (isset($all[$lower])) {
            return $all[$lower];
        }
        $stem = self::stem($lower);
        foreach (self::IMAGE_EXTENSIONS as $ext) {
            if (isset($all[$stem . '.' . $ext])) {
                return $all[$stem . '.' . $ext];
            }
        }

        return null;
    }

    /** Name des Ordners mit den Lichtkarten (maps/<Name>/lm_0000.…), der zur .bsp passende oder der einzige. */
    public static function lightmapFolder(int $fileId, string $bspName): ?string
    {
        $names = [];
        foreach (array_keys(self::all($fileId)) as $path) {
            if (preg_match('#^maps/([^/]+)/lm_\d+\.#', $path, $m)) {
                $names[$m[1]] = Str::slug($m[1]) === Str::slug($bspName);
            }
        }

        $match = array_search(true, $names, true);

        // Mehrere Maps und keine passt: lieber das einfache Licht als das einer fremden Map
        return $match !== false ? (string) $match : (count($names) === 1 ? (string) array_key_first($names) : null);
    }

    public static function stem(string $path): string
    {
        return preg_replace('/\.(png|jpe?g|tga|dds|bmp)$/i', '', $path);
    }
}
