<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Bilder in den lokalen Spiel-Pools (public/et-assets, rtcw-assets …), unabhängig von
 * Groß/klein und Dateiendung. Maps schreiben z. B. "textures/TwY_concrete/wall.jpg",
 * im Pool liegt "textures/twy_concrete/wall.tga" – auf Linux sonst nicht gefunden.
 */
class PoolAssetIndex
{
    private const TTL = 86400;

    /** @var array<string, array<string, string>> */
    private static array $memo = [];

    public static function cacheKey(string $folder): string
    {
        return "pool-assets:{$folder}:v1";
    }

    public static function forget(string $folder): void
    {
        unset(self::$memo[$folder]);
        Cache::forget(self::cacheKey($folder));
    }

    /** @return array<string, string> Stem (klein, ohne Endung) → relativer Pfad im Ordner */
    public static function all(string $folder): array
    {
        return self::$memo[$folder] ??= Cache::remember(self::cacheKey($folder), self::TTL, function () use ($folder) {
            $root = public_path($folder);
            if (! is_dir($root)) {
                return [];
            }
            $map = [];
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (! $f->isFile() || ! preg_match('/\.(png|jpe?g|tga)$/i', $f->getFilename())) {
                    continue;
                }
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
                $map[strtolower(MapAssetIndex::stem($rel))] ??= $rel;
            }

            return $map;
        });
    }

    /** Absoluter Pfad des Bildes im Pool des Spiels (inkl. Fallback-Pools), oder null. */
    public static function find(?string $game, string $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        $stem = strtolower(MapAssetIndex::stem($path));
        foreach (GameAssetMapper::foldersFor($game) as $folder) {
            $rel = self::all($folder)[$stem] ?? null;
            if ($rel !== null) {
                return public_path($folder . '/' . $rel);
            }
        }

        return null;
    }

    /** Wie find(), aber nur über den Dateinamen (anderer Ordner, gleiche Hauptgruppe). */
    public static function findByName(?string $game, string $path): ?string
    {
        $stem = strtolower(MapAssetIndex::stem(ltrim(str_replace('\\', '/', $path), '/')));
        $name = substr((string) strrchr('/' . $stem, '/'), 1);
        $top = strstr($stem, '/', true);
        if ($top === false || strlen($name) < 4 || str_contains($stem, '..')) {
            return null;
        }
        foreach (GameAssetMapper::foldersFor($game) as $folder) {
            foreach (self::all($folder) as $s => $rel) {
                if (str_ends_with($s, '/' . $name) && str_starts_with($s, $top . '/')) {
                    return public_path($folder . '/' . $rel);
                }
            }
        }

        return null;
    }

    /** Liegt das Bild in irgendeinem Pool? (für spielunabhängige Indizes) */
    public static function inAnyPool(string $path): bool
    {
        $stem = strtolower(MapAssetIndex::stem(ltrim($path, '/')));
        foreach (GameAssetMapper::knownFolders() as $folder) {
            if (isset(self::all($folder)[$stem])) {
                return true;
            }
        }

        return false;
    }
}
