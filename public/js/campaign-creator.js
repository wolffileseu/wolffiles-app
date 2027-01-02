/* Oberfläche des Kampagnen-Werkzeugs (Alpine). Alle Regeln des Spiels stehen in campaign-tool.js. */
window.campaignCreator = () => {
    const T = CampaignTool, cfg = JSON.parse(document.getElementById('cc-data').textContent);
    const KEY = 'wf_campaign', copyOf = (x) => JSON.parse(JSON.stringify(x));
    let uid = 0, timer = null, searchTimer = null, abort = null, last = '', drafts = {}, scroll = 0, root = null; // root: $root gibt es nicht mehr, wenn die geklickte Zeile schon weg ist
    const keyed = (s) => { s.campaigns.forEach((c) => { c.k ??= ++uid; c.maps.forEach((m) => { m.k ??= ++uid; }); }); return s; };
    const stockEntry = (game, m) => ({ map: m.map, title: m.title, modes: m.modes, thumb: m.thumb, game, stock: true, known: true, arena: true, pk3: null, id: null, slug: null, size: 0 });

    return {
        T, LIMITS: T.LIMITS, s: keyed(T.clean({})), step: 1, active: 0, w: [],
        q: '', type: '', results: [], more: false, loading: false, failed: '',
        undoStack: [], redoStack: [], dragging: null, say: '', toast: '',
        offer: null, note: null, importText: '', importReplace: true, busy: false, over: false, share: '', open: null,

        init() {
            root = this.$root;
            try {
                const saved = JSON.parse(localStorage.getItem(KEY) || 'null');
                if (saved && saved.drafts) {
                    for (const g of ['et', 'rtcw']) if (saved.drafts[g]) drafts[g] = T.clean({ ...saved.drafts[g], game: g });
                    this.s = keyed(drafts[saved.game] || T.clean({ game: saved.game }));
                }
            } catch { /* kaputter Speicher: leer beginnen */ }
            if (!this.maps().length && !this.s.campaigns[0].name) this.s.campaigns[0].name = this.t('default_name');
            last = JSON.stringify(this.s);
            this.refresh();
            this.$watch('s', () => { this.refresh(); if (!this.dragging) { clearTimeout(timer); timer = setTimeout(() => this.record(), 400); } });
            this.$watch('q', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => this.search(), 250); });
            this.$watch('type', () => this.search());
            window.addEventListener('pagehide', () => this.record());
            window.addEventListener('hashchange', () => this.fromHash());
            this.fromHash();
            this.search();
            this.resolve();
        },

        /* ---------- Texte ---------- */
        t(key, a = {}) {
            let text = cfg.t[key] ?? key;
            for (const k of Object.keys(a).sort((x, y) => y.length - x.length)) text = text.split(':' + k).join(a[k]);
            return text;
        },
        size(b) { return b ? new Intl.NumberFormat(document.documentElement.lang, { maximumFractionDigits: b < 1e7 ? 1 : 0 }).format(b / 1048576) + ' MB' : ''; },
        typeName(x) { return cfg.types[x] || ''; },
        types: cfg.types,
        flash(text) { this.toast = ''; this.$nextTick(() => { this.toast = text; clearTimeout(this._toast); this._toast = setTimeout(() => { this.toast = ''; }, 5000); }); },
        page(m) { return cfg.urls.page.replace('-slug-', encodeURIComponent(m.slug)); },
        download(m) { return cfg.urls.download.replace('-slug-', encodeURIComponent(m.slug)); },

        /* ---------- Zustand ---------- */
        maps() { return T.allMaps(this.s); },
        get campaign() { return this.s.mode === 'campaign'; },
        get steps() { return this.campaign ? [1, 2, 3] : [1, 3]; },
        get errors() { return this.w.filter((x) => x.level === 'error'); },
        refresh() { this.w = T.check(this.s); if (this.active >= this.s.campaigns.length) this.active = this.s.campaigns.length - 1; },
        rowWarn(c, i) { return this.w.find((x) => x.c === c && x.i === i); },
        warnText(x) {
            const many = this.campaign && this.s.campaigns.length > 1 && x.code !== 'empty' ? (T.strip(this.s.campaigns[x.c]?.name || '') || this.t('campaign_n', { n: x.c + 1 })) + ': ' : '';
            return many + this.t('w_' + x.code, x.a.mode ? { ...x.a, mode: this.t('mode_' + x.a.mode) } : x.a);
        },
        record() {
            clearTimeout(timer);
            const now = JSON.stringify(this.s);
            if (now === last) return;
            this.undoStack.push(last); if (this.undoStack.length > 60) this.undoStack.shift();
            this.redoStack = []; last = now; this.save();
        },
        silent() { last = JSON.stringify(this.s); this.save(); }, // nachgeladene Angaben sind kein Schritt zum Zurücknehmen
        save() {
            drafts[this.s.game] = this.s;
            try { localStorage.setItem(KEY, JSON.stringify({ game: this.s.game, drafts })); } catch { /* voll oder gesperrt */ }
        },
        travel(from, to, word) {
            this.record();
            if (!from.length) return;
            const el = document.activeElement, act = el?.dataset.act, k = el?.closest('[data-k]')?.dataset.k;
            to.push(last); last = from.pop();
            this.s = JSON.parse(last);
            this.save(); this.resolve(); this.say = this.t(word);
            if (!this.campaign && this.step === 2) this.step = 1;
            // Umgebaute Zeilen und gesperrte Knöpfe verlieren den Fokus
            this.$nextTick(() => {
                if (el?.isConnected && !el.disabled && document.activeElement === el) return;
                (root.querySelector(`[data-k="${k}"] [data-act="${act}"]:enabled`) || (el?.isConnected && !el.disabled ? el : root.querySelector('.cc-head button:enabled')))?.focus({ preventScroll: true });
            });
        },
        undo() { this.travel(this.undoStack, this.redoStack, 'undone'); },
        redo() { this.travel(this.redoStack, this.undoStack, 'redone'); },
        shortcuts(e) {
            if (!(e.ctrlKey || e.metaKey) || e.altKey || /^(input|textarea|select)$/i.test(e.target.tagName)) return;
            const k = e.key.toLowerCase();
            if (k === 'z' || k === 'y') { e.preventDefault(); k === 'y' || e.shiftKey ? this.redo() : this.undo(); }
        },
        go(n) {
            this.step = n;
            this.$nextTick(() => { const h = root.querySelector(`[data-step="${n}"] h2`); h?.focus({ preventScroll: true }); root.scrollIntoView({ block: 'start' }); });
        },
        setGame(g) {
            if (g === this.s.game) return;
            this.record(); this.save();
            this.s = keyed(copyOf(drafts[g] || T.clean({ game: g, campaigns: [{ name: this.t('default_name') }] })));
            this.active = 0; this.step = 1; this.type = ''; this.results = [];
            this.record(); this.search(); this.resolve();
        },
        setMode(m) {
            if (m !== 'campaign' && this.s.campaigns.length > 1) {
                const [first, ...rest] = this.s.campaigns;
                first.maps.push(...rest.flatMap((c) => c.maps));
                this.s.campaigns = [first]; this.active = 0;
                this.flash(this.t('merged'));
            }
            this.s.mode = m;
            if (m !== 'campaign' && this.step === 2) this.step = 1;
        },
        modes() { return Object.keys(T.MODES[this.s.game]); },
        reset() {
            this.record();
            this.s = keyed(T.clean({ game: this.s.game, mode: this.s.mode, campaigns: [{ name: this.t('default_name') }] }));
            this.active = 0; this.step = 1; this.note = null; this.record();
            this.flash(this.t('cleared'));
        },

        /* ---------- Suche ---------- */
        async search() {
            abort?.abort();
            const ctl = abort = new AbortController(), p = new URLSearchParams({ game: this.s.game });
            if (this.q.trim()) p.set('q', this.q.trim().slice(0, 80));
            if (this.type) p.set('type', this.type);
            this.loading = true; this.failed = '';
            try {
                const r = await fetch(cfg.urls.search + '?' + p, { signal: ctl.signal, headers: { Accept: 'application/json' } });
                if (!r.ok) throw r.status;
                const d = await r.json();
                this.results = d.maps; this.more = d.more;
            } catch (e) {
                if (ctl.signal.aborted) return;
                this.failed = this.t(e === 429 ? 'search_slow' : 'search_failed');
            }
            if (abort === ctl) this.loading = false;
        },
        stock() {
            const q = this.q.trim().toLowerCase();
            return this.type && this.type !== 'objective' ? [] : cfg.stock[this.s.game].filter((m) => (this.campaign || this.allows(m)) && (!q || (m.map + ' ' + m.title).toLowerCase().includes(q)));
        },
        allows(m) { return m.modes.includes(T.MODES[this.s.game][this.s.mode]); },
        entry(r, pick = r.pick) {
            const o = r.options[pick];
            return { map: o.map, pk3: o.pk3, id: o.id, slug: o.slug, size: o.size, arena: o.arena ?? null, title: r.title, thumb: r.thumb, game: r.game, known: true, stock: false, modes: null };
        },
        optionText(r, o) {
            const many = new Set(r.options.map((x) => x.map.toLowerCase())).size > 1;
            return [many || !o.v ? o.map : '', o.v ? 'v' + String(o.v).replace(/^v(?=\d)/i, '') : '', this.size(o.size)].filter(Boolean).join(' · ');
        },
        count(map) { const k = map.toLowerCase(); return this.maps().filter((m) => m.map.toLowerCase() === k).length; },
        add(m) {
            if (this.maps().length >= T.LIMITS.total) return this.flash(this.t('full', { max: T.LIMITS.total }));
            this.s.campaigns[this.active].maps.push({ ...m, k: ++uid });
            this.say = this.t('added', { map: m.map, n: this.s.campaigns[this.active].maps.length });
        },
        addStock(m) { this.add(stockEntry(this.s.game, m)); },
        get typed() { const m = T.cleanMap(this.q); return m.length > 1 && T.mapOk(m) && !/\s/.test(this.q.trim()) && !this.stock().some((x) => x.map === m.toLowerCase()) && !this.results.some((r) => r.options.some((o) => o.map.toLowerCase() === m.toLowerCase())) ? m : ''; },
        addTyped() { this.add(T.cleanEntry({ map: this.typed })); this.resolve(); },
        fill() {
            const c = this.s.campaigns[this.active], have = new Set(this.maps().map((m) => m.map.toLowerCase()));
            const pool = [...this.stock().map((m) => stockEntry(this.s.game, m)), ...this.results.map((r) => this.entry(r))].filter((m) => !have.has(m.map.toLowerCase()) && T.mapOk(m.map));
            for (let n = Math.max(1, 6 - c.maps.length); n > 0 && pool.length && c.maps.length < T.LIMITS.maps; n--) c.maps.push({ ...pool.splice(Math.floor(Math.random() * pool.length), 1)[0], k: ++uid });
        },

        /** Holt zu bloßen Namen (Link, Import, eigene Eingabe) Bild, pk3 und Größe; was die Seite nicht kennt, bleibt als unbekannt stehen. */
        async resolve() {
            const game = this.s.game, open = () => this.maps().filter((m) => m.known === null && !m.stock);
            for (const m of open()) { const own = cfg.stock[game].find((x) => x.map === m.map.toLowerCase()); if (own) Object.assign(m, stockEntry(game, own)); }
            const names = [...new Set(open().map((m) => m.map.toLowerCase()))].filter((n) => T.mapOk(n) && !n.includes(','));
            for (let i = 0; i < names.length; i += 60) {
                let found;
                try {
                    const r = await fetch(cfg.urls.search + '?' + new URLSearchParams({ game, names: names.slice(i, i + 60).join(',') }), { headers: { Accept: 'application/json' } });
                    if (!r.ok) throw r.status;
                    found = (await r.json()).found;
                } catch { break; }
                if (this.s.game !== game) return;
                this.record();
                for (const m of open()) {
                    const n = m.map.toLowerCase(), r = Object.hasOwn(found, n) ? found[n] : null;
                    if (!names.slice(i, i + 60).includes(n)) continue;
                    if (!r) { m.known = false; continue; }
                    const same = r.options.findIndex((o) => o.map.toLowerCase() === n && o.pk3 === m.pk3);
                    Object.assign(m, this.entry(r, m.pk3 && same >= 0 ? same : r.pick), m.pk3 && same < 0 ? { pk3: m.pk3 } : {});
                }
            }
            this.refresh(); this.silent();
        },

        /* ---------- Liste ordnen ---------- */
        find(k) { for (let c = 0; c < this.s.campaigns.length; c++) { const i = this.s.campaigns[c].maps.findIndex((m) => m.k === k); if (i >= 0) return [c, i]; } return null; },
        place(k, c, i) { const [fc, fi] = this.find(k), [m] = this.s.campaigns[fc].maps.splice(fi, 1); this.s.campaigns[c].maps.splice(i, 0, m); this.active = c; },
        move(c, i, d, e) {
            const k = this.s.campaigns[c].maps[i].k, n = i + d;
            if (n >= 0 && n < this.s.campaigns[c].maps.length) this.place(k, c, n);
            else if (this.s.campaigns[c + d]) this.place(k, c + d, d > 0 ? 0 : this.s.campaigns[c + d].maps.length);
            else return;
            this.tell(k);
            const what = e?.currentTarget?.dataset.act;
            if (what) this.$nextTick(() => root.querySelector(`[data-k="${k}"] [data-act="${what}"]`)?.focus());
        },
        tell(k) { const [c, i] = this.find(k), list = this.s.campaigns[c]; this.say = this.t('moved', { map: list.maps[i].map, n: i + 1, all: list.maps.length }); },
        remove(c, i) {
            const [m] = this.s.campaigns[c].maps.splice(i, 1);
            this.say = this.t('removed', { map: m.map });
            this.$nextTick(() => { const rows = root.querySelectorAll(`[data-list="${c}"] [data-act="del"]`); (rows[Math.min(i, rows.length - 1)] || root.querySelector('#cc-q'))?.focus({ preventScroll: true }); });
        },
        grab(e, k) {
            if (e.button) return;
            e.preventDefault(); this.record(); this.dragging = k;
            let x = e.clientX, y = e.clientY;
            const step = () => {
                const el = document.elementFromPoint(x, y)?.closest('[data-c]');
                if (!el || !root.contains(el)) return;
                const [fc, fi] = this.find(k), c = +el.dataset.c, i = el.dataset.i === undefined ? (c === fc ? fi : this.s.campaigns[c].maps.length) : +el.dataset.i;
                if (c !== fc || i !== fi) this.place(k, c, i);
            };
            const moveTo = (ev) => { x = ev.clientX; y = ev.clientY; step(); };
            const edge = () => { const d = y < 110 ? -9 : y > innerHeight - 90 ? 9 : 0; if (d) { window.scrollBy(0, d); step(); } scroll = requestAnimationFrame(edge); };
            const end = () => {
                window.removeEventListener('pointermove', moveTo); window.removeEventListener('pointerup', end); window.removeEventListener('pointercancel', end);
                cancelAnimationFrame(scroll); this.dragging = null; this.tell(k); this.record();
            };
            window.addEventListener('pointermove', moveTo); window.addEventListener('pointerup', end); window.addEventListener('pointercancel', end);
            scroll = requestAnimationFrame(edge);
        },
        addCampaign() {
            if (this.s.campaigns.length >= T.LIMITS.campaigns) return;
            this.s.campaigns.push(keyed(T.clean({ campaigns: [{ name: `${this.t('default_name')} ${this.s.campaigns.length + 1}` }] })).campaigns[0]);
            this.active = this.s.campaigns.length - 1;
        },
        dropCampaign(i) { this.s.campaigns.splice(i, 1); this.active = Math.max(0, this.active - (i <= this.active ? 1 : 0)); this.flash(this.t('campaign_removed')); },
        setVersion(m, r) { Object.assign(m, r); },

        /* ---------- Meldungen ---------- */
        fix(x) {
            const m = x.i === null ? null : this.s.campaigns[x.c]?.maps[x.i];
            if (x.fix === 'choose') return this.go(1);
            if (x.fix === 'search') { this.type = ''; this.q = m.map.replace(/[_-]?(b|beta|v|final|fp|te)_?\d*\w?$/i, ''); this.active = x.c; this.go(1); return this.$nextTick(() => root.querySelector('#cc-q').focus()); }
            T.fix(this.s, copyOf(x), this.t('default_name')); keyed(this.s);
            this.flash(this.t('fixed'));
        },

        /* ---------- Texte der Kampagne ---------- */
        color(c, field, code, id) {
            const el = document.getElementById(id), a = el.selectionStart ?? el.value.length;
            c[field] = el.value.slice(0, a) + '^' + code + el.value.slice(a);
            this.$nextTick(() => { el.focus(); el.setSelectionRange(a + 2, a + 2); });
        },
        nameLen(c) { return T.strip(T.gameName(c.name)).length; },
        descLen(c) { return T.gameText(c.desc).length; },
        preview(c) { return T.lines(T.gameText(c.desc), T.LIMITS.descWidth).slice(0, T.LIMITS.descLines); },
        previewName(c) { return T.lines(T.gameName(c.name) || '…', 999)[0] || []; },
        nameSize(c) { const n = this.nameLen(c); return n <= 13 ? 1.5 : n <= 17 ? 1.25 : n <= 20 ? 1.05 : n <= 26 ? 0.85 : 0.68; },

        /* ---------- Einlesen ---------- */
        async readFiles(files) {
            this.busy = true; this.over = false;
            const all = { kind: 'none', campaigns: [], maps: [], type: null, problems: [], files: {} }, bad = [];
            for (const f of [...files].slice(0, 20)) {
                let r = null;
                try { r = await T.readFile(f.name, f); } catch { /* keine lesbare Datei */ }
                if (!r || r.kind === 'none') { bad.push(f.name); continue; }
                // Config und Kampagne zusammen: dann steht in der Config nur die Reihenfolge
                all.campaigns.push(...r.campaigns); all.maps.push(...r.maps); all.problems.push(...r.problems); Object.assign(all.files, r.files);
                all.type = all.type ?? r.type; all.kind = r.kind;
            }
            if (all.campaigns.some((c) => c.short)) all.problems = all.problems.filter((p) => p.code !== 'p_only_name');
            this.busy = false;
            this.take(all, bad);
        },
        readPaste() { this.take({ files: {}, ...T.readText(this.importText) }, []); },
        take(r, bad) {
            const maps = r.campaigns.length ? r.campaigns.flatMap((c) => c.maps) : r.maps;
            const problems = [...new Set(r.problems.map((p) => this.t(p.code, p.a)).concat(bad.map((name) => this.t('p_file', { name }))))].slice(0, 12);
            this.note = { ok: maps.length > 0, text: this.t(maps.length ? 'import_done' : 'import_none', { maps: maps.length }), problems };
            if (!maps.length) return;
            this.record();
            const own = (g) => maps.filter((m) => cfg.stock[g].some((x) => x.map === m.toLowerCase())).length, entry = (map) => ({ map, pk3: r.files[map.toLowerCase()] || null });
            const game = !r.campaigns.length && own('rtcw') > own('et') ? 'rtcw' : r.campaigns.length ? 'et' : this.s.game;
            const mode = r.campaigns.length ? 'campaign' : Object.keys(T.MODES[game]).find((k) => T.MODES[game][k] === r.type) || (game === this.s.game ? this.s.mode : null);
            const list = (r.campaigns.length ? r.campaigns : [{ name: this.s.campaigns[0].name || this.t('default_name'), maps }]).map((c) => ({ ...c, maps: c.maps.map(entry) }));
            const taken = (c) => ({ ...c, short: Object.hasOwn(T.STOCK_CAMPAIGNS, (c.short || '').toLowerCase()) ? '' : c.short });
            if (this.importReplace || game !== this.s.game) { this.s = keyed(T.clean({ game, mode, campaigns: list.map(taken) })); this.active = 0; }
            else if (this.campaign && r.campaigns.length) this.s.campaigns.push(...keyed(T.clean({ campaigns: list.map(taken) })).campaigns.slice(0, T.LIMITS.campaigns - this.s.campaigns.length));
            else this.s.campaigns[this.active].maps.push(...keyed(T.clean({ campaigns: [{ maps: maps.map(entry) }] })).campaigns[0].maps);
            this.record(); this.importText = ''; root.querySelector('dialog').close(); this.step = 1; this.search(); this.resolve();
        },

        /* ---------- Teilen ---------- */
        fromHash() {
            const m = /^#s=(.+)$/.exec(location.hash);
            if (!m) return;
            history.replaceState(null, '', location.pathname + location.search);
            const s = T.decode(m[1]);
            if (!s) return this.flash(this.t('link_bad'));
            if (this.maps().length) this.offer = s; else this.accept(s);
        },
        accept(s) { this.record(); this.s = keyed(s); this.offer = null; this.active = 0; this.step = 1; this.record(); this.search(); this.resolve(); this.flash(this.t('link_opened')); },
        makeLink() { this.share = cfg.urls.tool + '#s=' + T.encode(this.s); this.copy(this.share); },
        async copy(text) {
            try { await navigator.clipboard.writeText(text); } catch {
                const el = document.createElement('textarea'); el.value = text; root.append(el); el.select(); document.execCommand('copy'); el.remove();
            }
            this.flash(this.t('copied'));
        },

        /* ---------- Ausgabe ---------- */
        get pack() { return T.packOf(this.s); },
        get cfgName() { return T.cfgName(this.s); },
        get files() { return T.needed(this.s); },
        get total() { return this.files.reduce((n, f) => n + f.size, 0); },
        get campaignText() { return T.campaignFile(this.s); },
        get cycleText() { return T.cycleFile(this.s); },
        pk3() { return T.zip([{ name: `scripts/${this.pack}.campaign`, data: this.campaignText }]); },
        folder() { return this.s.game === 'et' ? 'etmain' : 'main'; },
        readme() {
            const line = '-'.repeat(60), out = [this.campaign ? this.s.campaigns.map((c) => T.strip(c.name)).join(', ') : this.t('mode_' + this.s.mode), cfg.urls.tool, line, '', this.t('how_title'), ''];
            this.howto().forEach((x, i) => out.push(`${i + 1}. ${x}`));
            out.push('', line, this.t('files_title'), '');
            if (!this.files.length) out.push(this.t('files_none'));
            for (const f of this.files) out.push(`- ${f.pk3s.join(', ') || this.t('pk3_unknown')} (${f.maps.join(', ')}) ${this.size(f.size)}${f.slug ? '\n  ' + this.page(f) : ''}`);
            out.push('', line, this.t('fast_title'), '', this.fastCfg(), '');
            this.s.campaigns.forEach((c) => c.maps.length && out.push(line, ...(this.campaign ? [T.strip(c.name)] : []), ...c.maps.map((m, i) => `${i + 1}. ${m.map}`), ''));
            return out.join('\n').replace(/\n/g, '\r\n');
        },
        howto() {
            const a = { pk3: this.pack + '.pk3', cfg: this.cfgName, folder: this.folder() };
            return [this.files.length ? this.t('how_maps', a) : null, this.campaign ? this.t('how_pk3', a) : null, this.t('how_cfg', a), this.t('how_exec', a), this.t('how_restart', a), ...(this.campaign ? [this.t('how_check', a), this.t('how_change', a)] : [])].filter(Boolean);
        },
        fastCfg() {
            return this.s.game === 'et' ? 'set sv_allowDownload "1"\nset sv_wwwDownload "1"\nset sv_wwwBaseURL "http://example.com/et"' : 'set sv_allowDownload "1"';
        },
        saveAs(name, data) {
            const url = URL.createObjectURL(new Blob([data], { type: 'application/octet-stream' })), a = document.createElement('a');
            a.href = url; a.download = name; document.body.append(a); a.click(); a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 30000);
            this.say = this.t('saved', { file: name });
        },
        saveAll() {
            const files = [{ name: this.cfgName, data: this.cycleText }, { name: 'README.txt', data: this.readme() }];
            if (this.campaign) files.unshift({ name: this.pack + '.pk3', data: this.pk3() });
            this.saveAs((this.campaign ? this.pack : this.cfgName.replace('.cfg', '')) + '.zip', T.zip(files));
        },
    };
};
