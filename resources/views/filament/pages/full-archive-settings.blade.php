<x-filament-panels::page>
    <x-filament::section :heading="__('Geheimer Link')">
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">
            {{ __('Diesen Link kannst du an Leute weitergeben. Er ist nirgends auf der Seite verlinkt und wird nicht von Suchmaschinen erfasst.') }}
        </p>
        <div class="flex flex-wrap items-center gap-2" x-data="{ copied: false, link: @js($link) }">
            <code class="flex-1 min-w-0 break-all rounded-lg bg-gray-100 dark:bg-white/5 px-3 py-2 text-sm">{{ $link }}</code>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-clipboard"
                x-on:click="navigator.clipboard.writeText(link); copied = true; setTimeout(() => copied = false, 2000)">
                <span x-text="copied ? @js(__('Kopiert')) : @js(__('Kopieren'))"></span>
            </x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square" tag="a" :href="$link" target="_blank">
                {{ __('Öffnen') }}
            </x-filament::button>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('Status')">
        <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Letzter Stand') }}</dt>
                <dd class="text-lg font-semibold">
                    {{ isset($state['built_at']) ? \Illuminate\Support\Carbon::parse($state['built_at'])->timezone(config('app.timezone'))->format('d.m.Y H:i') : __('– noch nie gebaut –') }}
                </dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Dateien') }}</dt>
                <dd class="text-lg font-semibold">{{ number_format($state['files'] ?? 0, 0, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Größe') }}</dt>
                <dd class="text-lg font-semibold">{{ isset($state['size']) ? number_format($state['size'] / 1024 ** 3, 1, ',', '.') . ' GB' : '–' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('Downloads gestartet') }}</dt>
                <dd class="text-lg font-semibold">{{ number_format($downloads, 0, ',', '.') }}</dd>
            </div>
        </dl>

        @if ($building)
            <p class="mt-4 text-sm font-medium text-warning-600 dark:text-warning-400">{{ __('Das Archiv wird gerade gebaut …') }}</p>
        @elseif ($requested)
            <p class="mt-4 text-sm font-medium text-warning-600 dark:text-warning-400">{{ __('Neubau angefordert – startet innerhalb von 5 Minuten.') }}</p>
        @endif

        @if (!empty($state['missing']))
            <details class="mt-4 text-sm">
                <summary class="cursor-pointer text-danger-600 dark:text-danger-400">{{ __(':count Dateien fehlen auf dem Speicher und sind nicht im Archiv', ['count' => count($state['missing'])]) }}</summary>
                <ul class="mt-2 list-disc pl-5 text-gray-500 dark:text-gray-400">
                    @foreach (array_slice($state['missing'], 0, 200) as $m)
                        <li>{{ $m }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
            {{ __('Automatischer Neubau jede Nacht um 0:00 Uhr – nur wenn seit dem letzten Stand Dateien dazugekommen, geändert oder entfernt wurden.') }}
        </p>
    </x-filament::section>
</x-filament-panels::page>
