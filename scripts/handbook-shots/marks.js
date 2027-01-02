// Läuft in der Seite: zeichnet Rahmen, Pfeile und Nummern an echte Elemente und nennt den Bildausschnitt.
window.hb = (() => {
    const RED = '#e11d48';
    const visible = el => { const r = el.getBoundingClientRect(); return r.width > 1 && r.height > 1 && getComputedStyle(el).visibility !== 'hidden'; };
    // Auswahl: CSS, oder "CSS >> Nummer", oder "CSS ^ Eltern-CSS" (nächstes Elternteil); "A => B" sucht B innerhalb von A
    const find = (sel, root = document) => {
        if (sel.includes(' => ')) return sel.split(' => ').reduce((r, s) => find(s, r), root);
        const [css, up] = sel.split(' ^ ');
        const [plain, nth] = css.split(' >> ');
        let list = [...root.querySelectorAll(plain)].filter(visible);
        const el = list[nth === undefined ? 0 : (+nth < 0 ? list.length + +nth : +nth)];
        const hit = up ? el?.closest(up) : el;
        if (!hit) throw new Error('nicht gefunden: ' + sel);
        return hit;
    };
    const rect = (sel, pad = 0) => { const r = (Array.isArray(sel) ? sel : [sel]).map(s => find(s).getBoundingClientRect()); const x = Math.min(...r.map(q => q.left)) - pad, y = Math.min(...r.map(q => q.top)) - pad; return { x, y, r: Math.max(...r.map(q => q.right)) + pad, b: Math.max(...r.map(q => q.bottom)) + pad }; };
    // Ein Ziel, das abgeschnitten oder verdeckt ist, soll einen Fehler geben und kein falsches Bild
    const check = sel => {
        const el = find(sel), r = el.getBoundingClientRect(), x = r.left + Math.min(r.width / 2, 40), y = r.top + Math.min(r.height / 2, 20);
        let ok = x >= 0 && y >= 0 && x <= innerWidth && y <= innerHeight;
        for (let p = el.parentElement; ok && p && p !== document.body; p = p.parentElement) {
            if (getComputedStyle(p).overflow === 'visible') continue;
            const q = p.getBoundingClientRect();
            ok = x >= q.left && x <= q.right && y >= q.top && y <= q.bottom;
        }
        if (!ok) throw new Error('nicht sichtbar: ' + sel);
    };
    function draw({ marks = [], clip, pad = 14, min = 0 }) {
        document.getElementById('hb-marks')?.remove();
        const boxes = [], parts = [];
        for (const [i, m] of marks.entries()) {
            (Array.isArray(m.el) ? m.el : [m.el]).forEach(check);
            const f = rect(m.el, m.pad ?? 4), side = m.side || 'right', len = m.len ?? 46, n = m.n ?? i + 1;
            const at = m.at ?? .5, cx = f.x + (f.r - f.x) * at, cy = f.y + (f.b - f.y) * at;
            const [tx, ty, dx, dy] = { right: [f.r, cy, 1, 0], left: [f.x, cy, -1, 0], top: [cx, f.y, 0, -1], bottom: [cx, f.b, 0, 1] }[side];
            const sx = tx + dx * len + (m.dx || 0), sy = ty + dy * len + (m.dy || 0);
            const a = Math.atan2(ty - sy, tx - sx), hx = tx - Math.cos(a) * 3, hy = ty - Math.sin(a) * 3, w = 13;
            const tri = [[hx, hy], [hx - w * Math.cos(a - .45), hy - w * Math.sin(a - .45)], [hx - w * Math.cos(a + .45), hy - w * Math.sin(a + .45)]].map(p => p.join()).join(' ');
            const ex = hx - w * .8 * Math.cos(a), ey = hy - w * .8 * Math.sin(a);
            parts.push(`<rect x="${f.x}" y="${f.y}" width="${f.r - f.x}" height="${f.b - f.y}" rx="7" fill="none" stroke="#fff" stroke-width="5"/><rect x="${f.x}" y="${f.y}" width="${f.r - f.x}" height="${f.b - f.y}" rx="7" fill="none" stroke="${RED}" stroke-width="3"/>`,
                `<line x1="${sx}" y1="${sy}" x2="${ex}" y2="${ey}" stroke="#fff" stroke-width="7"/><polygon points="${tri}" fill="${RED}" stroke="#fff" stroke-width="2.5" paint-order="stroke"/><line x1="${sx}" y1="${sy}" x2="${ex}" y2="${ey}" stroke="${RED}" stroke-width="4"/>`,
                `<circle cx="${sx}" cy="${sy}" r="15" fill="${RED}" stroke="#fff" stroke-width="2.5"/><text x="${sx}" y="${sy + 6}" text-anchor="middle" font-family="Arial,sans-serif" font-weight="700" font-size="17" fill="#fff">${n}</text>`);
            boxes.push({ x: Math.min(f.x, sx - 18), y: Math.min(f.y, sy - 18), r: Math.max(f.r, sx + 18), b: Math.max(f.b, sy + 18) });
        }
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.id = 'hb-marks';
        svg.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;z-index:2147483647;pointer-events:none;overflow:visible';
        svg.innerHTML = parts.join('');
        (document.querySelector('dialog[open]') || document.body).append(svg);
        if (clip) boxes.push(rect(clip));
        let x = Math.min(...boxes.map(b => b.x)) - pad, y = Math.min(...boxes.map(b => b.y)) - pad, r = Math.max(...boxes.map(b => b.r)) + pad, b = Math.max(...boxes.map(q => q.b)) + pad;
        if (r - x < min) { const add = (min - (r - x)) / 2; x -= add; r += add; }
        x = Math.max(0, x); y = Math.max(0, y); r = Math.min(innerWidth, r); b = Math.min(innerHeight, b);
        return { x, y, width: r - x, height: b - y, scale: 1 };
    }
    const broken = () => [...document.images].filter(i => visible(i) && i.complete && !i.naturalWidth).map(i => i.src);
    return { find, draw, broken, click: sel => { const el = find(sel); el.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0 })); el.click(); } };
})();
