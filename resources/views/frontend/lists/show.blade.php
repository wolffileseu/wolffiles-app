@php
    $cover = $list->cover_url;
    $count = trans_choice('lists.files_count', $total);
    $url = $list->visibility === 'private' ? null : route('lists.show', $list->token);
    $sortable = $owner && $q === '' && $sort === 'own';
    $text = Arr::only(trans('lists'), ['moved', 'saved', 'cover_done', 'removed_file', 'restored', 'copied_text', 'error', 'slow', 'login']);
    $urls = ['list' => route('lists.edit', $list->id, false), 'sortable' => $sortable,
        'maps' => $owner ? route('lists.own-maps', $list->id, false) : route('lists.maps', $list->token, false)];
    $action = 'inline-flex min-h-10 items-center gap-2 rounded-lg border border-gray-600 px-3 py-2 text-sm text-gray-200 hover:border-amber-500 hover:text-amber-400 transition-colors';
    $box = 'w-[calc(100%-2rem)] max-w-md rounded-lg border border-gray-700 bg-gray-800 p-0 text-gray-100 backdrop:bg-black/60';
    $seo = $owner ? [] : array_filter([
        'title' => $list->name, 'description' => $list->description ?: __('lists.by', ['name' => $list->user->name]).' · '.$count,
        'og:title' => $list->name, 'og:description' => $list->description, 'og:url' => $url, 'canonical' => $url, 'og:image' => $cover, 'image' => $cover,
        'robots' => $list->visibility === 'public' ? null : 'noindex, nofollow',
    ]);
@endphp
<x-layouts.app :title="$list->name" :seo="$seo">
<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8" x-data="fileListPage(@js($text), @js($urls))">
    <nav class="text-sm text-gray-400 mb-4" style="overflow-wrap: anywhere;">
        @if($owner)
            <a href="{{ route('profile.favorites') }}" class="hover:text-amber-400">{{ __('lists.menu') }}</a> /
        @else
            <a href="{{ route('profile.show', $list->user) }}" class="hover:text-amber-400">{{ $list->user->name }}</a> /
        @endif
        <span class="text-gray-300">{{ $list->name }}</span>
    </nav>

    @if($list->hidden_at)
        <p class="mb-4 rounded-lg border border-red-700 bg-red-900/30 px-4 py-3 text-sm text-red-200">{{ __($owner ? 'lists.hidden_note' : 'lists.hidden_mod') }}</p>
    @endif

    <div class="flex flex-col gap-5 sm:flex-row">
        @if($cover)
            <img src="{{ $cover }}" alt="" width="320" height="180" class="aspect-video w-full rounded-lg border border-gray-700 object-cover sm:w-64 sm:self-start">
        @endif
        <div class="min-w-0 flex-1">
            <h1 class="text-2xl sm:text-3xl font-bold text-white" style="overflow-wrap: anywhere;">{{ $list->name }}</h1>
            <p class="mt-1 text-sm text-gray-400">
                @if($owner)
                    @include('frontend.lists._visibility', ['visibility' => $list->visibility]) ·
                    <span title="{{ $count }}"><span x-ref="total">{{ $total }}</span> / {{ \App\Models\FileList::MAX_FILES }}</span> ·
                @else
                    {!! str_replace('§', '<a href="'.e(route('profile.show', $list->user)).'" class="text-amber-400 hover:underline">'.e($list->user->name).'</a>', e(__('lists.by', ['name' => '§']))) !!} · {{ $count }} ·
                @endif
                <time datetime="{{ $list->updated_at->toIso8601String() }}">{{ __('lists.updated', ['date' => $list->updated_at->isoFormat(app()->getLocale() === 'fi' ? 'L' : 'LL')]) }}</time>
            </p>
            @if($list->description)
                <p class="mt-3 text-sm text-gray-300 whitespace-pre-line" style="overflow-wrap: anywhere;">{{ $list->description }}</p>
            @endif

            <div class="mt-4 flex flex-wrap gap-2">
                @if($total)<button type="button" @click="openMaps()" aria-haspopup="dialog" class="{{ $action }}"><span aria-hidden="true">🗺️</span> {{ __('lists.maps') }}</button>@endif
                @if($url)
                    <input x-ref="link" type="text" readonly value="{{ $url }}" class="sr-only" tabindex="-1" aria-hidden="true">
                    <button type="button" @click="copyLink($refs.link)" class="{{ $action }}"><span aria-hidden="true">🔗</span> {{ __('lists.share') }}</button>
                @elseif($owner)
                    <button type="button" @click="$refs.editDialog.showModal(); $refs.editDialog.querySelector('[name=visibility]:checked').focus()" aria-haspopup="dialog" class="{{ $action }}"><span aria-hidden="true">🔗</span> {{ __('lists.share_list') }}</button>
                @endif
                @if($owner)
                    <button type="button" @click="$refs.editDialog.showModal()" aria-haspopup="dialog" class="{{ $action }}"><span aria-hidden="true">✎</span> {{ __('lists.edit_list') }}</button>
                    <button type="button" @click="$refs.deleteDialog.showModal()" aria-haspopup="dialog" class="{{ $action }}"><span aria-hidden="true">🗑️</span> {{ __('lists.delete_list') }}</button>
                @elseif(auth()->id() === $list->user_id)
                    <a href="{{ route('lists.edit', $list->id) }}" class="{{ $action }}"><span aria-hidden="true">✎</span> {{ __('lists.edit_list') }}</a>
                @elseif($list->visibility === 'public')
                    @auth
                        <form method="POST" action="{{ route('lists.copy', $list->token) }}" x-data="{ sent: false }" @submit="sent ? $event.preventDefault() : sent = true">
                            @csrf
                            <button class="{{ $action }}"><span aria-hidden="true">📋</span> {{ __('lists.copy_list') }}</button>
                        </form>
                        <div class="flex items-center px-2">@include('components.report-button', ['type' => \App\Models\FileList::class, 'id' => $list->id])</div>
                    @else
                        <a href="{{ route('lists.login', $list->token) }}" rel="nofollow" class="{{ $action }}">{{ __('lists.copy_login') }}</a>
                    @endauth
                @endif
                @if(! $owner && auth()->user()?->isModerator())
                    <form method="POST" action="{{ route('lists.hide', $list->token) }}">
                        @csrf
                        <input type="hidden" name="hidden" value="{{ $list->hidden_at ? 0 : 1 }}">
                        <button class="{{ $action }}"><span aria-hidden="true">🛡️</span> {{ __($list->hidden_at ? 'lists.show_again' : 'lists.hide') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- Meldungen stehen immer unten im Bild, auch mitten in einer langen Liste; über dem Knopf „Effekte aus“ --}}
    <div class="pointer-events-none fixed inset-x-4 bottom-16 z-40 mx-auto max-w-xl">
        <div :class="{ 'sr-only': !(say || error || unsaved), flex: say || error || unsaved }" class="sr-only pointer-events-auto flex-wrap items-center justify-end gap-2 rounded-lg border border-gray-600 bg-gray-900 p-3 shadow-xl">
            <div class="min-w-0 flex-1 basis-32 text-sm" style="overflow-wrap: anywhere;">
                <p role="status" class="text-green-400" x-text="say"></p>
                <p role="alert" class="text-red-400" x-text="error || unsaved"></p>
            </div>
            <button type="button" x-ref="undo" :class="{ hidden: !undo }" x-cloak @click="restore()" class="{{ $action }}">{{ __('messages.cc_undo') }}</button>
            <button type="button" :class="{ hidden: !unsaved }" x-cloak @click="saveOrder()" class="{{ $action }}">{{ __('upload.try_again') }}</button>
            <button type="button" :class="{ hidden: !say && !error }" x-cloak @click="dismiss()" class="flex h-10 w-10 items-center justify-center text-gray-400 hover:text-white" aria-label="{{ __('site.close') }}"><span aria-hidden="true">✕</span></button>
        </div>
    </div>

    @if($total)
        <form method="GET" class="mt-6 mb-4 flex flex-wrap items-end gap-2">
            <label class="min-w-0 flex-1 basis-48 text-xs text-gray-400">{{ __('lists.search') }}
                <input type="search" name="q" value="{{ $q }}" maxlength="80" class="mt-1 w-full rounded-lg border-gray-600 bg-gray-700 px-3 py-2 text-sm text-white"></label>
            <label class="text-xs text-gray-400">{{ __('lists.sort') }}
                <select name="sort" class="mt-1 block rounded-lg border-gray-600 bg-gray-700 py-2 pl-3 pr-8 text-sm text-white">
                    @foreach(\App\Support\FileLists::SORTS as $key)
                        <option value="{{ $key }}" @selected($sort === $key)>{{ __('lists.sort_'.$key) }}</option>
                    @endforeach
                </select></label>
            <button class="{{ $action }}">{{ __('lists.apply') }}</button>
        </form>
        @if($owner)<p class="mb-3 text-xs text-gray-400">{{ __($sortable ? 'lists.order_hint' : 'lists.order_off') }}</p>@endif
    @endif

    @if($rows->isEmpty())
        <div class="mt-6 rounded-lg border border-gray-700 bg-gray-800 p-10 text-center text-gray-400">
            <p>{{ __($total ? 'lists.no_hits' : 'lists.empty') }}</p>
            @if($owner && ! $total)
                <p class="mt-2 text-sm">{{ __('lists.empty_hint') }}</p>
                <a href="{{ route('files.index') }}" class="mt-3 inline-block text-amber-400 hover:text-amber-300">{{ __('messages.browse_files') }} →</a>
            @endif
        </div>
    @else
        @if($owner)<p x-ref="none" hidden class="rounded-lg border border-gray-700 bg-gray-800 p-10 text-center text-gray-400">{{ __($q === '' ? 'lists.empty' : 'lists.no_hits') }}</p>@endif
        <ol class="space-y-2" x-ref="rows">
            @foreach($rows as $row)
                @include('frontend.lists._row', ['number' => $loop->iteration, 'first' => $loop->first, 'last' => $loop->last])
            @endforeach
        </ol>
        @unless($owner)<div class="mt-6">{{ $rows->links() }}</div>@endunless
    @endif

    {{-- Mapnamen --}}
    <dialog x-ref="mapsDialog" @click.self="$el.close()" aria-labelledby="maps-title" class="{{ $box }}">
        <div class="p-5">
            <h2 id="maps-title" class="text-lg font-semibold text-white">{{ __('lists.maps_title') }}</h2>
            <p class="mt-1 text-sm text-gray-400">{{ __('lists.maps_hint') }}</p>
            <p x-show="busy" class="mt-3 text-sm text-gray-400">…</p>
            <p x-show="games && !games.length" class="mt-3 text-sm text-gray-300">{{ __('lists.maps_none') }}</p>
            <template x-for="g in games ?? []" :key="g.game">
                <section class="mt-4">
                    <h3 class="text-sm font-semibold text-gray-200"><span x-text="{ et: 'ET', rtcw: 'RtCW' }[g.game]"></span> (<span x-text="g.maps.length"></span>)</h3>
                    <textarea readonly rows="6" :value="g.maps.join('\n')" :aria-label="@js(__('lists.maps')) + ' ' + g.game" class="mt-1 w-full rounded-lg border-gray-600 bg-gray-900 px-3 py-2 font-mono text-sm text-gray-100"></textarea>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" @click="copyMaps(g, $el.closest('section').querySelector('textarea'))" class="{{ $action }}">{{ __('messages.copy') }}</button>
                        <a :href="g.url" class="{{ $action }}">{{ __('lists.maps_open') }}</a>
                    </div>
                    <p x-show="g.maps.length > {{ \App\Support\FileLists::CAMPAIGN_MAPS }}" class="mt-1 text-xs text-gray-400">{{ __('lists.maps_cut', ['max' => \App\Support\FileLists::CAMPAIGN_MAPS]) }}</p>
                </section>
            </template>
            <p role="status" class="mt-3 min-h-5 text-sm text-green-400" x-text="say"></p>
            <p role="alert" class="text-sm text-red-400" x-text="error"></p>
            <div class="text-right"><button type="button" @click="$refs.mapsDialog.close()" class="{{ $action }}">{{ __('site.close') }}</button></div>
        </div>
    </dialog>

    @if($owner)
        {{-- Name, Beschreibung, Sichtbarkeit; nach einem Fehler gleich wieder offen --}}
        <dialog x-ref="editDialog" @click.self="$el.close()" @if($errors->any()) x-init="$el.showModal()" @endif aria-labelledby="edit-title" class="{{ $box }}">
            <form method="POST" action="{{ route('lists.update', $list->id) }}" class="p-5">
                @csrf @method('PUT')
                <h2 id="edit-title" class="mb-4 text-lg font-semibold text-white">{{ __('lists.edit_list') }}</h2>
                @include('frontend.lists._fields')
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="$refs.editDialog.close()" class="{{ $action }}">{{ __('messages.cancel') }}</button>
                    <button class="rounded-lg bg-amber-600 hover:bg-amber-700 px-4 py-2 text-sm font-medium text-white">{{ __('messages.save') }}</button>
                </div>
            </form>
        </dialog>

        <dialog x-ref="deleteDialog" @click.self="$el.close()" aria-labelledby="delete-title" class="{{ $box }}">
            <form method="POST" action="{{ route('lists.destroy', $list->id) }}" class="p-5">
                @csrf @method('DELETE')
                <h2 id="delete-title" class="text-lg font-semibold text-white">{{ __('lists.delete_list') }}</h2>
                <p class="mt-2 text-sm text-gray-300" style="overflow-wrap: anywhere;">{{ __('lists.delete_confirm', ['name' => $list->name]) }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" autofocus @click="$refs.deleteDialog.close()" class="{{ $action }}">{{ __('messages.cancel') }}</button>
                    <button class="rounded-lg bg-red-600 hover:bg-red-700 px-4 py-2 text-sm font-medium text-white">{{ __('messages.delete') }}</button>
                </div>
            </form>
        </dialog>

        {{-- Ein Eintrag --}}
        <dialog x-ref="itemDialog" @click.self="$el.close()" aria-labelledby="item-title" class="{{ $box }}">
            <form @submit.prevent="saveItem()" class="p-5 space-y-4">
                <h2 id="item-title" class="text-lg font-semibold text-white" style="overflow-wrap: anywhere;" x-text="title"></h2>
                <div>
                    <label for="item-note" class="block text-sm font-medium text-gray-300 mb-1">{{ __('lists.note') }}</label>
                    <input id="item-note" type="text" x-model="note" maxlength="{{ \App\Models\FileList::MAX_NOTE }}" autocomplete="off" aria-describedby="item-note-hint" class="w-full rounded-lg border-gray-600 bg-gray-700 px-3 py-2 text-white">
                    <p id="item-note-hint" class="mt-1 text-xs text-gray-400">{{ __('lists.note_hint') }}</p>
                </div>
                @if($sortable)
                    <div>
                        <label for="item-place" class="block text-sm font-medium text-gray-300 mb-1">{{ __('lists.place') }}</label>
                        <input id="item-place" type="number" x-model="place" required min="1" :max="$refs.rows?.children.length" class="w-28 rounded-lg border-gray-600 bg-gray-700 px-3 py-2 text-white">
                    </div>
                @endif
                @if($others->isNotEmpty())
                    <div>
                        <label for="item-target" class="block text-sm font-medium text-gray-300 mb-1">{{ __('lists.move_to') }}</label>
                        <div class="flex gap-2">
                            <select id="item-target" x-model="target" class="min-w-0 flex-1 rounded-lg border-gray-600 bg-gray-700 py-2 pl-3 pr-8 text-sm text-white">
                                <option value="">…</option>
                                @foreach($others as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                            <button type="button" @click="moveItem()" :disabled="!target || busy" class="{{ $action }} disabled:opacity-40">{{ __('lists.move') }}</button>
                        </div>
                    </div>
                @endif
                <button type="button" x-show="available" @click="setCover()" :disabled="busy" class="{{ $action }} disabled:opacity-40"><span aria-hidden="true">🖼️</span> {{ __('lists.set_cover') }}</button>
                <p role="alert" class="text-sm text-red-400" x-text="error"></p>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="$refs.itemDialog.close()" class="{{ $action }}">{{ __('messages.cancel') }}</button>
                    <button :aria-disabled="busy" class="aria-disabled:opacity-40 rounded-lg bg-amber-600 hover:bg-amber-700 px-4 py-2 text-sm font-medium text-white">{{ __('messages.save') }}</button>
                </div>
            </form>
        </dialog>
    @endif
</div>
</x-layouts.app>
