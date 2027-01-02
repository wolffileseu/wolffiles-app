<?php

namespace App\Support;

use App\Models\Category;
use App\Models\File;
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
            $query->whereNotNull('youtube_id');
        }

        return $query;
    }

    /** Ohne gewählte Sortierung: bei einer Suche die besten Treffer, sonst die neuesten Dateien. */
    public static function sort(Builder $query, mixed $sort, ?string $text = null): Builder
    {
        $text = trim((string) $text);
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
            default => $text === '' ? $query->orderByDesc('created_at') : self::best($query, $text),
        };

        return $query->orderByDesc('files.id');
    }

    private static function best(Builder $query, string $text): Builder
    {
        $t = self::escape(mb_strtolower($text));
        $u = self::escape(preg_replace('/\s+/u', '_', mb_strtolower($text))); // "mp beach" meint mp_beach
        $in = "'!'";

        return $query->orderByRaw(
            "CASE WHEN title LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} THEN 0
                  WHEN title LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} THEN 1
                  WHEN title LIKE ? ESCAPE {$in} OR map_name LIKE ? ESCAPE {$in} THEN 2
                  WHEN file_name LIKE ? ESCAPE {$in} OR original_author LIKE ? ESCAPE {$in} THEN 3 ELSE 4 END",
            [$t, $t, $u, "{$t}%", "{$u}%", "%{$t}%", "%{$u}%", "%{$u}%", "%{$t}%"]
        )->orderByDesc('download_count');
    }

    /** Spielarten mit Anzahl, häufigste zuerst. Ohne Kategorie über alle Dateien. */
    public static function typeCounts(?Category $category = null): array
    {
        $query = File::where('status', 'approved')->whereNotNull('map_type');
        if ($category) {
            $query->whereIn('category_id', $category->children()->pluck('id')->push($category->id));
        }
        $counts = $query->selectRaw('map_type, COUNT(*) AS n')->groupBy('map_type')->orderByDesc('n')->pluck('n', 'map_type')->all();

        return array_intersect_key($counts, File::MAP_TYPES);
    }

    private static function escape(string $s): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s);
    }
}
