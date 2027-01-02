/**
 * Formular für private Nachrichten: Dateien per Knopf, Ziehen oder Einfügen, Liste, Fortschritt.
 * Ohne JavaScript bleibt das normale Dateifeld; geprüft wird in jedem Fall noch einmal auf dem Server.
 *
 * @param upload Grenzen und Texte aus PmAttachmentService::form()
 * @param body   Text nach einem Fehler
 */
export default function dmForm(upload, body = '') {
    return {
        body,
        preview: false,
        files: [],
        errors: [],
        dragging: false,
        progress: null,
        xhr: null,

        init() {
            // Der Browser merkt sich die Auswahl beim Zurückgehen
            this.$nextTick(() => this.add(this.$refs.files.files));
        },

        add(list) {
            const errors = [];
            const files = [...this.files];
            for (const file of list) {
                const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
                const same = files.some((f) => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
                if (same) continue;
                if (!upload.types.includes(extension)) errors.push(upload.text.type.replace(':name', () => file.name));
                else if (!file.size) errors.push(upload.text.empty.replace(':name', () => file.name));
                else if (file.size > upload.maxSize) errors.push(upload.text.too_big.replace(':name', () => file.name));
                else if (files.length >= upload.maxFiles) {
                    errors.push(upload.text.too_many);
                    break;
                } else if (this.total(files) + file.size > upload.maxTotal) {
                    errors.push(upload.text.total);
                    break;
                } else files.push(file);
            }
            this.errors = errors;
            this.set(files);
        },

        remove(index) {
            this.errors = [];
            this.set(this.files.filter((_, i) => i !== index));
            this.keepFocus();
        },

        /** Verschwindet der gerade benutzte Knopf, bleibt die Tastatur im Formular. */
        keepFocus() {
            this.$nextTick(() => {
                const active = document.activeElement;
                if (!active || active === document.body || !active.offsetParent) this.$refs.add.focus();
            });
        },

        /** Die Liste ist immer auch der Inhalt des Dateifelds. */
        set(files) {
            const data = new DataTransfer();
            files.forEach((file) => data.items.add(file));
            this.$refs.files.files = data.files;
            this.files = files;
        },

        total(files) {
            return files.reduce((sum, file) => sum + file.size, 0);
        },

        size(bytes) {
            if (bytes < 1024) return `${bytes} B`;
            const [value, unit] = bytes < 1024 ** 2 ? [bytes / 1024, 'KB'] : [bytes / 1024 ** 2, 'MB'];
            return `${value.toFixed(1).replace(/\.0$/, '')} ${unit}`;
        },

        hasFiles(event) {
            return [...(event.dataTransfer?.types ?? [])].includes('Files');
        },

        dragOver(event) {
            if (!this.hasFiles(event)) return;
            event.preventDefault();
            this.dragging = true;
        },

        dragLeave(event) {
            if (!this.$root.contains(event.relatedTarget)) this.dragging = false;
        },

        drop(event) {
            if (!this.hasFiles(event)) return;
            event.preventDefault();
            this.dragging = false;
            if (this.progress === null) this.add(event.dataTransfer.files);
        },

        /** Bildschirmfotos heißen alle „image.png“: Name mit Uhrzeit. Kopierter Text bleibt Text. */
        paste(event) {
            const data = event.clipboardData;
            if (this.progress !== null || !data?.files.length || data.types.includes('text/plain')) return;
            event.preventDefault();
            const now = new Date();
            const stamp = new Date(now - now.getTimezoneOffset() * 60000).toISOString().slice(0, 19).replace('T', '_').replaceAll(':', '-');
            this.add([...data.files].map((file, i) => (/^image\.\w+$/.test(file.name)
                ? new File([file], `screenshot_${stamp}${i ? `_${i + 1}` : ''}.${file.name.split('.').pop()}`, { type: file.type, lastModified: now.getTime() })
                : file)));
        },

        submit(event) {
            if (this.progress !== null) return event.preventDefault();
            this.errors = [];
            if (!this.files.length) {
                if (!this.body.trim()) {
                    event.preventDefault();
                    this.errors = [upload.text.empty_body];
                }
                return; // ohne Dateien sendet der Browser wie immer
            }
            event.preventDefault();
            this.send();
        },

        send() {
            const xhr = new XMLHttpRequest();
            this.xhr = xhr;
            this.progress = 0;
            xhr.open('POST', this.$root.action);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable) this.progress = Math.floor((e.loaded / e.total) * 100);
            };
            xhr.onload = () => {
                let data = {};
                try {
                    data = JSON.parse(xhr.responseText);
                } catch {
                    // Fehlerseite des Webservers statt JSON
                }
                if (xhr.status < 300 && data.redirect) {
                    this.set([]);
                    window.location.assign(data.redirect);
                    return;
                }
                const known = { 401: upload.text.session, 413: upload.text.request_too_large, 419: upload.text.session, 403: data.message };
                this.fail(data.errors ? Object.values(data.errors).flat() : [known[xhr.status] || upload.text.server_error]);
            };
            xhr.onerror = () => this.fail([upload.text.network]);
            xhr.onabort = () => this.fail([]);
            xhr.send(new FormData(this.$root));
        },

        fail(errors) {
            this.progress = null;
            this.xhr = null;
            this.errors = errors;
            this.keepFocus();
        },

        progressText() {
            return this.progress < 100 ? upload.text.progress.replace(':percent', this.progress) : upload.text.processing;
        },

        /** Für Screenreader: Zahl der Dateien, beim Hochladen nur jeder vierte Teil statt jedes Prozent. */
        announce() {
            if (this.progress === null) return this.files.length ? upload.text.count.replace(':count', this.files.length) : '';
            return this.progress < 100 ? upload.text.progress.replace(':percent', Math.floor(this.progress / 25) * 25) : upload.text.processing;
        },

        removeText(file) {
            return upload.text.remove.replace(':name', () => file.name);
        },
    };
}
