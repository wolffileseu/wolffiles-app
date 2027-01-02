@php
    // `so` Geschriebenes in den Texten wird zu Code
    $code = fn (string $key) => new \Illuminate\Support\HtmlString(preg_replace('/`([^`]+)`/', '<code>$1</code>', e(__('omnibot.'.$key))));
    $base = $game === 'et' ? [] : ['game' => $game];
    $states = \App\Services\Omnibot\Library::STATES;
@endphp
<x-layouts.app :title="__('omnibot.seo_title_'.$game)" :seo="$seo">

{{-- Der Seitenrahmen gibt kein @stack('styles') aus, darum steht der Stil hier --}}
<style>
    .ob { --bg: transparent; --card: #1f2937; --line: #374151; --text: #e5e7eb; --strong: #fff; --muted: #9ca3af; --link: #fbbf24; --soft: #374151; --code: #111827;
          --ok: #6ee7b7; --warn: #fcd34d; --bad: #fca5a5; color: var(--text); }
    html.light .ob { --bg: #f9fafb; --card: #fff; --line: #d1d5db; --text: #1f2937; --strong: #111827; --muted: #4b5563; --link: #92400e; --soft: #e5e7eb; --code: #f3f4f6;
          --ok: #065f46; --warn: #854d0e; --bad: #991b1b; background: var(--bg); border-radius: 1rem; margin-top: 1rem; margin-bottom: 1rem; }
    .ob h1, .ob h2, .ob h3 { color: var(--strong); }
    .ob h2 { font-size: 1.25rem; font-weight: 700; margin-bottom: .5rem; scroll-margin-top: 7.5rem; }
    .ob-muted { color: var(--muted); }
    .ob a:not(.ob-btn):not(.ob-tab) { color: var(--link); text-decoration: underline; text-underline-offset: 2px; }
    .ob-card { background: var(--card); border: 1px solid var(--line); border-radius: .75rem; }
    .ob code { background: var(--code); border: 1px solid var(--line); border-radius: .3rem; padding: .05rem .35rem; font-size: .85em; overflow-wrap: anywhere; }
    .ob-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; min-height: 2.5rem; min-width: 2.5rem; padding: .3rem .85rem; border-radius: .5rem; background: #b45309; color: #fff; font-weight: 600; font-size: .875rem; }
    .ob-btn:hover { background: #92400e; }
    .ob-plain { background: var(--soft); color: var(--strong); }
    .ob-plain:hover { background: var(--line); }
    .ob-tab { padding: .55rem 1rem; border-radius: .5rem; background: var(--soft); color: var(--strong); font-weight: 600; }
    .ob-tab[aria-current] { background: #b45309; color: #fff; }
    .ob :is(a, button, input, select, textarea, summary):focus-visible, .ob-chip:has(input:focus-visible) { outline: 2px solid var(--link); outline-offset: 2px; }
    .ob-field { background-color: var(--card); color: var(--text); border: 1px solid var(--line); border-radius: .5rem; min-height: 2.75rem; }
    .ob-field::placeholder { color: var(--muted); }
    .ob-chip { display: inline-flex; gap: .4rem; align-items: center; cursor: pointer; border: 1px solid var(--line); background: var(--card); border-radius: 999px; padding: .4rem .85rem; font-size: .875rem; }
    .ob-chip input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .ob-chip:has(input:checked) { border-color: var(--link); box-shadow: inset 0 0 0 1px var(--link); color: var(--strong); }
    .ob-row { display: flex; align-items: center; gap: .75rem; padding: .6rem .75rem; }
    .ob-row + .ob-row { border-top: 1px solid var(--line); }
    .ob-thumb { width: 64px; height: 48px; flex: none; border-radius: .4rem; overflow: hidden; background: var(--soft); display: flex; align-items: center; justify-content: center; }
    .ob-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .ob-name { font-family: ui-monospace, monospace; font-size: .9rem; color: var(--strong); overflow-wrap: anywhere; display: flex; flex-wrap: wrap; gap: .15rem .5rem; align-items: center; }
    .ob-title { font-size: .85rem; overflow-wrap: anywhere; }
    .ob-state { font-family: Figtree, sans-serif; font-size: .7rem; font-weight: 600; border: 1px solid currentColor; border-radius: 999px; padding: 0 .5rem; color: var(--muted); white-space: nowrap; }
    .ob-complete { color: var(--ok); } .ob-no_script, .ob-no_goals, .ob-incomplete { color: var(--warn); } .ob-broken { color: var(--bad); }
    .ob-actions { display: flex; gap: .4rem; flex: none; }
    .ob-list[aria-busy=true] { opacity: .55; }
    .ob details > summary { cursor: pointer; font-weight: 600; padding: .75rem 1rem; color: var(--strong); }
    .ob ol { list-style: decimal; padding-left: 1.25rem; } .ob ol li + li { margin-top: .4rem; }
    .ob-bar { position: sticky; bottom: .75rem; z-index: 20; }
</style>

<div class="ob max-w-5xl mx-auto px-4 py-8 w-full" x-data="omnibotPage()" x-on:click="click($event)">
    <header class="mb-6">
        <h1 class="text-3xl font-bold mb-2">{{ __('omnibot.title') }}</h1>
        <p class="max-w-3xl">{{ __('omnibot.lead') }}</p>
    </header>

    <div class="flex flex-wrap gap-2 mb-4">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('omnibot.game') }}">
            @foreach(['et' => 'Enemy Territory', 'rtcw' => 'Return to Castle Wolfenstein'] as $g => $name)
                <a class="ob-tab" href="{{ route('tools.omnibot', $g === 'et' ? [] : ['game' => $g]) }}" @if($game === $g) aria-current="page" @endif>{{ $name }} ({{ $games[$g] }})</a>
            @endforeach
        </nav>
    </div>

    <div class="flex flex-wrap items-center gap-2 mb-8 text-sm">
        @if($usable)<a class="ob-btn" rel="nofollow" href="{{ route('tools.omnibot.download-all', $base) }}">⬇ {{ __('omnibot.download_all', ['count' => $usable]) }}</a>@endif
        <a class="ob-btn ob-plain" href="#selection">{{ __('omnibot.selection_title') }}</a>
        <a class="ob-btn ob-plain" href="#install">{{ __('omnibot.install_title') }}</a>
        <a class="ob-btn ob-plain" href="#help">{{ __('omnibot.help_title') }}</a>
    </div>

    <section class="mb-10" aria-labelledby="ob-maps">
        <h2 id="ob-maps">{{ __('omnibot.maps_title') }}</h2>
        <form method="GET" action="{{ route('tools.omnibot') }}" x-ref="form" x-on:submit.prevent="load()" x-on:change="load()" class="mb-4">
            @if($game !== 'et')<input type="hidden" name="game" value="{{ $game }}">@endif
            <div class="flex flex-col sm:flex-row gap-3 mb-3">
                <input type="search" name="q" value="{{ $query }}" maxlength="80" x-on:input.debounce.300ms="load()" aria-label="{{ __('omnibot.search') }}" placeholder="{{ __('omnibot.search_placeholder') }}" class="ob-field px-4 flex-1 min-w-0">
                <select name="sort" aria-label="{{ __('omnibot.sort') }}" class="ob-field pl-3 pr-9">
                    @foreach(\App\Services\Omnibot\Catalog::SORTS as $s)<option value="{{ $s }}" @selected($sort === $s)>{{ __('omnibot.sort_'.$s) }}</option>@endforeach
                </select>
                <noscript><button class="ob-btn">{{ __('omnibot.search') }}</button></noscript>
            </div>
            <fieldset class="flex flex-wrap gap-2">
                <legend class="sr-only">{{ __('omnibot.state') }}</legend>
                <label class="ob-chip"><input type="radio" name="state" value="" @checked($state === '')>{{ __('omnibot.state_all') }} <span class="ob-muted">{{ $total }}</span></label>
                @foreach($states as $s)
                    @if($counts[$s] ?? 0)<label class="ob-chip" title="{{ __('omnibot.state_'.$s.'_hint') }}"><input type="radio" name="state" value="{{ $s }}" @checked($state === $s)>{{ __('omnibot.state_'.$s) }} <span class="ob-muted">{{ $counts[$s] }}</span></label>@endif
                @endforeach
            </fieldset>
        </form>
        <p class="sr-only" role="status" x-text="said"></p>
        <div x-ref="list" class="ob-list">@include('frontend.tools.omnibot-list')</div>
        <p x-show="failed" x-cloak role="alert" class="mt-3">{{ __('omnibot.load_failed') }}</p>
        <details class="ob-card mt-4">
            <summary>{{ __('omnibot.states_title') }}</summary>
            <dl class="px-4 pb-4 text-sm space-y-2">
                @foreach($states as $s)<div><dt class="inline"><span class="ob-state ob-{{ $s }}">{{ __('omnibot.state_'.$s) }}</span></dt> <dd class="inline">{{ __('omnibot.state_'.$s.'_hint') }}</dd></div>@endforeach
            </dl>
        </details>
    </section>

    <section class="ob-card p-4 sm:p-6 mb-10" aria-labelledby="selection">
        <h2 id="selection">{{ __('omnibot.selection_title') }}</h2>
        <p class="ob-muted text-sm mb-3">{{ $code('selection_text') }}</p>
        @if(session('omnibot_error'))<p role="alert" class="mb-3 font-semibold">{{ session('omnibot_error') }}</p>@endif
        <form method="POST" action="{{ route('tools.omnibot.selection') }}" x-ref="selection">
            @csrf
            <input type="hidden" name="game" value="{{ $game }}">
            <label for="ob-names" class="block text-sm font-semibold mb-1">{{ __('omnibot.selection_label') }}</label>
            <textarea id="ob-names" name="maps" rows="5" maxlength="50000" x-ref="names" x-on:input.debounce.400ms="check()" spellcheck="false" class="ob-field w-full p-3 font-mono text-sm" placeholder="supply&#10;radar&#10;frostbite">{{ old('maps') }}</textarea>
            <div class="mt-2 text-sm" aria-live="polite" x-show="result" x-cloak>
                <p>{{ __('omnibot.selection_found') }} <strong x-text="result ? result.found.length : 0"></strong></p>
                <p x-show="result && result.missing.length">{{ __('omnibot.selection_missing') }} <span class="font-mono" x-text="result ? result.missing.join(', ') : ''"></span></p>
            </div>
            <button class="ob-btn mt-3">⬇ {{ __('omnibot.selection_button') }}</button>
        </form>
    </section>

    @if($wanted)
        <section class="mb-10" aria-labelledby="wanted">
            <h2 id="wanted">{{ __('omnibot.wanted_title') }}</h2>
            <p class="ob-muted text-sm mb-3">{{ __('omnibot.wanted_text') }}</p>
            <ol class="ob-card ob-rows" style="list-style:none;padding-left:0">
                @foreach($wanted as $i => $w)
                    <li class="ob-row" style="margin-top:0" @if($i >= 10) x-show="allWanted" x-cloak @endif>
                        <span class="ob-muted text-sm w-6 text-right flex-none">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="ob-name"><a href="{{ route('files.show', $w['slug']) }}">{{ $w['name'] }}</a>@if($w['broken'])<span class="ob-state ob-broken">{{ __('omnibot.state_broken') }}</span>@endif</div>
                            <div class="ob-muted text-xs">{{ trans_choice('omnibot.downloads', $w['downloads'], ['count' => $w['downloads']]) }}@if($w['players']) · {{ trans_choice('omnibot.players', $w['players'], ['count' => $w['players']]) }}@endif</div>
                        </div>
                    </li>
                @endforeach
            </ol>
            @if(count($wanted) > 10)<button type="button" class="ob-btn ob-plain mt-3" x-show="! allWanted" x-on:click="allWanted = true">{{ __('omnibot.wanted_more') }}</button>@endif
        </section>
    @endif

    <section class="mb-10" aria-labelledby="install">
        <h2 id="install">{{ __('omnibot.install_title') }}</h2>
        <div class="space-y-3 text-sm">
            @foreach($game === 'rtcw' ? ['rtcw'] : ['etl', 'et260'] as $i => $how)
                <details class="ob-card" @if($i === 0) open @endif>
                    <summary>{{ ['etl' => 'ET: Legacy', 'et260' => 'ET 2.60b', 'rtcw' => 'RtCW'][$how] }}</summary>
                    <ol class="px-4 pb-4 ml-4">
                        @foreach([1, 2, 3] as $step)<li>{{ $code("install_{$how}_{$step}") }}</li>@endforeach
                    </ol>
                </details>
            @endforeach
        </div>
    </section>

    <section class="mb-10" aria-labelledby="help">
        <h2 id="help">{{ __('omnibot.help_title') }}</h2>
        <dl class="ob-card p-4 space-y-3 text-sm">
            @foreach(['none_here', 'none_at_all', 'stand', 'format', 'renamed'] as $h)
                <div><dt class="font-semibold" style="color:var(--strong)">{{ $code("help_{$h}") }}</dt><dd>{{ $code("help_{$h}_answer") }}</dd></div>
            @endforeach
        </dl>
    </section>

    <section class="ob-card p-4 sm:p-6" aria-labelledby="contribute">
        <h2 id="contribute">{{ __('omnibot.contribute_title') }}</h2>
        <p class="text-sm mb-3">{{ __('omnibot.contribute_text') }}</p>
        <div class="flex flex-wrap gap-2">
            @if(Route::has('files.upload'))<a class="ob-btn" href="{{ route('files.upload') }}">{{ __('omnibot.contribute_upload') }}</a>@endif
            <a class="ob-btn ob-plain" href="{{ $repo }}" rel="noopener">{{ __('omnibot.github') }}</a>
        </div>
        <p class="ob-muted text-xs mt-4">{{ __('omnibot.source') }}
            @if($lastSync) {{ __('omnibot.synced', ['date' => $lastSync->timezone(config('app.timezone'))->isoFormat('LLL')]) }}@endif
            @if($commit) <a href="{{ $repo }}/commit/{{ $commit }}" rel="noopener">{{ substr($commit, 0, 7) }}</a>@endif
        </p>
    </section>

    <div class="ob-bar mt-4 flex justify-center" x-show="picked" x-cloak>
        <a href="#selection" class="ob-btn shadow-lg">{{ __('omnibot.selection_bar') }} <span x-text="picked"></span></a>
    </div>
</div>

<script>
function omnibotPage() {
    return {
        failed: false, allWanted: false, picked: 0, result: null, run: 0, asked: 0, shown: null, said: '',
        init() {
            this.check();
        },
        click(e) {
            const add = e.target.closest('[data-add]'), page = e.target.closest('[data-page]');
            if (add) {
                // Noch einmal drücken nimmt die Map wieder heraus
                let names = this.names();
                names = names.includes(add.dataset.add) ? names.filter(n => n !== add.dataset.add) : [...names, add.dataset.add];
                this.$refs.names.value = names.length ? names.join('\n') + '\n' : '';
                this.check();
            } else if (page && ! (e.ctrlKey || e.metaKey || e.shiftKey || e.button)) {
                e.preventDefault();
                this.fetchList(page.href).then(ok => ok && document.getElementById('ob-maps').scrollIntoView());
            }
        },
        names() { return this.$refs.names.value.split('\n').map(n => n.trim()).filter(Boolean); },
        mark() {
            const names = this.names();
            this.$refs.list.querySelectorAll('[data-add]').forEach(b => {
                const on = names.includes(b.dataset.add);
                b.textContent = on ? '✓' : '+';
                b.setAttribute('aria-pressed', on);
            });
        },
        load() {
            const p = new URLSearchParams(new FormData(this.$refs.form));
            ['q', 'state'].forEach(k => p.get(k) || p.delete(k));
            if (p.get('sort') === 'name') p.delete('sort');
            const address = this.$refs.form.action + (p.size ? '?' + p : '');
            if (address === this.shown) return; // das Suchfeld meldet sich beim Verlassen noch einmal
            return this.fetchList(address);
        },
        async fetchList(address) {
            const mine = ++this.run, list = this.$refs.list, url = new URL(address, location);
            list.setAttribute('aria-busy', 'true');
            this.failed = false;
            try {
                const shown = url.toString();
                url.searchParams.set('partial', 1);
                const r = await fetch(url);
                const html = await r.text();
                if (mine !== this.run) return false; // eine neuere Suche läuft
                if (! r.ok) throw r.status;
                list.innerHTML = html;
                this.shown = address;
                this.said = list.querySelector('[data-count]')?.textContent ?? ''; // die ausgetauschte Liste selbst wird nicht vorgelesen
                this.mark();
                history.replaceState(null, '', shown);
                return true;
            } catch (e) {
                if (mine === this.run) this.failed = true;
                return false;
            } finally {
                if (mine === this.run) list.removeAttribute('aria-busy');
            }
        },
        async check() {
            const mine = ++this.asked, body = new FormData(this.$refs.selection);
            this.picked = this.names().length;
            this.mark();
            if (! this.picked) { this.result = null; return; }
            body.set('check', 1);
            try {
                const r = await fetch(this.$refs.selection.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
                const result = r.ok ? await r.json() : null;
                if (mine === this.asked) { this.result = result; if (result) this.picked = result.found.length; }
            } catch (e) { /* die Auskunft ist nur eine Hilfe, der Download geht trotzdem */ }
        },
    };
}
</script>
</x-layouts.app>
