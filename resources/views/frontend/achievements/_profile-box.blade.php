{{-- Alle verdienten Abzeichen im Profil, im eigenen auch das nächste Ziel --}}
@php
    $own = auth()->id() === $user->id;
    $earned = $user->badges->sortBy([['tier', 'desc'], ['pivot.earned_at', 'desc']])->values();
@endphp
@if($own || $earned->isNotEmpty())
<section class="bg-gray-800 border border-gray-700 rounded-lg" aria-labelledby="badges-heading">
    <h2 id="badges-heading" class="px-4 py-3 border-b border-gray-700 text-xs font-semibold uppercase tracking-widest text-gray-400 flex items-center justify-between">
        <span class="sb-accent">{{ __('badges.title') }}</span>
        @if($earned->isNotEmpty())<span class="font-mono text-amber-400">{{ $earned->count() }}</span>@endif
    </h2>
    <div class="p-3">
        @if($earned->isNotEmpty())
            <ul class="grid grid-cols-5 gap-y-2 justify-items-center">
                @foreach($earned as $i => $badge)
                    @php
                        $date = $badge->pivot?->earned_at ? __('badges.earned_on', ['date' => Illuminate\Support\Carbon::parse($badge->pivot->earned_at)->isoFormat(__('badges.date_format'))]) : '';
                        $hidden = $badge->hiddenFor(auth()->user());
                        [$name, $hint] = $hidden ? [__('badges.secret_name'), __('badges.secret_desc')] : [$badge->label(), $badge->hint()];
                    @endphp
                    {{-- Der Hinweis öffnet am Rand nach innen, damit er am Handy im Bild bleibt --}}
                    <li class="relative group w-full flex justify-center">
                        <a href="{{ route('achievements.index') }}{{ $hidden ? '' : '#'.$badge->slug }}" class="rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400" aria-label="{{ $name }}. {{ $hint }} {{ $date }}"><x-badge-medal :badge="$badge" :locked="$hidden" aria-hidden="true" /></a>
                        <div aria-hidden="true" class="hidden group-hover:block group-focus-within:block absolute z-20 top-full mt-1 w-52 p-3 rounded-lg bg-gray-900 border border-gray-600 shadow-xl text-xs text-gray-300 pointer-events-none {{ ['left-0', 'left-0', 'left-1/2 -translate-x-1/2', 'right-0', 'right-0'][$i % 5] }}">
                            <p class="text-sm font-semibold text-white">{{ $name }}</p>
                            <p class="mt-1">{{ $hint }}</p>
                            <p class="mt-1 text-gray-400">{{ $date }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-gray-400">{{ __('badges.none_earned') }}</p>
        @endif
        @if($own)
            @include('frontend.achievements._goals', ['heading' => __('badges.next_goal'), 'level' => 'h3', 'groups' => App\Services\AchievementService::overview($user), 'limit' => 1, 'class' => 'grid'])
        @endif
        <a href="{{ route('achievements.index') }}" class="inline-block mt-3 text-sm text-amber-400 hover:text-amber-300">{{ __('badges.all_badges') }} <span aria-hidden="true">→</span></a>
    </div>
</section>
@endif
