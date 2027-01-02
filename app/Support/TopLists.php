<?php

namespace App\Support;

use App\Models\File;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Bestenlisten für Startseite und Statistik. Im Cache liegen nur Nummern und Zahlen (rund 10 Minuten alt, nach ruhigen
 * Zeiten bis zu 30); Dateien und Mitglieder werden frisch geladen, damit Gesperrtes und Gelöschtes sofort verschwindet.
 */
class TopLists
{
    public const SECONDS = [600, 1800];

    /** Mitglieder mit den meisten freigegebenen Dateien (approved_uploads_count). */
    public static function uploaders(int $limit = 10): Collection
    {
        $counts = Cache::flexible("top:uploaders:{$limit}", self::SECONDS, fn () => DB::table('files')
            ->join('users', 'users.id', '=', 'files.user_id')
            ->where('files.status', 'approved')->whereNull('users.deleted_at')
            ->groupBy('files.user_id')->selectRaw('files.user_id, COUNT(*) AS n')
            ->orderByDesc('n')->orderBy('files.user_id')->limit($limit)->pluck('n', 'user_id')->all());

        return User::whereIn('id', array_keys($counts))->orderBy('id')->get()
            ->each(fn (User $user) => $user->setAttribute('approved_uploads_count', (int) $counts[$user->id]))
            ->sortByDesc('approved_uploads_count')->values();
    }

    /** Freigegebene Dateien in der Reihenfolge von $query. */
    public static function files(string $name, Closure $query, array $with = []): Collection
    {
        $order = array_flip(Cache::flexible("top:files:{$name}", self::SECONDS, fn () => $query()->pluck('files.id')->all()));

        return File::approved()->with($with)->whereIn('id', array_keys($order))->get()
            ->sortBy(fn (File $file) => $order[$file->id])->values();
    }
}
