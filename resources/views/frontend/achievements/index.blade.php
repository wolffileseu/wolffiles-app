<x-layouts.app :title="__('badges.title')">
@php
    $number = fn ($n, $digits = 0) => number_format($n, $digits, __('badges.decimal'), __('badges.thousands'));
@endphp
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <header class="mb-6">
        <h1 class="text-3xl font-bold text-white">{{ __('badges.title') }}</h1>
        <p class="text-gray-300 mt-2 max-w-3xl">{{ __('badges.subtitle') }}</p>
    </header>

    @if($user)
        <section class="bg-gray-800 border border-gray-700 rounded-lg p-4 sm:p-5 mb-8">
            <p class="text-lg font-semibold text-white">{{ __('badges.progress', ['earned' => $earnedCount, 'total' => $totalCount]) }}</p>
            @include('frontend.achievements._bar', ['percent' => $totalCount ? $earnedCount / $totalCount * 100 : 0, 'label' => __('badges.title'), 'text' => $earnedCount.' / '.$totalCount])
            @include('frontend.achievements._goals', ['heading' => __('badges.next_goals'), 'level' => 'h2'])
        </section>
    @else
        <p class="flex flex-wrap items-center justify-between gap-3 bg-gray-800 border border-gray-700 rounded-lg p-4 mb-8 text-gray-300">
            {{ __('badges.guest_hint') }}
            <a href="{{ route('login') }}" class="bg-amber-600 hover:bg-amber-500 text-gray-900 font-semibold rounded-lg px-4 py-2 text-sm transition-colors">{{ __('messages.login') }}</a>
        </p>
    @endif

    {{-- Gruppen mit vielen Stufen bekommen mehr Breite, kleine teilen sich eine Zeile --}}
    <div class="flex flex-wrap gap-4">
        @foreach($groups as $group => $steps)
            @php
                $steps = collect($steps);
                $next = $user ? $steps->search(fn ($s) => ! $s['earned_at']) : false;
                $groupKey = 'badges.group.'.$group;
            @endphp
            <section class="bg-gray-800 border border-gray-700 rounded-lg p-4 min-w-0 max-w-full" style="flex:{{ $steps->count() }} 1 {{ max(230, $steps->count() * 168) }}px">
                <h2 class="flex items-baseline justify-between gap-3 font-semibold text-amber-400 mb-3">
                    {{ Lang::has($groupKey) ? __($groupKey) : Str::headline($group) }}
                    @if($user && $steps->count() > 1)
                        <span class="text-xs font-normal text-gray-400 tabular-nums">{{ $steps->whereNotNull('earned_at')->count() }} / {{ $steps->count() }}</span>
                    @endif
                </h2>
                <ul class="flex flex-col sm:flex-row sm:flex-wrap gap-x-2 gap-y-4">
                    @foreach($steps as $i => $step)
                        @php
                            $badge = $step['badge'];
                            $earned = (bool) $step['earned_at'];
                            $hidden = $badge->is_secret && ! $earned;
                        @endphp
                        <li @unless($hidden) id="{{ $badge->slug }}" @endunless class="scroll-mt-24 flex sm:flex-col sm:items-center gap-4 sm:gap-2 sm:text-center min-w-0 sm:flex-1 sm:basis-36 sm:px-1">
                            {{-- Gäste sehen alle Medaillen in Farbe, geheime nie --}}
                            <x-badge-medal :badge="$badge" size="lg" :locked="$hidden || ($user && ! $earned)" aria-hidden="true" />
                            <div class="min-w-0 flex-1 w-full" style="text-wrap:balance">
                                <h3 class="text-sm font-semibold break-words {{ $earned || ! $user ? 'text-white' : 'text-gray-300' }}">{{ $hidden ? __('badges.secret_name') : $badge->label() }}</h3>
                                <p class="text-xs text-gray-300 mt-1">{{ $hidden ? __('badges.secret_desc') : $badge->hint() }}</p>
                                @if($earned)
                                    <p class="text-xs text-green-400 mt-1.5"><span aria-hidden="true">✓</span> {{ __('badges.earned_on', ['date' => $step['earned_at']->isoFormat(__('badges.date_format'))]) }}</p>
                                @elseif($user)
                                    <span class="sr-only">{{ __('badges.locked') }}</span>
                                    @if($i === $next && ! $hidden && $step['target'] > 1)
                                        @include('frontend.achievements._bar', ['percent' => $step['percent'], 'label' => $badge->label(), 'text' => $number(min($step['value'], $step['target'])).' / '.$number($step['target'])])
                                    @endif
                                @endif
                                <p class="text-xs text-gray-400 mt-1.5">
                                    @unless($hidden){{ __('badges.tier.'.max(1, min(5, (int) $badge->tier))) }} · @endunless
                                    {{ $step['holders'] ? trans_choice('badges.holders', $step['holders'], ['count' => $number($step['holders'])]) : __('badges.holders_none') }}
                                    @if($step['holders'])
                                        <span class="block">{{ __('badges.rarity', ['percent' => $number(max(.1, $step['share']), $step['share'] < 10 && fmod($step['share'], 1) ? 1 : 0)]) }}</span>
                                    @endif
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</div>
</x-layouts.app>
