<x-layouts.app :title="__('site.weapon_mastery')">
<div class="max-w-7xl mx-auto px-4 py-8">

    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-amber-500">{{ __('site.weapon_mastery') }}</h1>
            <p class="text-gray-400 text-sm mt-1">{{ __('site.global_leaderboards_kills_accuracy_headshots') }}</p>
        </div>
        <nav class="text-sm text-gray-400 space-x-4">
            <a href="{{ route('tracker.rankings') }}" class="hover:text-amber-400 transition">← {{ __('site.rankings') }}</a>
        </nav>
    </div>

    {{-- Wall of Fame: rotating hero band --}}
    @if(count($kings) > 0)
    <div
        x-data="{
            kings: {{ \Illuminate\Support\Js::from(collect($kings)->map(fn($k,$bit)=>[
                'bit' => $bit,
                'weapon_name' => \App\Services\Tracker\WeaponRegistry::name((int)$bit),
                'weapon_slug' => \App\Services\Tracker\WeaponRegistry::slug((int)$bit),
                'icon' => \App\Services\Tracker\WeaponRegistry::iconUrl((int)$bit),
                'player_id' => $k->player_id,
                'player_name_html' => $k->name_html ?: e($k->name_clean),
                'kills' => $k->total_kills,
                'headshots' => $k->total_headshots,
                'accuracy' => round($k->accuracy_bp / 100, 1),
            ])->values()->all()) }},
            idx: 0,
            start() {
                setInterval(() => { this.idx = (this.idx + 1) % this.kings.length; }, 4500);
            }
        }"
        x-init="start()"
        class="relative overflow-hidden rounded-lg bg-gray-800 mb-10"
    >
        {{-- Diagonal accent stripes --}}
        <div class="absolute inset-0 opacity-[0.03] pointer-events-none bg-[repeating-linear-gradient(45deg,transparent,transparent_20px,#f59e0b_20px,#f59e0b_21px)]"></div>

        <div class="relative px-8 py-10 md:px-14 md:py-14">
            <div class="text-xs uppercase tracking-[0.4em] text-amber-500/80 mb-3">◈ {{ __('messages.wall_of_fame') }}</div>

            <div class="relative min-h-[12rem] md:min-h-[12rem]">
            <template x-for="(k, i) in kings" :key="k.bit">
                <div
                    x-show="idx === i"
                    x-transition:enter="transition ease-out duration-700"
                    x-transition:enter-start="opacity-0 transform translate-y-4"
                    x-transition:enter-end="opacity-100 transform translate-y-0"
                    x-transition:leave="transition ease-in duration-300 absolute inset-0"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="flex flex-col md:flex-row items-center gap-8"
                >
                    <div class="flex-shrink-0 w-32 h-32 md:w-48 md:h-48 flex items-center justify-center bg-gray-900/60 rounded-lg p-4">
                        <img :src="k.icon" :alt="k.weapon_name" class="w-full h-full object-contain filter drop-shadow-[0_0_20px_rgba(245,158,11,0.5)]" style="max-height: 16px; filter: brightness(0.9) sepia(1) hue-rotate(5deg) saturate(4);">
                    </div>
                    <div class="flex-1 text-center md:text-left">
                        <div class="text-sm uppercase tracking-widest text-gray-500 mb-1" x-text="@js(__('site.name_master', ['name' => '#N#'])).replace('#N#', k.weapon_name)"></div>
                        <a :href="'/players/' + k.player_id" class="inline-block text-4xl md:text-5xl font-bold text-white hover:text-amber-400 transition" x-html="k.player_name_html"></a>
                        <div class="flex flex-wrap gap-6 mt-4 justify-center md:justify-start">
                            <div>
                                <div class="text-3xl font-bold text-amber-500" x-text="k.kills.toLocaleString()"></div>
                                <div class="text-xs uppercase tracking-wider text-gray-500">{{ __('messages.kills') }}</div>
                            </div>
                            <div>
                                <div class="text-3xl font-bold text-red-400" x-text="k.headshots.toLocaleString()"></div>
                                <div class="text-xs uppercase tracking-wider text-gray-500">{{ __('site.headshots') }}</div>
                            </div>
                            <div>
                                <div class="text-3xl font-bold text-emerald-400" x-text="k.accuracy + '%'"></div>
                                <div class="text-xs uppercase tracking-wider text-gray-500">{{ __('site.accuracy') }}</div>
                            </div>
                        </div>
                        <a :href="'/tracker/weapons/' + k.weapon_slug" class="inline-flex items-center gap-1 mt-5 text-xs text-amber-500/70 hover:text-amber-400 transition">
                            {{ __('site.view_full_leaderboard') }} →
                        </a>
                    </div>
                </div>
            </template>
            </div>

            {{-- Pagination dots --}}
            <div class="flex justify-center gap-1.5 mt-8">
                <template x-for="(k, i) in kings" :key="k.bit">
                    <button @click="idx = i"
                            :class="idx === i ? 'bg-amber-500 w-6' : 'bg-gray-700 w-1.5'"
                            class="h-1.5 rounded-full transition-all duration-300"></button>
                </template>
            </div>
        </div>
    </div>
    @endif

    {{-- Weapon Grid, grouped by category --}}
    @foreach($groups as $categoryKey => $weapons)
        @php
            $categoryHasData = collect($weapons)->contains(fn($_, $bit) => isset($totals[$bit]) && $totals[$bit]->global_kills > 0);
        @endphp
        @if($categoryHasData)
        <section class="mb-10">
            <h2 class="text-sm uppercase tracking-[0.3em] text-gray-500 mb-4 flex items-center gap-3">
                <span class="h-px bg-gradient-to-r from-amber-500/40 to-transparent flex-1"></span>
                <span>{{ \App\Services\Tracker\WeaponRegistry::categoryLabel($categoryKey) }}</span>
                <span class="h-px bg-gradient-to-l from-amber-500/40 to-transparent flex-1"></span>
            </h2>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
                @foreach($weapons as $bit => $weapon)
                    @php $stat = $totals[$bit] ?? null; @endphp
                    <a href="{{ route('tracker.weapons.show', $weapon['slug']) }}"
                       class="group relative block rounded-lg bg-gray-800 hover:bg-gray-750 transition overflow-hidden">

                        {{-- Side indicator: tiny colored dot --}}
                        @if($weapon['side'] !== 'both')
                        <div class="absolute top-2 right-2 w-1.5 h-1.5 rounded-full
                                    {{ $weapon['side'] === 'axis' ? 'bg-red-500/70' : 'bg-blue-500/70' }}"></div>
                        @endif

                        <div class="p-4">
                            <div class="flex items-center justify-center h-10 mb-3">
                                <img loading="lazy" src="{{ asset('img/tracker/weapons/'.$weapon['icon']) }}"
                                     alt="{{ $weapon['name'] }}"
                                     class="object-contain opacity-60 group-hover:opacity-100 transition group-hover:drop-shadow-[0_0_8px_rgba(245,158,11,0.6)]"
                                     style="max-height: 16px; filter: brightness(0.85) sepia(0.8) hue-rotate(355deg) saturate(2);">
                            </div>
                            <div class="text-white font-semibold text-sm truncate">{{ $weapon['name'] }}</div>
                            @if($stat && $stat->global_kills > 0)
                                <div class="mt-2 text-xs text-gray-500 space-y-0.5">
                                    <div><span class="text-amber-500 font-mono">{{ number_format($stat->global_kills) }}</span> {{ __('site.kills_lower') }}</div>
                                    <div>{{ $stat->active_players }} {{ \Illuminate\Support\Str::plural('player', $stat->active_players) }}</div>
                                </div>
                            @else
                                <div class="mt-2 text-xs text-gray-600 italic">{{ __('site.no_data_yet_2') }}</div>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
        @endif
    @endforeach

    {{-- Empty-state fallback --}}
    @if(count($kings) === 0)
        <div class="text-center py-16 text-gray-500">
            <p class="text-lg mb-2">{{ __('site.no_weapon_data_yet') }}</p>
            <p class="text-sm">{{ __('site.enhanced_tracker_servers_need_to_report_weapon') }}</p>
        </div>
    @endif

</div>
</x-layouts.app>
