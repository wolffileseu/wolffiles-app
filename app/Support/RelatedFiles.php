<?php

namespace App\Support;

use App\Models\Category;
use App\Models\File;
use App\Models\WikiArticle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Weiterführende Dateien und Wiki-Artikel. Gemerkt werden nur Nummern, jede Abfrage nutzt einen vorhandenen Index. */
class RelatedFiles
{
    private const LIMIT = 5;

    /** @return list<array{title: string, files: Collection<int, File>}> Gruppen mit Überschrift, keine Datei doppelt */
    public static function groups(File $file): array
    {
        $ids = Cache::remember("related-files:v1:{$file->id}", 6 * 3600, fn () => self::find($file));
        $all = array_merge(...array_values($ids));
        // Eine Abfrage über den Primärschlüssel; was inzwischen gelöscht oder gesperrt ist, fehlt
        $files = $all ? File::approved()->whereIn('id', $all)->with('screenshots')->get()->keyBy('id') : collect();

        $titles = [
            'series' => __('seo.same_series'),
            'author' => __('seo.more_by', ['author' => trim((string) $file->original_author)]),
            'similar' => $file->isMap() ? __('seo.similar_maps') : __('messages.related_files'),
        ];
        $groups = [];
        foreach ($ids as $key => $list) {
            $found = collect($list)->map(fn ($id) => $files->get($id))->filter()->values();
            if ($found->isNotEmpty()) {
                $groups[] = ['title' => $titles[$key], 'files' => $found];
            }
        }

        return $groups;
    }

    /** @return array<string, list<int>> */
    private static function find(File $file): array
    {
        $skip = [$file->id, ...($file->family_id ? [$file->family_id] : [])];
        $heads = function () use ($file, &$skip) {
            return File::familyHeads()->whereNotIn('id', $skip)
                ->when($file->family_id, fn ($q, $family) => $q->where(fn ($q2) => $q2->whereNull('family_id')->orWhere('family_id', '!=', $family)));
        };

        // Gleiche Reihe („Caen 2“, „Caen 4“): Anfang des Titels über den Index auf title, genau geprüft wird hier
        $base = self::base($file->title);
        $series = mb_strlen($base) < 4 ? [] : $heads()->where('title', 'like', addcslashes($base, '%_\\').'%')->limit(50)->get(['id', 'title'])
            ->filter(fn ($f) => self::base($f->title) === $base)->take(self::LIMIT)->pluck('id')->all();
        array_push($skip, ...$series);

        // Gleicher Autor: Index auf original_author
        $author = File::authorIsUnknown($file->original_author) ? [] : $heads()->where('original_author', $file->original_author)
            ->orderByDesc('download_count')->limit(self::LIMIT)->pluck('id')->all();
        array_push($skip, ...$author);

        // Gleiche Kategorie und Spielart: die Nachbarn nach Nummer, so zeigt jede Datei andere und jede wird verlinkt
        $near = fn (string $than, string $order) => $heads()->where('category_id', $file->category_id)
            ->when($file->map_type, fn ($q, $type) => $q->where('map_type', $type))
            ->where('id', $than, $file->id)->orderBy('id', $order)->limit(self::LIMIT)->pluck('id');
        $similar = $file->category_id ? $near('<', 'desc')->take(3)->concat($near('>', 'asc'))->take(self::LIMIT)->all() : [];

        return array_map(array_values(...), ['series' => $series, 'author' => $author, 'similar' => $similar]);
    }

    /** Titel ohne Nummer und Version am Ende: „Caen 4“ und „Caen v2.1 beta“ werden „caen“ */
    private static function base(string $title): string
    {
        $base = mb_strtolower(trim($title));
        do {
            $before = $base;
            $base = rtrim((string) preg_replace('/[\s_.-]*(\bv?\d+([._]\d+)*[a-z]?|\b(beta|alpha|final|fixed|sp|mp|te|ii|iii|iv))$/u', '', $base));
        } while ($base !== $before);

        return $base;
    }

    /** Die neuesten Maps, zehn Minuten gemerkt, für alle Seiten dieselbe Abfrage. */
    public static function newestMaps(): Collection
    {
        $ids = Cache::remember('newest-maps:v1', 600, fn () => File::familyHeads()->whereIn('category_id', Category::whereIn('slug', File::MAP_CATEGORIES)->pluck('id'))
            ->orderByDesc('published_at')->limit(6)->pluck('id')->all());

        return $ids ? File::approved()->whereIn('id', $ids)->orderByDesc('published_at')->get(['id', 'title', 'slug', 'version']) : collect();
    }

    /** Wiki-Artikel zu dieser Datei: gleiche Adresse wie Titel oder Map-Name (eindeutiger Index auf slug). */
    public static function article(File $file): ?WikiArticle
    {
        $slugs = array_values(array_unique(array_filter([Str::slug($file->title), Str::slug((string) $file->map_name)])));
        $id = $slugs ? Cache::remember('file-wiki:v1:'.md5(implode('|', $slugs)), 3600, fn () => WikiArticle::published()->main()
            ->where('is_redirect', false)->whereIn('slug', $slugs)->value('id') ?? 0) : 0;

        return $id ? WikiArticle::published()->forList()->find($id) : null;
    }

    /** Dateien zu einem Wiki-Artikel: gleicher Titel oder Map-Name, zwei Abfragen über je einen Index. */
    public static function forArticle(WikiArticle $article): Collection
    {
        $ids = Cache::remember("wiki-files:v1:{$article->id}:".md5($article->title), 3600, function () use ($article) {
            $by = fn (string $column, string $value) => File::familyHeads()->where($column, $value)->orderByDesc('download_count')->limit(self::LIMIT)->pluck('id');

            return $by('title', $article->title)->concat($by('map_name', str_replace('-', '_', $article->slug)))->unique()->take(self::LIMIT)->values()->all();
        });

        return $ids ? File::approved()->whereIn('id', $ids)->orderByDesc('download_count')->get(['id', 'title', 'slug', 'version']) : collect();
    }
}
