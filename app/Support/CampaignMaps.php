<?php

namespace App\Support;

use App\Models\File;
use App\Services\Tracker\ColorCodeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/** Maps für das Kampagnen-Werkzeug: suchen, nach Namen finden und sagen, in welcher pk3 sie wirklich stecken. */
class CampaignMaps
{
    public const LIMIT = 24;

    public const MAX_NAMES = 60;

    /** Spiel im Werkzeug => files.game */
    public const GAMES = ['et' => 'ET', 'rtcw' => 'RtCW'];

    /**
     * Maps, die zum Spiel gehören, mit den Spielmodi, in denen sie laufen (type in ihrer .arena).
     * ET: pak0.pk3 von 2.60b. RtCW: 1.0 und die Maps der offiziellen Updates (mp_pakmaps*.pk3).
     */
    public const STOCK = [
        'et' => [
            'oasis' => ['Siwa Oasis', [2, 3, 4, 5]], 'battery' => ['Seawall Battery', [2, 3, 4, 5]], 'goldrush' => ['Gold Rush', [2, 3, 4, 5]],
            'radar' => ['Würzburg Radar', [2, 3, 4, 5]], 'railgun' => ['Rail Gun', [2, 3, 4, 5]], 'fueldump' => ['Fuel Dump', [2, 3, 4, 5]],
        ],
        'rtcw' => [
            'mp_beach' => ['Beach Invasion', [5, 6]], 'mp_village' => ['Village', [5, 6, 7]], 'mp_base' => ['Communique', [5, 6, 7]],
            'mp_assault' => ['Assault', [5, 6, 7]], 'mp_sub' => ['Das Boot', [5, 6, 7]], 'mp_castle' => ['Castle', [5, 6]],
            'mp_depot' => ['Depot', [5, 7]], 'mp_destruction' => ['Destruction', [7]], 'mp_trenchtoast' => ['Trench Toast', [7]],
            'mp_ice' => ['Ice', [5, 6, 7]], 'mp_dam' => ['Dam', [5, 6, 7]], 'mp_keep' => ['Keep', [5, 6]],
            'mp_chateau' => ['Chateau', [5, 6]], 'mp_tram' => ['Tram', [5, 6]], 'mp_rocket' => ['Rocket', [5, 6]],
        ],
    ];

    private const COLUMNS = ['id', 'title', 'slug', 'version', 'map_name', 'file_name', 'file_extension', 'file_size', 'game', 'map_type', 'family_id', 'released', 'download_count', 'objectives', 'extracted_metadata'];

    /** Sichtbare Dateien mit einer Map für den Mehrspieler. */
    public static function query(?string $game = null): Builder
    {
        return File::query()->where('files.status', 'approved')->whereNotNull('files.map_name')->where('files.map_name', '!=', '')
            ->whereHas('category', fn ($q) => $q->whereIn('slug', array_diff(File::MAP_CATEGORIES, ['rtcw-maps-sp', 'et-quake-wars-maps'])))
            ->whereIn('files.game', $game ? [self::GAMES[$game]] : array_values(self::GAMES));
    }

    /**
     * Treffer als Karten: je Map eine, mit allen Versionen zur Auswahl. Ohne Text die beliebtesten.
     *
     * @return array{maps: list<array>, more: bool}
     */
    public static function search(string $game, string $text = '', ?string $type = null): array
    {
        $base = fn () => self::query($game)->when($type, fn ($q) => $q->where('files.map_type', $type));
        $find = function () use ($base, $text): array {
            $ids = FileSearch::families(FileSearch::text($base(), $text), $text === '' ? 'downloads' : null, $text)
                ->setEagerLoads([])->select('files.id')->limit(self::LIMIT + 1)->pluck('id')->all();
            // Maps, die nur als zweite in einem Paket stecken, kennt allein die Dateiliste
            if (count($ids) < self::LIMIT && mb_strlen($text) > 2) {
                $part = self::mapName($text);
                $inside = array_keys(array_filter(self::inside(), fn ($maps) => array_filter($maps, fn ($m) => str_contains($m, $part))));
                $ids = array_values(array_unique([...$ids, ...$base()->whereIn('files.id', array_slice($inside, 0, 200))->orderByDesc('files.download_count')->limit(self::LIMIT)->pluck('files.id')->all()]));
            }

            return $ids;
        };
        $ids = $text === '' ? Cache::remember("campaign_maps:{$game}:{$type}", 3600, $find) : $find();

        return ['maps' => self::cards(array_slice($ids, 0, self::LIMIT), $text), 'more' => count($ids) > self::LIMIT];
    }

    /**
     * Genaue Namen, etwa aus einer importierten Kampagne: [kleingeschriebener Name => Karte].
     *
     * @param  list<string>  $names
     */
    public static function byName(string $game, array $names): array
    {
        $names = array_slice(array_values(array_unique(array_map(strtolower(...), $names))), 0, self::MAX_NAMES);
        $found = [];
        $take = function (Builder $query) use (&$found, &$names, $game) {
            $files = $query->orderByRaw('CASE WHEN files.game = ? THEN 0 ELSE 1 END', [self::GAMES[$game]])
                ->orderByDesc('files.download_count')->limit(300)->pluck('files.family_id', 'files.id');
            $cards = self::cards($files->keys()->all(), null, $files->all());
            foreach ($names as $i => $name) {
                foreach ($cards as $card) {
                    foreach ($card['options'] as $n => $option) {
                        if (strtolower($option['map']) === $name) {
                            $found[$name] = ['pick' => $n] + $card;
                            unset($names[$i]);

                            continue 3;
                        }
                    }
                }
            }
        };
        if ($names) {
            $take(self::query()->whereIn('files.map_name', [...$names, ...array_map(fn ($n) => "maps\\{$n}", $names), ...array_map(fn ($n) => "maps/{$n}", $names)]));
        }
        if ($names) {
            $take(self::query()->whereIn('files.id', array_keys(array_filter(self::inside(), fn ($maps) => array_intersect($maps, $names)))));
        }

        return $found;
    }

    /**
     * Pakete mit mehreren Maps: [Datei => Mapnamen]. Der Weg über alle Dateilisten dauert, deshalb nur alle paar Stunden.
     *
     * @return array<int, list<string>>
     */
    private static function inside(): array
    {
        return Cache::remember('campaign_maps:inside', 21600, function () {
            $maps = [];
            foreach (self::query()->where('files.extracted_metadata', 'like', '%.bsp"%.bsp"%')->select(array_map(fn ($c) => "files.{$c}", self::COLUMNS))->lazyById(50, 'files.id', 'id') as $file) {
                $maps[$file->id] = array_map(fn ($m) => strtolower((string) $m), array_keys(self::maps($file)));
            }

            return array_filter($maps, fn ($m) => count($m) > 1);
        });
    }

    /** „MP Beach“ meint mp_beach. */
    private static function mapName(?string $text): string
    {
        return strtolower(preg_replace('/\s+/', '_', trim((string) $text)));
    }

    /**
     * @param  list<int>  $ids  Reihenfolge der Karten
     * @param  ?array<int, ?int>  $families  Datei => Familie, wenn die Nummern nicht schon die neuesten Versionen sind
     */
    private static function cards(array $ids, ?string $text, ?array $families = null): array
    {
        if (! $ids) {
            return [];
        }
        $families ??= File::query()->whereIn('id', $ids)->pluck('family_id', 'id')->all();
        $files = self::query()->with('screenshots')
            ->where(fn ($q) => $q->whereIn('files.id', $ids)->orWhereIn('files.family_id', array_values(array_filter(array_unique($families)))))
            ->orderByRaw(File::versionOrder())->get(self::COLUMNS)->groupBy(fn (File $f) => $f->family_id ?? "f{$f->id}");

        $cards = [];
        foreach ($ids as $id) {
            $key = ($families[$id] ?? null) ?: "f{$id}";
            if (! isset($cards[$key]) && ($versions = $files[$key] ?? null)) {
                $cards[$key] = self::card($versions->all(), $text);
            }
        }

        return array_values(array_filter($cards));
    }

    /** @param  list<File>  $versions  neueste zuerst */
    private static function card(array $versions, ?string $text): ?array
    {
        $head = $versions[0];
        $options = [];
        foreach ($versions as $file) {
            $arenas = self::arenas($file);
            foreach (self::maps($file) as $map => $pk3) {
                $options[] = ['map' => (string) $map, 'pk3' => $pk3, 'id' => $file->id, 'slug' => $file->slug, 'v' => $file->version ?: null, 'size' => (int) $file->file_size,
                    'arena' => $arenas ? in_array(strtolower((string) $map), $arenas, true) : null];
            }
        }
        $goals = collect($versions)->map(fn (File $f) => $f->objectivesFor(app()->getLocale()))->first(fn ($g) => $g !== null);

        return $options ? [
            'id' => $head->id,
            'title' => ColorCodeService::toClean((string) $head->title),
            'game' => array_search($head->game, self::GAMES, true) ?: 'et',
            'type' => isset(File::MAP_TYPES[$head->map_type]) ? $head->map_type : null,
            'thumb' => collect($versions)->map(fn (File $f) => $f->thumbnail_url)->first(fn ($u) => $u !== null),
            'goals' => $goals ? array_map(fn ($side) => array_map(fn ($g) => mb_strimwidth($g, 0, 160, '…'), array_slice($side, 0, 6)), $goals) : null,
            'options' => array_slice($options, 0, 120),
            'pick' => self::pick($options, $text),
        ] : null;
    }

    /** Welche Version oder Map zum Suchtext passt: genau vor Anfang vor „kommt vor“, sonst die neueste. */
    private static function pick(array $options, ?string $text): int
    {
        $text = self::mapName($text);
        $tests = $text === '' ? [] : [fn ($m) => $m === $text, fn ($m) => str_starts_with($m, $text), fn ($m) => str_contains($m, $text)];
        foreach ($tests as $test) {
            foreach (array_slice($options, 0, 120) as $i => $option) {
                if ($test(strtolower($option['map']))) {
                    return $i;
                }
            }
        }

        return 0;
    }

    /**
     * Maps einer Datei und ihre pk3, nur aus dem, was wirklich in der Datei steht: [Mapname => pk3 oder null].
     * null heißt unbekannt; geraten wird nicht.
     *
     * @return array<string, ?string>
     */
    public static function maps(File $file): array
    {
        $meta = is_array($file->extracted_metadata) ? $file->extracted_metadata : [];
        $own = strtolower((string) $file->file_extension) === 'pk3' || str_ends_with(strtolower((string) $file->file_name), '.pk3');
        // So heißt die Datei beim Herunterladen (siehe FileController::download)
        $ownName = $own ? preg_replace('/[^\w.\-]/', '_', $file->file_name ?: "{$file->slug}.pk3") : null;

        $maps = [];
        $add = function (string $map, ?string $pk3) use (&$maps) {
            if ($map !== '' && mb_check_encoding($map, 'UTF-8') && ! isset(array_change_key_case($maps)[strtolower($map)])) {
                $maps[$map] = $pk3;
            }
        };
        foreach ($own ? [$ownName => $meta['file_list'] ?? []] : ($meta['pk3_contents'] ?? []) as $pk3 => $list) {
            foreach (is_array($list) ? $list : [] as $entry) {
                $name = is_array($entry) ? ($entry['name'] ?? '') : $entry;
                if (is_string($name) && preg_match('~^/?maps[/\\\\]([^/\\\\]+)\.bsp$~i', $name, $m)) {
                    $add($m[1], self::base((string) $pk3));
                }
            }
        }
        $inside = array_values(array_filter((array) ($meta['contained_pk3s'] ?? []), is_string(...)));
        $main = preg_replace('/\.bsp$/i', '', self::base(ColorCodeService::toClean((string) $file->map_name)));
        $add($main, $own ? $ownName : (count($inside) === 1 ? self::base($inside[0]) : null));

        // Die Haupt-Map zuerst
        uksort($maps, fn ($a, $b) => (strcasecmp((string) $b, $main) === 0) <=> (strcasecmp((string) $a, $main) === 0));

        return $maps;
    }

    /**
     * Echte Mapnamen einer Datei für eine Server-Config: aus der Dateiliste, ohne Liste der beim Einlesen gefundene Name.
     * Namen mit Leerzeichen, Anführungszeichen oder Semikolon fallen weg, der Server würde dahinter Befehle lesen.
     *
     * @return list<string>
     */
    public static function bspNames(File $file): array
    {
        $listed = self::maps((clone $file)->forceFill(['map_name' => null]));

        return array_values(preg_grep('/^[\w\-.\[\]()!+#~=&]{2,54}$/D', array_map(strval(...), array_keys($listed ?: self::maps($file)))));
    }

    /** Maps mit einer scripts/<map>.arena, kleingeschrieben; null ohne Dateiliste, in der wenigstens die Map steht. */
    private static function arenas(File $file): ?array
    {
        $meta = is_array($file->extracted_metadata) ? $file->extracted_metadata : [];
        $found = [];
        foreach ([$meta['file_list'] ?? [], ...array_values((array) ($meta['pk3_contents'] ?? []))] as $list) {
            foreach (is_array($list) ? $list : [] as $entry) {
                $name = is_array($entry) ? ($entry['name'] ?? '') : $entry;
                if (is_string($name) && preg_match('~^/?(?:scripts[/\\\\]([^/\\\\]+)\.arena|maps[/\\\\][^/\\\\]+\.bsp)$~i', $name, $m)) {
                    $found[] = strtolower($m[1] ?? '');
                }
            }
        }

        return $found ?: null;
    }

    private static function base(string $path): string
    {
        return trim(preg_replace('~^.*[/\\\\]~s', '', $path));
    }
}
