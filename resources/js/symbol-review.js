/**
 * Symbol-Prüfung im Admin. Ein Klick wirkt sofort im Browser; gespeichert wird gesammelt im Hintergrund.
 * Die Liste (nur Nummern) bleibt so stehen, wie sie geladen wurde: Kacheln springen nicht, auch wenn sie entschieden sind.
 */
const SAVE_DELAY = 600; // ms Ruhe, dann wird gespeichert …
const SAVE_LATEST = 3000; // … bei ständigem Klicken spätestens nach so vielen
const MAX_CHANGES = 1000;
const MAX_UNDO = 50;
const TIMEOUT = 30000; // ms; eine hängende Verbindung soll das Speichern nicht aufhalten
const PAGE_SIZES = [24, 48, 96];
const FILTERS = { status: 'pending', label: '', range: '', files: '', hint: '', q: '', sort: 'score' };

/** Bilder im Voraus laden; gemerkt wird das Versprechen, damit jedes nur einmal geholt wird. */
const pictures = new Map();
function picture(url) {
    if (!pictures.has(url)) {
        const img = new Image();
        img.src = url;
        const ready = img.decode().then(() => url);
        ready.catch(() => pictures.delete(url));
        pictures.set(url, ready);
        if (pictures.size > 300) pictures.delete(pictures.keys().next().value);
    }
    return pictures.get(url);
}

function symbolReview(config) {
    // Nichts davon soll die Anzeige neu zeichnen
    const seen = new Set();
    const loaded = new Set();
    const prefix = `symbol-review:${config.user}:`;
    const store = prefix + Date.now() + Math.random().toString(36).slice(2, 8);
    const date = new Intl.DateTimeFormat(config.locale, { dateStyle: 'medium', timeStyle: 'short' });
    const number = new Intl.NumberFormat(config.locale);
    const score = new Intl.NumberFormat(config.locale, { minimumFractionDigits: 1, maximumFractionDigits: 2 });
    let token = config.token;
    let observer = null;
    let timer = null;
    let due = null;
    let last = null; // zuletzt markierte Kachel, für Umschalt-Klick
    let listRun = 0;
    let scrollBack = null;
    let urlTimer = null;
    let stepped = 0;
    const asked = new Map(); // Angaben, die gerade unterwegs sind

    return {
        filters: { ...FILTERS },
        size: 48,
        mode: 'grid',
        pos: 0,
        stacks: [],
        items: {},
        labels: [],
        ranges: [],
        stats: { counts: { pending: 0, flagged: 0, safe: 0 }, today: 0, mine: 0, files: 0 },
        loading: true,
        loadError: false,
        marked: {},
        broken: {},
        unseen: {},
        drag: null,
        hover: null,
        focus: null, // mit Tasten angesteuerte Kachel; gilt, bis sich die Maus wieder bewegt
        turning: false,

        queue: [],
        sending: [],
        save: { state: 'ok', tries: 0, next: 0 },
        now: Date.now(),
        undos: [],
        toast: null,

        big: { url: null, ready: false, failed: false },
        touch: null,
        panel: { open: false, loading: false, error: false, total: 0, files: [], ids: [] },
        stackKey: null,

        async init() {
            this.readUrl();
            this.$watch('filters', () => this.load());
            this.$watch('size', () => { this.pos = this.pageStart; this.openPage(); });
            window.addEventListener('keydown', (e) => this.key(e));
            window.addEventListener('pointerup', () => { setTimeout(() => { this.drag = null; }); }); // erst nach dem Klick
            window.addEventListener('online', () => this.flush());
            window.addEventListener('focus', () => this.backAgain());
            document.addEventListener('visibilitychange', () => document.hidden && this.leave());
            window.addEventListener('pagehide', () => this.leave());
            window.addEventListener('beforeunload', (e) => {
                if (this.unsaved && !['ok', 'saving'].includes(this.save.state)) e.preventDefault();
            });
            setInterval(() => { this.now = Date.now(); }, 1000);
            observer = new IntersectionObserver((entries) => entries.forEach((e) => {
                if (e.isIntersecting) { seen.add(+e.target.dataset.key); delete this.unseen[e.target.dataset.key]; }
            }), { threshold: 0.5 });
            await this.restore();
            await this.load(true);
        },

        // ---- Texte ----

        t(key, values = {}) {
            return (config.text[key] ?? key).replace(/:([a-z]+)/g, (all, name) => values[name] ?? all);
        },
        n: (value) => number.format(value),
        score,
        when: (at) => (at ? date.format(new Date(at)) : ''),
        label: (label) => config.labels[label] ?? label,
        statusText(status) { return this.t(status === 'mixed' ? 'mixed' : status); },
        rangeText(r) {
            return r.to === null ? this.t('range_open', { from: score.format(r.from) }) : this.t('range', { from: score.format(r.from), to: score.format(r.to) });
        },
        /** Wie oft es in diesem Bereich bisher zutraf; unter 20 Entscheidungen sagt das nichts. */
        odds(r) {
            const done = r.flagged + r.safe;
            if (done < 20) return this.t('odds_few', { done: this.n(done) });
            return this.t('odds', { flagged: this.n(r.flagged), done: this.n(done), percent: this.n(Math.round((100 * r.flagged) / done)) });
        },
        oddsFor(item) {
            const r = item && this.ranges.find((x) => item.score >= x.from && (x.to === null || item.score < x.to));
            return r ? `${this.rangeText(r)}: ${this.odds(r)}` : '';
        },

        // ---- Liste und Seiten ----

        readUrl() {
            const url = new URLSearchParams(location.search);
            for (const name of Object.keys(FILTERS)) if (url.has(name)) this.filters[name] = url.get(name);
            if (PAGE_SIZES.includes(+url.get('size'))) this.size = +url.get('size');
            if (url.get('mode') === 'single') this.mode = 'single';
        },
        /** Wo es nach dem Neuladen weitergeht. Entschiedenes steht dann nicht mehr in der offenen Liste. */
        get anchor() {
            if (this.filters.status !== 'pending') return this.pos;
            const from = this.mode === 'grid' ? this.pageStart : this.pos;
            return this.stacks.findIndex((ids, i) => i >= from && ids.some((id) => (this.items[id]?.status ?? 'pending') === 'pending'));
        },
        /** Gesammelt, denn Browser erlauben das nicht beliebig oft hintereinander. */
        rememberPlace() {
            clearTimeout(urlTimer);
            urlTimer = setTimeout(() => this.writeUrl(), 400);
        },
        writeUrl() {
            clearTimeout(urlTimer);
            const at = this.anchor;
            const url = new URL(location.href);
            const set = (name, value, normal) => (value && value !== normal ? url.searchParams.set(name, value) : url.searchParams.delete(name));
            for (const [name, normal] of Object.entries(FILTERS)) set(name, this.filters[name], normal);
            set('size', String(this.size), '48');
            set('mode', this.mode, 'grid');
            set('at', at > 0 ? String(this.stacks[at][0]) : '', '');
            try { history.replaceState(history.state, '', url); } catch { /* dann eben beim nächsten Mal */ }
        },
        get filtered() {
            return Object.keys(FILTERS).some((name) => !['status', 'sort'].includes(name) && this.filters[name] !== '');
        },
        clearFilters() {
            this.filters = { ...FILTERS, status: this.filters.status, sort: this.filters.sort };
        },

        async get(url, params) {
            const query = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== ''));
            const response = await fetch(`${url}?${query}`, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(TIMEOUT) });
            if (response.status === 401) this.save.state = 'login';
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            token = data.token;
            if (this.save.state === 'login' && !this.running) {
                this.save = { state: 'ok', tries: 0, next: 0 };
                if (this.unsaved) this.flush();
            }
            return data;
        },

        async load(first = false) {
            const run = ++listRun;
            this.loading = true;
            this.loadError = false;
            this.stackKey = null;
            try {
                // Was noch unterwegs ist, soll die neue Liste schon kennen
                if (!first) await this.flush();
                const data = await this.get(config.urls.list, this.filters);
                if (run !== listRun) return;
                this.stacks = data.stacks;
                this.labels = data.labels;
                this.ranges = data.ranges;
                if (!this.unsaved) this.stats = data.stats;
                this.items = {};
                asked.clear();
                const at = first ? +new URLSearchParams(location.search).get('at') : 0;
                this.pos = Math.max(0, at ? this.stacks.findIndex((ids) => ids.includes(at)) : 0);
                await this.openPage(first && this.mode === 'single');
            } catch {
                if (run === listRun) this.loadError = true;
            } finally {
                if (run === listRun) this.loading = false;
            }
        },

        get page() { return Math.floor(this.pos / this.size); },
        get pages() { return Math.max(1, Math.ceil(this.stacks.length / this.size)); },
        get pageStart() { return this.page * this.size; },
        get tiles() { return this.stacks.slice(this.pageStart, this.pageStart + this.size); },
        get current() { return this.stacks[this.pos] ?? []; },

        /** Angaben zu den Bildern holen, die noch fehlen. */
        async need(stacks) {
            const ids = stacks.flat().filter((id) => !this.items[id]);
            const open = ids.filter((id) => !asked.has(id));
            if (open.length) {
                const request = this.fetchItems(open).finally(() => open.forEach((id) => asked.get(id) === request && asked.delete(id)));
                open.forEach((id) => asked.set(id, request));
            }
            await Promise.all(new Set(ids.map((id) => asked.get(id))));
        },
        async fetchItems(ids) {
            const items = this.items;
            const data = await this.get(config.urls.items, { ids: ids.join(',') });
            if (this.items !== items) return; // gehört zur vorigen Liste
            for (const item of data.items) this.items[item.id] ??= item;
            // Was noch nicht gespeichert ist, weiß der Server nicht
            for (const [id, , to] of [...this.sending, ...this.queue]) {
                if (this.items[id] && this.items[id].status !== to) Object.assign(this.items[id], { status: to, by: config.name });
            }
        },

        async openPage(top = false) {
            this.marked = {};
            this.unseen = {};
            this.hover = this.focus = null;
            last = null;
            this.rememberPlace();
            this.big.ready = false; // bis das richtige Bild da ist, gilt keine Taste
            if (top) this.$nextTick(() => this.$root.querySelector('.sr-work')?.scrollIntoView({ block: 'start' }));
            try {
                this.loadError = false;
                if (this.mode === 'grid') await this.need(this.tiles);
                else if (!await this.needAround()) return;
                this.ahead().catch(() => {}); // klappt es nicht, wird es beim Umblättern geholt
            } catch {
                this.loadError = true;
            }
        },

        /** Einzeln: Angaben blockweise holen statt bei jedem Schritt. False, wenn man schon weiter ist. */
        async needAround() {
            const { pos } = this;
            const fast = Date.now() - stepped < 80; // Pfeiltaste gehalten: erst laden, wo sie losgelassen wird
            stepped = Date.now();
            if (fast) await new Promise((done) => { setTimeout(done, 120); });
            if (this.pos !== pos) return false;
            const block = (at) => this.need(this.stacks.slice(at - (at % 24), at - (at % 24) + 24));
            if (!this.items[this.current[0]]) await block(pos);
            if (this.pos !== pos) return false;
            this.showBig();
            await block(pos + 6);
            return this.pos === pos;
        },

        /** Das Nächste schon holen, höchstens vier Bilder auf einmal. */
        async ahead() {
            const grid = this.mode === 'grid';
            const next = grid ? this.stacks.slice(this.pageStart + this.size, this.pageStart + 2 * this.size) : this.stacks.slice(this.pos + 1, this.pos + 5);
            await this.need(next);
            const urls = next.map((ids) => this.image(ids[0], grid ? 'thumb' : 'preview'));
            const work = async () => { while (urls.length) await picture(urls.shift()).catch(() => {}); };
            await Promise.all([work(), work(), work(), work()]);
        },

        goPage(page) {
            if (page < 0 || page >= this.pages) return;
            this.pos = page * this.size;
            this.openPage(true);
        },

        setMode(mode, key = null) {
            if (key !== null) this.pos = this.stacks.findIndex((ids) => ids[0] === key);
            if (mode === 'single' && this.mode === 'grid') scrollBack = window.scrollY;
            const same = this.tiles[0]?.[0];
            this.mode = mode;
            this.openPage(mode === 'single');
            // Zurück im Raster dort weitermachen, wo man war
            if (mode === 'grid') this.$nextTick(() => (scrollBack !== null && same === this.tiles[0]?.[0]) && window.scrollTo(0, scrollBack));
        },

        image(id, size = 'thumb') {
            return `${config.images}/${size}/${id}?v=${this.items[id]?.v ?? ''}`;
        },

        // ---- Stand eines Stapels ----

        status(ids) {
            const all = new Set(ids.map((id) => this.items[id]?.status ?? 'pending'));
            return all.size > 1 ? 'mixed' : [...all][0];
        },
        fileIds(ids) { return new Set(ids.flatMap((id) => this.items[id]?.files ?? [])); },
        twins(ids) {
            const found = {};
            for (const id of ids) for (const twin of this.items[id]?.twins ?? []) if (!ids.includes(twin.id)) found[twin.status] ??= twin;
            return Object.values(found);
        },
        deciders(ids) {
            const item = ids.map((id) => this.items[id]).filter((i) => i?.at).sort((a, b) => (a.at < b.at ? 1 : -1))[0];
            return item ? this.t('decided_by', { name: item.by ?? this.t('unknown'), when: this.when(item.at) }) : '';
        },
        conflict(ids) { return ids.some((id) => this.items[id]?.conflict); },

        watch(el, key) { el.dataset.key = key; observer.observe(el); },
        onLoad(key) { loaded.add(key); delete this.broken[key]; },
        onBroken(key) { this.broken[key] = true; },

        // ---- Markieren ----

        keys() { return this.tiles.map((ids) => ids[0]); },
        get markedKeys() { return this.keys().filter((key) => this.marked[key]); },
        mark(key, range = false) {
            if (this.drag?.moved) return; // gezogen und wieder zurück: kein Klick
            const on = !this.marked[key];
            if (range && last !== null) return this.markRange(last, key, true);
            on ? (this.marked[key] = true) : delete this.marked[key];
            last = key;
        },
        markRange(from, to, on) {
            const keys = this.keys();
            const [a, b] = [keys.indexOf(from), keys.indexOf(to)].sort((x, y) => x - y);
            if (a < 0) return;
            for (const key of keys.slice(a, b + 1)) on ? (this.marked[key] = true) : delete this.marked[key];
        },
        /** Die Kachel, für die eine Taste gilt. Sie ist sichtbar umrandet: nie eine andere als die, die man meint. */
        get target() { return this.focus ?? this.hover; },
        press(key, e) {
            if (e.button !== 0) return;
            if (e.pointerType === 'mouse' && !e.shiftKey) this.drag = { from: key, moved: false };
        },
        /** Mit gedrückter Maustaste über die Kacheln ziehen markiert sie. */
        enter(key) {
            this.hover = key;
            if (!this.drag || key === this.drag.from) return;
            this.drag.moved = true;
            this.markRange(this.drag.from, key, true);
            last = key;
        },
        stacksOf(keys) { return keys.map((key) => this.tiles.find((ids) => ids[0] === key)).filter(Boolean); },

        // ---- Entscheiden ----

        /** @param changes [[Nummer, neuer Stand], …] */
        apply(changes, undo = true) {
            const done = [];
            const at = new Date().toISOString();
            for (const [id, to] of changes) {
                const item = this.items[id];
                if (!item || item.status === to) continue;
                done.push([id, item.status, to]);
                this.stats.counts[item.status]--;
                this.stats.counts[to]++;
                Object.assign(item, { status: to, by: to === 'pending' ? null : config.name, at: to === 'pending' ? null : at, conflict: false });
            }
            if (!done.length) return 0;
            if (undo) {
                this.undos.push({ changes: done, first: done[0][0] });
                if (this.undos.length > MAX_UNDO) this.undos.shift();
            }
            this.queue.push(...done);
            this.keep();
            this.rememberPlace();
            // Nach einem Fehler läuft schon die Uhr für den nächsten Versuch
            if (!['retry', 'login'].includes(this.save.state)) {
                clearTimeout(timer);
                due ??= Date.now() + SAVE_LATEST;
                timer = setTimeout(() => this.flush(), Math.max(0, Math.min(SAVE_DELAY, due - Date.now())));
            }
            return done.length;
        },
        decide(ids, to) { return this.apply(ids.map((id) => [id, to])); },

        decideTile(ids, to) {
            this.decide(ids, to);
            delete this.marked[ids[0]];
        },
        decideMarked(to) {
            const stacks = this.stacksOf(this.markedKeys);
            const count = this.decide(stacks.flat(), to);
            this.marked = {};
            if (count) this.say(this.t('done', { status: this.statusText(to), count: this.n(count) }), true);
        },

        get rest() { return this.tiles.filter((ids) => !this.marked[ids[0]]).flat().filter((id) => this.items[id]?.status === 'pending'); },

        /** Markierte sind NS-Symbole, der Rest der Seite ist harmlos, weiter. Nur was man auch gesehen hat. */
        finishPage() {
            if (this.turning || this.filters.status !== 'pending') return;
            const open = this.tiles.filter((ids) => !this.marked[ids[0]] && ids.some((id) => this.items[id]?.status === 'pending'));
            const missed = open.map((ids) => ids[0]).filter((key) => !seen.has(key) && !this.broken[key]);
            if (missed.length) {
                this.unseen = Object.fromEntries(missed.map((key) => [key, true]));
                this.$root.querySelector(`[data-key="${missed[0]}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
                return this.say(this.t('unseen', { count: this.n(missed.length) }));
            }
            const ready = open.filter((ids) => loaded.has(ids[0]) && !this.broken[ids[0]]);
            const flagged = this.stacksOf(this.markedKeys).flat();
            const safe = ready.flat().filter((id) => this.items[id].status === 'pending');
            const count = this.apply([...flagged.map((id) => [id, 'flagged']), ...safe.map((id) => [id, 'safe'])]);
            if (count) this.undos.at(-1).marked = this.markedKeys; // kommen beim Rückgängigmachen wieder
            const left = open.length - ready.length;
            this.say([this.t('finished', { flagged: this.n(flagged.length), safe: this.n(safe.length) }), left ? this.t('not_loaded', { count: this.n(left) }) : ''].join(' '), true);
            this.marked = {};
            if (left) return;
            // Erst die Entscheidung zeigen, dann umblättern
            this.turning = true;
            requestAnimationFrame(() => setTimeout(() => {
                this.turning = false;
                this.page + 1 < this.pages ? this.goPage(this.page + 1) : this.load();
            }));
        },

        undo() {
            const step = this.undos.pop();
            if (!step) return;
            const back = step.changes.filter(([id, , to]) => this.items[id]?.status === to || !this.items[id]);
            // Nach einem Filterwechsel sind die Angaben weg: dann reicht der Stand, der gespeichert wurde, und die Liste kommt neu
            const gone = back.filter(([id]) => !this.items[id]);
            for (const [id, , to] of gone) this.items[id] = { id, status: to };
            const count = this.apply(back.map(([id, from]) => [id, from]), false);
            for (const [id] of gone) delete this.items[id]; // die echten Angaben holt openPage
            const pos = this.stacks.findIndex((ids) => ids.includes(step.first));
            if (pos >= 0) {
                const jump = this.mode === 'single' ? pos !== this.pos : Math.floor(pos / this.size) !== this.page;
                this.pos = pos;
                if (jump || gone.length) this.openPage();
            } else if (count) this.load();
            if (pos >= 0 && this.mode === 'grid') for (const key of step.marked ?? []) this.marked[key] = true;
            this.say(this.t('undone', { count: this.n(count) }));
        },

        say(text, undo = false) {
            clearTimeout(this.toast?.timer);
            this.toast = { text, undo, timer: setTimeout(() => { this.toast = null; }, undo ? 9000 : 6000) };
        },

        // ---- Speichern ----

        get unsaved() { return this.queue.length + this.sending.length; },
        get retryIn() { return Math.max(0, Math.ceil((this.save.next - this.now) / 1000)); },

        body(changes) { return JSON.stringify({ user: config.user, changes }); },
        post(changes) {
            const body = this.body(changes);
            return fetch(config.urls.decide, {
                method: 'POST',
                body,
                keepalive: body.length < 60000, // läuft weiter, wenn man die Seite verlässt
                signal: AbortSignal.timeout(TIMEOUT),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            });
        },

        /** Speichert der Reihe nach, immer nur eine Anfrage; nach einem Fehler geht genau dieselbe noch einmal hinaus. */
        flush() {
            this.running ??= this.send().finally(() => { this.running = null; });
            return this.running;
        },
        async send() {
            clearTimeout(timer);
            due = null;
            let saved = 0;
            while (this.unsaved) {
                if (!this.sending.length) this.sending = this.queue.splice(0, MAX_CHANGES);
                if (this.save.state === 'ok') this.save.state = 'saving';
                let status = 0;
                try {
                    let response = await this.post(this.sending);
                    if (response.status === 419) {
                        // Sitzung erneuert: neuen Schlüssel holen und gleich noch einmal
                        await this.get(config.urls.items, {});
                        response = await this.post(this.sending);
                    }
                    status = response.status;
                    if (!response.ok) throw new Error(status);
                    const data = await response.json();
                    token = data.token;
                    saved += data.saved;
                    this.sending = [];
                    this.clash(data.conflicts);
                    this.keep();
                    this.save = { state: 'ok', tries: 0, next: 0 };
                    if (!this.queue.length) this.stats = data.stats;
                } catch {
                    const tries = this.save.tries + 1;
                    const wait = Math.min(30, 2 ** tries) * 1000;
                    const state = status === 401 || this.save.state === 'login' ? 'login' : status === 403 ? 'denied' : 'retry';
                    this.save = { state, tries, next: Date.now() + wait };
                    this.now = Date.now();
                    if (state !== 'denied') timer = setTimeout(() => this.flush(), wait);
                    return saved;
                }
            }
            return saved;
        },
        /** Zurück im Fenster, vielleicht neu angemeldet: Speichern und Laden nachholen. */
        async backAgain() {
            if (this.save.state !== 'login') return;
            if (this.unsaved) await this.flush();
            else await this.get(config.urls.items, {}).catch(() => {});
            if (this.save.state === 'ok' && this.loadError) this.stacks.length ? this.openPage() : this.load();
        },

        /** Jemand anders war schneller: dessen Entscheidung gilt und wird gezeigt. */
        clash(all) {
            // Steht schon da, was hier gewollt ist, war es die eigene Entscheidung auf zweitem Weg (leave)
            const conflicts = all.filter((item) => this.items[item.id]?.status !== item.status);
            if (!conflicts.length) return;
            const ids = new Set(conflicts.map((item) => item.id));
            for (const item of conflicts) this.items[item.id] = { ...item, conflict: true };
            this.queue = this.queue.filter(([id]) => !ids.has(id));
            this.undos = this.undos.map((step) => ({ ...step, changes: step.changes.filter(([id]) => !ids.has(id)) })).filter((step) => step.changes.length);
            const names = [...new Set(conflicts.map((item) => item.by ?? this.t('unknown')))].join(', ');
            this.say(this.t('conflict', { count: this.n(conflicts.length), names }));
        },

        /** Ungespeichertes zusätzlich im Browser ablegen, falls er abstürzt oder das Netz wegbleibt. */
        keep() {
            try {
                const open = [...this.sending, ...this.queue];
                open.length ? localStorage.setItem(store, JSON.stringify(open)) : localStorage.removeItem(store);
            } catch { /* kein Platz oder gesperrt: dann bleibt nur die Warnung beim Verlassen */ }
        },
        async restore() {
            const open = [];
            try {
                for (const key of Object.keys(localStorage).filter((k) => k.startsWith(prefix)).sort()) {
                    open.push(...JSON.parse(localStorage.getItem(key)));
                    localStorage.removeItem(key);
                }
            } catch { /* nichts Lesbares da */ }
            if (!open.length) return;
            this.queue = [...open];
            this.keep();
            const saved = await this.flush();
            if (saved && !this.unsaved && !this.toast) this.say(this.t('restored', { count: this.n(saved) }));
        },
        leave() {
            this.writeUrl();
            if (!this.queue.length) return;
            // Eine laufende Anfrage kann verloren gehen oder später ankommen als diese: deshalb alles zusammen
            if (this.running) this.post([...this.sending, ...this.queue].slice(0, 3 * MAX_CHANGES)).catch(() => {});
            else this.flush();
        },

        // ---- Einzeln ----

        async showBig() {
            const id = this.current[0];
            if (!id || !this.items[id]) return;
            const url = this.image(id, 'preview');
            this.big = { url: this.big.url, ready: false, failed: false };
            try {
                await picture(url);
                if (this.current[0] === id) this.big = { url, ready: true, failed: false };
            } catch {
                if (this.current[0] === id) this.big = { url: null, ready: false, failed: true };
            }
        },
        step(by) {
            const pos = this.pos + by;
            if (pos < 0) return;
            if (pos >= this.stacks.length) return this.say(this.t('end'));
            this.pos = pos;
            this.openPage();
        },
        decideBig(to) {
            // Nie etwas entscheiden, das noch nicht zu sehen ist
            if (!this.big.ready || this.loading) return this.say(this.t('not_ready'));
            this.decide(this.current, to);
            if (this.pos + 1 < this.stacks.length) this.step(1);
            else this.say(this.t('end'));
        },
        swipe(e) {
            if (!this.touch) return;
            const x = e.changedTouches[0].clientX - this.touch.x;
            const y = e.changedTouches[0].clientY - this.touch.y;
            this.touch = null;
            if (Math.abs(x) > 60 && Math.abs(x) > 2 * Math.abs(y)) this.step(x < 0 ? 1 : -1);
        },

        // ---- Dateiliste und Stapel ----

        async showFiles(ids) {
            this.panel = { open: true, loading: true, error: false, total: 0, files: [], ids };
            this.$refs.files.showModal();
            try {
                const data = await this.get(config.urls.files, { ids: ids.join(',') });
                if (this.panel.ids === ids || String(this.panel.ids) === String(ids)) Object.assign(this.panel, { loading: false, total: data.total, files: data.files });
            } catch {
                Object.assign(this.panel, { loading: false, error: true });
            }
        },
        get openStack() { return this.stacks.find((ids) => ids[0] === this.stackKey) ?? []; },
        showStack(key) {
            this.stackKey = key;
            this.$refs.stack.showModal();
        },
        /** Ein Bild bekommt eine eigene Kachel gleich hinter dem Stapel. */
        takeOut(id) {
            const at = this.stacks.findIndex((ids) => ids[0] === this.stackKey);
            const rest = this.stacks[at].filter((other) => other !== id);
            this.stacks.splice(at, 1, rest, [id]);
            this.stackKey = rest[0];
            if (rest.length < 2) this.$refs.stack.close();
            if (this.mode === 'single') this.showBig();
            this.need(this.tiles).catch(() => {});
        },

        // ---- Tasten ----

        key(e) {
            const el = e.target;
            if (el.closest?.('input, textarea, select, [contenteditable]') || document.querySelector('dialog[open], .fi-modal-open')) return;
            if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'z') {
                e.preventDefault();
                return this.undo();
            }
            if (e.ctrlKey || e.metaKey || e.altKey || this.loading) return;
            const key = e.key.length === 1 ? e.key.toLowerCase() : e.key;
            // Gedrückt gehalten soll keine Taste durch die Liste rasen und dabei entscheiden
            if (e.repeat && !key.startsWith('Arrow')) return;
            const run = (this.mode === 'single' ? this.singleKeys(key) : this.gridKeys(key, el)) ?? { u: () => this.undo() }[key];
            if (!run) return;
            e.preventDefault();
            run();
        },
        singleKeys(key) {
            return {
                h: () => this.decideBig('safe'),
                n: () => this.decideBig('flagged'),
                ArrowRight: () => this.step(1),
                s: () => this.step(1),
                ArrowLeft: () => this.step(-1),
                Backspace: () => this.step(-1),
                Escape: () => this.setMode('grid'),
            }[key];
        },
        gridKeys(key, el) {
            const at = this.target;
            const byKeys = this.focus !== null;
            // Das umrandete Bild; gehört es zu den markierten oder ist keins umrandet, dann alle markierten.
            // Nie die markierten statt des umrandeten: es bliebe offen und gälte beim Abschließen der Seite als harmlos.
            const decide = (to) => () => (at && !this.marked[at] ? this.stacksOf([at]).forEach((ids) => this.decideTile(ids, to)) : this.decideMarked(to));
            const onButton = el.closest?.('button, a, summary') && !el.classList.contains('sr-pick');
            return {
                h: decide('safe'),
                n: decide('flagged'),
                w: () => this.finishPage(),
                x: () => at && this.mark(at),
                Enter: onButton || !at ? null : () => this.setMode('single', at),
                Escape: () => { this.marked = {}; },
                ArrowRight: () => this.focusTile(at, 1),
                ArrowLeft: () => this.focusTile(at, -1),
                ArrowDown: byKeys ? () => this.focusTile(at, this.columns()) : null,
                ArrowUp: byKeys ? () => this.focusTile(at, -this.columns()) : null,
            }[key];
        },
        columns() {
            return getComputedStyle(this.$root.querySelector('.sr-grid')).gridTemplateColumns.split(' ').length;
        },
        focusTile(key, by) {
            const keys = this.keys();
            const at = keys.indexOf(key);
            const next = keys[at < 0 ? 0 : Math.max(0, Math.min(keys.length - 1, at + by))];
            this.focus = next;
            this.$root.querySelector(`[data-key="${next}"] .sr-pick`)?.focus();
        },
    };
}

document.addEventListener('alpine:init', () => window.Alpine.data('symbolReview', symbolReview));
