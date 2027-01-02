<x-layouts.app :title="__('site.rankings')">
<div class="max-w-7xl mx-auto px-4 py-8">
    <div class="flex flex-wrap items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-amber-500">{{ __('site.rankings') }}</h1>
            <p class="text-gray-400 mt-1">{{ __('site.top_servers_players_over_the_last_30_days') }}</p>
        </div>
        <a href="{{ route('tracker.index') }}" class="text-amber-400 hover:text-amber-300">&larr; {{ __('site.back_to_tracker') }}</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- ============ SERVERS CARD ============ --}}
        <div class="bg-gray-800 rounded-lg overflow-hidden">
            <div class="px-5 py-4 bg-gray-900/60 border-b border-gray-700">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-semibold text-white">🖥️ {{ __('site.top_servers') }}</h2>
                    <a href="{{ route('tracker.rankings.servers') }}"
                       class="text-sm text-amber-400 hover:text-amber-300">{{ __('site.view_all') }} &rarr;</a>
                </div>
            </div>

            @foreach(['et' => 'Enemy Territory', 'rtcw' => 'Return to Castle Wolfenstein'] as $fam => $famLabel)
            <div class="p-5 {{ $fam === 'et' ? 'border-b border-gray-700/50' : '' }}">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-amber-400 uppercase tracking-wider">{{ $famLabel }}</h3>
                    <a href="{{ route('tracker.rankings.servers', ['game' => $fam]) }}"
                       class="text-xs text-gray-400 hover:text-amber-300">{{ __('site.more') }} &rarr;</a>
                </div>
                @forelse($data[$fam]['servers'] as $s)
                <a href="{{ route('tracker.server.show', $s->server_id) }}"
                   class="flex items-center gap-3 py-2 px-2 rounded hover:bg-gray-700/50 transition">
                    <span class="text-gray-500 w-6 text-center text-sm font-bold">#{{ $s->rank }}</span>
                    <span class="flex-1 text-sm text-gray-200 truncate">{{ $s->hostname_clean ?? __('site.unknown_server') }}</span>
                    <span class="text-xs text-gray-400 whitespace-nowrap">{{ __('site.avg_peak', ['avg' => number_format($s->avg_players_30d, 1), 'max' => $s->peak_players_30d]) }}</span>
                </a>
                @empty
                <p class="text-sm text-gray-500 italic py-2">{{ __('site.no_data_yet') }}</p>
                @endforelse
            </div>
            @endforeach
        </div>

        {{-- ============ PLAYERS CARD ============ --}}
        <div class="bg-gray-800 rounded-lg overflow-hidden">
            <div class="px-5 py-4 bg-gray-900/60 border-b border-gray-700">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-semibold text-white">🎮 {{ __('site.top_players') }}</h2>
                    <a href="{{ route('tracker.rankings.players') }}"
                       class="text-sm text-amber-400 hover:text-amber-300">{{ __('site.view_all') }} &rarr;</a>
                </div>
            </div>

            @foreach(['et' => 'Enemy Territory', 'rtcw' => 'Return to Castle Wolfenstein'] as $fam => $famLabel)
            <div class="p-5 {{ $fam === 'et' ? 'border-b border-gray-700/50' : '' }}">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-amber-400 uppercase tracking-wider">{{ $famLabel }}</h3>
                    <a href="{{ route('tracker.rankings.players', ['game' => $fam]) }}"
                       class="text-xs text-gray-400 hover:text-amber-300">{{ __('site.more') }} &rarr;</a>
                </div>
                @forelse($data[$fam]['players'] as $p)
                <a href="{{ route('tracker.player.show', $p->player_id) }}"
                   class="flex items-center gap-3 py-2 px-2 rounded hover:bg-gray-700/50 transition">
                    <span class="text-gray-500 w-6 text-center text-sm font-bold">#{{ $p->rank }}</span>
                    @if($p->country_code)
                    <img width="16" height="12" loading="lazy" src="/images/flags/{{ strtolower($p->country_code) }}.svg" class="w-4 h-3 rounded-sm" alt="{{ __('site.country_flag', ['country' => strtoupper($p->country_code)]) }}">
                    @endif
                    <span class="flex-1 text-sm text-gray-200 truncate">{!! (!empty($rawNames[$p->player_id] ?? null) ? \App\Services\Tracker\ColorCodeService::toHtml($rawNames[$p->player_id]) : ($p->name_html ?? e($p->name_clean ?? __('site.unknown')))) !!}</span>
                    <span class="text-xs text-gray-400 whitespace-nowrap">
                        {{ (int)($p->playtime_minutes_30d / 60) }}h
                        @if($p->elo_rating) · ELO {{ $p->elo_rating }} @endif
                    </span>
                </a>
                @empty
                <p class="text-sm text-gray-500 italic py-2">{{ __('site.no_data_yet') }}</p>
                @endforelse
            </div>
            @endforeach
        </div>
    </div>

    {{-- ============ WEAPON MASTERY TEASER ============ --}}
    <div class="mt-6">
        <a href="{{ route('tracker.weapons.index') }}"
           class="block bg-gray-800 hover:bg-gray-750 rounded-lg overflow-hidden group transition">
            <div class="px-5 py-4 bg-gray-900/60 border-b border-gray-700/60 flex items-center justify-between">
                <h2 class="text-xl font-semibold text-white flex items-center gap-2">
                    <span>⚔️</span> {{ __('site.weapon_mastery') }}
                </h2>
                <span class="text-sm text-amber-400 group-hover:text-amber-300">{{ __('site.explore_all_weapons') }} &rarr;</span>
            </div>
            <div class="p-5">
                <p class="text-sm text-gray-400 mb-4">
                    {{ __('site.global_leaderboards_per_weapon_kills_accuracy') }}
                </p>

                @php
                    $topWeapons = \DB::table('tracker_player_weapon_stats')
                        ->selectRaw('weapon_bit, SUM(total_kills) as kills, COUNT(DISTINCT player_id) as players')
                        ->groupBy('weapon_bit')
                        ->orderByDesc('kills')
                        ->limit(5)
                        ->get();
                @endphp

                @if($topWeapons->count() > 0)
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
                    @foreach($topWeapons as $tw)
                        @php $w = \App\Services\Tracker\WeaponRegistry::get($tw->weapon_bit); @endphp
                        @if($w)
                        <div class="flex items-center gap-3 bg-gray-900/60 rounded-lg p-3">
                            <div class="flex-shrink-0 w-10 h-10 flex items-center justify-center">
                                <img loading="lazy" src="{{ asset('img/tracker/weapons/'.$w['icon']) }}"
                                     alt="{{ $w['name'] }}"
                                     class="max-h-6 max-w-[70%] object-contain"
                                     style="filter: brightness(0.85) sepia(0.8) hue-rotate(355deg) saturate(2);">
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-sm text-white font-semibold truncate">{{ $w['name'] }}</div>
                                <div class="text-xs text-gray-500">
                                    <span class="text-amber-500 font-mono">{{ number_format($tw->kills) }}</span> {{ __('site.kills_lower') }}
                                </div>
                            </div>
                        </div>
                        @endif
                    @endforeach
                </div>
                @else
                <p class="text-sm text-gray-500 italic">{{ __('site.no_weapon_data_yet_stats_populate_as_enhanced') }}</p>
                @endif
            </div>
        </a>
    </div>

    @if($lastComputed)
    <p class="text-xs text-gray-500 mt-6 text-center">{{ __('site.last_computed_when', ['when' => \Carbon\Carbon::parse($lastComputed)->diffForHumans()]) }}</p>
    @endif
</div>
</x-layouts.app>
