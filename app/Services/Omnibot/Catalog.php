<?php

namespace App\Services\Omnibot;

use App\Models\File;
use App\Services\Tracker\MapLinkService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Verbindet die Wegpunkt-Sammlung mit der Website: Dateiseiten, Bilder, Downloads, Spieler im Tracker, fehlende Maps. */
class Catalog
{
    public const SORTS = ['name', 'popular', 'players', 'newest', 'goals'];

    private const WANTED = 30;

    /** Diese Spielarten spielt man ohne Bots. */
    private const NO_BOTS = ['trickjump', 'race', 'sp', 'coop'];

    public function __construct(private Library $library) {}

    /**
     * Gefilterte, sortierte Liste. Jeder Eintrag ist der des Verzeichnisses, dazu site (id, slug, title, downloads) und players.
     *
     * @return list<array>
     */
    public function search(string $game, string $query = '', ?string $state = null, string $sort = 'name'): array
    {
        $site = $this->site($game);
        $words = array_filter(explode(' ', self::plain($query)), fn ($w) => $w !== '');
        $out = [];
        foreach ($this->library->index($game)['maps'] as $name => $map) {
            $name = (string) $name;
            $map['site'] = $site['files'][$name] ?? null;
            $map['players'] = $site['players'][$name] ?? 0;
            if ($state && $map['state'] !== $state) {
                continue;
            }
            $text = self::plain($name.' '.($map['site']['title'] ?? ''));
            foreach ($words as $word) {
                if (! str_contains($text, $word)) {
                    continue 2;
                }
            }
            $out[] = $map;
        }
        $key = match ($sort) {
            'popular' => fn ($m) => $m['site']['downloads'] ?? -1,
            'players' => fn ($m) => $m['players'],
            'newest' => fn ($m) => $m['date'] ?? '',
            'goals' => fn ($m) => $m['goals'] ?? 0,
            default => null,
        };
        // Das Verzeichnis ist schon nach Namen sortiert, usort lässt Gleiches in dieser Reihenfolge
        $key && usort($out, fn ($a, $b) => $key($b) <=> $key($a));

        return $out;
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/[\s_\-.]+/', ' ', mb_strtolower($text)));
    }

    /** Maps der Website ohne brauchbare Wegpunkte, die gefragtesten zuerst. @return list<array{name: string, title: string, slug: string, downloads: int, players: int, broken: bool}> */
    public function wanted(string $game): array
    {
        return $this->site($game)['wanted'];
    }

    /** Kleines Bild je Datei. @return array<int, string> */
    public static function thumbs(array $ids): array
    {
        return $ids ? \App\Models\FileScreenshot::whereIn('file_id', $ids)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')
            ->get(['file_id', 'path', 'thumbnail_path'])->filter(fn ($s) => $s->thumbnail_path || $s->path)->unique('file_id')->mapWithKeys(fn ($s) => [$s->file_id => $s->thumbnail_url])->all() : [];
    }

    /** @return array{files: array<string, array>, players: array<string, int>, wanted: list<array>} */
    private function site(string $game): array
    {
        return Cache::remember("omnibot:site:{$game}:".$this->library->index($game)['version'], 3600, fn () => $this->build($game));
    }

    private function build(string $game): array
    {
        $index = $this->library->index($game)['maps'];
        $categories = DB::table('categories')->whereIn('slug', array_diff(File::MAP_CATEGORIES, ['rtcw-maps-sp', 'et-quake-wars-maps']))->pluck('id')->flip();
        $rows = DB::table('files')->where('status', 'approved')->whereNotNull('map_name_clean')->where('map_name_clean', '!=', '')
            ->orderByDesc('download_count')->orderBy('id')
            ->get(['id', 'slug', 'title', 'game', 'category_id', 'map_type', 'map_name_clean', 'download_count']);
        $files = $candidates = [];
        foreach ($rows as $row) {
            $name = strtolower(trim($row->map_name_clean));
            if (Library::game($row->game) !== $game || MapLinkService::isStock($name)) {
                continue;
            }
            $entry = ['id' => (int) $row->id, 'slug' => $row->slug, 'title' => $row->title, 'downloads' => (int) $row->download_count];
            $files[$name] ??= $entry; // wie auf den Serverseiten: die meistgeladene Datei
            if (isset($categories[$row->category_id]) && ! in_array($row->map_type, self::NO_BOTS, true)) {
                $candidates[$name] ??= $entry;
            }
        }
        $players = $this->players();

        // In einem Upload liegen schon Wegpunkte: dann fehlt nur die Freigabe, nicht die Arbeit
        $inUploads = DB::table('file_waypoints as w')->join('files as f', 'f.id', '=', 'w.file_id')->where('f.status', 'approved')->distinct()->pluck('w.map')->flip();
        $wanted = [];
        foreach ($candidates as $name => $entry) {
            $state = $index[$name]['state'] ?? null;
            if (($state === null || $state === 'broken') && ! isset($inUploads[$name])) {
                $wanted[] = ['name' => (string) $name, 'players' => $players[$name] ?? 0, 'broken' => $state === 'broken'] + $entry;
            }
        }
        // Downloads und gleichzeitige Spieler zählen gleich viel, jeweils gemessen am höchsten Wert
        $most = fn (string $key) => max(1, ...array_column($wanted, $key), ...[1]);
        [$d, $p] = [$most('downloads'), $most('players')];
        usort($wanted, fn ($a, $b) => $b['downloads'] / $d + $b['players'] / $p <=> $a['downloads'] / $d + $a['players'] / $p ?: strcmp($a['name'], $b['name']));

        return [
            'files' => array_intersect_key($files, $index),
            'players' => array_intersect_key($players, $index),
            'wanted' => array_slice($wanted, 0, self::WANTED),
        ];
    }

    /** Meiste gleichzeitige Spieler je Map aus dem Tracker. */
    private function players(): array
    {
        try {
            $most = [];
            foreach (DB::table('tracker_map_peaks')->groupBy('map_name')->selectRaw('map_name, MAX(peak) AS peak')->pluck('peak', 'map_name') as $map => $n) {
                $map = strtolower((string) $map); // Oasis und oasis sind dieselbe Map
                $most[$map] = max($most[$map] ?? 0, (int) $n);
            }

            return $most;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Map-Namen aus einer eingefügten Liste: eine je Zeile, mit Komma getrennt, oder eine Rotation aus einer Server-Config.
     *
     * @return list<string>
     */
    public static function parseList(string $text, int $max = 300): array
    {
        $text = preg_replace('~//[^\n]*~', ' ', $text);
        // In einer Config zählt nur, was hinter „map“ steht, sonst kämen set, vstr und Ähnliches mit
        if (preg_match_all('/(?:^|[\s";])(?:map|devmap)\s+"?([^\s";]+)/im', $text, $m)) {
            $names = $m[1];
        } else {
            $names = preg_replace("/^'(.*)'$/", '$1', preg_split('/[\s,;"]+/', $text, -1, PREG_SPLIT_NO_EMPTY));
        }
        $names = array_map(fn ($n) => strtolower(preg_replace('/\.(bsp|pk3|way)$/i', '', basename($n))), $names);

        return array_slice(array_values(array_unique(array_filter($names, fn ($n) => preg_match('/^[a-z0-9_(\[][a-z0-9_\-.()\[\]+!&^~#@=%\']{0,79}$/D', $n)))), 0, $max);
    }
}
