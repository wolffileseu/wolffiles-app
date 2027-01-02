<?php

namespace App\Support;

use App\Models\File;
use App\Models\FileVersionSuggestion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vermutet Versionen derselben Map: gleicher Name ohne Versionsangabe, gleiche Kategorie, gleiches Spiel.
 * Fasst nie selbst zusammen, das entscheidet immer ein Admin. Abgelehnte Paare kommen nicht wieder.
 */
class VersionSuggestions
{
    /** Die sichtbare Spitze der passenden Map; bei mehreren die zuletzt hochgeladene. */
    public static function find(?string $title, ?string $mapName, int $category, ?string $game, ?File $for = null): ?File
    {
        $keys = VersionName::keys($title, $mapName);
        if (! $keys) {
            return null;
        }
        $rows = self::rows($category);
        $own = $for ? $rows->where('family', $for->family_id ?? $for->id)->pluck('id')->push($for->id)->all() : [];
        $no = $own ? self::dismissed($own) : [];
        $match = $rows->reject(fn ($r) => in_array($r->id, $own, true))->groupBy('family')
            ->reject(fn (Collection $family) => array_intersect_key($no, $family->keyBy('id')->all()))
            ->filter(fn (Collection $family) => $family->contains(fn ($r) => self::sameGame($r->game, $game) && array_intersect($keys, VersionName::keys($r->title, $r->map_name))))
            ->sortByDesc(fn (Collection $family) => $family->max('id'))->keys()->first();

        return $match === null ? null : File::familyHeads()
            ->where(fn ($q) => $q->where('files.id', $match)->orWhere('files.family_id', $match))->first();
    }

    /** Vorschlag für eine neue Datei merken, wenn es noch keinen gibt. */
    public static function suggest(File $file): void
    {
        if ($file->family_id !== null || $file->versionSuggestions()->exists()) {
            return;
        }
        $other = self::find($file->title, $file->map_name, (int) $file->category_id, $file->game, $file);
        if ($other && $other->id < $file->id) {
            FileVersionSuggestion::firstOrCreate(['file_id' => $file->id, 'other_id' => $other->id]);
        }
    }

    /**
     * Der Hochlader sagt „neue Version von …“. Gilt nur für die Datei, die ihm das Formular angeboten hat.
     * Wirft nie: die Datei ist da schon gespeichert, ein Hinweis darf den Upload nicht abbrechen.
     */
    public static function fromUploader(File $file, int $other): void
    {
        rescue(function () use ($file, $other) {
            if (self::find($file->title, null, (int) $file->category_id, $file->game, $file)?->id === $other && $other < $file->id) {
                FileVersionSuggestion::updateOrCreate(['file_id' => $file->id, 'other_id' => $other], ['by_uploader' => true]);
            }
        });
    }

    /**
     * Sichtbare Dateien, die zusammengehören könnten, es aber noch nicht tun; zuletzt hochgeladene zuerst.
     * Ein Eintrag je Familie, darin ihre Datei-Nummern. Nie stehen zwei abgelehnte Dateien in einer Gruppe.
     *
     * @return list<list<list<int>>>
     */
    public static function groups(): array
    {
        $no = [];
        foreach (DB::table('file_version_suggestions')->whereNotNull('dismissed_at')->get(['file_id', 'other_id']) as $pair) {
            $no[$pair->file_id][$pair->other_id] = $no[$pair->other_id][$pair->file_id] = true;
        }

        $groups = $byKey = [];
        foreach (self::rows()->groupBy('family') as $family) {
            $node = ['ids' => $family->pluck('id')->all(), 'games' => $family->pluck('game')->filter()->unique()->all(), 'no' => []];
            foreach ($node['ids'] as $id) {
                $node['no'] += $no[$id] ?? [];
            }
            $keys = $family->flatMap(fn ($r) => array_map(fn ($k) => $r->category_id.'|'.$k, VersionName::keys($r->title, $r->map_name)))->unique()->all();

            $target = null;
            foreach ($keys as $key) {
                foreach ($byKey[$key] ?? [] as $i => $_) {
                    if ($target === null && self::fits($node, $groups[$i])) {
                        $target = $i;
                    }
                }
            }
            $target ??= count($groups);
            $groups[$target][] = $node;
            foreach ($keys as $key) {
                $byKey[$key][$target] = true;
            }
        }

        return collect($groups)->filter(fn ($g) => count($g) > 1)->map(fn ($g) => array_column($g, 'ids'))
            ->sortByDesc(fn ($g) => max(array_merge(...$g)))->values()->all();
    }

    /** Merkt sich „gehört nicht zusammen“ für alle Dateien aus verschiedenen Familien. */
    public static function dismiss(array $ids, ?int $user = null): int
    {
        $members = FileFamily::members(array_map('intval', $ids));
        $rows = [];
        foreach ($members as $a) {
            foreach ($members as $b) {
                if ($a->id > $b->id && ($a->family_id === null || $a->family_id !== $b->family_id)) {
                    $rows[] = ['file_id' => $a->id, 'other_id' => $b->id, 'dismissed_at' => now(), 'dismissed_by' => $user, 'created_at' => now(), 'updated_at' => now()];
                }
            }
        }
        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('file_version_suggestions')->upsert($chunk, ['file_id', 'other_id'], ['dismissed_at', 'dismissed_by', 'updated_at']);
            }
        });

        return count($rows);
    }

    /** Zusammenfassen mit dieser Datei als neuester. Wartet in ihrer Familie schon eine neuere auf Freigabe, bleibt die vorn. */
    public static function join(File $newest, array $ids): int
    {
        return FileFamily::join($newest->family_id ?? $newest->id, $ids);
    }

    private static function fits(array $node, array $group): bool
    {
        foreach ($group as $member) {
            if (array_intersect_key($node['no'], array_flip($member['ids'])) || ($node['games'] && $member['games'] && ! array_intersect($node['games'], $member['games']))) {
                return false;
            }
        }

        return true;
    }

    /** Ein leeres Spiel heißt „nicht erkannt“, die Kategorie gehört ohnehin zu einem Spiel. */
    private static function sameGame(?string $a, ?string $b): bool
    {
        return blank($a) || blank($b) || $a === $b;
    }

    /** @return array<int, true> mit diesen Dateien abgelehnt */
    private static function dismissed(array $ids): array
    {
        $pairs = DB::table('file_version_suggestions')->whereNotNull('dismissed_at')
            ->where(fn ($q) => $q->whereIn('file_id', $ids)->orWhereIn('other_id', $ids))->get(['file_id', 'other_id']);

        return array_fill_keys([...$pairs->pluck('file_id'), ...$pairs->pluck('other_id')], true);
    }

    /** Freigegebene Maps, schlank. */
    private static function rows(?int $category = null): Collection
    {
        return DB::table('files')->join('categories', 'categories.id', '=', 'files.category_id')
            ->whereIn('categories.slug', File::MAP_CATEGORIES)
            ->when($category, fn ($q) => $q->where('files.category_id', $category))
            ->where('files.status', 'approved')->whereNull('files.deleted_at')->orderBy('files.id')
            ->get(['files.id', 'files.category_id', 'files.title', 'files.map_name', 'files.game', DB::raw(File::FAMILY_KEY.' AS family')]);
    }
}
