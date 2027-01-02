{{-- Die nächsten Ziele aus AchievementService::overview(): je Gruppe die nächste Stufe, am weitesten fortgeschrittene zuerst.
     Was schon erreicht ist, vergibt der nächste Lauf und ist kein Ziel mehr. Ohne Ziele auch keine Überschrift. --}}
@php
    $number = fn ($n) => number_format($n, 0, __('badges.decimal'), __('badges.thousands'));
    $goals = collect($groups)
        ->map(fn ($steps) => collect($steps)->first(fn ($s) => ! $s['earned_at'] && ! $s['badge']->is_secret && $s['value'] < $s['target']))
        ->filter(fn ($s) => $s && (Lang::has('badges.more.'.$s['badge']->criteria_type) || in_array($s['badge']->criteria_type, ['profile_complete', 'player_claimed'], true)))
        ->sortBy([['percent', 'desc'], ['target', 'asc']])
        ->take($limit ?? 3);
@endphp
@if($goals->isNotEmpty())
    <{{ $level }} class="text-sm font-semibold text-gray-300 mt-5 mb-3">{{ $heading }}</{{ $level }}>
    <ul class="{{ $class ?? 'grid gap-3 md:grid-cols-3' }}">
        @foreach($goals as $goal)
            @php
                $left = $goal['target'] - $goal['value'];
                $more = 'badges.more.'.$goal['badge']->criteria_type;
            @endphp
            <li class="flex items-center gap-3 min-w-0 bg-gray-900 border border-gray-700 rounded-lg p-3">
                <x-badge-medal :badge="$goal['badge']" :locked="true" aria-hidden="true" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-white break-words">{{ $goal['badge']->label() }}</p>
                    <p class="text-xs text-gray-300 mt-0.5">{{ Lang::has($more) ? trans_choice($more, $left, ['count' => $number($left)]) : $goal['badge']->hint() }}</p>
                    @include('frontend.achievements._bar', ['percent' => $goal['percent'], 'label' => $goal['badge']->label(), 'text' => $number($goal['value']).' / '.$number($goal['target'])])
                </div>
            </li>
        @endforeach
    </ul>
@endif
