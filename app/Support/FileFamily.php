<?php

namespace App\Support;

use App\Models\File;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Versionen derselben Map: eigene Dateien mit gemeinsamer family_id (= Nummer der neuesten).
 * Ohne Model-Ereignisse und ohne updated_at: an der Datei selbst ändert sich nichts.
 */
class FileFamily
{
    /** Fasst Dateien zusammen, bestehende Familien gehen mit auf. Gibt die Zahl der Versionen zurück, 0 = nichts getan. */
    public static function join(int $newest, array $ids = []): int
    {
        return DB::transaction(function () use ($newest, $ids) {
            $members = self::members([$newest, ...$ids])->pluck('id');
            if ($members->count() < 2 || ! $members->contains($newest)) {
                return 0;
            }
            DB::table('files')->whereIn('id', $members)->update(['family_id' => $newest]);
            // Offene Vorschläge zwischen ihnen sind damit erledigt
            DB::table('file_version_suggestions')->whereNull('dismissed_at')->whereIn('file_id', $members)->whereIn('other_id', $members)->delete();

            return $members->count();
        });
    }

    /** Die Dateien selbst und alle, die schon mit ihnen zusammengehören (id, family_id). */
    public static function members(array $ids): Collection
    {
        $families = DB::table('files')->whereIn('id', $ids)->whereNotNull('family_id')->distinct()->pluck('family_id');

        return DB::table('files')->whereIn('id', $ids)->orWhereIn('family_id', $families)->orderBy('id')->get(['id', 'family_id']);
    }

    public static function leave(int $id): void
    {
        DB::transaction(function () use ($id) {
            $family = DB::table('files')->where('id', $id)->value('family_id');
            if ($family) {
                DB::table('files')->where('id', $id)->update(['family_id' => null]);
                self::repair((int) $family);
            }
        });
    }

    /** Nach dem Weggang einer Datei: neue Spitze bestimmen; eine einzelne Datei ist keine Familie mehr. */
    public static function repair(int $family): void
    {
        $members = DB::table('files')->where('family_id', $family)
            ->orderByRaw("CASE WHEN status = 'approved' AND deleted_at IS NULL THEN 0 ELSE 1 END")
            ->orderByRaw(File::versionOrder())->pluck('id');

        if ($members->count() === 1) {
            DB::table('files')->where('family_id', $family)->update(['family_id' => null]);
        } elseif ($members->isNotEmpty() && ! $members->contains($family)) {
            DB::table('files')->where('family_id', $family)->update(['family_id' => $members->first()]);
        }
    }
}
