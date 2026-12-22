<x-filament-widgets::widget>
    <div class="wf-welcome relative overflow-hidden rounded-2xl border border-amber-500/20 bg-gradient-to-br from-zinc-900 via-zinc-900 to-amber-950/60 p-6 shadow-lg">
        <div class="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-amber-500/10 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 left-1/3 h-56 w-56 rounded-full bg-orange-600/10 blur-3xl"></div>

        <div class="relative flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-4">
                <img src="{{ asset('images/wolffiles_logo.png') }}" alt="" class="hidden h-14 w-auto drop-shadow sm:block">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-amber-400/80">{{ $date }}</p>
                    <h2 class="mt-1 text-2xl font-bold text-white md:text-3xl">
                        {{ $greeting }}{{ $name ? ', ' . $name : '' }}
                    </h2>
                    <p class="mt-1 text-sm text-zinc-400">
                        {{ __('Welcome to the Wolffiles control center.') }}
                        <span class="ml-1 inline-flex items-center rounded-full bg-white/5 px-2 py-0.5 font-mono text-xs text-zinc-300 ring-1 ring-white/10">v{{ $version }}</span>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                @foreach ($links as $link)
                    <a href="{{ $link['url'] }}"
                       class="inline-flex items-center gap-2 rounded-xl bg-white/5 px-4 py-2 text-sm font-medium text-zinc-100 ring-1 ring-white/10 transition hover:bg-amber-500 hover:text-zinc-950 hover:ring-amber-400">
                        <x-filament::icon :icon="$link['icon']" class="h-4 w-4" />
                        {{ $link['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
