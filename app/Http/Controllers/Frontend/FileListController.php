<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\FileList;
use App\Models\FileListItem;
use App\Services\ActivityLogger;
use App\Support\FileLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Eigene Listen: /my/lists/{Nummer} für den Besitzer, /lists/{token} für alle anderen. */
class FileListController extends Controller
{
    /** Liste des angemeldeten Nutzers; fremde Nummern gibt es für ihn nicht. */
    private function own(int $id): FileList
    {
        return auth()->user()->fileLists()->findOrFail($id);
    }

    private function item(FileList $list, int $id): FileListItem
    {
        return $list->items()->findOrFail($id);
    }

    /** Liste unter ihrer Adresse, wenn der Besucher sie sehen darf. */
    private function shared(string $token): FileList
    {
        $list = FileList::query()->with('user')->where('token', $token)->firstOrFail();
        abort_unless($list->visibleTo(auth()->user()), 404);

        return $list;
    }

    /** Die eigenen Listen für das kleine Fenster „Zu einer Liste“. */
    public function menu(int $file): JsonResponse
    {
        $user = auth()->user();
        $in = FileListItem::query()->where('file_id', $file)->whereIn('file_list_id', $user->fileLists()->select('id'))->pluck('file_list_id')->flip();
        $lists = $user->fileLists()->withCount('items')->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json(['lists' => $lists->map(fn (FileList $list) => $this->entry($list, $in->has($list->id)))])->header('Cache-Control', 'no-store, private');
    }

    private function entry(FileList $list, bool $has): array
    {
        return ['id' => $list->id, 'name' => $list->name, 'visibility' => $list->visibility, 'count' => (int) $list->items_count, 'has' => $has];
    }

    private function rules(Request $request): array
    {
        // Steuerzeichen und Zeichen, die die Schreibrichtung umdrehen, haben in Texten nichts verloren
        $request->merge(array_map(fn ($v) => is_string($v) ? trim(preg_replace('/[^\P{Cc}\n]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $v) ?? '') : $v, $request->only('name', 'description', 'note')));

        return [
            'name' => ['required', 'string', 'max:'.FileList::MAX_NAME, 'regex:/[\p{L}\p{N}\p{P}\p{S}]/u'],
            'description' => ['nullable', 'string', 'max:'.FileList::MAX_DESCRIPTION],
            'visibility' => ['sometimes', 'required', Rule::in(FileList::VISIBILITIES)],
        ];
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate($this->rules($request) + ['file' => ['sometimes', 'integer', 'min:1']]);
        $file = isset($data['file']) ? (int) $data['file'] : null;
        unset($data['file']);
        $list = FileLists::create($request->user(), $data, $file);

        return $request->expectsJson()
            ? response()->json(['list' => $this->entry($list->loadCount('items'), $file !== null)], 201)
            : redirect()->route('lists.edit', $list->id)->with('success', __('lists.created'));
    }

    public function edit(Request $request, int $list)
    {
        $list = $this->own($list);
        FileLists::covers(new \Illuminate\Database\Eloquent\Collection([$list]));
        [$q, $sort] = $this->filter($request);

        return response()->view('frontend.lists.show', [
            'list' => $list, 'owner' => true, 'q' => $q, 'sort' => $sort,
            'rows' => FileLists::rows($list, $q, $sort), 'total' => $list->items()->count(),
            'others' => $request->user()->fileLists()->whereKeyNot($list->id)->orderBy('name')->pluck('name', 'id'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $token)
    {
        $list = FileList::query()->with('user')->where('token', $token)->firstOrFail();
        if ($list->visibility === FileList::PRIVATE && $list->user_id === $request->user()?->id) {
            return redirect()->route('lists.edit', $list->id);
        }
        $list = $this->shared($token);
        FileLists::covers(new \Illuminate\Database\Eloquent\Collection([$list]));
        [$q, $sort] = $this->filter($request);
        $rows = FileLists::rows($list, $q, $sort);

        $response = response()->view('frontend.lists.show', [
            'list' => $list, 'owner' => false, 'q' => $q, 'sort' => $sort, 'total' => $list->items()->count(),
            'rows' => $this->page($request, $rows), 'others' => [],
        ]);

        return $list->visibility === FileList::PUBLIC ? $response : $response->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'same-origin']);
    }

    /** @return array{string, string} */
    private function filter(Request $request): array
    {
        $q = $request->query('q');
        $sort = $request->query('sort');

        return [is_string($q) ? mb_substr(trim($q), 0, 80) : '', in_array($sort, FileLists::SORTS, true) ? $sort : 'own'];
    }

    private function page(Request $request, Collection $rows): LengthAwarePaginator
    {
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($rows->count() / 60)));

        return new LengthAwarePaginator($rows->forPage($page, 60)->values(), $rows->count(), 60, $page, ['path' => $request->url(), 'query' => $request->only('q', 'sort')]);
    }

    public function update(Request $request, int $list): RedirectResponse
    {
        $list = $this->own($list);
        $rules = $this->rules($request);
        $rules['name'][] = Rule::unique('file_lists')->where('user_id', $list->user_id)->ignore($list->id);
        $list->update($request->validate($rules, ['name.unique' => __('lists.name_taken')]));

        return redirect()->route('lists.edit', $list->id)->with('success', __('lists.saved'));
    }

    public function destroy(int $list): RedirectResponse
    {
        $this->own($list)->delete();

        return redirect()->route('profile.favorites')->with('success', __('lists.deleted'));
    }

    public function addFile(int $list, int $file): JsonResponse
    {
        $list = $this->own($list);
        FileLists::add($list, $file);

        return response()->json(['count' => $list->items()->count()]);
    }

    public function removeFile(int $list, int $file): JsonResponse
    {
        $list = $this->own($list);
        FileLists::remove($list, ['file_id' => $file]);

        return response()->json(['count' => $list->items()->count()]);
    }

    public function order(Request $request, int $list): JsonResponse
    {
        $data = $request->validate(['items' => ['required', 'array', 'max:'.FileList::MAX_FILES], 'items.*' => ['integer']]);
        FileLists::order($this->own($list), $data['items']);

        return response()->json(['ok' => true]);
    }

    /** Notiz oder Listenbild. */
    public function updateItem(Request $request, int $list, int $item): JsonResponse
    {
        $list = $this->own($list);
        $item = $this->item($list, $item);
        $this->rules($request);
        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:'.FileList::MAX_NOTE], 'cover' => ['sometimes', 'accepted']]);
        if (array_key_exists('note', $data)) {
            $item->update(['note' => blank($data['note']) ? null : $data['note']]);
            $list->touch();
        }
        if (isset($data['cover'])) {
            abort_unless($item->isAvailable(), 404);
            $list->update(['cover_file_id' => $item->file_id]);
        }

        return response()->json(['note' => (string) $item->note]);
    }

    public function removeItem(int $list, int $item): JsonResponse
    {
        $list = $this->own($list);
        $row = $list->items()->find($item);
        if (FileLists::remove($list, ['id' => $item]) && $row) {
            Cache::put("file-list-gone:{$list->id}:{$item}", Arr::only($row->getRawOriginal(), ['id', 'file_id', 'position', 'note', 'created_at']), now()->addHour());
        }

        return response()->json(['count' => $list->items()->count()]);
    }

    /** „Rückgängig“ nach dem Entfernen: derselbe Eintrag mit Notiz und Platz. */
    public function restoreItem(int $list, int $item): JsonResponse
    {
        $list = $this->own($list);
        $row = Cache::get($key = "file-list-gone:{$list->id}:{$item}");
        abort_unless(is_array($row), 404);
        $restored = FileLists::restore($list, $row);
        Cache::forget($key);

        return response()->json(['count' => $list->items()->count(), 'restored' => $restored]);
    }

    public function moveItem(Request $request, int $list, int $item): JsonResponse
    {
        $target = $this->own((int) $request->validate(['list' => ['required', 'integer', 'not_in:'.$list]])['list']);
        $list = $this->own($list);
        FileLists::move($this->item($list, $item), $list, $target);

        return response()->json(['count' => $list->items()->count()]);
    }

    public function newestItem(int $list, int $item): JsonResponse
    {
        $list = $this->own($list);
        FileLists::newest($this->item($list, $item), $list);

        return response()->json(['ok' => true]);
    }

    public function ownMaps(int $list): JsonResponse
    {
        return $this->maps($this->own($list));
    }

    public function sharedMaps(string $token): JsonResponse
    {
        return $this->maps($this->shared($token));
    }

    private function maps(FileList $list): JsonResponse
    {
        return response()->json(['games' => (object) FileLists::maps($list)]);
    }

    /** Eine öffentliche Liste zu den eigenen übernehmen; ein Doppelklick ergibt nur eine Kopie. */
    public function copy(Request $request, string $token): RedirectResponse
    {
        $list = $this->shared($token);
        $user = $request->user();
        abort_unless($list->visibility === FileList::PUBLIC && $list->user_id !== $user->id, 404);
        $key = "file-list-copy:{$user->id}:{$list->id}";
        try {
            $id = Cache::lock($key.':lock', 15)->block(10, function () use ($key, $list, $user) {
                $id = Cache::get($key);
                if (! $id || ! $user->fileLists()->whereKey($id)->exists()) {
                    Cache::put($key, $id = FileLists::copy($list, $user)->id, 10);
                }

                return $id;
            });
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('lists.edit', $id)->with('success', __('lists.copied'));
    }

    /** Hinter der Anmeldung: wer als Gast kommt, landet danach wieder bei der Liste. */
    public function login(string $token): RedirectResponse
    {
        return redirect()->route('lists.show', $token);
    }

    /** Moderatoren blenden eine Liste aus oder wieder ein. Private Listen erreichen sie hier nicht. */
    public function hide(Request $request, string $token): RedirectResponse
    {
        abort_unless(auth()->user()->isModerator(), 404);
        $list = $this->shared($token);
        $request->validate(['hidden' => ['required', 'boolean']]);
        $hide = $request->boolean('hidden');
        // Der gewünschte Zustand, kein Umschalten: zwei Moderatoren heben sich sonst gegenseitig auf
        $changed = FileList::query()->whereKey($list->id)->toBase()->whereNull('hidden_at', not: ! $hide)
            ->update(['hidden_at' => $hide ? now() : null, 'hidden_by' => $hide ? auth()->id() : null]);
        if ($changed) {
            ActivityLogger::log($hide ? 'list_hide' : 'list_show', FileList::class, $list->id, ['owner' => $list->user_id]);
        }

        return back()->with('success', __($hide ? 'lists.hidden_done' : 'lists.shown_done'));
    }
}
