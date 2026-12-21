<?php

namespace App\Services;

use App\Models\File;
use App\Models\Reaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Dateien mit den meisten Reaktionen. Zeitraum: diese Woche; sind dort zu wenige,
 * dieser Monat, dann insgesamt (damit der Block nicht leer startet).
 */
class CommunityFavorites
{
    public const MIN = 4;

    /** @return array{period: string, files: Collection} period: week|month|all */
    public static function get(int $limit = 8): array
    {
        return Cache::remember("community-favorites:{$limit}", 300, function () use ($limit) {
            foreach (['week' => now()->subWeek(), 'month' => now()->subMonth(), 'all' => null] as $period => $since) {
                $files = self::query($since, $limit);
                if ($files->count() >= self::MIN || $period === 'all') {
                    return ['period' => $period, 'files' => $files];
                }
            }
        });
    }

    private static function query($since, int $limit): Collection
    {
        $rows = Reaction::query()
            ->where('reactable_type', File::class)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->selectRaw('reactable_id, reaction, COUNT(*) as c')
            ->groupBy('reactable_id', 'reaction')
            ->get();
        if ($rows->isEmpty()) return collect();

        $totals = $rows->groupBy('reactable_id')->map(fn ($g) => $g->sum('c'))->sortDesc();
        $files = File::where('status', 'approved')
            ->where('has_historical_symbols', false)
            ->whereIn('id', $totals->keys()->take($limit * 2))
            ->with(['screenshots', 'category'])
            ->get()->keyBy('id');

        return $totals->keys()
            ->filter(fn ($id) => $files->has($id))
            ->take($limit)
            ->map(function ($id) use ($files, $rows, $totals) {
                $file = $files[$id];
                $byType = $rows->where('reactable_id', $id)->sortByDesc('c');
                $file->setAttribute('fav_total', (int) $totals[$id]);
                $file->setAttribute('fav_top', $byType->take(3)->map(fn ($r) => Reaction::TYPES[$r->reaction] ?? '')->filter()->values()->all());

                return $file;
            })->values();
    }
}
