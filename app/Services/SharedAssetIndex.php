<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Map-übergreifender Textur-Index.
 *
 * Viele Maps nutzen Texturen aus anderen Map-Paketen oder aus RTCW, die auf dem
 * Spielserver ohnehin geladen sind, aber nicht in der Map selbst stecken. Fehlt eine
 * Textur in bsp/{id}/assets/ und im ET-Pool, nimmt der 3D-Viewer sie aus irgendeiner
 * anderen Map, die sie mitbringt (die älteste Map gewinnt – meist das Original-Pack).
 */
class SharedAssetIndex
{
    public static function stem(string $path): string
    {
        return strtolower(MapAssetIndex::stem(ltrim(str_replace('\\', '/', $path), '/')));
    }

    /** S3-Key der Textur aus einer anderen Map, oder null. */
    public static function find(string $path, ?int $exceptFileId = null): ?string
    {
        $stem = self::stem($path);
        if ($stem === '' || strlen($stem) > 255) {
            return null;
        }
        $row = Cache::remember(self::cacheKey($stem), 3600, fn () => (array) (DB::table('shared_map_assets')->where('stem', $stem)->first() ?? []));
        if (! $row || (int) $row['file_id'] === $exceptFileId) {
            return null; // eigene Map wurde schon vorher geprüft
        }

        return $row['s3_key'];
    }

    /** Dateiname ohne Ordner (klein, ohne Endung). */
    public static function name(string $stem): string
    {
        return substr((string) strrchr('/' . $stem, '/'), 1, 191);
    }

    /**
     * Ersatz über gleichen Dateinamen in einem anderen Ordner: Mapper kopieren Texturen oft
     * in ihren eigenen Ordner (textures/custom2/nib_rock_02 = textures/nib/nib_rock_02).
     * Nur innerhalb derselben Hauptgruppe (textures/, models/ …), älteste Quelle gewinnt.
     *
     * @return string|null S3-Key
     */
    public static function findByName(string $path): ?string
    {
        $stem = self::stem($path);
        $name = self::name($stem);
        $top = strstr($stem, '/', true);
        if ($top === false || strlen($name) < 4 || ! preg_match('/[a-z]/', $name)) {
            return null;
        }
        $row = Cache::remember(self::cacheKey('name:' . $top . ':' . $name), 3600, fn () => (array) (DB::table('shared_map_assets')
            ->where('name', $name)
            ->where('stem', 'like', $top . '/%')
            ->orderBy('file_id')
            ->first(['s3_key']) ?? []));

        return $row['s3_key'] ?? null;
    }

    private static function cacheKey(string $stem): string
    {
        return 'shared-asset:' . (int) Cache::get('shared-asset:gen', 0) . ':' . md5($stem);
    }

    /** Alle gecachten Lookups ungültig machen (nach Neuaufbau). */
    public static function bumpCache(): void
    {
        Cache::forever('shared-asset:gen', (int) Cache::get('shared-asset:gen', 0) + 1);
    }

    /** Neue Assets einer Map eintragen (vorhandene Einträge bleiben). */
    public static function add(int $fileId, array $s3Keys): void
    {
        $rows = [];
        foreach ($s3Keys as $key) {
            if (! preg_match('#^bsp/\d+/assets/(.+\.(png|jpe?g|tga))$#i', $key, $m)) continue;
            $stem = self::stem($m[1]);
            if (strlen($stem) > 255) continue;
            $rows[$stem] = ['stem' => $stem, 'name' => self::name($stem), 's3_key' => $key, 'file_id' => $fileId];
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table('shared_map_assets')->insertOrIgnore($chunk);
        }
        foreach (array_keys($rows) as $stem) {
            Cache::forget(self::cacheKey($stem)); // evtl. gecachtes "nicht gefunden"
        }
    }

    /** Komplett aus dem S3-Bestand neu aufbauen. Gibt die Anzahl Einträge zurück. */
    public static function rebuild(): int
    {
        $client = Storage::disk('s3')->getClient();
        $bucket = config('filesystems.disks.s3.bucket');

        $best = []; // stem => [file_id, key]
        foreach ($client->getPaginator('ListObjectsV2', ['Bucket' => $bucket, 'Prefix' => 'bsp/']) as $page) {
            foreach ($page['Contents'] ?? [] as $o) {
                if (! preg_match('#^bsp/(\d+)/assets/(.+\.(png|jpe?g|tga))$#i', $o['Key'], $m)) continue;
                $stem = self::stem($m[2]);
                $id = (int) $m[1];
                if (strlen($stem) > 255) continue;
                if (! isset($best[$stem]) || $id < $best[$stem][0]) {
                    $best[$stem] = [$id, $o['Key']];
                }
            }
        }

        DB::transaction(function () use ($best) {
            DB::table('shared_map_assets')->delete();
            $rows = [];
            foreach ($best as $stem => [$id, $key]) {
                $rows[] = ['stem' => $stem, 'name' => self::name($stem), 's3_key' => $key, 'file_id' => $id];
                if (count($rows) === 1000) {
                    DB::table('shared_map_assets')->insertOrIgnore($rows);
                    $rows = [];
                }
            }
            if ($rows) DB::table('shared_map_assets')->insertOrIgnore($rows);
        });

        self::bumpCache();

        return count($best);
    }
}
