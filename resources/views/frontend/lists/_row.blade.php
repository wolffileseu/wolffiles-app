@php
    $ok = $row->isAvailable();
    $file = $ok ? $row->file : null;
    $title = $ok ? $file->display_title : __('lists.unavailable');
    $head = $ok ? $file->familyHead() : null;
    $button = 'flex h-10 w-10 items-center justify-center rounded border border-gray-600 text-gray-300 hover:border-amber-500 hover:text-amber-400 disabled:opacity-30 disabled:hover:border-gray-600 disabled:hover:text-gray-300';
@endphp
<li class="aria-busy:opacity-40 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-gray-700 bg-gray-800 p-2 sm:flex-nowrap sm:p-3"
    @if($owner) data-item="{{ $row->id }}" data-title="{{ $title }}" data-note="{{ $row->note }}" data-available="{{ $ok && ! $file->has_historical_symbols ? 1 : 0 }}" @endif>
    @if($owner && $sortable)
        {{-- Ziehen mit Maus oder Finger; für die Tastatur gibt es die Pfeile --}}
        <span @pointerdown="grab($event)" title="{{ __('lists.order_hint') }}" aria-hidden="true" class="flex h-14 w-8 flex-shrink-0 cursor-grab select-none flex-col items-center justify-center text-gray-400 hover:text-amber-400" style="touch-action: none;">
            <span class="leading-none">⠿</span><span data-number class="mt-1 text-xs tabular-nums">{{ $number }}</span>
        </span>
    @endif
    <div class="h-14 w-24 flex-shrink-0 overflow-hidden rounded bg-gray-700">
        @if($file?->thumbnail_url)
            <img src="{{ $file->thumbnail_url }}" alt="" class="h-full w-full object-cover" loading="lazy" draggable="false" width="96" height="56">
        @else
            <div class="flex h-full items-center justify-center text-xl text-gray-500" aria-hidden="true">{{ $ok ? '📄' : '🚫' }}</div>
        @endif
    </div>
    <div class="min-w-0 flex-1">
        @if($ok)
            <a href="{{ route('files.show', $file) }}" class="block break-words text-sm font-semibold text-white hover:text-amber-400" style="overflow-wrap: anywhere;">{{ $title }}</a>
            <p class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-gray-400">
                @if($file->game)<span class="text-gray-300">{{ $file->game }}</span>@endif
                @if($file->category)<span>{{ $file->category->name }}</span>@endif
                @isset(\App\Models\File::MAP_TYPES[$file->map_type])<span><span aria-hidden="true">{{ \App\Models\File::MAP_TYPES[$file->map_type] }}</span> {{ __('messages.map_type_'.$file->map_type) }}</span>@endisset
                <span>{{ $file->file_size_formatted }}</span>
            </p>
            @if($head->id !== $file->id)
                <p class="mt-1 text-xs text-gray-300">{{ __('lists.newer') }} <a href="{{ route('files.show', $head) }}" class="text-amber-400 hover:underline">{{ $head->display_title }}</a>
                    @if($owner)<button type="button" @click="newest($el)" class="ml-1 rounded border border-gray-600 px-2 py-1 hover:border-amber-500 hover:text-amber-400">{{ __('lists.take_newest') }}</button>@endif
                </p>
            @endif
        @else
            <p class="text-sm italic text-gray-400">{{ $title }}</p>
        @endif
        @if($owner || ($ok && $row->note))
            <p data-note-text class="mt-1 border-l-2 border-amber-600 pl-2 text-xs text-gray-300" style="overflow-wrap: anywhere;" @if(! $row->note) hidden @endif>{{ $row->note }}</p>
        @endif
    </div>
    @if($owner)
        <div class="ml-auto flex flex-shrink-0 gap-1.5">
            @if($sortable)
                <button type="button" data-act="up" @click="step($el, -1)" @disabled($first) class="{{ $button }}" aria-label="{{ __('lists.up', ['file' => $title]) }}"><span aria-hidden="true">↑</span></button>
                <button type="button" data-act="down" @click="step($el, 1)" @disabled($last) class="{{ $button }}" aria-label="{{ __('lists.down', ['file' => $title]) }}"><span aria-hidden="true">↓</span></button>
            @endif
            <button type="button" data-act="more" @click="openItem($el)" class="{{ $button }}" aria-haspopup="dialog" aria-label="{{ __('lists.more', ['file' => $title]) }}"><span aria-hidden="true">✎</span></button>
            <button type="button" data-act="remove" @click="removeItem($el, $event)" class="{{ $button }}" aria-label="{{ __('lists.remove_file', ['file' => $title]) }}"><span aria-hidden="true">✕</span></button>
        </div>
    @elseif($ok)
        <x-file-list-button :file="$file" class="ml-auto flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-gray-600 text-gray-300 hover:border-amber-500 hover:text-amber-400" />
    @endif
</li>
