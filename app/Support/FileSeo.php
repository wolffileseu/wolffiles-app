<?php

namespace App\Support;

use App\Models\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Titel und Beschreibung einer Datei für Suchmaschinen und geteilte Links, nur aus Angaben, die es wirklich gibt. */
class FileSeo
{
    /** Spiel => [voller Name, kurzer Name für lange Titel]; alles andere heißt, wie es in der Datenbank steht. */
    private const GAMES = [
        'et' => ['Wolfenstein: Enemy Territory', 'Enemy Territory'],
        'rtcw' => ['Return to Castle Wolfenstein', 'RtCW'],
        'et quake wars' => ['Enemy Territory: Quake Wars', 'ETQW'],
        'etqw' => ['Enemy Territory: Quake Wars', 'ETQW'],
    ];

    /** Art der Datei nach dem Slug der Kategorie, der erste Treffer zählt. Namen stehen in seo.kind_* */
    private const KINDS = [
        'map-script' => 'script', 'map-modification' => 'mod', 'maps-sp' => 'sp_map', 'mod' => 'mod', 'maps' => 'map', 'bots' => 'bots', 'lua' => 'lua',
        'winamp' => 'file', 'skin' => 'skins', 'sound' => 'sounds', 'music' => 'music', 'tool' => 'tool', 'sdk' => 'tool', 'prefab' => 'prefab',
        'patch' => 'patch', 'movie' => 'movie', 'full-version' => 'full', 'hud' => 'hud', 'server' => 'server',
    ];

    private const MAX_TITLE = 65;

    private const MAX_TEXT = 158;

    /** Kürzer als das sagt eine Beschreibung nichts aus („Viel Spaß“), dann hilft die Zusammenfassung. */
    private const MIN_TEXT = 60;

    public static function kind(File $file): string
    {
        $slug = (string) $file->category?->slug;
        foreach (self::KINDS as $part => $kind) {
            if (str_contains($slug, $part)) {
                return $kind;
            }
        }

        return 'file';
    }

    public static function game(?string $game, bool $short = false, string $category = ''): string
    {
        $key = mb_strtolower(trim((string) $game));
        if ($key === 'movies') {
            $key = str_contains($category, 'castle') ? 'rtcw' : (str_contains($category, 'enemy-territory') ? 'et' : '');
        }

        return self::GAMES[$key][$short ? 1 : 0] ?? ($key === '' || $key === 'movies' ? 'Wolfenstein' : trim((string) $game));
    }

    /** Name der Datei; heißen mehrere gleich, mit dem, was sie unterscheidet: „Oasis v2“, „Oasis (Autor)“. */
    public static function name(File $file): string
    {
        $title = trim((string) $file->title);
        $label = self::labels()[$file->id] ?? null;

        return $label === null ? $title : $title.' '.$label;
    }

    /**
     * Zusätze für Dateien, deren Titel mehrfach vorkommt: [Nummer => Zusatz].
     * Zwei Abfragen über den Index auf title, höchstens einmal je Stunde.
     */
    private static function labels(): array
    {
        return Cache::remember('seo:title-labels:v1', 3600, function () {
            $titles = File::approved()->groupBy('title')->havingRaw('COUNT(*) > 1')->toBase()->pluck('title');
            $labels = [];
            foreach ($titles->chunk(500) as $chunk) {
                $files = File::approved()->whereIn('title', $chunk)->toBase()->get(['id', 'title', 'version', 'original_author', 'map_name', 'released', 'file_name']);
                foreach ($files->groupBy(fn ($f) => mb_strtolower(trim($f->title))) as $title => $group) {
                    foreach ($group as $file) {
                        $labels[$file->id] = self::label($file, $group, (string) $title);
                    }
                }
            }

            return $labels;
        });
    }

    private static function label(object $file, iterable $group, string $title): string
    {
        foreach (['version', 'original_author', 'map_name', 'released', 'file_name'] as $field) {
            $value = trim((string) $file->$field);
            $same = collect($group)->filter(fn ($f) => mb_strtolower(trim((string) $f->$field)) === mb_strtolower($value))->count();
            if ($value === '' || $same > 1 || mb_strtolower($value) === $title || ($field === 'original_author' && File::authorIsUnknown($value))) {
                continue;
            }
            if ($field === 'version') {
                return preg_match('/^\d/', $value) ? "v{$value}" : $value;
            }

            return '('.Str::limit($field === 'released' ? (File::formatReleased($value) ?? $value) : $value, 40).')';
        }

        return "#{$file->id}";
    }

    public static function title(File $file): string
    {
        $build = fn (bool $short) => __('seo.file_title', [
            'name' => self::name($file),
            'game' => self::game($file->game, $short, (string) $file->category?->slug),
            'kind' => __('seo.kind_'.self::kind($file)),
        ]);
        $title = $build(false);

        return mb_strlen($title) <= self::MAX_TITLE ? $title : $build(true);
    }

    /** Die eigene Beschreibung als reiner Text; null, wenn es keine gibt oder sie zu wenig sagt. */
    public static function ownText(File $file): ?string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) ($file->description ?? ''))), ENT_QUOTES, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_strlen($text) >= self::MIN_TEXT ? $text : null;
    }

    /** Beschreibung für Suchmaschinen: der eigene Text, sonst die Zusammenfassung, rund 150 Zeichen. */
    public static function description(File $file): string
    {
        if ($own = self::ownText($file)) {
            // Derselbe Text steht oft bei mehreren Versionen: mit dem Namen davor bleibt er eindeutig
            $name = self::name($file);

            return Str::limit(! str_contains($own, $name) ? "{$name}: {$own}" : $own, self::MAX_TEXT, '…', true);
        }
        $text = '';
        foreach (self::sentences($file) as $sentence) {
            $next = trim("{$text} {$sentence}");
            if ($text === '' || mb_strlen($next) <= self::MAX_TEXT) {
                $text = $next;
            }
        }

        return Str::limit($text, self::MAX_TEXT, '…', true);
    }

    /** Alles, was über die Datei bekannt ist, für die Dateiseite. */
    public static function summary(File $file): string
    {
        return implode(' ', self::sentences($file));
    }

    /** @return list<string> Wichtigstes zuerst; was nicht bekannt ist, fehlt. */
    private static function sentences(File $file): array
    {
        $locale = app()->getLocale();
        $kind = __('seo.kind_'.self::kind($file));
        // „map for …“ im Satz klein, außer im Deutschen und bei Namen und Abkürzungen (Lua, HUD)
        if ($locale !== 'de' && ! preg_match('/^(\p{Lu}{2}|Lua)/u', $kind)) {
            $kind = mb_strtolower($kind);
        }
        $known = ! File::authorIsUnknown($file->original_author);
        $sum = self::kind($file) === 'movie' ? 'seo.sum_movie' : 'seo.sum'; // „Film aus …“, sonst „Map für …“
        $out = [__($known ? $sum.'_by' : $sum, array_filter([
            'name' => self::name($file), 'kind' => $kind, 'game' => self::game($file->game, false, (string) $file->category?->slug),
            'author' => $known ? trim((string) $file->original_author) : null,
        ]))];

        if (isset(File::MAP_TYPES[$file->map_type])) {
            $out[] = __('seo.sum_type', ['type' => __('messages.map_type_'.$file->map_type)]);
        }
        $goals = $file->objectivesFor($locale) ?? [];
        foreach (['allies', 'goals', 'axis'] as $side) {
            if (isset($goals[$side])) {
                $goal = rtrim(Str::limit(File::splitObjective($goals[$side][0], $locale)[1], 90, '…', true), '. ');
                $out[] = ($side === 'goals' ? __('messages.objectives') : __("messages.objectives_{$side}")).": {$goal}.";
                break;
            }
        }
        if (filled($file->map_name) && ! str_contains(Str::slug($file->title), Str::slug($file->map_name))) {
            $out[] = __('seo.sum_map', ['map' => $file->map_name]);
        }
        if ($released = File::formatReleased($file->released)) {
            $out[] = __('seo.sum_released', ['date' => $file->released_approx ? __('messages.released_approx', ['date' => $released]) : $released]);
        }
        $shots = $file->screenshots->count();
        $languages = count(array_filter((array) $file->objectives, File::cleanObjectives(...)));
        $details = array_filter([
            $file->file_size ? $file->file_size_formatted : null,
            $shots ? trans_choice('seo.shots', $shots, ['count' => $shots]) : null,
            File::youtubeIdFrom($file->youtube_id) || $file->isPlayableVideo() ? __('seo.video') : null,
            $languages > 1 ? __('seo.goal_languages', ['count' => $languages]) : null,
        ]);
        if ($details) {
            $out[] = __('seo.sum_download', ['details' => implode(', ', $details)]);
        }

        return $out;
    }

    /**
     * Sprachen, in denen die Dateiseite wirklich anders zu lesen ist. Englisch ist immer die Hauptfassung (Adresse ohne ?lang=).
     * Eine weitere Sprache zählt nur, wenn die Spielziele in ihr vorliegen: Titel und Beschreibung der Datei gibt es nur
     * einmal, und übersetzte Knöpfe oder die Zusammenfassung aus Bausteinen allein sind keine eigene Fassung. Alle anderen
     * Sprachen verweisen mit canonical auf die Hauptfassung.
     *
     * @return list<string>
     */
    public static function locales(File $file): array
    {
        $texts = array_keys(array_filter((array) $file->objectives, File::cleanObjectives(...)));

        return array_values(array_unique(['en', ...array_intersect(Locales::site(), $texts)]));
    }
}
