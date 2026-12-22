@php
    $dot = ['ok' => 'bg-emerald-400', 'warn' => 'bg-amber-400', 'bad' => 'bg-red-500'];
@endphp
<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-cpu-chip" class="h-full">
        <x-slot name="heading">{{ __('System health') }}</x-slot>
        <x-slot name="description">{{ __('Checked') }} {{ $checked->diffForHumans() }}</x-slot>

        <dl class="divide-y divide-gray-100 text-sm dark:divide-white/5">
            @foreach ($rows as $row)
                <div class="flex items-center justify-between gap-3 py-2">
                    <dt class="flex items-center gap-2 text-gray-500 dark:text-zinc-400">
                        <span class="h-2 w-2 rounded-full {{ $dot[$row['state']] ?? $dot['ok'] }}"></span>
                        {{ $row['label'] }}
                    </dt>
                    <dd class="truncate text-right font-medium text-gray-950 dark:text-white">{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        <p class="mb-2 mt-4 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-zinc-500">{{ __('Queues') }}</p>
        <div class="grid grid-cols-2 gap-2">
            @foreach ($queues as $name => $size)
                <div class="rounded-lg bg-gray-50 px-3 py-2 ring-1 ring-gray-200 dark:bg-white/[0.03] dark:ring-white/5">
                    <div class="text-xs text-gray-500 dark:text-zinc-400">{{ $name }}</div>
                    <div @class([
                        'text-lg font-bold tabular-nums',
                        'text-gray-950 dark:text-white' => $size !== null && $size < 1000,
                        'text-amber-400' => $size !== null && $size >= 1000 && $size < 10000,
                        'text-red-400' => $size !== null && $size >= 10000,
                        'text-zinc-500' => $size === null,
                    ])>{{ $size === null ? '—' : number_format($size, 0, ',', '.') }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
