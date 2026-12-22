@php
    $palette = [
        'amber'  => ['ring' => 'ring-amber-500/30',  'bg' => 'bg-amber-500/10',  'text' => 'text-amber-400',  'dot' => 'bg-amber-400'],
        'red'    => ['ring' => 'ring-red-500/30',    'bg' => 'bg-red-500/10',    'text' => 'text-red-400',    'dot' => 'bg-red-400'],
        'sky'    => ['ring' => 'ring-sky-500/30',    'bg' => 'bg-sky-500/10',    'text' => 'text-sky-400',    'dot' => 'bg-sky-400'],
        'violet' => ['ring' => 'ring-violet-500/30', 'bg' => 'bg-violet-500/10', 'text' => 'text-violet-400', 'dot' => 'bg-violet-400'],
        'zinc'   => ['ring' => 'ring-zinc-500/30',   'bg' => 'bg-zinc-500/10',   'text' => 'text-zinc-300',   'dot' => 'bg-zinc-400'],
    ];
@endphp
<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-bell-alert" icon-color="warning">
        <x-slot name="heading">{{ __('Needs attention') }}</x-slot>
        <x-slot name="description">
            @if ($open === 0)
                {{ __('All done – nothing is waiting for you.') }} 🎉
            @else
                {{ trans_choice(':count area needs a look|:count areas need a look', $open, ['count' => $open]) }}
            @endif
        </x-slot>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @foreach ($items as $item)
                @php $c = $palette[$item['color']] ?? $palette['zinc']; $active = $item['count'] > 0; @endphp
                <a @if ($item['url']) href="{{ $item['url'] }}" @endif
                   @class([
                       'group flex items-center gap-3 rounded-xl p-3 ring-1 transition',
                       $c['ring'] . ' ' . $c['bg'] . ' hover:-translate-y-0.5 hover:shadow-lg' => $active,
                       'ring-white/5 bg-white/[0.02] opacity-60 hover:opacity-100' => ! $active,
                   ])>
                    <span @class(['flex h-10 w-10 shrink-0 items-center justify-center rounded-lg', $c['bg'] . ' ' . $c['text'] => $active, 'bg-white/5 text-zinc-500' => ! $active])>
                        <x-filament::icon :icon="$item['icon']" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $item['label'] }}</span>
                        <span class="block truncate text-xs text-gray-500 dark:text-zinc-400">{{ $item['hint'] }}</span>
                    </span>
                    <span @class(['text-xl font-bold tabular-nums', $c['text'] => $active, 'text-zinc-500' => ! $active])>
                        {{ number_format($item['count'], 0, ',', '.') }}
                    </span>
                </a>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
