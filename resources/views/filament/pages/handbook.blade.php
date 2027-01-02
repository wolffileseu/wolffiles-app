<x-filament-panels::page>
@php
    $link = fn (string $c, array $more = []) => \App\Filament\Pages\Handbook::url($c, $locale, $more);
@endphp
<style>
    .hb{display:grid;gap:1.5rem;align-items:start}
    @media(min-width:1024px){.hb{grid-template-columns:17rem minmax(0,1fr)}.hb-side{position:sticky;top:5rem;max-height:calc(100vh - 6rem);overflow:auto}}
    .hb-card{border-radius:.75rem;border:1px solid rgba(127,127,127,.25);background:rgba(127,127,127,.06);padding:1rem}
    .hb-side a{display:block;padding:.45rem .6rem;border-radius:.4rem;font-size:.9rem;line-height:1.35}
    .hb-side a:hover{background:rgba(127,127,127,.15)}
    .hb-side a[aria-current=page]{background:rgba(245,158,11,.16);font-weight:600}
    .hb-side .hb-sub{padding-left:1.4rem;font-size:.82rem;opacity:.85}
    .hb-side summary{cursor:pointer;font-weight:600;padding:.3rem .2rem}
    .hb-bar{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:1rem}
    .hb-btn{display:inline-flex;align-items:center;min-height:2.4rem;padding:.35rem .8rem;border-radius:.5rem;border:1px solid rgba(127,127,127,.4);font-size:.85rem;font-weight:500}
    .hb-btn:hover{background:rgba(127,127,127,.15)}
    .hb-btn[aria-current=true],.hb-btn.hb-main{background:#d97706;border-color:#d97706;color:#fff}
    .hb-input{width:100%;border-radius:.5rem;border:1px solid rgba(127,127,127,.4);background:transparent;padding:.55rem .75rem;font-size:.95rem}
    .hb-note{border-left:4px solid #f59e0b;background:rgba(245,158,11,.12);border-radius:.5rem;padding:.75rem 1rem;margin-bottom:1rem;font-size:.9rem}
    .hb-text{max-width:56rem;font-size:1rem;line-height:1.65}
    .hb-text :is(h1,h2,h3){font-weight:700;line-height:1.25;scroll-margin-top:5.5rem}
    .hb-text h1{font-size:1.75rem;margin:0 0 1rem}
    .hb-text h2{font-size:1.3rem;margin:2.2rem 0 .7rem}
    .hb-text h3{font-size:1.08rem;margin:1.5rem 0 .5rem}
    .hb-text p,.hb-text ul,.hb-text ol,.hb-text pre,.hb-text .hb-table,.hb-text blockquote{margin:0 0 1rem}
    .hb-text ul{list-style:disc;padding-left:1.4rem}.hb-text ol{list-style:decimal;padding-left:1.6rem}
    .hb-text li{margin-bottom:.35rem}
    .hb-text li:has(>input[type=checkbox]){list-style:none;margin-left:-1.4rem}
    .hb-text input[type=checkbox]{width:1.05rem;height:1.05rem;margin-right:.5rem;vertical-align:-2px;opacity:1}
    .hb-text a:not(.hb-shot){color:#d97706;text-decoration:underline}.dark .hb-text a:not(.hb-shot){color:#fbbf24}
    .hb-text blockquote{border-left:4px solid #f59e0b;background:rgba(245,158,11,.1);border-radius:.5rem;padding:.75rem 1rem}.hb-text blockquote>:last-child{margin-bottom:0}
    .hb-text code{font-size:.88em;background:rgba(127,127,127,.18);border-radius:.25rem;padding:.1rem .35rem;word-break:break-word}
    .hb-text pre{position:relative;white-space:pre-wrap;word-break:break-word;background:rgba(127,127,127,.14);border-radius:.5rem;padding:.8rem 1rem;padding-right:6.5rem;font-size:.92rem}
    .hb-text pre code{background:none;padding:0;font-family:inherit}
    .hb-copy{position:absolute;top:.5rem;right:.5rem;min-height:2rem;padding:.2rem .6rem;border-radius:.4rem;background:#d97706;color:#fff;font-size:.78rem}
    .hb-table{overflow-x:auto}.hb-text table{border-collapse:collapse;min-width:100%;font-size:.9rem}
    .hb-text :is(th,td){border:1px solid rgba(127,127,127,.3);padding:.45rem .65rem;text-align:left;vertical-align:top}.hb-text th{background:rgba(127,127,127,.15);font-weight:600}
    .hb-shot{display:block;margin:.3rem 0 .4rem;cursor:zoom-in}.hb-shot img{max-width:100%;height:auto;border-radius:.5rem;border:1px solid rgba(127,127,127,.35)}
    .hb-missing{opacity:.7}
    .hb-big{position:fixed;inset:0;z-index:100;background:rgba(0,0,0,.92);overflow:auto;padding:3.5rem .75rem 1rem;text-align:center}
    .hb-big img{max-width:none;width:auto;margin:auto;border-radius:.4rem}
    @media(min-width:900px){.hb-big img{max-width:100%}}
    .hb-big button{position:fixed;top:.75rem;right:.75rem;background:#d97706;color:#fff;border-radius:.5rem;padding:.5rem 1rem;font-weight:600}
    .hb-old{white-space:pre-wrap;word-break:break-word;font-size:.82rem;max-height:24rem;overflow:auto;background:rgba(127,127,127,.12);border-radius:.5rem;padding:.75rem;margin-top:.5rem}
    .hb-chapter+.hb-chapter{margin-top:3rem}
    @media print{
        @page{margin:14mm}
        html,body,.fi-body,.fi-main,.fi-page{background:#fff!important;color:#000!important}
        .fi-sidebar,.fi-topbar,.fi-topbar-ctn,.fi-header,.fi-no,.hb-noprint,.hb-copy,.fi-sidebar-close-overlay{display:none!important}
        .fi-main,.fi-main-ctn,.fi-page-content{padding:0!important;margin:0!important;max-width:none!important}
        .hb-text{max-width:none;font-size:10.5pt;line-height:1.45;color:#000}
        .hb-text a{color:#000!important;text-decoration:none!important}
        .hb-text :is(h1,h2,h3){break-after:avoid}.hb-shot,.hb-text :is(pre,tr,blockquote){break-inside:avoid}
        .hb-shot img{max-height:105mm;width:auto;border-color:#999}
        .hb-chapter+.hb-chapter{break-before:page;margin-top:0}
        .hb-text pre{padding-right:1rem}
    }
</style>

@if ($print !== '')
    <div x-data x-init="Promise.all([...$root.querySelectorAll('img')].map(i => { i.loading = 'eager'; return i.complete ? 0 : new Promise(r => { i.onload = i.onerror = r }) })).then(() => window.print())">
        <div class="hb-bar hb-noprint">
            <a class="hb-btn" href="{{ $link($chapter) }}">← {{ __('handbook.print_back') }}</a>
            <button type="button" class="hb-btn hb-main" x-on:click="window.print()">{{ __('handbook.print_now') }}</button>
        </div>
        @foreach ($all ?: [$chapter => $text->html] as $html)
            <article class="hb-text hb-chapter" lang="{{ $locale }}">{!! $html !!}</article>
        @endforeach
    </div>
@else
<div class="hb" x-data="{
        big: null, alt: '', from: null,
        zoom(e) { const a = e.target.closest('a.hb-shot'); if (! a) return; e.preventDefault(); this.from = a; this.alt = a.querySelector('img').alt; this.big = a.href; $nextTick(() => $refs.close.focus()) },
        shut() { if (! this.big) return; this.big = null; this.from?.focus() },
        copies(root) { root.querySelectorAll('pre').forEach(p => { if (p.querySelector('.hb-copy')) return; const b = document.createElement('button'); b.type = 'button'; b.className = 'hb-copy'; b.textContent = @js(__('handbook.copy')); b.onclick = () => navigator.clipboard.writeText(p.querySelector('code').textContent.trim()).then(() => { b.textContent = @js(__('handbook.copied')); setTimeout(() => b.textContent = @js(__('handbook.copy')), 2000) }); p.append(b) }) },
    }" x-on:click="zoom($event)" x-on:keydown.escape.window="shut()">

    <nav class="hb-side hb-card" aria-label="{{ __('handbook.chapters') }}">
        <details @if (! $editing) x-data x-init="$el.open = window.innerWidth >= 1024" @endif>
            <summary>{{ __('handbook.chapters') }}</summary>
            @foreach ($titles as $slug => $title)
                <a href="{{ $link($slug) }}" @if ($slug === $chapter) aria-current="page" @endif>{{ $loop->iteration }}. {{ $title }}</a>
                @if ($slug === $chapter && ! $editing)
                    @foreach ($text->headings as $heading)
                        @if ($heading['level'] === 2)<a class="hb-sub" href="#{{ $heading['anchor'] }}">{{ $heading['text'] }}</a>@endif
                    @endforeach
                @endif
            @endforeach
        </details>
    </nav>

    <div style="min-width:0">
        <div class="hb-bar" role="group" aria-label="{{ __('handbook.language') }}">
            <span data-hb="langs" style="display:inline-flex;flex-wrap:wrap;gap:.5rem">
            @foreach (\App\Support\Handbook::LOCALES as $code => $name)
                <a class="hb-btn" href="{{ \App\Filament\Pages\Handbook::url($chapter, $code) }}" lang="{{ $code }}" @if ($code === $locale) aria-current="true" @endif>{{ $name }}</a>
            @endforeach
            </span>
            <a class="hb-btn" href="{{ $link($chapter, ['print' => 'chapter']) }}" target="_blank" data-hb="print">{{ __('handbook.print_chapter') }}</a>
            <a class="hb-btn" href="{{ $link($chapter, ['print' => 'all']) }}" target="_blank">{{ __('handbook.print_all') }}</a>
            @unless ($editing)
                <button type="button" class="hb-btn" wire:click="edit" data-hb="edit">{{ __('handbook.edit') }}</button>
                <button type="button" class="hb-btn" wire:click="$toggle('showHistory')" aria-expanded="{{ $showHistory ? 'true' : 'false' }}" data-hb="history">{{ __('handbook.history') }}</button>
            @endunless
        </div>

        @unless ($editing)
            <div style="margin-bottom:1rem">
                <input type="search" class="hb-input" maxlength="100" wire:model.live.debounce.400ms="search" placeholder="{{ __('handbook.search') }}" aria-label="{{ __('handbook.search') }}" data-hb="search">
                @if ($results !== null)
                    <div class="hb-card" style="margin-top:.5rem" aria-live="polite" data-hb="results">
                        <strong>{{ $results->isEmpty() ? __('handbook.search_none', ['term' => $search]) : __('handbook.search_found', ['count' => $results->count()]) }}</strong>
                        @foreach ($results->take(30) as $hit)
                            <a href="{{ $link($hit['chapter']) }}#{{ $hit['anchor'] }}" style="display:block;padding:.5rem 0;border-top:1px solid rgba(127,127,127,.25);margin-top:.5rem">
                                <span style="font-weight:600;text-decoration:underline">{{ $hit['title'] }}@if ($hit['heading'] !== $hit['title']) › {{ $hit['heading'] }}@endif</span>
                                <span style="display:block;font-size:.85rem;opacity:.8">{{ $hit['snippet'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endunless

        @if ($outdated)
            <div class="hb-note" role="status" data-hb="outdated">
                {{ __('handbook.outdated') }}
                <details style="margin:.5rem 0"><summary style="cursor:pointer;text-decoration:underline">{{ __('handbook.show_original') }}</summary><div class="hb-old" tabindex="0">{{ $original }}</div></details>
                <button type="button" class="hb-btn" wire:click="acceptOriginal">{{ __('handbook.outdated_done') }}</button>
            </div>
        @endif

        @if ($editing)
            <form wire:submit="save" class="hb-card" x-data="{ dirty: false }" x-on:input="dirty = true" x-on:change="dirty = true" x-on:beforeunload.window="if (dirty) $event.preventDefault()">
                {{ $this->form }}
                <div class="hb-bar" style="margin:1rem 0 0">
                    <button type="submit" class="hb-btn hb-main" wire:loading.attr="disabled">{{ __('handbook.save') }}</button>
                    <button type="button" class="hb-btn" wire:click="preview">{{ __('handbook.preview') }}</button>
                    <button type="button" class="hb-btn" wire:click="cancel">{{ __('handbook.cancel') }}</button>
                </div>
            </form>
            @if ($previewHtml !== null)
                <h2 style="font-weight:700;margin:1.5rem 0 .5rem">{{ __('handbook.preview') }}</h2>
                <article class="hb-text hb-card" lang="{{ $locale }}">{!! $previewHtml !!}</article>
            @endif
        @else
            @if ($revisions !== null)
                <section class="hb-card" style="margin-bottom:1rem" aria-label="{{ __('handbook.history') }}" data-hb="revisions">
                    <strong>{{ __('handbook.history') }}: {{ $titles[$chapter] ?? '' }} ({{ strtoupper($locale) }})</strong>
                    @if ($latest?->kind === 'edit')
                        <div style="margin-top:.5rem"><button type="button" class="hb-btn" wire:click="resetChapter" wire:confirm="{{ __('handbook.reset_confirm') }}">{{ __('handbook.reset') }}</button></div>
                    @endif
                    @forelse ($revisions as $revision)
                        <div wire:key="revision-{{ $revision->id }}" style="border-top:1px solid rgba(127,127,127,.25);margin-top:.75rem;padding-top:.75rem;font-size:.9rem">
                            <strong>{{ __('handbook.kind_'.$revision->kind) }}</strong>
                            · {{ $revision->created_at?->format('d.m.Y H:i') }}@if ($revision->user) · {{ $revision->user->name }}@endif
                            @if ($loop->first)<em>({{ __('handbook.current') }})</em>@endif
                            <details><summary style="cursor:pointer;text-decoration:underline">{{ __('handbook.show') }}</summary><div class="hb-old" tabindex="0">{{ $revision->body }}</div></details>
                            @unless ($loop->first)
                                <button type="button" class="hb-btn" style="margin-top:.5rem" wire:click="restoreRevision({{ $revision->id }})" wire:confirm="{{ __('handbook.restore_confirm') }}">{{ __('handbook.restore') }}</button>
                            @endunless
                        </div>
                    @empty
                        <p style="margin-top:.5rem;font-size:.9rem">{{ __('handbook.history_empty') }}</p>
                    @endforelse
                </section>
            @endif

            <article class="hb-text" lang="{{ $locale }}" wire:key="text-{{ $chapter }}-{{ $locale }}-{{ $latest?->id }}" x-init="copies($el)">{!! $text->html !!}</article>

            @if ($latest?->kind === 'edit')
                <p style="font-size:.82rem;opacity:.7;margin-top:1.5rem">{{ __('handbook.changed_by', ['name' => $latest->user?->name ?? __('handbook.somebody'), 'date' => $latest->created_at?->format('d.m.Y H:i')]) }}</p>
            @endif
            <div class="hb-bar" style="justify-content:space-between;margin-top:2rem">
                @if ($previous)<a class="hb-btn" href="{{ $link($previous) }}">← {{ $titles[$previous] }}</a>@else<span></span>@endif
                @if ($next)<a class="hb-btn" href="{{ $link($next) }}">{{ $titles[$next] }} →</a>@endif
            </div>
        @endif
    </div>

    <div class="hb-big" x-show="big" x-cloak role="dialog" aria-modal="true" x-bind:aria-label="alt" x-on:click.stop="shut()" x-on:keydown.tab.prevent>
        <button type="button" x-ref="close">{{ __('handbook.close') }}</button>
        <img x-bind:src="big || ''" x-bind:alt="alt">
    </div>
</div>
@endif
</x-filament-panels::page>
