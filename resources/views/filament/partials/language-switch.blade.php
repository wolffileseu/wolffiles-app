<div class="wf-lang-switch hidden items-center gap-0.5 rounded-lg bg-gray-100 p-0.5 ring-1 ring-gray-200 sm:flex dark:bg-white/5 dark:ring-white/10" role="group" aria-label="{{ __('Language') }}">
    @foreach ($locales as $code => [$name, $short])
        <a href="{{ request()->fullUrlWithQuery(['admin_lang' => $code]) }}"
           title="{{ $name }}"
           @class([
               'rounded-md px-2 py-1 text-xs font-semibold tracking-wide transition',
               'bg-amber-500 text-zinc-950 shadow-sm' => $current === $code,
               'text-gray-500 hover:text-gray-950 dark:text-zinc-400 dark:hover:text-white' => $current !== $code,
           ])>{{ $short }}</a>
    @endforeach
</div>
