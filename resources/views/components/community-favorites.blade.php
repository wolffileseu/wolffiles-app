{{-- Beliebt in der Community: Dateien mit den meisten Reaktionen --}}
@php
    ['period' => $favPeriod, 'files' => $favFiles] = \App\Services\CommunityFavorites::get(8);
@endphp

@if($favFiles->isNotEmpty())
<section class="mb-12">
    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-6">
        <h2 class="text-2xl font-bold text-white">😍 {{ __('messages.community_favorites') }}</h2>
        <span class="text-sm text-gray-500">{{ __('messages.community_favorites_' . $favPeriod) }}</span>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-4">
        @foreach($favFiles as $i => $file)
            <a href="{{ route('files.show', $file) }}"
               class="bg-gray-800 rounded-lg border border-gray-700 overflow-hidden hover:border-amber-500/50 transition-colors group relative min-w-0">
                <div class="absolute top-2 left-2 z-10 bg-amber-500 text-gray-900 text-xs font-bold w-6 h-6 rounded-full flex items-center justify-center">
                    {{ $i + 1 }}
                </div>
                <div class="aspect-video bg-gray-700 overflow-hidden">
                    @if($file->screenshots->isNotEmpty())
                        <img src="{{ $file->screenshots->first()->thumbnail_url ?? $file->screenshots->first()->url }}"
                             alt="{{ $file->title }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy">
                    @else
                        <div class="w-full h-full flex items-center justify-center text-gray-600 text-3xl">🗺️</div>
                    @endif
                </div>
                <div class="p-3">
                    <h3 class="text-sm font-medium text-gray-200 group-hover:text-amber-400 truncate">{{ $file->title }}</h3>
                    <div class="flex items-center justify-between gap-2 mt-1.5">
                        <span class="text-xs text-gray-500 truncate">{{ $file->category?->name }}</span>
                        <span class="inline-flex items-center gap-1 rounded-full border border-gray-600 bg-gray-900/60 px-2 py-0.5 text-xs text-gray-300 flex-shrink-0">
                            <span class="leading-none">{{ implode('', $file->fav_top) }}</span>
                            <span class="font-medium tabular-nums">{{ $file->fav_total }}</span>
                        </span>
                    </div>
                </div>
            </a>
        @endforeach
    </div>
</section>
@endif
