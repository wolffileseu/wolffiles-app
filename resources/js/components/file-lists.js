/**
 * Eigene Listen: das kleine Fenster „Zu einer Liste“ und die Seite einer Liste.
 * Texte und Adressen kommen aus der Seite; Namen werden nur als Text eingesetzt, nie als HTML.
 */

/** Ersetzt :platzhalter. */
const fill = (text, values) => Object.entries(values).reduce((t, [key, value]) => t.split(`:${key}`).join(value), text);

/** Anfrage an den Server; wirft einen Fehler, dessen Text man zeigen kann. */
async function send(text, method, url, body = undefined, extra = {}) {
    let response;
    try {
        response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '', ...(body ? { 'Content-Type': 'application/json' } : {}) },
            body: body ? JSON.stringify(body) : undefined,
            ...extra,
        });
    } catch {
        throw new Error(text.error);
    }
    if (response.ok) return response.json();
    if (response.status === 401 || response.status === 419) throw new Error(text.login);
    if (response.status === 429) throw new Error(text.slow);
    if (response.status === 422) {
        const data = await response.json().catch(() => ({}));
        throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? text.error);
    }
    throw new Error(text.error);
}

async function copyText(value, field) {
    try {
        await navigator.clipboard.writeText(value);
    } catch {
        field?.select();
        document.execCommand('copy');
    }
}

/** Ein Fenster für die ganze Seite; es öffnet sich bei jedem Knopf mit data-add-to-list. */
export function fileListDialog(text, urls) {
    return {
        file: null,
        title: '',
        lists: [],
        loading: false,
        loaded: false,
        saving: false,
        name: '',
        say: '',
        error: '',
        opener: null,

        init() {
            document.addEventListener('click', (e) => {
                const button = e.target.closest?.('[data-add-to-list]');
                if (button) this.open(button);
            });
        },

        async open(button) {
            this.opener = button;
            const file = Number(button.dataset.addToList);
            Object.assign(this, { file, title: button.dataset.title, lists: [], loaded: false, loading: true, name: '', saving: false, say: '', error: '' });
            this.$refs.dialog.showModal();
            try {
                const { lists } = await send(text, 'GET', urls.menu.replace('/0', `/${file}`));
                if (this.file !== file) return;
                this.lists = lists.map((l) => ({ ...l, busy: false }));
                this.loaded = true;
            } catch (e) {
                if (this.file !== file) return;
                this.error = e.message;
            }
            this.loading = false;
            this.$nextTick(() => this.$refs.dialog.querySelector(this.lists.length ? 'input[type=checkbox]' : '[data-new-name]')?.focus());
        },

        close() {
            this.$refs.dialog.close();
        },

        /**
         * Schnelles Hin und Her: eine Anfrage nach der anderen, am Ende gilt der letzte Klick.
         * Die Datei steht von Anfang an fest, denn das Fenster kann inzwischen zu einer anderen gehören.
         */
        async toggle(list, box) {
            const file = this.file;
            list.has = box.checked;
            if (list.busy) return;
            list.busy = true;
            this.error = '';
            let done = !list.has;
            try {
                while (done !== list.has) {
                    const want = list.has;
                    list.count = (await send(text, want ? 'PUT' : 'DELETE', `${urls.base}/${list.id}/files/${file}`)).count;
                    done = want;
                }
                if (this.file === file) this.say = fill(list.has ? text.added : text.removed, { list: list.name });
            } catch (e) {
                list.has = done;
                if (this.file === file) Object.assign(this, { say: '', error: e.message });
            }
            list.busy = false;
            // Dasselbe Fenster neu geöffnet, bevor alles gesendet war: den Haken nachziehen
            const shown = this.file === file && this.lists.find((l) => l.id === list.id);
            if (shown && !shown.busy) Object.assign(shown, { has: list.has, count: list.count });
        },

        async create() {
            if (this.saving || !this.name.trim()) return;
            const file = this.file;
            this.saving = true;
            this.error = '';
            try {
                const { list } = await send(text, 'POST', urls.base, { name: this.name.trim(), file });
                if (this.file !== file) return;
                if (!this.lists.some((l) => l.id === list.id)) this.lists.push({ ...list, busy: false });
                this.say = fill(text.added, { list: list.name });
                this.name = '';
            } catch (e) {
                if (this.file !== file) return;
                this.say = '';
                this.error = e.message;
            }
            this.saving = false;
        },
    };
}

/** Seite einer Liste: ordnen, Notiz, Bild, verschieben, entfernen, Mapnamen. Die Zeilen selbst kommen fertig vom Server. */
export function fileListPage(text, urls) {
    let timer = null, sending = false, again = false, frame = 0;
    let list = null, total = null, none = null, undoButton = null; // $refs gibt es nicht mehr, sobald die geklickte Zeile weg ist
    let hide = null, queue = Promise.resolve(), gone = [], last = null;

    return {
        say: '',
        error: '',
        undo: false, // „Rückgängig“ gehört zur Meldung, die gerade zu sehen ist
        unsaved: '', // Fehler beim Speichern der Reihenfolge; bleibt stehen, bis sie gespeichert ist
        item: null,
        title: '',
        note: '',
        place: 1,
        available: false,
        target: '',
        busy: false,
        games: null,

        init() {
            list = this.$refs.rows;
            total = this.$refs.total;
            none = this.$refs.none;
            undoButton = this.$refs.undo;
            window.addEventListener('pagehide', () => { if (timer || this.unsaved) this.saveOrder({ keepalive: true }); });
            // Nach dem Entfernen rutscht die nächste Zeile unter den Finger: ein zweites Tippen dort zählt kurz nicht
            list?.addEventListener('click', (e) => {
                if (!last || Date.now() - last.at > 600 || (e.detail && Math.hypot(e.clientX - last.x, e.clientY - last.y) > 40)) return;
                e.preventDefault();
                e.stopPropagation();
            }, true);
        },

        rows() {
            return [...list.children];
        },
        row(el) {
            return el.closest('[data-item]');
        },
        tell(key, values = {}) {
            this.show(fill(text[key], values));
        },
        show(message, undo = false) {
            if (!undo) gone = [];
            clearTimeout(hide);
            Object.assign(this, { error: '', say: '', undo });
            this.$nextTick(() => { this.say = message; });
            // Mit „Rückgängig“ bleibt die Meldung stehen, bis man sie schließt
            if (!undo) hide = setTimeout(() => { this.say = ''; }, 6000);
        },
        fail(e) {
            Object.assign(this, { error: e.message, say: '' });
        },
        dismiss() {
            gone = [];
            Object.assign(this, { error: '', say: '', undo: false });
        },

        /* ---------- Reihenfolge ---------- */
        numbers() {
            const rows = this.rows();
            rows.forEach((row, i) => {
                row.querySelector('[data-number]').textContent = i + 1;
                row.querySelector('[data-act="up"]').disabled = i === 0;
                row.querySelector('[data-act="down"]').disabled = i === rows.length - 1;
            });
        },
        moveTo(row, index) {
            const rows = this.rows(), from = rows.indexOf(row), to = Math.max(0, Math.min(rows.length - 1, index));
            if (from === to) return false;
            rows[to][to > from ? 'after' : 'before'](row);
            this.numbers();
            return true;
        },
        placed(row) {
            const rows = this.rows();
            this.tell('moved', { n: rows.indexOf(row) + 1, all: rows.length, file: row.dataset.title });
            clearTimeout(timer);
            timer = setTimeout(() => this.saveOrder(), 500);
        },
        step(button, by) {
            const row = this.row(button);
            if (!this.moveTo(row, this.rows().indexOf(row) + by)) return;
            this.placed(row);
            // Umgehängte Zeilen und gesperrte Knöpfe verlieren den Fokus
            (button.disabled ? row.querySelector('[data-act="up"]:enabled, [data-act="down"]:enabled') : button)?.focus();
        },
        async saveOrder(extra = {}) {
            clearTimeout(timer);
            timer = null;
            if (sending) { again = true; return; }
            sending = true;
            try {
                await send(text, 'PUT', `${urls.list}/order`, { items: this.rows().map((row) => Number(row.dataset.item)) }, extra);
                if (this.unsaved) this.tell('saved');
                this.unsaved = '';
            } catch (e) {
                this.say = '';
                this.unsaved = e.message;
            }
            sending = false;
            if (again) { again = false; this.saveOrder(); }
        },
        grab(e) {
            if (e.button) return;
            e.preventDefault();
            const row = this.row(e.currentTarget), start = this.rows().indexOf(row);
            row.style.outline = '2px solid #f59e0b';
            let y = e.clientY;
            const look = () => {
                const over = document.elementFromPoint(row.getBoundingClientRect().left + 60, y)?.closest('[data-item]');
                if (over && over !== row && list.contains(over)) this.moveTo(row, this.rows().indexOf(over));
            };
            const follow = (ev) => { y = ev.clientY; look(); };
            // Nach der Zeit, nicht je Bild: lange Listen zeichnen langsam. 'instant', weil die Seite sonst jeden Schritt weich rollt
            let then = performance.now();
            const edge = (now) => {
                const by = (y < 120 ? -1 : y > innerHeight - 90 ? 1 : 0) * Math.min(60, Math.max(0, now - then) * 0.7);
                then = now;
                if (by) { window.scrollBy({ top: by, behavior: 'instant' }); look(); }
                frame = requestAnimationFrame(edge);
            };
            const end = () => {
                window.removeEventListener('pointermove', follow);
                window.removeEventListener('pointerup', end);
                window.removeEventListener('pointercancel', end);
                cancelAnimationFrame(frame);
                row.style.outline = '';
                if (this.rows().indexOf(row) !== start) this.placed(row);
            };
            window.addEventListener('pointermove', follow);
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
            frame = requestAnimationFrame(edge);
        },

        /* ---------- Ein Eintrag ---------- */
        openItem(button) {
            const row = this.row(button);
            Object.assign(this, { item: row, title: row.dataset.title, note: row.dataset.note, available: row.dataset.available === '1', place: this.rows().indexOf(row) + 1, target: '', error: '', say: '' });
            this.$refs.itemDialog.showModal();
        },
        itemUrl(row) {
            return `${urls.list}/items/${row.dataset.item}`;
        },
        async run(work) {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            try { await work(); } catch (e) { this.error = e.message; }
            this.busy = false;
        },
        saveItem() {
            return this.run(async () => {
                const row = this.item, { note } = await send(text, 'PATCH', this.itemUrl(row), { note: this.note });
                row.dataset.note = note;
                const line = row.querySelector('[data-note-text]');
                line.textContent = note;
                line.hidden = !note;
                this.$refs.itemDialog.close();
                this.tell('saved');
                if (urls.sortable && Number(this.place) >= 1 && this.moveTo(row, Number(this.place) - 1)) this.placed(row);
            });
        },
        setCover() {
            return this.run(async () => {
                await send(text, 'PATCH', this.itemUrl(this.item), { cover: true });
                this.$refs.itemDialog.close();
                this.tell('cover_done');
            });
        },
        moveItem() {
            return this.run(async () => {
                const { count } = await send(text, 'POST', `${this.itemUrl(this.item)}/move`, { list: Number(this.target) });
                this.$refs.itemDialog.close();
                this.drop(this.item, count);
            });
        },
        /** Eine Anfrage nach der anderen; die Zeile wird sofort blass. */
        queued(row, work) {
            if (row.ariaBusy === 'true') return;
            row.ariaBusy = 'true';
            queue = queue.then(work).catch((e) => this.fail(e)).finally(() => { row.ariaBusy = 'false'; });
            return queue;
        },
        removeItem(button, event) {
            const row = this.row(button);
            return this.queued(row, async () => {
                const { count } = await send(text, 'DELETE', this.itemUrl(row));
                last = { at: Date.now(), x: event.clientX, y: event.clientY };
                this.drop(row, count, true);
            });
        },
        newest(button) {
            const row = this.row(button);
            return this.queued(row, async () => {
                await send(text, 'POST', `${this.itemUrl(row)}/newest`);
                location.reload();
            });
        },
        drop(row, count, undo = false) {
            const next = row.nextElementSibling, focus = next ?? row.previousElementSibling;
            row.remove();
            total.textContent = count;
            none.hidden = !!focus;
            if (urls.sortable) this.numbers();
            this.show(fill(text.removed_file, { file: row.dataset.title }), undo);
            if (undo) gone.push({ row, next });
            if (focus) focus.querySelector('[data-act="remove"]').focus();
            else if (undo) this.$nextTick(() => undoButton.focus());
        },
        /** Holt den zuletzt entfernten Eintrag zurück, mit Notiz und an seinen Platz. */
        restore() {
            const entry = gone.at(-1);
            if (!entry) return;
            const { row, next } = entry;
            return this.queued(row, async () => {
                const { count, restored } = await send(text, 'POST', `${this.itemUrl(row)}/restore`);
                if (!restored) return location.reload(); // inzwischen in einem anderen Fenster wieder hinzugefügt
                gone = gone.filter((g) => g !== entry);
                if (next?.parentNode === list) next.before(row);
                else list.append(row);
                last = null;
                total.textContent = count;
                none.hidden = true;
                if (urls.sortable) {
                    this.numbers();
                    this.saveOrder();
                }
                const before = gone.at(-1);
                this.show([fill(text.restored, { file: row.dataset.title }), before ? fill(text.removed_file, { file: before.row.dataset.title }) : ''].join(' ').trim(), !!before);
                row.querySelector('[data-act="remove"]').focus();
            });
        },

        /* ---------- Mapnamen und Link ---------- */
        openMaps() {
            this.games = null;
            this.$refs.mapsDialog.showModal();
            return this.run(async () => { this.games = Object.entries((await send(text, 'GET', `${urls.maps}`)).games).map(([game, g]) => ({ game, ...g })); });
        },
        async copyMaps(game, field) {
            await copyText(game.maps.join('\n'), field);
            this.tell('copied_text');
        },
        async copyLink(field) {
            await copyText(field.value, field);
            this.tell('copied_text');
        },
    };
}
