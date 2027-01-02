{{-- Kleines Fenster mit den eigenen Listen; steht einmal auf jeder Seite --}}
@php
    $text = Arr::only(trans('lists'), ['added', 'removed', 'error', 'slow', 'login']);
    $urls = ['base' => route('lists.store', [], false), 'menu' => route('lists.menu', 0, false)];
    $marks = ['private' => '🔒', 'link' => '🔗', 'public' => '🌍'];
@endphp
<div x-data="fileListDialog(@js($text), @js($urls))">
    <dialog x-ref="dialog" @click.self="close()" @close="opener?.focus()" aria-labelledby="file-list-title"
            class="w-[calc(100%-2rem)] max-w-sm rounded-lg border border-gray-700 bg-gray-800 p-0 text-gray-100 backdrop:bg-black/60">
        <div class="p-5">
            <div class="flex items-start justify-between gap-3">
                <h2 id="file-list-title" class="text-lg font-semibold text-white min-w-0">{{ __('lists.add_to') }}
                    <span class="block text-sm font-normal text-gray-400 truncate" x-text="title"></span></h2>
                <button type="button" @click="close()" class="-mr-2 -mt-2 p-2 text-gray-400 hover:text-white" aria-label="{{ __('site.close') }}">✕</button>
            </div>

            <p :hidden="!loading" class="mt-4 text-sm text-gray-400">…</p>
            <p :hidden="!loaded || lists.length > 0" class="mt-4 text-sm text-gray-400">{{ __('lists.none_yet') }}</p>
            {{-- hidden statt x-show: das wirkt sofort, sonst landet der Fokus noch nicht im Feld --}}
            <ul :hidden="!lists.length" class="mt-4 -mx-2 max-h-64 overflow-y-auto">
                <template x-for="list in lists" :key="list.id">
                    <li>
                        <label class="flex items-center gap-3 rounded px-2 py-2.5 hover:bg-gray-700 cursor-pointer">
                            <input type="checkbox" :checked="list.has" @change="toggle(list, $event.target)" :aria-busy="list.busy"
                                   class="h-5 w-5 rounded border-gray-500 bg-gray-700 text-amber-600 focus:ring-amber-500">
                            <span class="flex-1 min-w-0 truncate text-sm" x-text="list.name"></span>
                            @foreach($marks as $key => $mark)
                                <span x-show="list.visibility === '{{ $key }}'" role="img" aria-label="{{ __('lists.'.$key) }}" title="{{ __('lists.'.$key) }}" class="text-xs">{{ $mark }}</span>
                            @endforeach
                            <span class="text-xs text-gray-400 tabular-nums" x-text="list.count"></span>
                        </label>
                    </li>
                </template>
            </ul>

            <form :hidden="!loaded" @submit.prevent="create()" class="mt-4 border-t border-gray-700 pt-4">
                <label for="file-list-new" class="block text-sm text-gray-300 mb-1">{{ __('lists.new_list') }}</label>
                <div class="flex gap-2">
                    <input id="file-list-new" data-new-name type="text" x-model="name" required maxlength="{{ \App\Models\FileList::MAX_NAME }}" autocomplete="off" placeholder="{{ __('lists.name') }}"
                           class="flex-1 min-w-0 rounded-lg border-gray-600 bg-gray-700 px-3 py-2 text-sm text-white">
                    <button :aria-disabled="saving" class="rounded-lg bg-amber-600 hover:bg-amber-700 px-3 py-2 text-sm font-medium text-white">{{ __('lists.create') }}</button>
                </div>
            </form>

            <p role="status" class="mt-3 min-h-5 text-sm text-green-400 break-words" x-text="say"></p>
            <p role="alert" class="text-sm text-red-400 break-words" x-text="error"></p>
            <div class="mt-3 flex items-center justify-between gap-3">
                <a href="{{ route('profile.favorites') }}" class="text-sm text-amber-400 hover:underline">{{ __('lists.my_lists') }}</a>
                <button type="button" @click="close()" class="rounded-lg border border-gray-600 px-4 py-2 text-sm text-gray-200 hover:border-gray-400">{{ __('lists.done') }}</button>
            </div>
        </div>
    </dialog>
</div>
