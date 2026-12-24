<x-layouts.app :title="__('wayback.title')">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex items-center gap-3 mb-2">
            <svg class="w-8 h-8 text-amber-500" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/></svg>
            <h1 class="text-3xl font-bold text-white">{{ __('wayback.heading') }}</h1>
        </div>
        <p class="text-gray-400 max-w-3xl mb-2">{{ __('wayback.lead') }}</p>
        <p class="text-gray-500 text-sm max-w-3xl mb-6">{{ __('wayback.how') }}</p>

        <form method="get" action="{{ \App\Services\Wayback\WaybackUrl::home() }}" class="flex gap-2 mb-8">
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('wayback.search_placeholder') }}"
                   class="flex-1 bg-gray-800 border border-gray-700 rounded-lg px-4 py-2.5 text-white placeholder-gray-500 focus:border-amber-500 focus:ring-amber-500">
            <button type="submit" class="bg-amber-600 hover:bg-amber-500 text-gray-900 font-semibold px-5 rounded-lg">{{ __('wayback.search') }}</button>
        </form>

        @if ($q !== '')
            <h2 class="text-lg font-semibold text-white mb-3">{{ __('wayback.results', ['n' => $results->count(), 'q' => $q]) }}</h2>
            @if ($results->isEmpty())
                <p class="text-gray-500 mb-8">{{ __('wayback.nothing') }}</p>
            @else
                <ul class="bg-gray-800 border border-gray-700 rounded-lg divide-y divide-gray-700 mb-10">
                    @foreach ($results as $r)
                        <li class="px-4 py-2.5 flex items-baseline gap-3">
                            <a href="{{ \App\Services\Wayback\WaybackUrl::to($r->host, $r->path) }}" class="text-amber-400 hover:text-amber-300 truncate">{{ $r->title ?: (basename(parse_url($r->path, PHP_URL_PATH) ?: '/') ?: $r->host) }}</a>
                            <span class="text-gray-500 text-sm">{{ $r->capturedAt()->format('Y') }}</span>
                            <span class="ml-auto text-gray-500 text-xs truncate max-w-[45%]">{{ $r->host }}{{ $r->path }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        <h2 class="text-lg font-semibold text-white mb-3">{{ __('wayback.sites') }} <span class="text-gray-500">({{ $sites->count() }})</span></h2>
        @if ($sites->isEmpty())
            <p class="text-gray-500">{{ __('wayback.empty') }}</p>
        @else
            <div class="flex flex-wrap gap-2 mb-6">
                <a href="{{ \App\Services\Wayback\WaybackUrl::home() }}" class="px-3 py-1.5 rounded-full text-sm border {{ $cat ? 'border-gray-700 text-gray-300 hover:border-amber-500' : 'border-amber-500 bg-amber-600 text-gray-900 font-semibold' }}">{{ __('wayback.all') }} <span class="opacity-70">{{ $sites->count() }}</span></a>
                @foreach (\App\Services\Wayback\SiteClassifier::CATEGORIES as $c)
                    @if ($counts->get($c))
                        <a href="{{ \App\Services\Wayback\WaybackUrl::home() }}?cat={{ $c }}" class="px-3 py-1.5 rounded-full text-sm border {{ $cat === $c ? 'border-amber-500 bg-amber-600 text-gray-900 font-semibold' : 'border-gray-700 text-gray-300 hover:border-amber-500' }}">{{ __('wayback.cat_' . $c) }} <span class="opacity-70">{{ $counts->get($c) }}</span></a>
                    @endif
                @endforeach
            </div>
            @foreach ($groups as $c => $group)
                <h3 class="text-base font-semibold text-amber-400 mt-8 mb-3">{{ __('wayback.cat_' . $c) }} <span class="text-gray-500 font-normal">({{ $group->count() }})</span></h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($group as $s)
                    @php($logo = $s->logoUrl())
                    <a href="{{ $s->url() }}" class="block bg-gray-800 border border-gray-700 hover:border-amber-500 rounded-lg overflow-hidden transition">
                        <div class="h-28 bg-black/60 border-b border-gray-700 flex items-center justify-center overflow-hidden">
                            @if ($logo)
                                <img src="{{ $logo }}" alt="{{ $s->title ?: $s->domain }}" loading="lazy" class="max-h-24 max-w-[90%] object-contain" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'text-4xl font-bold text-gray-600',textContent:'{{ mb_strtoupper(mb_substr($s->domain, 0, 1)) }}'}))">
                            @else
                                <span class="text-4xl font-bold text-gray-600">{{ mb_strtoupper(mb_substr($s->domain, 0, 1)) }}</span>
                            @endif
                        </div>
                        <div class="p-5 pt-4">
                        <div class="text-white font-semibold text-lg">{{ $s->domain }}</div>
                        <div class="text-gray-400 text-sm mt-0.5 min-h-[1.25rem]">{{ $s->title }}</div>
                        <div class="text-gray-500 text-xs mt-3 flex flex-wrap gap-3">
                            @if ($s->years())<span>{{ $s->years() }}</span>@endif
                            <span>{{ __('wayback.pages', ['n' => number_format($s->pages_done, 0, ',', '.')]) }}</span>
                            @if ($s->status === 'crawling' || $s->status === 'queued')
                                <span class="text-amber-500">● {{ __('wayback.in_progress') }}</span>
                            @endif
                        </div>
                        </div>
                    </a>
                    @endforeach
                </div>
            @endforeach
        @endif

        <p class="text-gray-500 text-sm mt-10 border-t border-gray-800 pt-5">
            {{ __('wayback.footer') }} <a href="{{ route('contact') }}" class="text-amber-400 hover:text-amber-300">{{ __('wayback.contact') }}</a>.
        </p>
    </div>
</x-layouts.app>
