<x-layouts.app :title="__('messages.cc_title')" :seo="$seo">
<link rel="stylesheet" href="{{ asset('css/campaign-creator.css') }}?v={{ filemtime(public_path('css/campaign-creator.css')) }}">
<div class="cc" x-data="campaignCreator()" @keydown.window="shortcuts($event)" x-cloak>
    <header class="cc-head">
        <div>
            <h1>{{ __('messages.cc_title') }}</h1>
            <p>{{ __('messages.cc_subtitle') }}</p>
        </div>
        <div class="cc-row">
            <button type="button" class="cc-btn" @click="undo()" :disabled="!undoStack.length"><span aria-hidden="true">↶</span> {{ __('messages.cc_undo') }}</button>
            <button type="button" class="cc-btn" @click="redo()" :disabled="!redoStack.length"><span aria-hidden="true">↷</span> {{ __('messages.cc_redo') }}</button>
            <button type="button" class="cc-btn" @click="$refs.import.showModal()">{{ __('messages.cc_import') }}</button>
            <button type="button" class="cc-btn" @click="reset()" x-show="maps().length">{{ __('messages.cc_reset') }}</button>
        </div>
    </header>

    <template x-if="offer">
        <div class="cc-note" role="alert">
            <p x-text="t('link_ask', { n: T.allMaps(offer).length, name: T.strip(offer.campaigns[0].name) })"></p>
            <div class="cc-row">
                <button type="button" class="cc-btn cc-main" @click="accept(offer)">{{ __('messages.cc_link_open') }}</button>
                <button type="button" class="cc-btn" @click="offer = null">{{ __('messages.cc_link_keep') }}</button>
            </div>
        </div>
    </template>
    <template x-if="note && note.ok">
        <div class="cc-note" role="status">
            <p x-text="note.text"></p>
            <template x-if="note.problems.length">
                <div><p>{{ __('messages.cc_import_found') }}</p><ul><template x-for="p in note.problems"><li x-text="p"></li></template></ul></div>
            </template>
            <button type="button" class="cc-btn" @click="note = null">{{ __('messages.cc_close') }}</button>
        </div>
    </template>

    <nav aria-label="{{ __('messages.cc_steps') }}">
        <ol class="cc-steps">
            <template x-for="(n, k) in steps" :key="n">
                <li><button type="button" @click="go(n)" :aria-current="step === n ? 'step' : null">
                    <b x-text="k + 1"></b><span x-text="t('step_' + n)"></span><i x-show="n === 1 && maps().length" x-text="maps().length"></i>
                </button></li>
            </template>
        </ol>
    </nav>

    {{-- Schritt 1: Maps --}}
    <section x-show="step === 1" data-step="1">
        <h2 tabindex="-1" class="cc-sr">{{ __('messages.cc_step_1') }}</h2>
        <div class="cc-choice">
            <fieldset>
                <legend>{{ __('messages.cc_game_filter') }}</legend>
                <label><input type="radio" name="cc-game" value="et" :checked="s.game === 'et'" @change="setGame('et')"><span>Enemy Territory</span></label>
                <label><input type="radio" name="cc-game" value="rtcw" :checked="s.game === 'rtcw'" @change="setGame('rtcw')"><span>Return to Castle Wolfenstein</span></label>
            </fieldset>
            <fieldset>
                <legend>{{ __('messages.cc_mode') }}</legend>
                <template x-for="m in modes()" :key="m">
                    <label><input type="radio" name="cc-mode" :value="m" :checked="s.mode === m" @change="setMode(m)"><span x-text="t('mode_' + m)"></span></label>
                </template>
            </fieldset>
            <p class="cc-dim" x-text="t('about_' + s.mode) + (s.game === 'rtcw' ? ' ' + t('rtcw_no_campaign') : '')"></p>
        </div>

        <div class="cc-two">
            <div>
                <div class="cc-search" role="search">
                    <label class="cc-sr" for="cc-q">{{ __('messages.cc_search') }}</label>
                    <input id="cc-q" x-ref="search" type="search" x-model="q" maxlength="80" autocomplete="off" spellcheck="false" placeholder="{{ __('messages.cc_search_hint') }}">
                    <label class="cc-sr" for="cc-type">{{ __('messages.cc_type') }}</label>
                    <select id="cc-type" x-model="type">
                        <option value="">{{ __('messages.cc_type_all') }}</option>
                        <template x-for="(name, key) in types" :key="key"><option :value="key" x-text="name"></option></template>
                    </select>
                </div>

                <template x-if="stock().length">
                    <div>
                        <h3>{{ __('messages.cc_stock') }}</h3>
                        <ul class="cc-cards cc-small">
                            <template x-for="m in stock()" :key="m.map">
                                <li class="cc-card">
                                    <span class="cc-pic"><template x-if="m.thumb"><img :src="m.thumb" alt="" loading="lazy" x-on:error="m.thumb = null"></template><template x-if="!m.thumb"><span x-text="m.title"></span></template></span>
                                    <strong x-text="m.title"></strong><code x-text="m.map"></code>
                                    <button type="button" class="cc-btn cc-add" @click="addStock(m)" :aria-label="t('add_map', { map: m.map })"><span aria-hidden="true" x-text="count(m.map) ? '✓' : '+'"></span> <span x-text="count(m.map) ? t('in_list') : t('add')"></span></button>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>

                <div class="cc-row cc-between">
                    <h3 x-text="t(q.trim() ? 'results' : 'popular')"></h3>
                    <button type="button" class="cc-btn" @click="fill()" x-show="results.length">{{ __('messages.cc_fill') }}</button>
                </div>
                <p class="cc-dim" role="status" aria-live="polite" x-text="loading ? t('searching') : failed || (results.length ? (more && q.trim() ? t('more') : '') : t('nothing'))"></p>
                <button type="button" class="cc-btn" x-show="failed" @click="search()">{{ __('messages.cc_again') }}</button>
                <template x-if="typed && !loading">
                    <p class="cc-row"><button type="button" class="cc-btn" @click="addTyped()" x-text="t('add_typed', { map: typed })"></button><span class="cc-dim">{{ __('messages.cc_add_typed_hint') }}</span></p>
                </template>
                <ul class="cc-cards" :class="loading && 'cc-wait'">
                    <template x-for="r in results" :key="r.id">
                        <li class="cc-card" x-data="{ pick: r.pick, get o() { return r.options[this.pick] || r.options[0]; } }" x-effect="pick = r.pick">
                            <span class="cc-pic"><template x-if="r.thumb"><img :src="r.thumb" alt="" loading="lazy" x-on:error="r.thumb = null"></template><template x-if="!r.thumb"><span x-text="r.title"></span></template></span>
                            <strong><a :href="page(o)" target="_blank" rel="noopener" x-text="r.title"></a></strong>
                            <span class="cc-dim"><code x-text="o.map"></code> <span x-text="[typeName(r.type), size(o.size)].filter(Boolean).join(' · ')"></span></span>
                            <template x-if="r.options.length > 1">
                                <select :aria-label="t('version_of', { map: r.title })" @change="pick = +$event.target.value">
                                    <template x-for="(x, i) in r.options" :key="i"><option :value="i" :selected="i === pick" x-text="optionText(r, x)"></option></template>
                                </select>
                            </template>
                            <template x-if="r.goals">
                                <details><summary>{{ __('messages.cc_goals') }}</summary>
                                    <template x-for="side in Object.keys(r.goals)" :key="side"><div><b x-text="t('side_' + side)"></b><ul><template x-for="g in r.goals[side]"><li x-text="g"></li></template></ul></div></template>
                                </details>
                            </template>
                            <button type="button" class="cc-btn cc-add" @click="add(entry(r, pick))" :aria-label="t('add_map', { map: o.map })"><span aria-hidden="true" x-text="count(o.map) ? '✓' : '+'"></span> <span x-text="count(o.map) ? t('in_list') : t('add')"></span></button>
                        </li>
                    </template>
                </ul>
            </div>

            <aside class="cc-list" id="cc-list" aria-label="{{ __('messages.cc_your_list') }}">
                <h3>{{ __('messages.cc_your_list') }}</h3>
                <p class="cc-dim" x-show="!maps().length">{{ __('messages.cc_list_empty') }}</p>
                <p class="cc-dim" x-show="maps().length > 1">{{ __('messages.cc_list_hint') }}</p>
                <template x-for="(c, ci) in s.campaigns" :key="c.k">
                    <div class="cc-group" :data-c="ci" :class="campaign && s.campaigns.length > 1 && ci === active && 'cc-active'">
                        <div class="cc-row cc-between" x-show="campaign">
                            <button type="button" class="cc-title" @click="active = ci" :aria-pressed="ci === active" :disabled="s.campaigns.length < 2"><span x-text="T.strip(c.name) || t('campaign_n', { n: ci + 1 })"></span></button>
                            <span class="cc-dim" :class="c.maps.length > LIMITS.maps && 'cc-bad'" x-text="t('of_max', { n: c.maps.length, max: LIMITS.maps })"></span>
                            <button type="button" class="cc-icon" x-show="s.campaigns.length > 1" @click="dropCampaign(ci)" :aria-label="t('drop_campaign', { name: T.strip(c.name) })">✕</button>
                        </div>
                        <ol :data-list="ci">
                            <template x-for="(m, i) in c.maps" :key="m.k">
                                <li :data-c="ci" :data-i="i" :data-k="m.k" :class="{ 'cc-drag': dragging === m.k, 'cc-warn': rowWarn(ci, i) }">
                                    <button type="button" class="cc-grip" data-act="grip" @pointerdown="grab($event, m.k)" @keydown.arrow-up.prevent="move(ci, i, -1, $event)" @keydown.arrow-down.prevent="move(ci, i, 1, $event)" :aria-label="t('grip', { map: m.map, n: i + 1 })"><span aria-hidden="true">⠿</span></button>
                                    <span class="cc-n" x-text="i + 1"></span>
                                    <span class="cc-mini"><template x-if="m.thumb"><img :src="m.thumb" alt="" x-on:error="m.thumb = null"></template></span>
                                    <span class="cc-name"><b x-text="m.map"></b><small x-text="m.stock ? t('with_game') : m.pk3 || (m.known === null ? '…' : t(m.known ? 'pk3_unknown' : 'not_here'))"></small></span>
                                    <span class="cc-acts">
                                        <button type="button" class="cc-icon" data-act="up" @click="move(ci, i, -1, $event)" :disabled="!ci && !i" :aria-label="t('up', { map: m.map })">↑</button>
                                        <button type="button" class="cc-icon" data-act="down" @click="move(ci, i, 1, $event)" :disabled="ci === s.campaigns.length - 1 && i === c.maps.length - 1" :aria-label="t('down', { map: m.map })">↓</button>
                                        <button type="button" class="cc-icon" data-act="del" @click="remove(ci, i)" :aria-label="t('remove', { map: m.map })">✕</button>
                                    </span>
                                    <template x-if="rowWarn(ci, i)">
                                        <span class="cc-why"><span x-text="t('w_' + rowWarn(ci, i).code, rowWarn(ci, i).a.mode ? { ...rowWarn(ci, i).a, mode: t('mode_' + rowWarn(ci, i).a.mode) } : rowWarn(ci, i).a)"></span>
                                            <button type="button" class="cc-link" x-show="rowWarn(ci, i)?.fix" @click="fix(rowWarn(ci, i))" x-text="t('f_' + rowWarn(ci, i)?.fix)"></button></span>
                                    </template>
                                </li>
                            </template>
                        </ol>
                        <p class="cc-drop" x-show="!c.maps.length && maps().length">{{ __('messages.cc_drop_here') }}</p>
                        <template x-for="x in w.filter((x) => x.c === ci && x.code === 'too_many')"><p class="cc-why"><span x-text="t('w_too_many', x.a)"></span> <button type="button" class="cc-link" @click="fix(x)">{{ __('messages.cc_f_split') }}</button></p></template>
                    </div>
                </template>
                <button type="button" class="cc-btn" x-show="campaign && maps().length" :disabled="s.campaigns.length >= LIMITS.campaigns" @click="addCampaign()">+ {{ __('messages.cc_add_campaign') }}</button>
                <button type="button" class="cc-btn cc-main cc-wide" x-show="maps().length" @click="go(campaign ? 2 : 3)" x-text="t(campaign ? 'next_texts' : 'next_finish')"></button>
            </aside>
        </div>
        <div class="cc-bar" x-show="maps().length">
            <a href="#cc-list" class="cc-btn" @click.prevent="document.getElementById('cc-list').scrollIntoView()" x-text="t('show_list', { n: maps().length })"></a>
            <button type="button" class="cc-btn cc-main" @click="go(campaign ? 2 : 3)">{{ __('messages.cc_next') }}</button>
        </div>
    </section>

    {{-- Schritt 2: Texte --}}
    <section x-show="step === 2" data-step="2">
        <h2 tabindex="-1">{{ __('messages.cc_step_2') }}</h2>
        <p class="cc-dim">{{ __('messages.cc_texts_hint') }}</p>
        <template x-for="(c, ci) in s.campaigns" :key="c.k">
            <div class="cc-two cc-text">
                <div>
                    <label :for="'cc-name' + c.k">{{ __('messages.cc_name') }}</label>
                    <input type="text" :id="'cc-name' + c.k" x-model="c.name" maxlength="200" :aria-describedby="'cc-namec' + c.k">
                    <p class="cc-row cc-between"><span class="cc-colors" role="group" :aria-label="t('colors')"><template x-for="n in '1234567890'.split('')" :key="n"><button type="button" :style="`--c:${T.colorOf(n)}`" @click="color(c, 'name', n, 'cc-name' + c.k)" :aria-label="t('color_n', { code: '^' + n })" :title="'^' + n"></button></template></span>
                        <span class="cc-dim" :id="'cc-namec' + c.k" :class="nameLen(c) > LIMITS.nameFits && 'cc-bad'" x-text="t('name_count', { n: nameLen(c), best: LIMITS.nameBest, max: LIMITS.nameFits })"></span></p>

                    <label :for="'cc-desc' + c.k">{{ __('messages.cc_desc') }}</label>
                    <textarea :id="'cc-desc' + c.k" x-model="c.desc" rows="7" maxlength="3000" placeholder="{{ __('messages.cc_desc_hint') }}" :aria-describedby="'cc-descc' + c.k"></textarea>
                    <p class="cc-row cc-between"><span class="cc-colors" role="group" :aria-label="t('colors')"><template x-for="n in '1234567890'.split('')" :key="n"><button type="button" :style="`--c:${T.colorOf(n)}`" @click="color(c, 'desc', n, 'cc-desc' + c.k)" :aria-label="t('color_n', { code: '^' + n })" :title="'^' + n"></button></template></span>
                        <span class="cc-dim" :id="'cc-descc' + c.k" :class="descLen(c) > LIMITS.desc && 'cc-bad'" x-text="t('desc_count', { n: descLen(c), max: LIMITS.desc })"></span></p>

                    <details>
                        <summary>{{ __('messages.cc_advanced') }}</summary>
                        <label :for="'cc-short' + c.k">{{ __('messages.cc_short') }}</label>
                        <input type="text" :id="'cc-short' + c.k" x-model="c.short" maxlength="40" :placeholder="T.shorts(s)[ci]" spellcheck="false">
                        <p class="cc-dim">{{ __('messages.cc_short_hint') }}</p>
                        <fieldset x-show="c.tc">
                            <legend>{{ __('messages.cc_tc') }}</legend>
                            <span class="cc-row"><template x-for="a in [0, 1]" :key="a"><input type="number" min="0" max="374" x-model.number="(c.tc || [])[a]" @change="c.tc[a] = Math.min(374, Math.max(0, +c.tc[a] || 0))" :aria-label="'XY'[a]"></template>
                            <button type="button" class="cc-btn" @click="c.tc = T.TC.slice()">{{ __('messages.cc_tc_reset') }}</button></span>
                            <p class="cc-dim">{{ __('messages.cc_tc_hint') }}</p>
                        </fieldset>
                    </details>
                    <template x-for="x in w.filter((x) => x.c === ci && x.i === null && !['too_many', 'empty'].includes(x.code))" :key="x.code">
                        <p class="cc-why"><span x-text="t('w_' + x.code, x.a)"></span> <button type="button" class="cc-link" x-show="x.fix" @click="fix(x)" x-text="t('f_' + x.fix)"></button></p>
                    </template>
                </div>
                <figure class="cc-game">
                    <figcaption>{{ __('messages.cc_preview') }}</figcaption>
                    <div class="cc-screen">
                        <p class="cc-screen-name"><b :style="`font-size:${nameSize(c)}rem`"><template x-for="(x, i) in previewName(c)" :key="i"><span :style="`color:${x.c}`" x-text="x.t"></span></template></b><i x-text="'1of' + Math.max(1, c.maps.length)"></i></p>
                        <div class="cc-screen-body">
                            <ol><template x-for="(m, i) in c.maps.slice(0, 10)" :key="i"><li x-text="m.title"></li></template></ol>
                            <div class="cc-screen-text"><template x-for="(l, i) in preview(c)" :key="i"><p><template x-for="(x, k) in l" :key="k"><span :style="`color:${x.c}`" x-text="x.t"></span></template>&nbsp;</p></template></div>
                        </div>
                    </div>
                </figure>
            </div>
        </template>
        <div class="cc-row cc-between">
            <button type="button" class="cc-btn" @click="go(1)">← {{ __('messages.cc_step_1') }}</button>
            <button type="button" class="cc-btn cc-main" @click="go(3)">{{ __('messages.cc_next_finish') }}</button>
        </div>
    </section>

    {{-- Schritt 3: Prüfen und herunterladen --}}
    <section x-show="step === 3" data-step="3">
        <h2 tabindex="-1">{{ __('messages.cc_step_3') }}</h2>
        <div class="cc-box">
            <p class="cc-good" x-show="!w.length">✓ {{ __('messages.cc_all_good') }}</p>
            <ul class="cc-checks" x-show="w.length">
                <template x-for="(x, i) in w" :key="i">
                    <li :class="'cc-' + x.level"><b x-text="t('level_' + x.level)"></b> <span x-text="warnText(x)"></span> <button type="button" class="cc-link" x-show="x.fix" @click="fix(x)" x-text="t('f_' + x.fix)"></button></li>
                </template>
            </ul>
        </div>

        <template x-if="maps().length">
            <div>
                <div class="cc-box cc-dl">
                    <template x-if="campaign"><div>
                        <label for="cc-pack">{{ __('messages.cc_pack') }}</label>
                        <input id="cc-pack" type="text" x-model="s.pack" maxlength="50" :placeholder="pack" spellcheck="false">
                        <p class="cc-dim" x-text="t('pack_hint', { file: pack + '.pk3' })"></p>
                    </div></template>
                    <button type="button" class="cc-btn cc-main cc-big" @click="saveAll()" :disabled="errors.length > 0">⬇ {{ __('messages.cc_download_all') }}</button>
                    <p class="cc-bad" x-show="errors.length">{{ __('messages.cc_fix_first') }}</p>
                    <p class="cc-row"><span class="cc-dim">{{ __('messages.cc_single') }}</span>
                        <template x-if="campaign"><button type="button" class="cc-btn" :disabled="errors.length > 0" @click="saveAs(pack + '.pk3', pk3())" x-text="pack + '.pk3'"></button></template>
                        <template x-if="campaign"><button type="button" class="cc-btn" :disabled="errors.length > 0" @click="saveAs(pack + '.campaign', campaignText)" x-text="pack + '.campaign'"></button></template>
                        <button type="button" class="cc-btn" :disabled="errors.length > 0" @click="saveAs(cfgName, cycleText)" x-text="cfgName"></button></p>
                </div>

                <div class="cc-box">
                    <h3>{{ __('messages.cc_files_title') }}</h3>
                    <p x-show="!files.length">{{ __('messages.cc_files_none') }}</p>
                    <template x-if="files.length">
                        <div>
                            <p class="cc-dim" x-text="t('files_hint', { n: files.length, size: total ? (files.some((f) => !f.size) ? '≥ ' : '') + size(total) : '?', folder: folder() })"></p>
                            <ul class="cc-files">
                                <template x-for="f in files" :key="f.key">
                                    <li>
                                        <span><b x-text="f.pk3s.join(', ') || t('pk3_unknown')"></b><small x-text="f.maps.join(', ')"></small>
                                            <small x-show="f.unsure && f.slug">{{ __('messages.cc_pk3_look') }}</small><small x-show="!f.slug">{{ __('messages.cc_not_here_long') }}</small></span>
                                        <span class="cc-dim" x-text="size(f.size)"></span>
                                        <span class="cc-row"><template x-if="f.slug"><a class="cc-btn" :href="page(f)" target="_blank" rel="noopener" :aria-label="t('page_of', { map: f.maps[0] })">{{ __('messages.cc_page') }}</a></template>
                                            <template x-if="f.slug"><a class="cc-btn" :href="download(f)" rel="nofollow" :aria-label="t('download_of', { map: f.maps[0] })">⬇ {{ __('messages.cc_download') }}</a></template></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>
                </div>

                <div class="cc-box">
                    <h3>{{ __('messages.cc_how_title') }}</h3>
                    <ol class="cc-how"><template x-for="(x, i) in howto()" :key="i"><li x-text="x"></li></template></ol>
                    <details>
                        <summary>{{ __('messages.cc_fast_title') }}</summary>
                        <p x-text="t(s.game === 'et' ? 'fast_et' : 'fast_rtcw', { folder: folder() })"></p>
                        <pre tabindex="0" x-text="fastCfg()"></pre><button type="button" class="cc-btn" @click="copy(fastCfg())">{{ __('messages.cc_copy') }}</button>
                    </details>
                    <template x-if="campaign"><details><summary x-text="'scripts/' + pack + '.campaign'"></summary><pre tabindex="0" x-text="campaignText"></pre><button type="button" class="cc-btn" @click="copy(campaignText)">{{ __('messages.cc_copy') }}</button></details></template>
                    <details><summary x-text="cfgName"></summary><pre tabindex="0" x-text="cycleText"></pre><button type="button" class="cc-btn" @click="copy(cycleText)">{{ __('messages.cc_copy') }}</button></details>
                </div>

                <div class="cc-box">
                    <h3>{{ __('messages.cc_share') }}</h3>
                    <p class="cc-dim">{{ __('messages.cc_share_hint') }}</p>
                    <button type="button" class="cc-btn" @click="makeLink()">{{ __('messages.cc_share_copy') }}</button>
                    <input type="text" readonly x-show="share" :value="share" @focus="$el.select()" aria-label="{{ __('messages.cc_share') }}">
                </div>
            </div>
        </template>
        <button type="button" class="cc-btn" @click="go(campaign ? 2 : 1)">← <span x-text="t(campaign ? 'step_2' : 'step_1')"></span></button>
    </section>

    {{-- Einlesen: bleibt auf dem Gerät --}}
    <dialog x-ref="import" class="cc-dialog" aria-labelledby="cc-import-title" @click.self="$el.close()">
        <div>
            <h2 id="cc-import-title">{{ __('messages.cc_import') }}</h2>
            <p class="cc-dim">{{ __('messages.cc_import_hint') }}</p>
            <label class="cc-file" :class="over && 'cc-over'" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="readFiles($event.dataTransfer.files)">
                <span>{{ __('messages.cc_import_files') }}</span>
                <input type="file" multiple accept=".campaign,.pk3,.zip,.cfg,.txt" @change="readFiles($el.files); $el.value = ''">
            </label>
            <label for="cc-paste">{{ __('messages.cc_import_paste') }}</label>
            <textarea id="cc-paste" rows="5" x-model="importText" maxlength="262144" spellcheck="false" placeholder="oasis, battery, goldrush"></textarea>
            <label class="cc-check"><input type="checkbox" x-model="importReplace"> {{ __('messages.cc_import_replace') }}</label>
            <p role="status" x-show="busy">{{ __('messages.cc_searching') }}</p>
            <template x-if="note && !note.ok"><div class="cc-why" role="alert"><p x-text="note.text"></p><ul><template x-for="p in note.problems"><li x-text="p"></li></template></ul></div></template>
            <div class="cc-row cc-between">
                <button type="button" class="cc-btn" @click="$refs.import.close()">{{ __('messages.cc_close') }}</button>
                <button type="button" class="cc-btn cc-main" :disabled="!importText.trim() || busy" @click="readPaste()">{{ __('messages.cc_import_read') }}</button>
            </div>
        </div>
    </dialog>

    <p class="cc-sr" role="status" aria-live="polite" x-text="say"></p>
    <p class="cc-toast" role="status" aria-live="polite" x-show="toast" x-transition.opacity x-text="toast"></p>
</div>
<noscript><p class="cc">{{ __('messages.cc_noscript') }}</p></noscript>

@push('scripts')
<script type="application/json" id="cc-data">@json($tool, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
@foreach(['campaign-tool', 'campaign-creator'] as $js)
<script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
@endforeach
@endpush
</x-layouts.app>
