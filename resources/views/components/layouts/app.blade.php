<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Titel, Beschreibung, canonical, hreflang, robots, Open Graph und strukturierte Daten --}}
    @php $head = \App\Services\SeoService::resolve($seo ?? [], $title ?? null); @endphp
    @include('components.seo-meta', ['head' => $head])
    @include('partials.favicon')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/easter-egg.css') }}">
    {{-- Performance: Preconnect to S3 for faster image loading --}}
    <link rel="preconnect" href="https://cdn.wolffiles.eu" crossorigin>
    <link rel="dns-prefetch" href="https://cdn.wolffiles.eu">
    
    {{-- Preload critical font if used --}}
    <meta name="theme-color" content="#1f2937">
</head>
<body class="bg-gray-900 text-gray-100 min-h-screen flex flex-col relative">

    {{-- Wallpaper Background (auto-detects current route area) --}}
    <x-wallpaper-background />


    {{-- Load header menu --}}
    @php
        $headerMenu = \App\Models\Menu::where('location', 'header')->with(['items' => function($q) {
            $q->whereNull('parent_id')->where('is_active', true)->orderBy('sort_order')->with(['children' => function($q2) {
                $q2->where('is_active', true)->orderBy('sort_order');
            }]);
        }])->first();
    @endphp

    {{-- Navigation --}}
    <nav class="bg-gray-800 border-b border-gray-700 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <div class="flex items-center space-x-4 lg:space-x-6 min-w-0">
                    <a href="{{ route('home') }}" class="flex-shrink min-w-0 relative inline-block">
                        <img src="{{ asset('images/wolffiles_logo.png') }}" alt="Wolffiles.eu" class="relative h-7 sm:h-10 w-auto max-w-full" width="200" height="40">
                        @include('components.seasonal-logo')
                    </a>
                    <div class="hidden md:flex space-x-1">
                        @if($headerMenu)
                            @foreach($headerMenu->items as $item)
                                @if($item->children->isNotEmpty())
                                    <div class="relative" x-data="{ dropOpen: false }" @mouseenter="dropOpen = true" @mouseleave="dropOpen = false">
                                        <a href="{{ $item->resolved_url }}"
                                           class="text-gray-300 hover:text-amber-400 px-3 py-2 text-sm font-medium transition-colors flex items-center space-x-1">
                                            <span>{{ $item->title_translations[app()->getLocale()] ?? $item->title }}</span>
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                        </a>
                                        <div x-show="dropOpen" x-cloak
                                             x-transition:enter="transition ease-out duration-150"
                                             x-transition:enter-start="opacity-0 -translate-y-1"
                                             x-transition:enter-end="opacity-100 translate-y-0"
                                             x-transition:leave="transition ease-in duration-100"
                                             x-transition:leave-start="opacity-100"
                                             x-transition:leave-end="opacity-0"
                                             class="absolute left-0 mt-0 w-48 bg-gray-800 rounded-md shadow-lg border border-gray-700 py-1 z-50">
                                            @foreach($item->children as $child)
                                                <a href="{{ $child->resolved_url }}"
                                                   target="{{ $child->target ?? '_self' }}"
                                                   class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 hover:text-amber-400 transition-colors">
                                                    {{ $child->title_translations[app()->getLocale()] ?? $child->title }}
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <a href="{{ $item->resolved_url }}"
                                       target="{{ $item->target ?? '_self' }}"
                                       class="text-gray-300 hover:text-amber-400 px-3 py-2 text-sm font-medium transition-colors">
                                        {{ $item->title_translations[app()->getLocale()] ?? $item->title }}
                                    </a>
                                @endif
                            @endforeach
                        @endif
                    </div>
                </div>

                <div class="flex items-center flex-shrink-0 space-x-1.5 sm:space-x-3 ml-2">
                    {{-- Ab lg: kompakte Suchleiste --}}
                    <form action="{{ route('files.index') }}" method="GET" class="hidden lg:block">
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-gray-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 1010.5 18a7.5 7.5 0 006.15-3.35z"/>
                                </svg>
                            </span>
                            <input type="text" name="search" placeholder="{{ __('messages.search') }}..."
                                   value="{{ request('search') }}"
                                   class="bg-gray-700 border-gray-600 text-gray-100 rounded-lg pl-9 pr-3 py-2 text-sm focus:ring-amber-500 focus:border-amber-500 w-40 xl:w-56">
                        </div>
                    </form>

                    {{-- Auf sm bis md: Lupe + Click-to-Expand-Dropdown --}}
                    <div x-data="{ open: false }"
                         @keydown.escape.window="open = false"
                         @keydown.window.prevent.cmd.k="open = true; $nextTick(() => $refs.searchInput.focus())"
                         @keydown.window.prevent.ctrl.k="open = true; $nextTick(() => $refs.searchInput.focus())"
                         @click.away="open = false"
                         class="relative hidden sm:block lg:hidden">
                        <button type="button"
                                @click="open = !open; if (open) $nextTick(() => $refs.searchInput.focus())"
                                class="text-gray-300 hover:text-amber-400 p-2 rounded-lg hover:bg-gray-700 transition"
                                aria-label="{{ __('messages.search') }}">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 1010.5 18a7.5 7.5 0 006.15-3.35z"/>
                            </svg>
                        </button>
                        <form x-show="open" x-cloak x-transition
                              action="{{ route('files.index') }}" method="GET"
                              class="absolute right-0 top-full mt-2 z-50">
                            <input type="text" name="search" placeholder="{{ __('messages.search') }}..."
                                   value="{{ request('search') }}"
                                   x-ref="searchInput"
                                   class="bg-gray-700 border border-gray-600 text-gray-100 rounded-lg px-4 py-2 text-sm focus:ring-amber-500 focus:border-amber-500 w-72 shadow-lg">
                        </form>
                    </div>

                    @include('components.locale-switcher', ['alternates' => $head['alternates']])

                    {{-- #21 Theme Toggle --}}
                    @include('components.theme-toggle')

                    {{-- #19 Notification Bell --}}
                    @include('components.notification-bell')

                    {{-- DM (Private Messages) Bell --}}
                    @include('components.dm-bell')

                    @auth
                        <div class="relative" x-data="{ open: false }">
                            <button @click="open = !open" class="text-gray-300 hover:text-white flex items-center space-x-2">
                                <img alt="{{ auth()->user()->name }}" src="{{ auth()->user()->avatar_url }}" class="w-8 h-8 rounded-full" width="32" height="32" loading="lazy">
                                <span class="text-sm hidden sm:inline">{{ auth()->user()->name }}</span>
                            </button>
                            <div x-show="open" @click.away="open = false" x-cloak
                                 class="absolute right-0 mt-2 w-48 bg-gray-800 rounded-md shadow-lg border border-gray-700 py-1">
                                <a href="{{ route('profile.show', auth()->user()) }}" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700">{{ __('messages.profile') }}</a>
                                <a href="{{ route('profile.uploads') }}" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700">{{ __('messages.my_uploads') }}</a>
                                <a href="{{ route('profile.favorites') }}" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700">{{ __('lists.menu') }}</a>
                                <a href="{{ route('profile.settings') }}" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700">{{ __('messages.settings') }}</a>
                                <a href="{{ route('dm.inbox') }}" class="flex items-center justify-between px-4 py-2 text-sm text-gray-300 hover:bg-gray-700">
                                    <span>📬 {{ __('messages.dm_inbox') }}</span>
                                    @if(($dmUnreadCount ?? 0) > 0)
                                        <span class="text-xs bg-amber-500 text-white rounded-full px-2 py-0.5 font-bold">{{ $dmUnreadCount > 9 ? '9+' : $dmUnreadCount }}</span>
                                    @endif
                                </a>
                                <hr class="border-gray-700 my-1">
                                <a href="{{ route('files.upload') }}" class="block px-4 py-2 text-sm text-amber-400 hover:bg-gray-700">{{ __('messages.upload_file') }}</a>
                                @if(auth()->user()->hasRole("clan_leader") || auth()->user()->hasRole("admin") || \App\Models\FastDl\FastDlClan::managedBy(auth()->id())->exists())
                                    <a href="{{ route('clan.fastdl') }}" class="block px-4 py-2 text-sm text-amber-400 hover:bg-gray-700">🖥️ {{ __('site.my_fast_download') }}</a>
                                @endif
                                @if(auth()->user()->isModerator())
                                    <a href="{{ \App\Support\AdminUrl::to() }}" class="block px-4 py-2 text-sm text-amber-400 hover:bg-gray-700">{{ __('site.admin_panel') }}</a>
                                @endif
                                <hr class="border-gray-700 my-1">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button class="block w-full text-left px-4 py-2 text-sm text-gray-300 hover:bg-gray-700">{{ __('messages.logout') }}</button>
                                </form>
                            </div>
                        </div>
                    @else
                        <a href="{{ route('login') }}" class="text-gray-300 hover:text-white text-sm">{{ __('messages.login') }}</a>
                        <a href="{{ route('register') }}" class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors">{{ __('messages.register') }}</a>
                    @endauth
                </div>
            </div>
        </div>

        {{-- Mobile menu --}}
        <div class="border-t border-gray-700"
             x-data="{ mobileOpen: false, isMobile: window.innerWidth < 768 }"
             x-init="window.addEventListener('resize', () => { isMobile = window.innerWidth < 768 })"
             x-show="isMobile" x-cloak>
            <button @click="mobileOpen = !mobileOpen" class="w-full px-4 py-2 text-gray-400 text-sm flex items-center justify-between">
                <span>{{ __('site.menu') }}</span>
                <svg class="w-4 h-4 transition-transform" :class="mobileOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div x-show="mobileOpen" x-cloak class="fixed inset-0 z-50 bg-gray-900 overflow-y-auto overscroll-contain px-4 pb-8 pt-3 space-y-1">
                <div class="flex items-center justify-between mb-3 pb-3 border-b border-gray-700">
                    <span class="text-gray-100 font-medium">{{ __('site.menu') }}</span>
                    <button @click="mobileOpen = false" type="button" class="text-gray-400 hover:text-white p-1">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <form action="{{ route('files.index') }}" method="GET" class="mb-2">
                    <input type="text" name="search" placeholder="{{ __('messages.search') }}..."
                           class="w-full bg-gray-700 border-gray-600 text-gray-100 rounded-lg px-4 py-2 text-sm">
                </form>
                @if($headerMenu)
                    @foreach($headerMenu->items as $item)
                        <a href="{{ $item->resolved_url }}" target="{{ $item->target ?? '_self' }}"
                           class="block text-gray-300 hover:text-amber-400 py-2 text-sm">
                            {{ $item->title_translations[app()->getLocale()] ?? $item->title }}
                        </a>
                        @foreach($item->children as $child)
                            <a href="{{ $child->resolved_url }}" target="{{ $child->target ?? '_self' }}"
                               class="block text-gray-400 hover:text-amber-400 py-1.5 text-sm pl-4">
                                ↳ {{ $child->title_translations[app()->getLocale()] ?? $child->title }}
                            </a>
                        @endforeach
                    @endforeach
                @endif
            </div>
        </div>
    </nav>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="bg-green-800 border border-green-600 text-green-100 px-4 py-3 text-center" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-800 border border-red-600 text-red-100 px-4 py-3 text-center" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)">
            {{ session('error') }}
        </div>
    @endif

    {{-- Content --}}
    <main class="flex-grow">
        {{ $slot }}
    </main>

    {{-- Social Media Sidebar --}}
    @include('components.social-sidebar')

    @auth @include('components.file-list-dialog') @endauth

    {{-- Footer --}}
    <footer class="bg-gray-800 border-t border-gray-700 mt-12">
        <div class="max-w-7xl mx-auto px-4 py-8 sm:px-6 lg:px-8">
            @include('components.partner-sidebar')

            <div class="mt-8 pt-6 border-t border-gray-700">
                @php
                    $footerMenu = \App\Models\Menu::where('location', 'footer')->with(['items' => function($q) { $q->where('is_active', true)->orderBy('sort_order'); }])->first();
                    $onlineTotal = \Illuminate\Support\Facades\Cache::get('online_count', 0);
                    $onlineUsers = \App\Models\User::where('last_activity_at', '>=', now()->subMinutes(15))->count();
                    $onlineTotal = max($onlineTotal, $onlineUsers);
                    $onlineGuests = max(0, $onlineTotal - $onlineUsers);
                    $totalVisitors = \Illuminate\Support\Facades\DB::table('site_stats')->where('key', 'total_visitors')->value('value') ?? 0;
                    $totalPageviews = \Illuminate\Support\Facades\DB::table('site_stats')->where('key', 'total_pageviews')->value('value') ?? 0;
                    $fmt = fn ($n) => number_format((int) $n, 0, ',', app()->getLocale() === 'en' ? ',' : '.');
                    $etQuotes = [
                        '"Enemy weakened!" — Announcer',
                        '"Dynamite planted!" — Engineer',
                        '"I\'m a medic!" — Medic',
                        '"Fire in the hole!" — Engineer',
                        '"Objective reached!" — Announcer',
                        '"We\'ve secured the objective!" — Announcer',
                        '"Need a medic!" — Soldier',
                        '"Defend our objective!" — Commander',
                        '"We need an engineer!" — Commander',
                        '"You have been revived." — Medic',
                        '"Command acknowledged!" — Soldier',
                        '"Mines cleared!" — Engineer',
                        '"Hold your positions!" — Commander',
                        '"Great shot!" — Spotter',
                    ];
                @endphp

                {{-- Links --}}
                @if($footerMenu && $footerMenu->items->isNotEmpty())
                    <nav class="flex flex-wrap justify-center items-center gap-x-1 gap-y-2 text-sm">
                        @foreach($footerMenu->items as $item)
                            @if(! $loop->first)<span class="text-gray-600 px-1" aria-hidden="true">•</span>@endif
                            <a href="{{ $item->resolved_url }}" target="{{ $item->target ?? '_self' }}" class="text-gray-400 hover:text-amber-400 transition px-1 py-0.5">
                                {{ $item->title_translations[app()->getLocale()] ?? $item->title }}
                            </a>
                        @endforeach
                    </nav>
                @endif

                {{-- Zahlen --}}
                <div class="mt-6 grid grid-cols-3 gap-2 sm:gap-4 max-w-2xl mx-auto text-center">
                    <div class="bg-gray-900/60 border border-gray-700 rounded-lg px-2 py-3">
                        <div class="text-lg sm:text-xl font-semibold text-white leading-tight">
                            <span class="inline-block w-2 h-2 rounded-full bg-green-500 align-middle mr-1 -mt-0.5"></span>{{ $fmt($onlineTotal) }}
                        </div>
                        <div class="text-[11px] sm:text-xs text-gray-400 mt-0.5">{{ __('site.online_lower') }}</div>
                        <div class="text-[10px] sm:text-[11px] text-gray-500 mt-0.5">{{ $fmt($onlineUsers) }} {{ __('messages.footer_members') }} · {{ $fmt($onlineGuests) }} {{ __('messages.footer_guests') }}</div>
                    </div>
                    <div class="bg-gray-900/60 border border-gray-700 rounded-lg px-2 py-3">
                        <div class="text-lg sm:text-xl font-semibold text-white leading-tight">{{ $fmt($totalVisitors) }}</div>
                        <div class="text-[11px] sm:text-xs text-gray-400 mt-0.5">{{ __('messages.footer_visitors') }}</div>
                    </div>
                    <div class="bg-gray-900/60 border border-gray-700 rounded-lg px-2 py-3">
                        <div class="text-lg sm:text-xl font-semibold text-white leading-tight">{{ $fmt($totalPageviews) }}</div>
                        <div class="text-[11px] sm:text-xs text-gray-400 mt-0.5">{{ __('messages.footer_pageviews') }}</div>
                    </div>
                </div>

                {{-- ET-Zitat --}}
                <div class="text-center mt-5 text-gray-500 text-xs italic">{{ $etQuotes[array_rand($etQuotes)] }}</div>

                {{-- Copyright + Version --}}
                <div class="mt-6 pt-5 border-t border-gray-700/60 text-center space-y-1">
                    <div class="text-gray-400 text-sm">&copy; {{ date('Y') }} Wolffiles.eu &mdash; {{ __('messages.footer_text') }}</div>
                    <div class="text-xs text-gray-500">Wolffiles CMS &mdash; v.{{ config('app.version') }}</div>
                </div>
            </div>
        </div>
        {{-- Platz für den Effekte-Knopf unten links und die Browserleiste auf dem Handy --}}
        <div class="h-20 sm:h-14" style="padding-bottom: env(safe-area-inset-bottom)"></div>
    </footer>

    {{-- Cookie Consent --}}
    {{-- Flash-Notifications (global) --}}
    @if(session('success'))
    <div x-data="{ show: true }"
         x-show="show"
         x-init="setTimeout(() => show = false, 6000)"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="opacity-100 translate-x-0"
         x-transition:leave-end="opacity-0 translate-x-4"
         class="fixed top-20 right-4 z-50 max-w-md bg-green-600/95 backdrop-blur border border-green-500 text-white px-5 py-4 rounded-lg shadow-xl flex items-start gap-3">
        <svg class="w-5 h-5 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
        <div class="flex-1 text-sm leading-relaxed">{{ session('success') }}</div>
        <button @click="show = false" class="text-white/70 hover:text-white" aria-label="{{ __('site.close') }}">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>
    @endif

    @if(session('error'))
    <div x-data="{ show: true }"
         x-show="show"
         x-init="setTimeout(() => show = false, 8000)"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="opacity-100 translate-x-0"
         x-transition:leave-end="opacity-0 translate-x-4"
         class="fixed top-20 right-4 z-50 max-w-md bg-red-600/95 backdrop-blur border border-red-500 text-white px-5 py-4 rounded-lg shadow-xl flex items-start gap-3">
        <svg class="w-5 h-5 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <div class="flex-1 text-sm leading-relaxed">{{ session('error') }}</div>
        <button @click="show = false" class="text-white/70 hover:text-white" aria-label="{{ __('site.close') }}">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
    </div>
    @endif

    
    @include('components.cookie-consent')

    {{-- Saisonale Effekte (Schnee, Feuerwerk, Ostern …) --}}
    @include('components.seasonal')

    {{-- Easter Egg --}}
    <script src="{{ asset('js/easter-egg.js') }}?v={{ filemtime(public_path('js/easter-egg.js')) }}" defer></script>

    {{-- Scripts --}}
    {{-- Browser Extension Promo (Chrome/Brave) --}}
    <x-extension-promo />

    @stack('scripts')
    @include('components.heatmap-tracker')
    @livewireScriptConfig
<script>
(function () {
    var t = document.querySelector('meta[name="csrf-token"]');
    function ping() {
        if (document.visibilityState !== 'visible') return;
        fetch('{{ route('online.ping', [], false) }}', { method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'X-CSRF-TOKEN': t ? t.content : '', 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
    }
    setTimeout(ping, 2000);
    setInterval(ping, 5 * 60 * 1000);
})();
</script>
</body>
</html>
