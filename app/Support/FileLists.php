<?php

namespace App\Support;

use App\Models\File;
use App\Models\FileList;
use App\Models\FileListItem;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Alles, was eine Liste verändert oder aus ihr etwas macht. Jede Änderung sperrt die Liste, damit Doppelklicks nichts doppelt anlegen. */
class FileLists
{
    /** Ohne die großen Felder (Readme, Dateiliste): eine Liste kann 500 Dateien haben. */
    private const COLUMNS = ['id', 'title', 'slug', 'version', 'map_name', 'original_author', 'game', 'map_type', 'category_id', 'family_id', 'status', 'deleted_at', 'file_size', 'download_count', 'has_historical_symbols'];

    public const SORTS = ['own', 'title', 'added', 'downloads', 'type'];

    /** So viele Maps nimmt das Kampagnen-Werkzeug (LIMITS.total in campaign-tool.js). */
    public const CAMPAIGN_MAPS = 200;

    public static function create(User $user, array $data, ?int $fileId = null): FileList
    {
        return DB::transaction(function () use ($user, $data, $fileId) {
            self::room($user);
            if ($user->fileLists()->where('name', $data['name'])->exists()) {
                self::fail('name', __('lists.name_taken'));
            }
            $list = $user->fileLists()->create($data);
            if ($fileId) {
                self::add($list, $fileId);
            }

            return $list;
        }, 3);
    }

    /** Sperrt das Konto und prüft, ob noch eine Liste dazu passt. */
    private static function room(User $user): void
    {
        User::query()->whereKey($user->id)->lockForUpdate()->value('id');
        if ($user->fileLists()->count() >= FileList::MAX_LISTS) {
            self::fail('name', __('lists.too_many_lists', ['max' => FileList::MAX_LISTS]));
        }
    }

    /** @throws ValidationException */
    private static function fail(string $field, string $text): never
    {
        throw ValidationException::withMessages([$field => $text]);
    }

    private static function locked(FileList $list, Closure $do): mixed
    {
        return DB::transaction(function () use ($list, $do) {
            FileList::query()->whereKey($list->id)->lockForUpdate()->firstOrFail();

            return $do();
        }, 3);
    }

    /** Hängt die Datei hinten an; steht sie schon in der Liste, passiert nichts. */
    public static function add(FileList $list, int $fileId): bool
    {
        return self::locked($list, function () use ($list, $fileId) {
            if ($list->items()->where('file_id', $fileId)->exists()) {
                return false;
            }
            File::query()->approved()->whereNull('deleted_at')->findOrFail($fileId, ['id']);
            $list->items()->create(['file_id' => $fileId, 'position' => self::free($list)]);
            $list->touch();

            return true;
        });
    }

    /** Nächster Platz am Ende; wirft, wenn die Liste voll ist. */
    private static function free(FileList $list): int
    {
        if ($list->items()->count() >= FileList::MAX_FILES) {
            self::fail('file', __('lists.too_many_files', ['max' => FileList::MAX_FILES]));
        }

        return (int) $list->items()->max('position') + 1;
    }

    /** @param  array<string, int>  $where  id oder file_id */
    public static function remove(FileList $list, array $where): bool
    {
        return self::locked($list, function () use ($list, $where) {
            $gone = $list->items()->where($where)->delete() > 0;
            $gone && $list->touch();

            return $gone;
        });
    }

    /**
     * Setzt einen entfernten Eintrag wieder ein, auch wenn seine Datei nicht mehr verfügbar ist.
     *
     * @param  array{id: int, file_id: int|null, position: int, note: string|null, created_at: mixed}  $row
     * @return bool false, wenn die Datei inzwischen wieder in der Liste steht
     */
    public static function restore(FileList $list, array $row): bool
    {
        return self::locked($list, function () use ($list, $row) {
            $row['file_id'] = DB::table('files')->where('id', $row['file_id'])->value('id');
            if (FileListItem::query()->whereKey($row['id'])->exists() || ($row['file_id'] && $list->items()->where('file_id', $row['file_id'])->exists())) {
                return false;
            }
            self::free($list); // wirft, wenn die Liste voll ist
            $list->items()->make()->forceFill($row)->save();
            $list->touch();

            return true;
        });
    }

    /** Neue Reihenfolge. Was die Anfrage nicht kennt (in einem anderen Fenster dazugekommen), bleibt dahinter stehen. */
    public static function order(FileList $list, array $ids): void
    {
        self::locked($list, function () use ($list, $ids) {
            $now = $list->items()->pluck('position', 'id');
            $wanted = array_values(array_unique(array_filter(array_map(intval(...), $ids), fn ($id) => $now->has($id))));
            $cases = [];
            foreach ([...$wanted, ...array_diff($now->keys()->all(), $wanted)] as $i => $id) {
                if ($now[$id] !== $i + 1) {
                    $cases[(int) $id] = $i + 1;
                }
            }
            if (! $cases) {
                return;
            }
            $sql = implode(' ', array_map(fn ($id, $n) => "WHEN {$id} THEN {$n}", array_keys($cases), $cases));
            $list->items()->reorder()->whereIn('id', array_keys($cases))->toBase()->update(['position' => DB::raw("CASE id {$sql} END")]);
            $list->touch();
        });
    }

    /** In eine andere eigene Liste; steht die Datei dort schon, verschwindet sie nur aus dieser. */
    public static function move(FileListItem $item, FileList $from, FileList $to): void
    {
        [$first, $second] = $from->id < $to->id ? [$from, $to] : [$to, $from];
        self::locked($first, fn () => self::locked($second, function () use ($item, $from, $to) {
            if ($item->file_id && $to->items()->where('file_id', $item->file_id)->exists()) {
                $item->delete();
            } else {
                $position = self::free($to);
                $item->forceFill(['file_list_id' => $to->id, 'position' => $position])->save();
            }
            $from->touch();
            $to->touch();
        }));
    }

    /** Tauscht die gewählte Version gegen die neueste der Familie. */
    public static function newest(FileListItem $item, FileList $list): void
    {
        self::locked($list, function () use ($item, $list) {
            $head = $item->isAvailable() ? $item->file->familyHead() : null;
            if (! $head || $head->id === $item->file_id) {
                return;
            }
            $old = $item->file_id;
            if ($list->items()->where('file_id', $head->id)->exists()) {
                $item->delete();
            } else {
                $item->update(['file_id' => $head->id]);
            }
            if ($list->cover_file_id === $old) {
                $list->cover_file_id = $head->id;
            }
            $list->touch();
        });
    }

    /** Eigene Kopie: nur die Dateien und ihre Reihenfolge. Beschreibung und Notizen sind Texte des anderen und bleiben bei ihm. */
    public static function copy(FileList $list, User $user): FileList
    {
        return DB::transaction(function () use ($list, $user) {
            self::room($user);
            $names = $user->fileLists()->pluck('name')->flip();
            for ($name = $list->name, $n = 2; $names->has($name); $n++) {
                $end = " ({$n})";
                $name = rtrim(mb_substr($list->name, 0, FileList::MAX_NAME - mb_strlen($end))).$end;
            }
            $copy = $user->fileLists()->create(['name' => $name]);
            $ids = $list->items()->whereHas('file', fn ($q) => $q->approved()->whereNull('deleted_at'))->limit(FileList::MAX_FILES)->pluck('file_id');
            FileListItem::query()->insert($ids->map(fn ($id, $i) => ['file_list_id' => $copy->id, 'file_id' => $id, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now()])->all());

            return $copy;
        }, 3);
    }

    /**
     * Einträge zum Anzeigen, gesucht und sortiert. Nicht verfügbare stehen außer in der eigenen Reihenfolge am Ende
     * und werden nie gefunden, damit die Suche ihren Titel nicht verrät.
     *
     * @return Collection<int, FileListItem>
     */
    public static function rows(FileList $list, string $q = '', string $sort = 'own'): Collection
    {
        $rows = $list->items()->with(['file' => fn ($f) => $f->select(array_map(fn ($c) => "files.{$c}", self::COLUMNS)),
            'file.screenshots', 'file.category', 'file.familyMembers:id,family_id,title,slug,version,released'])->get();
        if ($q !== '') {
            $rows = $rows->filter(fn (FileListItem $i) => $i->isAvailable()
                && mb_stripos(implode("\n", [$i->file->title, $i->file->map_name, $i->file->original_author, $i->note]), $q) !== false);
        }
        $title = fn (FileListItem $a, FileListItem $b) => strnatcasecmp((string) $a->file?->title, (string) $b->file?->title);
        $kind = fn (FileListItem $i) => [$i->file?->game, $i->file?->category?->name, $i->file?->map_type];
        $compare = match ($sort) {
            'title' => $title,
            'added' => fn ($a, $b) => $b->id <=> $a->id,
            'downloads' => fn ($a, $b) => $b->file?->download_count <=> $a->file?->download_count ?: $title($a, $b),
            'type' => fn ($a, $b) => $kind($a) <=> $kind($b) ?: $title($a, $b),
            default => null,
        };

        return ($compare ? $rows->sort(fn ($a, $b) => $b->isAvailable() <=> $a->isAvailable() ?: $compare($a, $b)) : $rows)->values();
    }

    /**
     * Setzt cover_url: das gewählte Bild, sonst das der ersten Datei mit Bild. Gesperrte Dateien und solche mit historischen Symbolen nie.
     *
     * @param  Collection<int, FileList>  $lists
     */
    public static function covers(Collection $lists): Collection
    {
        if ($lists->isEmpty()) {
            return $lists;
        }
        $query = fn () => DB::table('file_list_items as i')->join('file_lists as l', 'l.id', '=', 'i.file_list_id')->join('files as f', 'f.id', '=', 'i.file_id')
            ->whereIn('i.file_list_id', $lists->pluck('id'))->where('f.status', 'approved')->whereNull('f.deleted_at')->where('f.has_historical_symbols', false)
            ->whereIn('f.id', fn ($q) => $q->select('file_id')->from('file_screenshots'));
        $best = $query()->groupBy('i.file_list_id')
            ->get(['i.file_list_id', DB::raw('MIN(i.position) as first'), DB::raw('MAX(CASE WHEN i.file_id = l.cover_file_id THEN i.file_id END) as chosen')])->keyBy('file_list_id');
        $open = $best->whereNull('chosen');
        $first = $open->isEmpty() ? collect() : $query()->where(function ($q) use ($open) {
            foreach ($open as $row) {
                $q->orWhere(fn ($q) => $q->where('i.file_list_id', $row->file_list_id)->where('i.position', $row->first));
            }
        })->pluck('i.file_id', 'i.file_list_id');
        $files = File::query()->with('screenshots')->whereIn('id', $best->pluck('chosen')->merge($first)->filter())->get(['id'])->keyBy('id');

        foreach ($lists as $list) {
            $file = $files->get($best->get($list->id)->chosen ?? $first->get($list->id));
            $list->setAttribute('cover_url', $file?->thumbnail_url)->syncOriginalAttribute('cover_url');
        }

        return $lists;
    }

    /**
     * Mapnamen der Liste je Spiel, in der Reihenfolge der Liste und jeder nur einmal. Nur Namen, die als .bsp in den Dateien stehen.
     *
     * @return array<string, array{maps: list<string>, url: string}>
     */
    public static function maps(FileList $list): array
    {
        $ids = $list->items()->whereNotNull('file_id')->pluck('file_id');
        $found = [];
        foreach ($ids->chunk(50) as $chunk) {
            // Die Dateilisten sind groß, deshalb in kleinen Häppchen
            $files = File::query()->approved()->whereNull('deleted_at')->whereIn('id', $chunk)->whereIn('game', CampaignMaps::GAMES)
                ->whereDoesntHave('category', fn ($q) => $q->whereIn('slug', ['rtcw-maps-sp', 'et-quake-wars-maps']))
                ->get(['id', 'slug', 'game', 'map_name', 'file_name', 'file_extension', 'extracted_metadata']);
            foreach ($files as $file) {
                $found[$file->id] = [array_search($file->game, CampaignMaps::GAMES, true), CampaignMaps::bspNames($file)];
            }
        }
        $maps = [];
        foreach ($ids as $id) {
            foreach ($found[$id][1] ?? [] as $map) {
                $maps[$found[$id][0]][strtolower($map)] ??= $map;
            }
        }

        return collect($maps)->map(fn (array $names, string $game) => ['maps' => array_values($names), 'url' => self::campaignUrl($game, $list->name, array_values($names))])->all();
    }

    /** Link, mit dem das Kampagnen-Werkzeug die Maps öffnet; gleiche Form wie CampaignTool.encode(). */
    private static function campaignUrl(string $game, string $name, array $maps): string
    {
        $data = json_encode([1, $game, 'objective', '', [[$name, '', '', [374, 374], array_slice($maps, 0, self::CAMPAIGN_MAPS)]]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return route('tools.campaign-creator').'#s='.rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
