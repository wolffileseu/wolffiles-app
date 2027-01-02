<x-filament-panels::page>
@vite(['resources/css/symbol-review.css', 'resources/js/symbol-review.js'])

<div x-data="symbolReview(@js($config))" wire:ignore class="sr" x-bind:class="{ 'sr-busy': loading, 'sr-open': filters.status === 'pending' }">

    {{-- Fortschritt --}}
    <section class="sr-card">
        <div class="sr-bar" aria-hidden="true">
            <i class="sr-bar-flagged" x-bind:style="{ flexGrow: stats.counts.flagged }"></i>
            <i class="sr-bar-safe" x-bind:style="{ flexGrow: stats.counts.safe }"></i>
            <i class="sr-bar-pending" x-bind:style="{ flexGrow: stats.counts.pending }"></i>
        </div>
        <div class="sr-facts">
            <span x-text="t('progress', { done: n(stats.counts.flagged + stats.counts.safe), total: n(stats.counts.flagged + stats.counts.safe + stats.counts.pending), percent: n(Math.floor(100 * (stats.counts.flagged + stats.counts.safe) / Math.max(1, stats.counts.flagged + stats.counts.safe + stats.counts.pending))) })"></span>
            <span x-text="t('today', { all: n(stats.today), mine: n(stats.mine) })"></span>
            <span x-text="t('marked_files', { count: n(stats.files) })"></span>
        </div>

        <details class="sr-rules">
            <summary>{{ __('symbols.rules') }}</summary>
            <div class="sr-rules-body">
                <div>
                    <b class="sr-flagged-text">{{ __('symbols.js.flagged') }}</b>
                    <p>{{ __('symbols.rules_flagged') }}</p>
                </div>
                <div>
                    <b class="sr-safe-text">{{ __('symbols.js.safe') }}</b>
                    <p>{{ __('symbols.rules_safe') }}</p>
                </div>
                <div>
                    <b>{{ __('symbols.rules_effect_title') }}</b>
                    <p>{{ __('symbols.rules_effect') }}</p>
                </div>
            </div>
            <p class="sr-note">{{ __('symbols.rules_note') }}</p>
        </details>
    </section>

    {{-- Liste, Ansicht, Filter --}}
    <section class="sr-controls">
        <div class="sr-segment" role="group" aria-label="{{ __('symbols.list') }}">
            <template x-for="status in ['pending', 'flagged', 'safe']" x-bind:key="status">
                <button type="button" x-on:click="filters.status = status" x-bind:aria-pressed="filters.status === status">
                    <i class="sr-dot" x-bind:class="`sr-dot-${status}`"></i><span x-text="t(status)"></span> <b x-text="n(stats.counts[status])"></b>
                </button>
            </template>
        </div>
        <div class="sr-segment" role="group" aria-label="{{ __('symbols.view') }}">
            <button type="button" x-on:click="mode !== 'grid' && setMode('grid')" x-bind:aria-pressed="mode === 'grid'">{{ __('symbols.grid') }}</button>
            <button type="button" x-on:click="mode !== 'single' && setMode('single')" x-bind:aria-pressed="mode === 'single'">{{ __('symbols.single') }}</button>
        </div>
        <button type="button" class="sr-btn" x-on:click="undo()" x-bind:disabled="! undos.length">↶ {{ __('symbols.undo') }} <kbd>U</kbd></button>

        <details class="sr-filters" x-bind:open="filtered || window.innerWidth > 900">
            <summary>{{ __('symbols.filters') }}</summary>
            <div>
                <label>{{ __('symbols.label') }}
                    <select x-model="filters.label">
                        <option value="">{{ __('symbols.all') }}</option>
                        <template x-for="name in labels" x-bind:key="name"><option x-bind:value="name" x-text="label(name)" x-bind:selected="filters.label === name"></option></template>
                    </select>
                </label>
                <label>{{ __('symbols.score') }}
                    <select x-model="filters.range">
                        <option value="">{{ __('symbols.all') }}</option>
                        <template x-for="r in ranges" x-bind:key="r.range"><option x-bind:value="r.range" x-text="`${rangeText(r)} (${n(r[filters.status])})`" x-bind:selected="filters.range == r.range"></option></template>
                    </select>
                </label>
                <label>{{ __('symbols.search') }}
                    <input type="search" maxlength="100" x-model.debounce.500ms="filters.q" placeholder="{{ __('symbols.search_hint') }}">
                </label>
                <label>{{ __('symbols.files') }}
                    <select x-model="filters.files">
                        <option value="">{{ __('symbols.all') }}</option>
                        @foreach ([2, 5, 10, 25] as $min)
                            <option value="{{ $min }}">{{ __('symbols.at_least', ['count' => $min]) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('symbols.sort') }}
                    <select x-model="filters.sort">
                        @foreach (['score', 'score_asc', 'files', 'name'] as $sort)
                            <option value="{{ $sort }}">{{ __("symbols.sort_{$sort}") }}</option>
                        @endforeach
                        <option value="recent" x-show="filters.status !== 'pending'">{{ __('symbols.sort_recent') }}</option>
                    </select>
                </label>
                <label class="sr-check">
                    <input type="checkbox" x-bind:checked="filters.hint === '1'" x-on:change="filters.hint = $event.target.checked ? '1' : ''">
                    <span x-text="t(filters.status === 'pending' ? 'hint_pending' : 'hint_decided')"></span>
                </label>
                <button type="button" class="sr-link" x-show="filtered" x-on:click="clearFilters()">{{ __('symbols.clear') }}</button>
            </div>
            {{-- Wie oft der Scanner in diesem Bereich bisher recht hatte --}}
            <p class="sr-note" x-show="filters.range !== ''">
                <span x-text="ranges.filter((r) => r.range == filters.range).map((r) => odds(r)).join('')"></span> {{ __('symbols.odds_note') }}
            </p>
        </details>
    </section>

    {{-- Speichern klappt nicht --}}
    <div class="sr-alert" role="alert" x-cloak x-show="save.state === 'login' || (unsaved && ['retry', 'denied'].includes(save.state))">
        <b x-show="unsaved" x-text="t('unsaved', { count: n(unsaved) })"></b>
        <span x-show="save.state === 'retry'" x-text="t('retry_in', { seconds: retryIn })"></span>
        <span x-show="save.state === 'login'">{{ __('symbols.login_needed') }} <a href="{{ $config['login'] }}" target="_blank" rel="noopener">{{ __('symbols.login') }}</a></span>
        <span x-show="save.state === 'denied'">{{ __('symbols.denied') }}</span>
        <button type="button" class="sr-btn" x-show="unsaved" x-on:click="flush()">{{ __('symbols.retry_now') }}</button>
    </div>

    <div class="sr-work">
        <div class="sr-empty" x-show="loading && ! stacks.length">{{ __('symbols.loading') }}</div>
        <div class="sr-empty" x-cloak x-show="loadError">{{ __('symbols.load_error') }} <button type="button" class="sr-btn" x-on:click="stacks.length ? openPage() : load()">{{ __('symbols.again') }}</button></div>
        <div class="sr-empty" x-cloak x-show="! loading && ! loadError && ! stacks.length">
            <span x-text="t(filtered ? 'empty_filtered' : 'empty')"></span>
            <button type="button" class="sr-btn" x-show="filtered" x-on:click="clearFilters()">{{ __('symbols.clear') }}</button>
        </div>

        {{-- Raster --}}
        <template x-if="mode === 'grid' && stacks.length">
            <div>
                <p class="sr-help">
                    {{ __('symbols.help_grid') }}
                    <span class="sr-keys"><kbd>H</kbd> {{ __('symbols.js.safe') }} <kbd>N</kbd> {{ __('symbols.js.flagged') }} <kbd>X</kbd> {{ __('symbols.key_mark') }} <kbd>↵</kbd> {{ __('symbols.key_big') }} <kbd>W</kbd> {{ __('symbols.key_finish') }} <kbd>U</kbd> {{ __('symbols.undo') }}</span>
                </p>
                <div class="sr-grid" x-on:pointerleave="hover = null" x-on:pointermove="($event.movementX || $event.movementY) && (focus = null)">
                    <template x-for="ids in tiles" x-bind:key="ids[0]">
                        <article class="sr-tile" x-init="watch($el, ids[0])" x-on:pointerenter="enter(ids[0])" x-on:focusin="$event.target.matches(':focus-visible') && (focus = ids[0])"
                                 x-bind:class="[`sr-is-${status(ids)}`, marked[ids[0]] && 'sr-marked', target === ids[0] && 'sr-target', unseen[ids[0]] && 'sr-unseen', ids.length > 1 && 'sr-stacked']">
                            <div class="sr-pic">
                                <button type="button" class="sr-pick" x-bind:aria-pressed="!! marked[ids[0]]" x-bind:aria-label="`${t('mark')}: ${items[ids[0]]?.path ?? ids[0]}`"
                                        x-on:pointerdown="press(ids[0], $event)" x-on:click="mark(ids[0], $event.shiftKey)">
                                    <template x-if="items[ids[0]]">
                                        <img alt="" loading="lazy" draggable="false" decoding="async" x-on:load="onLoad(ids[0])" x-on:error="onBroken(ids[0])" x-bind:src="image(ids[0])">
                                    </template>
                                    <span class="sr-broken" x-show="broken[ids[0]]">{{ __('symbols.broken') }}</span>
                                </button>
                                <span class="sr-tick" aria-hidden="true">✓</span>
                                <span class="sr-state" x-show="status(ids) !== 'pending'" x-text="statusText(status(ids))"></span>
                                <button type="button" class="sr-zoom" x-on:click="setMode('single', ids[0])" title="{{ __('symbols.key_big') }}" aria-label="{{ __('symbols.key_big') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4M11 8v6M8 11h6"/></svg>
                                </button>
                                <button type="button" class="sr-count" x-show="ids.length > 1" x-on:click="showStack(ids[0])" x-text="t('similar', { count: ids.length })"></button>
                                {{-- Über dem Bild, damit die Kachel beim Entscheiden nicht wächst --}}
                                <div class="sr-by" x-show="deciders(ids)"><span x-text="deciders(ids)"></span> <b x-show="conflict(ids)">{{ __('symbols.conflict_tile') }}</b></div>
                            </div>
                            <div class="sr-info">
                                <div class="sr-name" x-bind:title="items[ids[0]]?.path" x-text="items[ids[0]]?.path.split('/').pop() ?? '…'"></div>
                                <div class="sr-guess" x-bind:title="items[ids[0]] ? `${label(items[ids[0]].label)}. ${oddsFor(items[ids[0]])}` : ''">
                                    <span x-text="items[ids[0]] ? (items[ids[0]].by_name ? t('by_name') : label(items[ids[0]].label)) : ''"></span>
                                    <span x-text="items[ids[0]] ? score.format(items[ids[0]].score) : ''"></span>
                                </div>
                                <template x-for="twin in twins(ids)" x-bind:key="twin.status">
                                    <div class="sr-twin" x-bind:class="`sr-twin-${twin.status}`">
                                        <img alt="" loading="lazy" x-bind:src="`{{ $config['images'] }}/thumb/${twin.id}?v=${twin.v}`">
                                        <span x-text="t('twin', { status: t(twin.status) })"></span>
                                    </div>
                                </template>
                                <button type="button" class="sr-link" x-on:click="showFiles(ids)" x-text="t('files', { count: n(fileIds(ids).size) })"></button>
                            </div>
                            <div class="sr-actions">
                                <button type="button" class="sr-safe" x-show="status(ids) !== 'safe'" x-on:click="decideTile(ids, 'safe')" x-text="t('safe')"></button>
                                <button type="button" class="sr-flagged" x-show="status(ids) !== 'flagged'" x-on:click="decideTile(ids, 'flagged')" x-text="t('flagged')"></button>
                                <button type="button" class="sr-reset" x-show="['safe', 'flagged'].includes(status(ids))" x-on:click="decideTile(ids, 'pending')" title="{{ __('symbols.reopen') }}" aria-label="{{ __('symbols.reopen') }}">↺</button>
                            </div>
                        </article>
                    </template>
                </div>

                {{-- Das Markierte sind die NS-Symbole, der Rest ist harmlos --}}
                <div class="sr-finish" x-show="filters.status === 'pending' && (rest.length || markedKeys.length)">
                    <button type="button" class="sr-btn sr-primary" x-on:click="finishPage()">
                        <span x-text="markedKeys.length ? t('finish_marked', { marked: n(stacksOf(markedKeys).flat().length), rest: n(rest.length) }) : t('finish', { rest: n(rest.length) })"></span> <kbd>W</kbd>
                    </button>
                    <p class="sr-note">{{ __('symbols.finish_note') }}</p>
                </div>

                <nav class="sr-pages" aria-label="{{ __('symbols.pages') }}">
                    <button type="button" class="sr-btn" x-on:click="goPage(page - 1)" x-bind:disabled="page < 1">‹ {{ __('symbols.back') }}</button>
                    <span x-text="t('page', { page: n(page + 1), pages: n(pages), total: n(stacks.length) })"></span>
                    <button type="button" class="sr-btn" x-on:click="goPage(page + 1)" x-show="page + 1 < pages">{{ __('symbols.next') }} ›</button>
                    <button type="button" class="sr-btn" x-on:click="load()" x-show="page + 1 >= pages">{{ __('symbols.reload') }}</button>
                    <label>{{ __('symbols.per_page') }}
                        <select x-model.number="size">@foreach ([24, 48, 96] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach</select>
                    </label>
                </nav>
            </div>
        </template>

        {{-- Einzeln --}}
        <template x-if="mode === 'single' && stacks.length">
            <div class="sr-single" x-bind:class="`sr-is-${status(current)}`">
                <div class="sr-stage" x-on:touchstart.passive="touch = { x: $event.changedTouches[0].clientX, y: $event.changedTouches[0].clientY }" x-on:touchend.passive="swipe($event)">
                    <img alt="" x-show="big.url" x-bind:src="big.url ?? ''" x-bind:class="{ 'sr-wait': ! big.ready }">
                    <span class="sr-broken" x-show="big.failed">{{ __('symbols.broken') }} <button type="button" class="sr-btn" x-on:click="showBig()">{{ __('symbols.again') }}</button></span>
                    <span class="sr-state" x-show="status(current) !== 'pending'" x-text="statusText(status(current))"></span>
                    <span class="sr-place" x-text="`${n(pos + 1)} / ${n(stacks.length)}`"></span>
                </div>
                <div class="sr-side">
                    <h3 x-text="items[current[0]]?.path.split('/').pop()"></h3>
                    <p class="sr-path" x-text="items[current[0]]?.path"></p>
                    <dl>
                        <dt>{{ __('symbols.label') }}</dt>
                        <dd x-text="items[current[0]] ? `${items[current[0]].by_name ? t('by_name') : label(items[current[0]].label)}` : ''"></dd>
                        <dt>{{ __('symbols.score') }}</dt>
                        <dd><span x-text="items[current[0]] ? score.format(items[current[0]].score) : ''"></span>
                            <small x-text="items[current[0]] ? t('parts', { geo: score.format(items[current[0]].geo), clip: score.format(items[current[0]].clip) }) : ''"></small>
                            <small x-text="oddsFor(items[current[0]])"></small></dd>
                    </dl>
                    <template x-for="twin in twins(current)" x-bind:key="twin.status">
                        <div class="sr-twin" x-bind:class="`sr-twin-${twin.status}`">
                            <img alt="" x-bind:src="`{{ $config['images'] }}/thumb/${twin.id}?v=${twin.v}`">
                            <span x-text="t('twin', { status: t(twin.status) })"></span>
                        </div>
                    </template>
                    <div class="sr-by" x-show="deciders(current)" x-text="deciders(current)"></div>
                    <div class="sr-clash" x-show="conflict(current)">{{ __('symbols.conflict_tile') }}</div>
                    <p class="sr-row">
                        <button type="button" class="sr-btn" x-on:click="showFiles(current)" x-text="t('files', { count: n(fileIds(current).size) })"></button>
                        <button type="button" class="sr-btn" x-show="current.length > 1" x-on:click="showStack(current[0])" x-text="t('similar', { count: current.length })"></button>
                        <button type="button" class="sr-btn" x-show="status(current) !== 'pending'" x-on:click="decide(current, 'pending')">↺ {{ __('symbols.reopen') }}</button>
                    </p>
                </div>
                <div class="sr-keysbar">
                    <button type="button" class="sr-btn" x-on:click="step(-1)" x-bind:disabled="pos < 1">{{ __('symbols.back') }} <kbd>←</kbd></button>
                    <button type="button" class="sr-safe" x-on:click="decideBig('safe')"><span x-text="t('safe')"></span> <kbd>H</kbd></button>
                    <button type="button" class="sr-flagged" x-on:click="decideBig('flagged')"><span x-text="t('flagged')"></span> <kbd>N</kbd></button>
                    <button type="button" class="sr-btn" x-on:click="step(1)">{{ __('symbols.skip') }} <kbd>→</kbd></button>
                </div>
                <p class="sr-help sr-keys"><kbd>U</kbd> {{ __('symbols.undo') }} <kbd>Esc</kbd> {{ __('symbols.key_grid') }}</p>
            </div>
        </template>
    </div>

    {{-- Auswahl --}}
    <div class="sr-float" x-cloak x-show="mode === 'grid' && markedKeys.length">
        <b x-text="t('marked', { count: n(stacksOf(markedKeys).flat().length) })"></b>
        <button type="button" class="sr-safe" x-on:click="decideMarked('safe')" x-text="t('safe')"></button>
        <button type="button" class="sr-flagged" x-on:click="decideMarked('flagged')" x-text="t('flagged')"></button>
        <button type="button" class="sr-btn" x-on:click="marked = {}">{{ __('symbols.unmark') }}</button>
    </div>

    {{-- Meldung und Speicherstand --}}
    <div class="sr-toast" x-bind:class="{ 'sr-up': mode === 'grid' && markedKeys.length }" role="status" aria-live="polite">
        <div x-cloak x-show="toast">
            <span x-text="toast?.text"></span>
            <button type="button" class="sr-link" x-show="toast?.undo && undos.length" x-on:click="undo()">{{ __('symbols.undo') }}</button>
        </div>
        <small x-cloak x-show="unsaved && ['ok', 'saving'].includes(save.state)">{{ __('symbols.saving') }}</small>
    </div>

    {{-- Dateien mit diesem Bild --}}
    <dialog x-ref="files" class="sr-dialog sr-panel" x-on:click="$event.target === $el && $el.close()" aria-label="{{ __('symbols.files_title') }}">
        <header><b>{{ __('symbols.files_title') }}</b> <span x-show="! panel.loading && ! panel.error" x-text="n(panel.total)"></span>
            <button type="button" class="sr-btn" x-on:click="$refs.files.close()">{{ __('symbols.close') }}</button></header>
        <p x-show="panel.loading">{{ __('symbols.loading') }}</p>
        <p x-show="panel.error">{{ __('symbols.load_error') }} <button type="button" class="sr-btn" x-on:click="$refs.files.close(); showFiles(panel.ids)">{{ __('symbols.again') }}</button></p>
        <ul>
            <template x-for="(file, i) in panel.files" x-bind:key="i">
                <li>
                    <a x-show="file.url" x-bind:href="file.url" target="_blank" rel="noopener" x-text="file.title"></a>
                    <span x-show="! file.url"><span x-text="file.title"></span> ({{ __('symbols.not_online') }})</span>
                    <em x-show="file.marked">{{ __('symbols.file_marked') }}</em>
                    <small x-text="[file.game, file.path].filter(Boolean).join(' · ')"></small>
                </li>
            </template>
        </ul>
        <p class="sr-note" x-show="panel.total > panel.files.length && panel.files.length" x-text="t('first_files', { count: n(panel.files.length) })"></p>
    </dialog>

    {{-- Stapel ansehen --}}
    <dialog x-ref="stack" class="sr-dialog" x-on:click="$event.target === $el && $el.close()" aria-label="{{ __('symbols.stack_title') }}">
        <header><b>{{ __('symbols.stack_title') }}</b>
            <button type="button" class="sr-btn" x-on:click="$refs.stack.close()">{{ __('symbols.close') }}</button></header>
        <p class="sr-note">{{ __('symbols.stack_note') }}</p>
        <div class="sr-grid">
            <template x-for="id in openStack" x-bind:key="id">
                <article class="sr-tile" x-bind:class="`sr-is-${items[id]?.status}`">
                    <div class="sr-pic"><img alt="" loading="lazy" x-bind:src="image(id)"><span class="sr-state" x-show="items[id]?.status !== 'pending'" x-text="t(items[id]?.status ?? 'pending')"></span></div>
                    <div class="sr-info"><div class="sr-name" x-bind:title="items[id]?.path" x-text="items[id]?.path.split('/').pop()"></div>
                        <button type="button" class="sr-link" x-show="openStack.length > 1" x-on:click="takeOut(id)">{{ __('symbols.take_out') }}</button></div>
                    <div class="sr-actions">
                        <button type="button" class="sr-safe" x-show="items[id]?.status !== 'safe'" x-on:click="decide([id], 'safe')" x-text="t('safe')"></button>
                        <button type="button" class="sr-flagged" x-show="items[id]?.status !== 'flagged'" x-on:click="decide([id], 'flagged')" x-text="t('flagged')"></button>
                        <button type="button" class="sr-reset" x-show="items[id]?.status !== 'pending'" x-on:click="decide([id], 'pending')" title="{{ __('symbols.reopen') }}" aria-label="{{ __('symbols.reopen') }}">↺</button>
                    </div>
                </article>
            </template>
        </div>
    </dialog>
</div>
</x-filament-panels::page>
