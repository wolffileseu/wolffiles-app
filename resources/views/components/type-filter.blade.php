{{-- Schnellfilter Spielart und Video. Nutzung: @include('components.type-filter', ['typeCounts' => $typeCounts]) --}}
@if(!empty($typeCounts) || request('type') || request('video'))
    @php $activeType = is_string(request('type')) ? request('type') : null; @endphp
    <nav class="flex flex-wrap gap-2 mb-6" aria-label="{{ __('messages.map_type') }}">
        @foreach($typeCounts as $type => $count)
            <a href="{{ $activeType === $type ? request()->fullUrlWithoutQuery(['type', 'page']) : request()->fullUrlWithQuery(['type' => $type, 'page' => null]) }}"
               @if($activeType === $type) aria-current="true" @endif
               class="px-3 py-1.5 rounded-full text-sm border transition-colors {{ $activeType === $type ? 'bg-amber-600 text-white border-amber-500' : 'bg-gray-800 text-gray-300 border-gray-700 hover:border-amber-500 hover:text-amber-400' }}">
                <span aria-hidden="true">{{ \App\Models\File::MAP_TYPES[$type] }}</span> {{ __('messages.map_type_'.$type) }}
                <span class="text-xs opacity-60">({{ $count }})</span>
            </a>
        @endforeach
        <a href="{{ request()->boolean('video') ? request()->fullUrlWithoutQuery(['video', 'page']) : request()->fullUrlWithQuery(['video' => 1, 'page' => null]) }}"
           @if(request()->boolean('video')) aria-current="true" @endif
           class="px-3 py-1.5 rounded-full text-sm border transition-colors {{ request()->boolean('video') ? 'bg-amber-600 text-white border-amber-500' : 'bg-gray-800 text-gray-300 border-gray-700 hover:border-amber-500 hover:text-amber-400' }}">
            <span aria-hidden="true">▶</span> {{ __('messages.with_video') }}
        </a>
    </nav>
@endif
