/*
 * Kampagnen-Werkzeug: Lesen, Prüfen und Schreiben von .campaign, Rotations-Configs und pk3.
 * Läuft im Browser und in node als globalThis.CampaignTool (Test: tests/js/campaign-tool.mjs). Kein DOM, kein Netz.
 */
globalThis.CampaignTool = (function () {
    'use strict';

    // Grenzen des Spiels (ET 2.60b): 10 Maps je Kampagne, Dateipfade 63 Zeichen (maps/….bsp: 54 für den Namen), ein Textwert rund 1020 Bytes, Name 127
    const LIMITS = { maps: 10, campaigns: 20, total: 200, map: 54, name: 127, nameFits: 26, nameBest: 13, desc: 1000, descWidth: 23, descLines: 27, short: 32, pack: 40 };
    const MODES = { et: { campaign: 4, objective: 2, stopwatch: 3, lms: 5 }, rtcw: { objective: 5, stopwatch: 6, checkpoint: 7 } };
    const STOCK_CAMPAIGNS = {
        cmpgn_northafrica: { name: 'North Africa', maps: ['oasis', 'battery', 'goldrush'] },
        cmpgn_centraleurope: { name: 'Central Europe', maps: ['radar', 'railgun', 'fueldump'] },
    };
    const TC = [374, 374];

    /* ---------- Text ---------- */

    // Farbtabelle wie in App\Services\Tracker\ColorCodeService
    const COLORS = ['#000000', '#FF0000', '#00FF00', '#FFFF00', '#0000FF', '#00FFFF', '#FF00FF', '#FFFFFF', '#FF8000', '#808080', '#BFBFBF', '#BFBFBF', '#008000', '#808000', '#000080', '#800000',
        '#804000', '#FF991A', '#008080', '#800080', '#0080FF', '#8000FF', '#3399CC', '#CCFFCC', '#006633', '#FF0033', '#B31A1A', '#993300', '#CC9933', '#999933', '#FFFFBF', '#FFFF80'];
    const colorOf = (ch) => COLORS[(ch.charCodeAt(0) - 48) & 31];
    const strip = (s) => String(s).replace(/\^[^^]/g, '');
    const LETTERS = { 'ä': 'ae', 'ö': 'oe', 'ü': 'ue', 'Ä': 'Ae', 'Ö': 'Oe', 'Ü': 'Ue', 'ß': 'ss', 'ł': 'l', 'Ł': 'L', 'ı': 'i', 'æ': 'ae', 'Æ': 'Ae', 'ø': 'o', 'Ø': 'O', 'đ': 'd', 'Đ': 'D', 'œ': 'oe', 'Œ': 'Oe',
        '„': '"', '“': '"', '”': '"', '«': '"', '»': '"', '‚': "'", '‘': "'", '’': "'", '–': '-', '—': '-', '…': '...', '\u00a0': ' ', '\t': ' ' };

    /** Nur Zeichen, die jeder Client zeigt. */
    const ascii = (s) => String(s).replace(/[^\x20-\x7e\n]/g, (c) => LETTERS[c] ?? c.normalize('NFD').replace(/[^\x20-\x7e]/g, ''));
    /** So steht ein Text in der .campaign: kein Anführungszeichen, kein Backslash (Steuerzeichen des Spiels), * ist ein Zeilenwechsel. */
    const gameText = (s) => ascii(String(s).replace(/\r\n?|\\n/g, '\n')).replace(/"/g, "'").replace(/\\/g, '/').replace(/\n/g, '*').trim();
    const gameName = (s) => gameText(s).replace(/\*+/g, ' ');
    const slug = (s, max) => ascii(strip(s)).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, max).replace(/_+$/, '');

    /** Zeilen mit Farbstücken, umbrochen wie im Feld neben der Karte: [[{c, t}, …], …] */
    function lines(text, width) {
        const out = [];
        let color = '#FFFFFF';
        for (const para of String(text).split('*')) {
            let line = [], len = 0, word = [], wlen = 0;
            const flush = () => {
                if (len && len + wlen > width) { out.push(line); line = []; len = 0; }
                while (word.length && !len && word[0].t === ' ') { word.shift(); wlen--; }
                line.push(...word); len += wlen; word = []; wlen = 0;
            };
            for (let i = 0; i < para.length; i++) {
                if (para[i] === '^' && para[i + 1] && para[i + 1] !== '^') { color = colorOf(para[++i]); continue; }
                if (para[i] === ' ') flush();
                word.push({ c: color, t: para[i] });
                if (++wlen >= width) flush();
            }
            flush();
            out.push(line);
        }
        return out.map((l) => l.reduce((a, s) => {
            const last = a[a.length - 1];
            if (last && last.c === s.c) last.t += s.t; else a.push({ ...s });
            return a;
        }, []));
    }

    /* ---------- Namen ---------- */

    const baseName = (s) => String(s).replace(/^.*[/\\]/, '');
    /** Zeichen, die in .campaign und Config ohne Anführungszeichen heil ankommen. */
    const mapOk = (m) => typeof m === 'string' && /^[\w\-.[\]()!+#~=,&]{1,54}$/.test(m);
    const cleanMap = (m) => baseName(strip(m).trim()).replace(/\.(bsp|pk3)$/i, '').replace(/[^\w\-.[\]()!+#~=,&]/g, '').slice(0, LIMITS.map);
    const OFFICIAL = /^(pak\d|mp_?bin|mp_pak|sp_|zz_|legacy_|etl_)/;

    /** Dateiname des Pakets: klein, ohne Leerzeichen (die zerreißen die Liste der pk3) und nie wie eine Datei des Spiels. */
    function packName(s) {
        const n = ascii(strip(s)).toLowerCase().replace(/\.(pk3|campaign|cfg|zip)$/, '').replace(/[^a-z0-9_.-]+/g, '_').replace(/\.{2,}/g, '.').replace(/^[_.-]+|[_.-]+$/g, '').slice(0, LIMITS.pack).replace(/[_.-]+$/, '');
        return n === '' ? 'my_campaign' : OFFICIAL.test(n) ? ('campaign_' + n).slice(0, LIMITS.pack) : n;
    }

    /** Kurznamen aller Kampagnen: der eigene, sonst aus dem Namen gebildet; jeder nur einmal. */
    function shorts(s) {
        const seen = new Set(s.campaigns.map((c) => c.short.toLowerCase()).filter(Boolean));
        return s.campaigns.map((c, i) => {
            if (c.short) return c.short;
            const base = 'cmp_' + (slug(c.name, 20) || i + 1);
            let n = base, k = 2;
            while (seen.has(n)) n = base + '_' + k++;
            seen.add(n);
            return n;
        });
    }

    /* ---------- Zustand ---------- */

    const num = (v, min, max) => { const n = Math.round(Number(v)); return v !== null && v !== '' && Number.isFinite(n) ? Math.min(max, Math.max(min, n)) : null; };
    const str = (v, max) => (typeof v === 'string' ? v : '').replace(/[\0-\x08\x0b-\x1f\x7f]/g, '').slice(0, max);

    /** Map-Eintrag aus fremder Hand (Speicher, Link, Import) auf bekannte Felder kürzen; null, wenn kein Name übrig bleibt. */
    function cleanEntry(m) {
        if (typeof m === 'string') m = { map: m };
        if (!m || typeof m !== 'object' || typeof m.map !== 'string') return null;
        const map = str(baseName(m.map), 80).trim();
        if (!map) return null;
        const link = (v) => (typeof v === 'string' && /^(https?:\/\/|\/(?!\/))/.test(v) ? v.slice(0, 500) : null);
        return {
            map, title: str(m.title, 120) || map, pk3: str(m.pk3, 120) || null, id: num(m.id, 1, 1e9), slug: str(m.slug, 200) || null, size: num(m.size, 0, 1e11) || 0,
            thumb: link(m.thumb), game: m.game === 'rtcw' || m.game === 'et' ? m.game : null, stock: m.stock === true, modes: Array.isArray(m.modes) ? m.modes.filter(Number.isInteger).slice(0, 8) : null,
            known: typeof m.known === 'boolean' ? m.known : null, arena: typeof m.arena === 'boolean' ? m.arena : null,
        };
    }
    function cleanCampaign(c) {
        c = c && typeof c === 'object' ? c : {};
        const tc = Array.isArray(c.tc) && c.tc.length === 2 && c.tc.every((v) => num(v, 0, 374) !== null) ? c.tc.map((v) => num(v, 0, 374)) : c.tc === null ? null : TC.slice();
        return { name: str(c.name, 300), short: str(c.short, 80), desc: str(c.desc, 4000), tc, maps: (Array.isArray(c.maps) ? c.maps : []).slice(0, LIMITS.total).map(cleanEntry).filter(Boolean) };
    }
    function clean(s) {
        s = s && typeof s === 'object' ? s : {};
        const game = s.game === 'rtcw' ? 'rtcw' : 'et';
        const mode = typeof s.mode === 'string' && Object.hasOwn(MODES[game], s.mode) ? s.mode : Object.keys(MODES[game])[0];
        const campaigns = (Array.isArray(s.campaigns) ? s.campaigns : []).slice(0, LIMITS.campaigns).map(cleanCampaign);
        campaigns.reduce((left, c) => { c.maps.length = Math.min(c.maps.length, left); return left - c.maps.length; }, LIMITS.total);
        return { game, mode, pack: str(s.pack, 60), campaigns: campaigns.length ? campaigns : [cleanCampaign({})] };
    }
    const allMaps = (s) => s.campaigns.flatMap((c) => c.maps);
    const packOf = (s) => packName(s.pack || gameName(s.campaigns[0].name) || 'my_campaign');

    /* ---------- Schreiben ---------- */

    function campaignFile(s) {
        const names = shorts(s);
        return s.campaigns.filter((c) => c.maps.length).map((c) => '{\n'
            + `\tname\t\t"${gameName(c.name)}"\n`
            + `\tshortname\t"${names[s.campaigns.indexOf(c)]}"\n`
            + `\tdescription\t"${gameText(c.desc)}"\n`
            + `\tmaps\t\t"${c.maps.map((m) => m.map).join(';')}"\n`
            + (c.tc ? `\tmapTC\t\t${c.tc[0]} ${c.tc[1]}\n` : '')
            + '\ttype\t\t"wolfmp"\n}\n').join('\n');
    }

    /** Spielmodus eines Schritts: der gewählte, außer die Map des Spiels kann ihn nicht. */
    const modeOf = (s, m) => { const want = MODES[s.game][s.mode]; return m.stock && m.modes?.length && !m.modes.includes(want) ? m.modes[0] : want; };
    const cfgName = (s) => ({ campaign: 'campaigncycle.cfg', lms: 'lmscycle.cfg' })[s.mode] || 'objectivecycle.cfg';

    /** Kette von Variablen; in Kommentaren kein Semikolon, denn alte Server führen aus, was dahinter steht. */
    function cycleFile(s) {
        const out = ['// Map rotation made with the campaign creator on wolffiles.eu', `// Load it at the end of server.cfg with: exec ${cfgName(s)}`, ''];
        if (s.mode === 'campaign') {
            const names = shorts(s), list = s.campaigns.map((c, i) => [c, names[i]]).filter(([c]) => c.maps.length), next = (i) => 'd' + ((i + 1) % list.length + 1);
            if (!list.length) return '';
            list.forEach(([, n], i) => out.push(`set d${i + 1} "campaign ${n} ; set nextcampaign vstr ${next(i)}"`));
            // Erst die Map, dann der Befehl: nur mit der Map nähme der Server die erste Kampagne, die so beginnt (oasis: North Africa)
            out.push('', '// The campaign command only works while a map is running. So load the first map, then start the first campaign.',
                `set d_initial "set g_gametype 4 ; map ${list[0][0].maps[0].map} ; vstr d1"`, 'vstr d_initial');
        } else {
            const maps = allMaps(s), two = s.mode === 'stopwatch';
            if (!maps.length) return '';
            maps.forEach((m, i) => {
                const next = 'd' + ((i + 1) % maps.length + 1), type = modeOf(s, m), second = two && type === MODES[s.game].stopwatch;
                out.push(`set d${i + 1} "set g_gametype ${type} ; map ${m.map} ; set nextmap vstr ${second ? `d${i + 1}b` : next}"`);
                if (second) out.push(`set d${i + 1}b "map_restart 0 ; set nextmap vstr ${next}"`);
            });
            out.push('', 'vstr d1');
        }
        return out.join('\n') + '\n';
    }

    /** Benötigte Dateien: jede einmal, mit ihren Maps. Maps des Spiels brauchen keine. */
    function needed(s) {
        const files = new Map();
        for (const m of allMaps(s)) {
            if (m.stock) continue;
            const key = m.id ? 'f' + m.id : 'm' + m.map.toLowerCase();
            const f = files.get(key) || { key, id: m.id, slug: m.slug, title: m.title, size: m.size, known: m.known, pk3s: [], maps: [] };
            if (!f.maps.includes(m.map)) f.maps.push(m.map);
            if (m.pk3 && !f.pk3s.includes(m.pk3)) f.pk3s.push(m.pk3);
            f.unsure = f.unsure || !m.pk3;
            files.set(key, f);
        }
        return [...files.values()];
    }

    /* ---------- Prüfen ---------- */

    /** Fehler, Warnungen und Hinweise: {level, code, c, i, a: Platzhalter, fix}. */
    function check(s) {
        const out = [], add = (level, code, c, i, a = {}, fix = null) => out.push({ level, code, c, i, a, fix });
        const campaign = s.mode === 'campaign', names = shorts(s), used = {};
        if (!allMaps(s).length) add('error', 'empty', 0, null, {}, 'choose');
        s.campaigns.forEach((c, ci) => {
            if (campaign) {
                const name = gameName(c.name), plain = strip(name), bytes = gameText(c.desc).length;
                if (!c.maps.length && allMaps(s).length) add('warn', 'no_maps', ci, null, {}, 'drop');
                if (c.maps.length > LIMITS.maps) add('error', 'too_many', ci, null, { n: c.maps.length, max: LIMITS.maps }, 'split');
                if (!plain.trim()) add('error', 'no_name', ci, null, {}, 'name');
                else if (name.length > LIMITS.name) add('error', 'name_long', ci, null, { n: name.length, max: LIMITS.name }, 'cut_name');
                else if (plain.length > LIMITS.nameFits) add('warn', 'name_wide', ci, null, { n: plain.length, max: LIMITS.nameFits });
                if (bytes > LIMITS.desc) add('error', 'desc_long', ci, null, { n: bytes, max: LIMITS.desc }, 'cut_desc');
                else if (lines(gameText(c.desc), LIMITS.descWidth).length > LIMITS.descLines) add('warn', 'desc_tall', ci, null, { max: LIMITS.descLines });
                const odd = [...new Set((c.name + c.desc).replace(/\\n/g, ' ').match(/[^\x20-\x7e\n\r]|["\\]/g) || [])].slice(0, 8);
                if (odd.length) add('info', 'chars', ci, null, { chars: odd.join(' ') }, 'ascii');
                if (!c.tc) add('warn', 'no_tc', ci, null, {}, 'tc');
                const key = names[ci].toLowerCase();
                if (!/^[a-z0-9_-]{1,32}$/i.test(names[ci])) add('error', 'short_bad', ci, null, { short: names[ci] }, 'short');
                else if (Object.hasOwn(STOCK_CAMPAIGNS, key)) add('error', 'short_stock', ci, null, { short: names[ci] }, 'short');
                else if (used['#' + key] !== undefined) add('error', 'short_twice', ci, null, { short: names[ci] }, 'short');
                used['#' + key] = ci;
            }
            const seen = {};
            c.maps.forEach((m, i) => {
                const a = { map: m.map }, key = '#' + m.map.toLowerCase();
                if (!mapOk(m.map)) add('error', 'bad_map', ci, i, a, 'remove');
                else if (m.known === false && !m.stock) add('warn', 'unknown', ci, i, a, 'search');
                else if (m.game && m.game !== s.game) add('warn', 'other_game', ci, i, a, 'remove');
                if (seen[key] !== undefined) add('warn', 'twice', ci, i, a, 'remove');
                seen[key] = i;
                if (campaign && m.arena === false) add('info', 'no_arena', ci, i, a); // 2.60b zeigt dann für die ganze Kampagne keine Texte
                if (!campaign && modeOf(s, m) !== MODES[s.game][s.mode]) add('info', 'other_mode', ci, i, { map: m.map, mode: Object.keys(MODES[s.game]).find((k) => MODES[s.game][k] === modeOf(s, m)) });
                if (m.pk3 && /\s/.test(m.pk3)) add('warn', 'pk3_space', ci, i, { pk3: m.pk3 });
            });
        });
        const rank = { error: 0, warn: 1, info: 2 };
        return out.sort((a, b) => rank[a.level] - rank[b.level]);
    }

    /** Behebt eine Meldung im Zustand (verändert ihn). t liefert den Ersatznamen. */
    function fix(s, w, defaultName = 'My campaign') {
        const c = s.campaigns[w.c];
        if (!c) return;
        const cut = (text, max) => { let t = text; while (gameText(t).length > max) t = t.slice(0, t.length - Math.max(1, gameText(t).length - max)); return t.replace(/\^$/, '').trimEnd(); };
        ({
            remove: () => c.maps.splice(w.i, 1),
            drop: () => s.campaigns.length > 1 && s.campaigns.splice(w.c, 1),
            split: () => { const rest = c.maps.splice(LIMITS.maps); for (let k = 2; rest.length && s.campaigns.length < LIMITS.campaigns; k++) s.campaigns.splice(w.c + k - 1, 0, { tc: c.tc && c.tc.slice(), desc: c.desc, short: '', name: `${c.name.slice(0, 100)} ${k}`, maps: rest.splice(0, LIMITS.maps) }); c.maps.push(...rest); },
            name: () => { c.name = w.c ? `${defaultName} ${w.c + 1}` : defaultName; },
            cut_name: () => { c.name = cut(c.name, LIMITS.name); },
            cut_desc: () => { c.desc = cut(c.desc, LIMITS.desc); },
            ascii: () => { c.name = ascii(c.name).replace(/"/g, "'").replace(/\\/g, '/'); c.desc = ascii(c.desc.replace(/\r\n?|\\n/g, '\n')).replace(/"/g, "'").replace(/\\/g, '/'); },
            tc: () => { c.tc = TC.slice(); },
            short: () => { c.short = ''; },
        })[w.fix]?.();
    }

    /* ---------- Lesen ---------- */

    /** Zerlegt wie das Spiel: Kommentare weg, "a" "b" wird ein Text, Backslash ist Steuerzeichen. */
    function tokens(text) {
        const out = [], s = String(text), n = s.length;
        let i = 0, line = 1;
        const esc = { n: '\n', t: '\t', r: '\r', '"': '"', "'": "'", '\\': '\\', '?': '?' };
        while (i < n) {
            const c = s[i];
            if (c === '\n') { line++; i++; } else if (c <= ' ' || c === '\ufeff') i++;
            else if (c === '/' && s[i + 1] === '/') { while (i < n && s[i] !== '\n') i++; } else if (c === '/' && s[i + 1] === '*') {
                const end = s.indexOf('*/', i + 2), stop = end < 0 ? n : end + 2;
                for (; i < stop; i++) if (s[i] === '\n') line++;
            } else if (c === '"') {
                let v = '', closed = false;
                for (i++; i < n; i++) {
                    if (s[i] === '"') { closed = true; i++; break; }
                    if (s[i] === '\n') break;
                    if (s[i] === '\\' && i + 1 < n && s[i + 1] !== '\n') { i++; v += esc[s[i]] ?? s[i]; } else v += s[i];
                }
                const last = out[out.length - 1];
                if (last && last.str && last.joined !== false) last.v += v; else out.push({ v, str: true, line });
                if (!closed) out[out.length - 1].open = line;
            } else {
                const m = /^(?:[A-Za-z_]\w*|-?\d+(?:\.\d+)?|[^\s])/.exec(s.slice(i, i + 256))[0];
                out.push({ v: m, str: false, line });
                i += m.length;
            }
        }
        return out;
    }

    /** @returns {{campaigns: object[], problems: {code: string, a: object}[]}} */
    function parseCampaigns(text) {
        const t = tokens(text), campaigns = [], problems = [], problem = (code, a = {}) => problems.push({ code, a });
        const keys = ['name', 'shortname', 'description', 'image', 'next', 'type', 'maps', 'maptc', 'initial'];
        for (const tok of t) if (tok.open) problem('p_quote', { line: tok.open });
        let i = 0;
        while (i < t.length) {
            if (t[i].str || t[i].v !== '{') { problem('p_outside', { line: t[i].line }); break; } // alles danach liest das Spiel nicht
            const c = { name: '', short: '', desc: '', tc: null, maps: [] };
            let type = '', closed = false;
            for (i++; i < t.length; i++) {
                if (!t[i].str && t[i].v === '}') { closed = true; i++; break; }
                const key = t[i].v.toLowerCase();
                if (!keys.includes(key)) { if (key !== ';') problem('p_key', { key: t[i].v.slice(0, 30), line: t[i].line }); continue; }
                if (key === 'maptc') {
                    const xy = [Number(t[i + 1]?.v), Number(t[i + 2]?.v)];
                    if (xy.every(Number.isFinite)) { c.tc = xy; i += 2; } else problem('p_tc', { line: t[i].line });
                    continue;
                }
                const v = t[++i]?.v ?? '';
                if (key === 'name') c.name = v;
                else if (key === 'shortname') c.short = v;
                else if (key === 'description') c.desc = v.replace(/\*/g, '\n');
                else if (key === 'type') type = v;
                else if (key === 'next') problem('p_next', {});
                else if (key === 'maps') {
                    c.maps = v.split(';').map((m) => m.trim()).filter(Boolean);
                    if (/;\s|\s;/.test(v)) problem('p_spaces', {});
                }
            }
            if (!closed) problem('p_brace', {});
            if (!/wolfmp/i.test(type)) problem('p_type', { name: strip(c.name || c.short).slice(0, 60) });
            campaigns.push(c);
            if (campaigns.length >= LIMITS.campaigns) break;
        }
        return { campaigns, problems };
    }

    /** Liest eine Rotation (set d1 "… ; map x ; set nextmap vstr d2"). */
    function parseCycle(text) {
        const steps = new Map(), commands = (v) => v.split(';').map((p) => p.trim().replace(/\s+/g, ' ')).filter(Boolean);
        let start = null;
        const read = (list) => {
            const r = { map: null, campaign: null, type: null, next: null };
            for (const cmd of list) {
                let m;
                if ((m = /^(?:dev)?map (\S+)$/i.exec(cmd))) r.map = m[1].replace(/"/g, '');
                else if ((m = /^campaign (\S+)$/i.exec(cmd))) r.campaign = m[1].replace(/"/g, '');
                else if ((m = /^(?:set[a-z]? )?g_gametype "?(\d)"?$/i.exec(cmd))) r.type = Number(m[1]);
                else if ((m = /^set[a-z]? next(?:map|campaign) "?vstr (\w+)"?$/i.exec(cmd))) r.next = m[1].toLowerCase();
            }
            return r;
        };
        let outer = null;
        for (const raw of String(text).split(/\r?\n/).slice(0, 5000)) {
            const line = raw.replace(/\/\/.*$/, '').trim();
            let m;
            if ((m = /^set[asu]?\s+"?(\w+)"?\s+"([^"]*)"?/i.exec(line)) && /\b(map|campaign|vstr|map_restart)\b/i.test(m[2])) steps.set(m[1].toLowerCase(), read(commands(m[2])));
            else if ((m = /^vstr\s+"?(\w+)/i.exec(line))) start = m[1].toLowerCase();
            else if ((m = /^(?:set[asu]?\s+)?g_gametype\s+"?(\d)/i.exec(line))) outer = Number(m[1]);
        }
        let order = [...steps.keys()];
        if (start && steps.has(start)) { // der Kette folgen, wenn sie alle Schritte erreicht
            const chain = [];
            for (let k = start; k && steps.has(k) && !chain.includes(k); k = steps.get(k).next) chain.push(k);
            if (chain.length === order.length) order = chain;
        }
        const list = order.map((k) => steps.get(k)), campaigns = [...new Set(list.map((x) => x.campaign).filter(Boolean))];
        return { campaigns, maps: campaigns.length ? [] : list.map((x) => x.map).filter(Boolean), type: list.map((x) => x.type).find(Boolean) ?? outer };
    }

    /**
     * Erkennt, was ein Text ist, und liefert Kampagnen, Maps und Auffälligkeiten.
     * @returns {{kind: 'campaign'|'cycle'|'list'|'none', campaigns: object[], maps: string[], type: ?number, problems: object[]}}
     */
    function readText(text) {
        text = String(text).slice(0, 262144);
        const none = { kind: 'none', campaigns: [], maps: [], type: null, problems: [] };
        if (tokens(text)[0]?.v === '{' && /shortname|maps/i.test(text)) return { ...none, kind: 'campaign', ...parseCampaigns(text) };
        if (/^[ \t]*(set[asu]?\s+"?\w+"?\s+"|vstr\s)/im.test(text)) {
            const r = parseCycle(text), problems = [], campaigns = [];
            for (const n of r.campaigns) {
                const own = Object.hasOwn(STOCK_CAMPAIGNS, n.toLowerCase()) ? STOCK_CAMPAIGNS[n.toLowerCase()] : null;
                if (own) campaigns.push({ name: own.name, short: '', desc: '', tc: TC.slice(), maps: own.maps.slice() });
                else problems.push({ code: 'p_only_name', a: { name: n.slice(0, 60) } });
            }
            return campaigns.length || problems.length || r.maps.length ? { ...none, kind: 'cycle', campaigns, maps: r.maps.slice(0, LIMITS.total), type: r.type ?? null, problems } : none;
        }
        const maps = text.split(/[\s,;]+/).map((m) => m.replace(/\.(bsp|pk3)$/i, '')).filter((m) => /^[\w\-.[\]()!+#~=&]{2,63}$/.test(m));
        return maps.length && maps.length <= LIMITS.total ? { ...none, kind: 'list', maps } : none;
    }

    /* ---------- Link zum Teilen ---------- */

    function b64(bytes) { let s = ''; for (const b of bytes) s += String.fromCharCode(b); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
    function unb64(s) { const t = atob(s.replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(t, (c) => c.charCodeAt(0)); }
    /** Nur Texte und Mapnamen; Bilder, Größen und Links holt der Empfänger selbst von der Seite. */
    function encode(s) {
        const data = [1, s.game, s.mode, s.pack, s.campaigns.map((c) => [c.name, c.short, c.desc, c.tc, c.maps.map((m) => m.map)])];
        return b64(new TextEncoder().encode(JSON.stringify(data)));
    }
    function decode(hash) {
        try {
            if (typeof hash !== 'string' || hash.length > 65536) return null;
            const d = JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(unb64(hash)));
            if (!Array.isArray(d) || d[0] !== 1 || !Array.isArray(d[4])) return null;
            const s = clean({ game: d[1], mode: d[2], pack: d[3], campaigns: d[4].filter(Array.isArray).map((c) => ({ name: c[0], short: c[1], desc: c[2], tc: c[3], maps: Array.isArray(c[4]) ? c[4].filter((m) => typeof m === 'string') : [] })) });
            return allMaps(s).length ? s : null;
        } catch { return null; }
    }

    /* ---------- Zip (pk3) ---------- */

    const CRC = (() => { const t = new Uint32Array(256); for (let n = 0; n < 256; n++) { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[n] = c >>> 0; } return t; })();
    function crc32(b) { let c = 0xffffffff; for (const x of b) c = CRC[(c ^ x) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; }

    /** Unkomprimiertes Zip: [{name, data: string|Uint8Array}] => Uint8Array. Pfade immer mit „/“. */
    function zip(files, date = new Date()) {
        const enc = new TextEncoder(), parts = [], dir = [];
        const time = (date.getHours() << 11) | (date.getMinutes() << 5) | (date.getSeconds() >> 1), day = ((Math.max(1980, date.getFullYear()) - 1980) << 9) | ((date.getMonth() + 1) << 5) | date.getDate();
        const block = (size, fields) => { const u = new Uint8Array(size), v = new DataView(u.buffer); for (const [o, n, x] of fields) n === 2 ? v.setUint16(o, x, true) : v.setUint32(o, x, true); return u; };
        let at = 0;
        for (const f of files) {
            const name = enc.encode(f.name), data = typeof f.data === 'string' ? enc.encode(f.data) : f.data, crc = crc32(data);
            const common = (o) => [[o, 2, 10], [o + 2, 2, 0], [o + 4, 2, 0], [o + 6, 2, time], [o + 8, 2, day], [o + 10, 4, crc], [o + 14, 4, data.length], [o + 18, 4, data.length], [o + 22, 2, name.length]];
            parts.push(block(30, [[0, 4, 0x04034b50], ...common(4)]), name, data);
            dir.push(block(46, [[0, 4, 0x02014b50], [4, 2, 20], ...common(6), [42, 4, at]]), name);
            at += 30 + name.length + data.length;
        }
        const size = dir.reduce((n, p) => n + p.length, 0);
        const all = [...parts, ...dir, block(22, [[0, 4, 0x06054b50], [8, 2, files.length], [10, 2, files.length], [12, 4, size], [16, 4, at]])];
        const out = new Uint8Array(all.reduce((n, p) => n + p.length, 0));
        let o = 0;
        for (const p of all) { out.set(p, o); o += p.length; }
        return out;
    }

    /** Inhalt eines Zips (Blob): liest nur das Verzeichnis am Ende, nie die ganze Datei. */
    async function zipList(blob) {
        const get = async (a, b) => new DataView(await blob.slice(a, b).arrayBuffer());
        const from = Math.max(0, blob.size - 65557), tail = await get(from, blob.size);
        let e = tail.byteLength - 22;
        while (e >= 0 && tail.getUint32(e, true) !== 0x06054b50) e--;
        if (e < 0) throw new Error('zip');
        const count = tail.getUint16(e + 10, true), size = tail.getUint32(e + 12, true), at = tail.getUint32(e + 16, true);
        if (size > 16777216 || at + size > blob.size) throw new Error('zip');
        const v = await get(at, at + size), list = [];
        for (let o = 0, k = 0; k < count && o + 46 <= v.byteLength && v.getUint32(o, true) === 0x02014b50; k++) {
            const n = v.getUint16(o + 28, true);
            if (o + 46 + n > v.byteLength) break;
            list.push({
                name: new TextDecoder().decode(new Uint8Array(v.buffer, o + 46, n)).replace(/\\/g, '/'), flags: v.getUint16(o + 8, true), method: v.getUint16(o + 10, true),
                packed: v.getUint32(o + 20, true), size: v.getUint32(o + 24, true), at: v.getUint32(o + 42, true),
            });
            o += 46 + n + v.getUint16(o + 30, true) + v.getUint16(o + 32, true);
        }
        return list;
    }

    /** Eine Datei aus dem Zip; mehr als max Bytes werden nie entpackt. */
    async function zipRead(blob, entry, max) {
        if (entry.flags & 1 || entry.packed > max || (entry.method !== 0 && entry.method !== 8)) throw new Error('zip');
        const h = new DataView(await blob.slice(entry.at, entry.at + 30).arrayBuffer());
        if (h.byteLength < 30 || h.getUint32(0, true) !== 0x04034b50) throw new Error('zip');
        const start = entry.at + 30 + h.getUint16(26, true) + h.getUint16(28, true), body = blob.slice(start, start + entry.packed);
        if (entry.method === 0) return new Uint8Array(await body.arrayBuffer());
        const reader = body.stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader(), parts = [];
        for (let n = 0; ;) {
            const { done, value } = await reader.read();
            if (done) break;
            if ((n += value.length) > max) { reader.cancel().catch(() => {}); throw new Error('zip'); }
            parts.push(value);
        }
        return new Uint8Array(await new Blob(parts).arrayBuffer());
    }

    /** Alte Dateien sind oft Windows-1252 statt UTF-8. */
    const decodeText = (bytes) => { try { return new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch { return new TextDecoder('windows-1252').decode(bytes); } };

    /**
     * Liest .pk3, .zip, .campaign, .cfg oder eine Textliste. Alles bleibt auf diesem Gerät.
     * files: [Mapname => pk3], wenn die Datei selbst Maps enthält.
     */
    async function readFile(name, blob, inner = false) {
        const head = new Uint8Array(await blob.slice(0, 4).arrayBuffer()), out = { kind: 'none', campaigns: [], maps: [], type: null, problems: [], files: {} };
        if (!(head[0] === 0x50 && head[1] === 0x4b)) {
            if (blob.size > 1048576) return out;
            return { ...out, ...readText(decodeText(new Uint8Array(await blob.arrayBuffer()))) };
        }
        const list = await zipList(blob), merge = (r) => {
            out.campaigns.push(...r.campaigns); out.problems.push(...r.problems);
            if (!out.maps.length) { out.maps = r.maps; out.type = out.type ?? r.type; }
            if (r.kind !== 'none' && (out.kind === 'none' || r.kind === 'campaign')) out.kind = r.kind;
        };
        for (const e of list.filter((x) => /^scripts\/[^/]+\.campaign$/i.test(x.name)).slice(0, 20)) merge(readText(decodeText(await zipRead(blob, e, 262144))));
        const maps = list.map((x) => /^maps\/([^/]+)\.bsp$/i.exec(x.name)?.[1]).filter(Boolean).slice(0, LIMITS.total);
        for (const m of maps) out.files[m.toLowerCase()] = /\.pk3$/i.test(name) ? baseName(name) : null;
        // Das Gesamtpaket dieser Seite (zip mit pk3 und Config darin)
        if (!inner) for (const e of list.filter((x) => /\.pk3$/i.test(x.name) && x.size < 262144).slice(0, 5)) {
            const r = await readFile(baseName(e.name), new Blob([await zipRead(blob, e, 262144)]), true).catch(() => null);
            if (r) { merge(r); Object.assign(out.files, r.files); }
        }
        if (!out.campaigns.length) for (const e of list.filter((x) => /cycle[^/]*\.cfg$/i.test(x.name)).slice(0, 3)) merge(readText(decodeText(await zipRead(blob, e, 262144))));
        if (!out.campaigns.length && !out.maps.length && maps.length) { out.kind = 'maps'; out.maps = maps; }
        out.campaigns = out.campaigns.slice(0, LIMITS.campaigns);
        return out;
    }

    return { LIMITS, MODES, STOCK_CAMPAIGNS, TC, COLORS, colorOf, strip, ascii, gameText, gameName, slug, lines, mapOk, cleanMap, packName, packOf, shorts, clean, cleanEntry, cleanCampaign, allMaps,
        campaignFile, cycleFile, cfgName, modeOf, needed, check, fix, tokens, parseCampaigns, parseCycle, readText, readFile, encode, decode, crc32, zip, zipList, zipRead };
})();
