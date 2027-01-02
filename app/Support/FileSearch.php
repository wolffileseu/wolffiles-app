<?php

namespace App\Support;

use App\Models\Category;
use App\Models\File;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Eine Suche für alle Dateilisten: jedes Wort muss passen, egal in welchem Feld, und die besten Treffer stehen oben. */
class FileSearch
{
    private const FIELDS = ['title', 'map_name', 'file_name', 'original_author', 'description'];

    /** @return list<string> */
    public static function words(string $text): array
    {
        $words = preg_split('/[\s,;]+/u', mb_strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, 8);
    }

    public static function text(Builder $query, ?string $text): Builder
    {
        foreach (self::words((string) $text) as $word) {
            $like = '%'.self::escape($word).'%';
            $query->where(function ($q) use ($like) {
                foreach (self::FIELDS as $field) {
                    $q->orWhereRaw("files.{$field} LIKE ? ESCAPE '!'", [$like]);
                }
                $q->orWhereHas('tags', fn ($t) => $t->whereRaw("tags.name LIKE ? ESCAPE '!'", [$like]));
            });
        }

        return $query;
    }

    public static function filters(Builder $query, Request $request): Builder
    {
        $type = $request->input('type');
        if (is_string($type) && isset(File::MAP_TYPES[$type])) {
            $query->where('map_type', $type);
        }
        $year = $request->input('year');
        if (is_string($year) && preg_match('/^\d{4}$/D', $year)) {
            $query->where('released', 'like', $year.'%');
        }
        if ($request->boolean('video')) {
            $query->withVideo();
        }

        return $query;
    }

    /**
     * Macht aus Treffern die Liste: je Map eine Karte, immer die neueste Version, auch wenn nur eine ältere passt.
     * Ohne gewählte Sortierung: bei einer Suche die besten Treffer, sonst die neuesten Dateien.
     */
    public static function families(Builder $hits, mixed $sort = null, ?string $text = null): Builder
    {
        $text = trim((string) $text);
        [$rank, $values] = $text === '' ? ['0', []] : self::rank($text);
        $hits = $hits->toBase()->reorder()
            ->selectRaw(File::headIdSql().' AS head_id')
            ->selectRaw("MIN({$rank}) AS family_rank", $values)
            ->groupBy('head_id');

        // Über die Nummer verbinden (Primärschlüssel): ein Vergleich über family_key liest je Treffer alle Dateien.
        $query = File::query()->select('files.*')->where('files.status', 'approved')
            ->joinSub($hits, 'hits', 'hits.head_id', '=', 'files.id');

        $query = match ($sort) {
            'newest' => $query->orderByDesc('created_at'),
            'oldest' => $query->orderBy('created_at'),
            'downloads' => $query->orderByDesc('download_count'),
            'rating' => $query->orderByDesc('average_rating')->orderByDesc('rating_count'),
            'name_asc' => $query->orderBy('title'),
            'name_desc' => $query->orderByDesc('title'),
            'size_desc' => $query->orderByDesc('file_size'),
            'size_asc' => $query->orderBy('file_size'),
            'released_desc' => $query->orderByRaw('released IS NULL')->orderByDesc('released'),
            'released_asc' => $query->orderByRaw('released IS NULL')->orderBy('released'),
            default => $text === '' ? $query->orderByDesc('created_at') : $query->orderBy('hits.family_rank')->orderByDesc('download_count'),
        };

        return $query->orderByDesc('files.id');
    }

    /**
     * Eine Seite der Liste: erst nur die Nummern sortieren, dann die Dateien dazu laden.
     * Ganze Zeilen (Readme, Metadaten) zu sortieren dauert ein Vielfaches.
     */
    public static function page(Builder $query, int $perPage): LengthAwarePaginator
    {
        $page = (clone $query)->setEagerLoads([])->select('files.id')->paginate($perPage)->withQueryString();
        $order = $page->getCollection()->pluck('id')->flip();
        $files = File::query()->setEagerLoads($query->getEagerLoads())->where('status', 'approved')
            ->whereIn('id', $order->keys())->get()->sortBy(fn (File $file) => $order[$file->id])->values();

        return $page->setCollection($files);
    }

    /** Wie gut eine Datei passt (0 = genau), als SQL mit Werten. */
    private static function rank(string $text): array
    {
        $t = self::escape(mb_strtolower($text));
        $u = self::escape(preg_replace('/\s+/u', '_', mb_strtolower($text))); // "mp beach" meint mp_beach
        $in = "'!'";

        return [
            "CASE WHEN slug = ? OR title LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} THEN 0
                  WHEN title LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} THEN 1
                  WHEN title LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} THEN 2
                  WHEN file_name LIKE ? ESCAPE {$in} OR original_author LIKE ? ESCAPE {$in} THEN 3 ELSE 4 END",
            [mb_strtolower($text), $t, $t, $u, "{$t}%", "{$u}%", "%{$t}%", "%{$u}%", "%{$u}%", "%{$t}%"],
        ];
    }

    /** Spielarten mit Anzahl (Versionen zählen einmal), häufigste zuerst. Ohne Kategorie über alle Dateien. */
    public static function typeCounts(?Category $category = null): array
    {
        $query = File::where('status', 'approved')->whereNotNull('map_type');
        if ($category) {
            $query->whereIn('category_id', $category->children()->pluck('id')->push($category->id));
        }
        $counts = $query->selectRaw('map_type, COUNT(DISTINCT '.File::FAMILY_KEY.') AS n')->groupBy('map_type')->orderByDesc('n')->pluck('n', 'map_type')->all();

        return array_intersect_key($counts, File::MAP_TYPES);
    }

    /** Für LIKE … ESCAPE '!' */
    public static function escape(string $s): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
    }
}
