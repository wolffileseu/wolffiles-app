{{-- Karte einer Liste; $owner = Besitzer sieht sie auf seiner eigenen Übersicht --}}
<a href="{{ $owner ? route('lists.edit', $list->id) : route('lists.show', $list->token) }}" class="group flex flex-col overflow-hidden rounded-lg border border-gray-700 bg-gray-800 hover:border-amber-600 transition-colors">
    <div class="relative aspect-video bg-gray-700 overflow-hidden">
        @if($list->cover_url)
            <img src="{{ $list->cover_url }}" alt="" class="h-full w-full object-cover" loading="lazy" width="320" height="180">
        @else
            <div class="flex h-full items-center justify-center text-3xl text-gray-500" aria-hidden="true">📋</div>
        @endif
        @if($owner)
            <span class="absolute top-2 left-2 rounded px-2 py-0.5 text-xs text-white" style="background: rgba(0, 0, 0, 0.75);">@include('frontend.lists._visibility', ['visibility' => $list->visibility])</span>
        @endif
    </div>
    <div class="p-3 min-w-0">
        <h3 class="truncate text-sm font-semibold text-white group-hover:text-amber-400">{{ $list->name }}</h3>
        <p class="mt-1 text-xs text-gray-400">{{ trans_choice('lists.files_count', $list->items_count) }} · {{ __('lists.updated', ['date' => $list->updated_at->isoFormat('L')]) }}</p>
    </div>
</a>
