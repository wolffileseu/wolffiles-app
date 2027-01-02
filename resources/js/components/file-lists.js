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
            Object.assign(this, { file, title: button.dataset.title, lists: [], loaded: false, loading: true, name: '', say: '', error: '' });
            this.$refs.dialog.showModal();
            try {
                const { lists } = await send(text, 'GET', urls.menu.replace('/0', `/${file}`));
                if (this.file !== file) return;
                this.lists = lists.map((l) => ({ ...l, busy: false }));
                this.loaded = true;
            } catch (e) {
                this.error = e.message;
            }
            this.loading = false;
            this.$nextTick(() => this.$refs.dialog.querySelector(this.lists.length ? 'input[type=checkbox]' : '[data-new-name]')?.focus());
        },

        close() {
            this.$refs.dialog.close();
        },

        /** Schnelles Hin und Her: eine Anfrage nach der anderen, am Ende gilt der letzte Klick. */
        async toggle(list, box) {
            list.has = box.checked;
            if (list.busy) return;
            list.busy = true;
            this.error = '';
            let done = !list.has;
            try {
                while (done !== list.has) {
                    const want = list.has;
                    list.count = (await send(text, want ? 'PUT' : 'DELETE', `${urls.base}/${list.id}/files/${this.file}`)).count;
                    done = want;
                }
                this.say = fill(list.has ? text.added : text.removed, { list: list.name });
            } catch (e) {
                list.has = done;
                this.say = '';
                this.error = e.message;
            }
            list.busy = false;
        },

        async create() {
            if (this.saving || !this.name.trim()) return;
            this.saving = true;
            this.error = '';
            try {
                const { list } = await send(text, 'POST', urls.base, { name: this.name.trim(), file: this.file });
                this.lists.push({ ...list, busy: false });
                this.say = fill(text.added, { list: list.name });
                this.name = '';
            } catch (e) {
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
    let list = null, total = null; // $refs gibt es nicht mehr, sobald die geklickte Zeile weg ist

    return {
        say: '',
        error: '',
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
            window.addEventListener('pagehide', () => { if (timer) this.saveOrder({ keepalive: true }); });
        },

        rows() {
            return [...list.children];
        },
        row(el) {
            return el.closest('[data-item]');
        },
        tell(key, values = {}) {
            this.error = '';
            this.say = '';
            this.$nextTick(() => { this.say = fill(text[key], values); });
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
            } catch (e) {
                this.error = e.message;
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
            const edge = () => {
                const by = y < 120 ? -10 : y > innerHeight - 90 ? 10 : 0;
                if (by) { window.scrollBy(0, by); look(); }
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
                if (urls.sortable && this.moveTo(row, Number(this.place) - 1)) this.placed(row);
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
        removeItem(button) {
            return this.run(async () => {
                const row = this.row(button), { count } = await send(text, 'DELETE', this.itemUrl(row));
                this.drop(row, count);
            });
        },
        newest(button) {
            return this.run(async () => {
                await send(text, 'POST', `${this.itemUrl(this.row(button))}/newest`);
                location.reload();
            });
        },
        drop(row, count) {
            const next = row.nextElementSibling ?? row.previousElementSibling;
            row.remove();
            if (!next) return location.reload();
            total.textContent = count;
            if (urls.sortable) this.numbers();
            next.querySelector('[data-act="remove"]').focus();
            this.tell('removed_file', { file: row.dataset.title });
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
