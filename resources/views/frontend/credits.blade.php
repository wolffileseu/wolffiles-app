<x-layouts.app :seo="$seo">
<div class="max-w-4xl mx-auto px-4 py-8">

    <div class="text-center mb-12">
        <h1 class="text-4xl md:text-5xl font-bold mb-4">
            ❤️ <span class="text-amber-500">{{ __('messages.credits_title') }}</span>
        </h1>
        @if($headerText)
            <p class="text-gray-400 text-lg max-w-2xl mx-auto">{{ $headerText }}</p>
        @endif
    </div>

    {{-- Hall of Fame: Gedenktafel --}}
    @if($hall->isNotEmpty())
        @php
            $games = $hall->pluck('game')->unique()->values();
            $gameLabel = ['et' => 'Enemy Territory', 'rtcw' => 'Return to Castle Wolfenstein', 'both' => 'ET & RtCW', 'other' => __('messages.credits_hall_other')];
            $joinPeople = function (array $p) {
                if (count($p) < 2) return implode('', $p);
                return implode(', ', array_slice($p, 0, -1)) . ' ' . __('messages.credits_hall_and') . ' ' . end($p);
            };
        @endphp
        <section class="mb-16" x-data="{ g: 'all' }">
            <div class="text-center mb-8">
                <div class="inline-flex items-center gap-3 mb-2">
                    <span class="h-px w-10 bg-gradient-to-r from-transparent to-amber-500/70"></span>
                    <h2 class="text-2xl sm:text-3xl font-bold tracking-[0.12em] sm:tracking-[0.2em] uppercase whitespace-nowrap" style="background:linear-gradient(180deg,#fde68a,#d97706);-webkit-background-clip:text;background-clip:text;color:transparent">{{ __('messages.credits_hall_title') }}</h2>
                    <span class="h-px w-10 bg-gradient-to-l from-transparent to-amber-500/70"></span>
                </div>
                <p class="text-gray-400 max-w-2xl mx-auto">{{ $hallIntro ?: __('messages.credits_hall_desc') }}</p>

                @if($games->count() > 1)
                    <div class="mt-5 inline-flex flex-wrap justify-center gap-2 text-sm">
                        <button type="button" @click="g = 'all'" :class="g === 'all' ? 'bg-amber-500 text-gray-900 border-amber-500' : 'text-gray-300 border-gray-600 hover:border-amber-500/60'" class="px-3 py-1 rounded-full border transition">{{ __('messages.credits_hall_all') }}</button>
                        @foreach(['et' => 'ET', 'rtcw' => 'RtCW', 'other' => __('messages.credits_hall_other')] as $k => $lbl)
                            @if($games->contains($k) || ($k !== 'other' && $games->contains('both')))
                                <button type="button" @click="g = '{{ $k }}'" :class="g === '{{ $k }}' ? 'bg-amber-500 text-gray-900 border-amber-500' : 'text-gray-300 border-gray-600 hover:border-amber-500/60'" class="px-3 py-1 rounded-full border transition">{{ $lbl }}</button>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="grid sm:grid-cols-2 gap-6">
                @foreach($hall as $h)
                    @php $game = $h['game'] ?? 'other'; @endphp
                    <article x-show="g === 'all' || g === '{{ $game }}' || ('{{ $game }}' === 'both' && (g === 'et' || g === 'rtcw'))"
                             class="relative rounded-xl p-[2px] shadow-lg shadow-black/40"
                             style="background:linear-gradient(135deg,#b45309,#fde68a 30%,#92400e 55%,#fbbf24 80%,#78350f)">
                        <div class="h-full rounded-[10px] px-6 pt-6 pb-5 text-center" style="background:radial-gradient(ellipse at top,#2a2418 0%,#16130d 70%)">
                            {{-- Nieten --}}
                            @foreach(['top-3 left-3','top-3 right-3','bottom-3 left-3','bottom-3 right-3'] as $pos)
                                <span class="absolute {{ $pos }} w-2 h-2 rounded-full" style="background:radial-gradient(circle at 30% 30%,#fde68a,#78350f)"></span>
                            @endforeach

                            @if(!empty($h['in_memoriam']))
                                <div class="mb-3 inline-flex items-center gap-1.5 text-xs uppercase tracking-widest text-amber-200/90">🕯️ {{ __('messages.credits_in_memoriam') }}</div>
                            @endif

                            <div class="h-28 flex items-center justify-center mb-4">
                                @if(!empty($h['logo_src']))
                                    <img src="{{ $h['logo_src'] }}" alt="{{ $h['title'] }}" loading="lazy" class="max-h-28 max-w-full object-contain drop-shadow-[0_2px_6px_rgba(0,0,0,0.8)]">
                                @else
                                    <span class="text-5xl">🏆</span>
                                @endif
                            </div>

                            <h3 class="text-xl font-bold uppercase tracking-wider" style="color:#fde68a;text-shadow:0 1px 0 #000,0 0 12px rgba(251,191,36,0.25)">{{ $h['title'] }}</h3>
                            @if(!empty($h['subtitle']))
                                <p class="text-amber-100/70 text-sm italic mt-1">{{ $h['subtitle'] }}</p>
                            @endif
                            @if(!empty($h['people']))
                                <p class="text-gray-200 mt-3">{{ __('messages.credits_hall_by') }} <span class="font-semibold text-amber-300">{{ $joinPeople($h['people']) }}</span></p>
                            @endif

                            <div class="mt-3 flex flex-wrap justify-center gap-2 text-xs">
                                <span class="px-2 py-0.5 rounded border border-amber-700/60 text-amber-200/80">{{ $gameLabel[$game] ?? $game }}</span>
                                @if(!empty($h['years']))
                                    <span class="px-2 py-0.5 rounded border border-amber-700/60 text-amber-200/80">{{ $h['years'] }}</span>
                                @endif
                            </div>

                            @if(!empty($h['text']))
                                <p class="text-gray-400 text-sm mt-4 leading-relaxed">{{ $h['text'] }}</p>
                            @endif
                            @if(!empty($h['url']))
                                <a href="{{ $h['url'] }}" @if(!str_contains($h['url'], 'wolffiles.eu')) target="_blank" rel="noopener" @endif class="inline-block mt-4 text-sm text-amber-400 hover:text-amber-300 underline underline-offset-4">{{ __('messages.credits_hall_visit') }} →</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @foreach($grouped as $category => $people)
        @php
            $catLabels = [
                'team' => ['label' => __('messages.credits_team'), 'icon' => '👥', 'desc' => __('messages.credits_team_desc')],
                'special' => ['label' => __('messages.credits_special'), 'icon' => '⭐', 'desc' => __('messages.credits_special_desc')],
                'contributor' => ['label' => __('messages.credits_contributors'), 'icon' => '🛠️', 'desc' => __('messages.credits_contributors_desc')],
                'donor' => ['label' => __('messages.credits_donors'), 'icon' => '💰', 'desc' => __('messages.credits_donors_desc')],
                'community' => ['label' => __('messages.credits_community'), 'icon' => '🌍', 'desc' => __('messages.credits_community_desc')],
                'project' => ['label' => __('messages.credits_projects'), 'icon' => '📦', 'desc' => __('messages.credits_projects_desc')],
            ];
            $cat = $catLabels[$category] ?? ['label' => $category, 'icon' => '🏷️', 'desc' => ''];
        @endphp

        <div class="mb-12">
            <div class="flex items-center gap-3 mb-2">
                <span class="text-2xl">{{ $cat['icon'] }}</span>
                <h2 class="text-2xl font-bold text-white">{{ $cat['label'] }}</h2>
            </div>
            @if($cat['desc'])
                <p class="text-gray-500 text-sm mb-6 ml-10">{{ $cat['desc'] }}</p>
            @endif

            <div class="grid sm:grid-cols-2 gap-4">
                @foreach($people as $person)
                <div class="bg-gray-800/50 border border-gray-700 rounded-xl p-5 hover:border-amber-500/30 transition-all">
                    <div class="flex items-start gap-4">
                        @if(!empty($person['avatar_url']))
                            <img width="48" height="48" loading="lazy" src="{{ $person['avatar_url'] }}" alt="{{ $person['name'] }}" class="w-12 h-12 rounded-full object-cover flex-shrink-0 border-2 border-gray-600">
                        @else
                            <div class="w-12 h-12 rounded-full bg-gray-700 flex items-center justify-center flex-shrink-0 text-lg font-bold text-amber-500">
                                {{ strtoupper(substr($person['name'] ?? '?', 0, 1)) }}
                            </div>
                        @endif
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2">
                                @if(!empty($person['url']))
                                    <a href="{{ $person['url'] }}" target="_blank" rel="noopener" class="font-bold text-white hover:text-amber-400 transition-colors truncate">{{ $person['name'] }}</a>
                                    <svg class="w-3 h-3 text-gray-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                @else
                                    <span class="font-bold text-white truncate">{{ $person['name'] }}</span>
                                @endif
                            </div>
                            @if(!empty($person['role']))
                                <p class="text-amber-500/80 text-sm">{{ $person['role'] }}</p>
                            @endif
                            @if(!empty($person['description']))
                                <p class="text-gray-400 text-sm mt-1">{{ $person['description'] }}</p>
                            @endif
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    @endforeach

    @if($grouped->isEmpty())
        <div class="text-center py-12">
            <span class="text-6xl block mb-4">🏗️</span>
            <p class="text-gray-400">{{ __('messages.credits_being_setup') }}</p>
        </div>
    @endif

    @if($footerText)
        <div class="text-center mt-12 pt-8 border-t border-gray-700">
            <p class="text-gray-400 text-lg">{{ $footerText }}</p>
        </div>
    @endif
</div>
</x-layouts.app>
