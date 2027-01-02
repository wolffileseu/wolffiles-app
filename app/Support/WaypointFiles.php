<?php

namespace App\Support;

use App\Models\File;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Nachschlageliste file_waypoints: welcher Upload enthält Wegpunkte (<map>.way) zu welcher Map. Quelle ist die Dateiliste des Archivs. */
class WaypointFiles
{
    /** @return array<string, list<string>> Map => Dateinamen, wie sie im Archiv heißen */
    public static function read(mixed $metadata): array
    {
        $names = [];
        foreach (is_array($metadata) ? $metadata['file_list'] ?? [] : [] as $entry) {
            $name = basename(str_replace('\\', '/', (string) ($entry['name'] ?? '')));
            if (preg_match('/\.(way|gm)$/i', $name)) {
                $names[strtolower($name)] = $name;
            }
        }
        $maps = [];
        foreach ($names as $lower => $name) {
            $map = substr($lower, 0, -4);
            if (str_ends_with($lower, '.way') && strlen($map) <= 100 && preg_match('/^[\x21-\x7e]+$/D', $map)) {
                $maps[$map] = array_values(array_intersect_key($names, array_flip(["{$map}.way", "{$map}.gm", "{$map}_goals.gm"])));
            }
        }

        return $maps;
    }

    public static function sync(File $file): void
    {
        $maps = self::read($file->extracted_metadata);
        DB::transaction(function () use ($file, $maps) {
            DB::table('file_waypoints')->where('file_id', $file->id)->delete();
            self::insert($file->id, $maps);
        });
    }

    /** Alles neu; eine Abfrage über alle Dateilisten. Gibt die Zahl der Uploads mit Wegpunkten zurück. */
    public static function rebuild(): int
    {
        $ids = DB::table('files')->where('extracted_metadata', 'like', '%.way%')->orderBy('id')->pluck('id');
        $before = DB::table('file_waypoints')->distinct()->pluck('file_id')->all();
        $seen = [];
        foreach ($ids as $id) { // einzeln: manche Dateilisten sind mehrere Megabyte groß
            $maps = self::read(json_decode((string) DB::table('files')->where('id', $id)->value('extracted_metadata'), true));
            DB::transaction(function () use ($id, $maps) {
                DB::table('file_waypoints')->where('file_id', $id)->delete();
                self::insert($id, $maps);
            });
            $maps && $seen[] = $id;
        }
        // Nur was schon vorher da war: inzwischen kann ein neuer Upload dazugekommen sein
        foreach (array_chunk(array_diff($before, $seen), 500) as $gone) {
            DB::table('file_waypoints')->whereIn('file_id', $gone)->delete();
        }

        return count($seen);
    }

    private static function insert(int $id, array $maps): void
    {
        foreach (array_chunk(array_keys($maps), 500) as $chunk) {
            DB::table('file_waypoints')->insert(array_map(fn ($map) => ['file_id' => $id, 'map' => (string) $map, 'entries' => json_encode($maps[$map], JSON_INVALID_UTF8_SUBSTITUTE)], $chunk));
        }
    }

    /** Freigegebene Uploads mit Wegpunkten zu einer Map, neueste zuerst. @return Collection<int, list<string>> file_id => Dateinamen */
    public static function forMap(string $map): Collection
    {
        return DB::table('file_waypoints as w')->join('files as f', 'f.id', '=', 'w.file_id')
            ->where('w.map', $map)->where('f.status', 'approved')->orderByDesc('f.updated_at')->limit(50)
            ->pluck('w.entries', 'w.file_id')->map(fn ($e) => json_decode($e, true) ?: []);
    }
}
