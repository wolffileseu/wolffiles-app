/* Wolffiles – saisonale Effekte (Schnee, Feuerwerk, Ostereier, Halloween, Konfetti, Herzen, Laub, Sterne, Ballons).
   Leichtgewichtig: ein Canvas, klickdurchlässig, pausiert im Hintergrund-Tab,
   respektiert "Bewegung reduzieren" und lässt sich per Knopf abschalten. */
(function () {
    'use strict';
    var el = document.getElementById('wf-season');
    if (!el) return;
    var effect = el.dataset.effect, key = 'wf-season-off-' + el.dataset.key;
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var off = localStorage.getItem(key) === '1';

    var ICON = { snow: '❄', fireworks: '✨', eggs: '🥚', halloween: '🎃', confetti: '🎉', hearts: '❤', leaves: '🍂', stars: '⭐', balloons: '🎈', none: '✨' };
    var intensity = [0, 0.5, 1, 1.8][parseInt(el.dataset.intensity || '2', 10)] || 1;
    var link = el.dataset.link;

    // Knopf zum Ein-/Ausschalten (unten links)
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.style.cssText = 'position:fixed;left:14px;bottom:14px;z-index:60;border:1px solid rgba(255,255,255,.15);background:rgba(17,24,39,.85);color:#e5e7eb;border-radius:999px;padding:6px 12px;font:12px/1.2 system-ui,sans-serif;cursor:pointer;backdrop-filter:blur(6px);opacity:.75';
    btn.onmouseenter = function () { btn.style.opacity = '1'; };
    btn.onmouseleave = function () { btn.style.opacity = '.75'; };
    function label() { btn.textContent = (ICON[effect] || '') + ' ' + (off ? el.dataset.on : el.dataset.off); }
    label();
    document.body.appendChild(btn);

    // Gruß (einmal pro Tag)
    var msg = el.dataset.message;
    var msgKey = 'wf-season-msg-' + el.dataset.key + '-' + new Date().toDateString();
    if (msg && !localStorage.getItem(msgKey)) {
        var t = document.createElement(link ? 'a' : 'div');
        t.textContent = msg;
        if (link) { t.href = link; }
        t.style.cssText = 'position:fixed;left:50%;top:84px;transform:translateX(-50%) translateY(-10px);z-index:61;background:linear-gradient(135deg,#b45309,#d97706);color:#fff;font:600 15px/1.3 system-ui,sans-serif;padding:10px 20px;border-radius:999px;box-shadow:0 10px 30px rgba(0,0,0,.4);opacity:0;transition:all .5s;pointer-events:' + (link ? 'auto' : 'none') + ';text-align:center;max-width:90vw;text-decoration:none' + (link ? ';cursor:pointer' : '');
        document.body.appendChild(t);
        setTimeout(function () { t.style.opacity = '1'; t.style.transform = 'translateX(-50%) translateY(0)'; }, 400);
        setTimeout(function () { t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 600); }, link ? 10000 : 6500);
        localStorage.setItem(msgKey, '1');
    }

    var canvas, ctx, W, H, parts = [], raf = null, last = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);

    function rnd(a, b) { return a + Math.random() * (b - a); }

    function resize() {
        W = window.innerWidth; H = window.innerHeight;
        canvas.width = W * dpr; canvas.height = H * dpr;
        canvas.style.width = W + 'px'; canvas.style.height = H + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function density(per) { return Math.round(Math.min(1, W / 1400) * per * intensity) + 6; }

    // ---------- Effekte ----------
    var FX = {
        snow: {
            init: function () { for (var i = 0; i < density(140); i++) parts.push(this.make(true)); },
            make: function (any) {
                var r = rnd(1, 3.6);
                return { x: rnd(0, W), y: any ? rnd(0, H) : -5, r: r, vy: r * 0.35 + rnd(0.2, 0.6), sw: rnd(0, Math.PI * 2), a: rnd(0.45, 0.95) };
            },
            step: function (p, dt, i) {
                p.sw += 0.012 * dt; p.y += p.vy * dt; p.x += Math.sin(p.sw) * 0.35 * dt;
                if (p.y > H + 5) parts[i] = this.make(false);
                ctx.globalAlpha = p.a; ctx.fillStyle = '#fff';
                ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.283); ctx.fill();
            }
        },
        confetti: {
            colors: ['#f59e0b', '#ef4444', '#10b981', '#3b82f6', '#a855f7', '#f472b6', '#fde047'],
            init: function () { for (var i = 0; i < density(90); i++) parts.push(this.make(true)); },
            make: function (any) {
                return { x: rnd(0, W), y: any ? rnd(-H, 0) : -10, w: rnd(5, 9), h: rnd(8, 14), vy: rnd(0.8, 1.8), vx: rnd(-0.4, 0.4), rot: rnd(0, 6.28), vr: rnd(-0.08, 0.08), c: this.colors[(Math.random() * this.colors.length) | 0] };
            },
            step: function (p, dt, i) {
                p.y += p.vy * dt; p.x += p.vx * dt; p.rot += p.vr * dt;
                if (p.y > H + 20) parts[i] = this.make(false);
                ctx.globalAlpha = 0.9; ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot);
                ctx.fillStyle = p.c; ctx.fillRect(-p.w / 2, -p.h / 2 * Math.abs(Math.cos(p.rot * 2)), p.w, p.h * Math.abs(Math.cos(p.rot * 2)) + 1);
                ctx.restore();
            }
        },
        eggs: {
            colors: [['#f472b6', '#fde047'], ['#60a5fa', '#f9fafb'], ['#34d399', '#fbbf24'], ['#a78bfa', '#fda4af'], ['#fb923c', '#bef264']],
            init: function () { for (var i = 0; i < density(18); i++) parts.push(this.make(true)); },
            make: function (any) {
                return { x: rnd(20, W - 20), y: any ? rnd(-H, H) : -30, s: rnd(10, 17), vy: rnd(0.5, 1.1), sw: rnd(0, 6.28), c: this.colors[(Math.random() * this.colors.length) | 0] };
            },
            step: function (p, dt, i) {
                p.sw += 0.03 * dt; p.y += p.vy * dt;
                if (p.y > H + 40) parts[i] = this.make(false);
                var s = p.s;
                ctx.globalAlpha = 0.95; ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(Math.sin(p.sw) * 0.35);
                ctx.beginPath(); ctx.ellipse(0, 0, s * 0.75, s, 0, 0, 6.283); ctx.fillStyle = p.c[0]; ctx.fill();
                ctx.clip();
                ctx.fillStyle = p.c[1];
                ctx.fillRect(-s, -s * 0.2, s * 2, s * 0.25);
                for (var k = -2; k <= 2; k++) { ctx.beginPath(); ctx.arc(k * s * 0.35, s * 0.45, s * 0.09, 0, 6.283); ctx.fill(); }
                ctx.restore();
            }
        },
        halloween: {
            init: function () { for (var i = 0; i < density(16); i++) parts.push(this.make(true)); },
            make: function (any) {
                var bat = Math.random() < 0.6;
                return { bat: bat, x: rnd(0, W), y: any ? rnd(0, H) : (bat ? rnd(0, H * 0.6) : -30), s: bat ? rnd(14, 24) : rnd(18, 28), vx: bat ? rnd(0.8, 1.8) * (Math.random() < 0.5 ? -1 : 1) : rnd(-0.2, 0.2), vy: bat ? 0 : rnd(0.4, 0.8), t: rnd(0, 6.28) };
            },
            step: function (p, dt, i) {
                p.t += 0.15 * dt; p.x += p.vx * dt; p.y += (p.bat ? Math.sin(p.t * 0.3) * 0.8 : p.vy) * dt;
                if (p.x < -40 || p.x > W + 40 || p.y > H + 40) parts[i] = this.make(false);
                ctx.globalAlpha = p.bat ? 0.85 : 0.9;
                if (p.bat) {
                    var f = Math.sin(p.t) * 0.6 + 0.4, s = p.s;
                    ctx.fillStyle = '#0b0b0f'; ctx.strokeStyle = 'rgba(245,158,11,.35)'; ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(p.x, p.y);
                    ctx.quadraticCurveTo(p.x - s * 0.5, p.y - s * f, p.x - s, p.y - s * 0.1);
                    ctx.quadraticCurveTo(p.x - s * 0.5, p.y + s * 0.15, p.x, p.y + s * 0.2);
                    ctx.quadraticCurveTo(p.x + s * 0.5, p.y + s * 0.15, p.x + s, p.y - s * 0.1);
                    ctx.quadraticCurveTo(p.x + s * 0.5, p.y - s * f, p.x, p.y);
                    ctx.fill(); ctx.stroke();
                } else {
                    ctx.font = p.s + 'px serif'; ctx.textAlign = 'center'; ctx.fillText('🎃', p.x, p.y);
                }
            }
        },
        hearts: {
            colors: ['#ec4899', '#f43f5e', '#fb7185', '#f472b6', '#e11d48'],
            init: function () { for (var i = 0; i < density(30); i++) parts.push(this.make(true)); },
            make: function (any) { return { x: rnd(0, W), y: any ? rnd(0, H) : H + 20, s: rnd(8, 16), vy: -rnd(0.4, 1.0), sw: rnd(0, 6.28), a: rnd(0.5, 0.9), c: this.colors[(Math.random() * this.colors.length) | 0] }; },
            step: function (p, dt, i) {
                p.sw += 0.03 * dt; p.y += p.vy * dt; p.x += Math.sin(p.sw) * 0.5 * dt;
                if (p.y < -30) parts[i] = this.make(false);
                var s = p.s; ctx.globalAlpha = p.a; ctx.fillStyle = p.c; ctx.save(); ctx.translate(p.x, p.y);
                ctx.beginPath(); ctx.moveTo(0, s * 0.35);
                ctx.bezierCurveTo(-s, -s * 0.3, -s * 0.5, -s, 0, -s * 0.45);
                ctx.bezierCurveTo(s * 0.5, -s, s, -s * 0.3, 0, s * 0.35); ctx.fill(); ctx.restore();
            }
        },
        leaves: {
            colors: ['#d97706', '#b45309', '#dc2626', '#ca8a04', '#92400e', '#ea580c'],
            init: function () { for (var i = 0; i < density(35); i++) parts.push(this.make(true)); },
            make: function (any) { return { x: rnd(0, W), y: any ? rnd(-H, H) : -20, s: rnd(7, 13), vy: rnd(0.6, 1.3), vx: rnd(-0.3, 0.6), rot: rnd(0, 6.28), vr: rnd(-0.04, 0.04), sw: rnd(0, 6.28), c: this.colors[(Math.random() * this.colors.length) | 0] }; },
            step: function (p, dt, i) {
                p.sw += 0.025 * dt; p.y += p.vy * dt; p.x += (p.vx + Math.sin(p.sw) * 0.8) * dt; p.rot += p.vr * dt;
                if (p.y > H + 20) parts[i] = this.make(false);
                var s = p.s; ctx.globalAlpha = 0.9; ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot);
                ctx.fillStyle = p.c; ctx.beginPath(); ctx.moveTo(0, -s); ctx.quadraticCurveTo(s * 0.9, -s * 0.2, 0, s); ctx.quadraticCurveTo(-s * 0.9, -s * 0.2, 0, -s); ctx.fill();
                ctx.strokeStyle = 'rgba(0,0,0,.25)'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(0, -s); ctx.lineTo(0, s); ctx.stroke(); ctx.restore();
            }
        },
        stars: {
            init: function () { for (var i = 0; i < density(70); i++) parts.push({ x: rnd(0, W), y: rnd(0, H), r: rnd(0.6, 2.2), t: rnd(0, 6.28), sp: rnd(0.02, 0.06) }); },
            step: function (p, dt) {
                p.t += p.sp * dt; var a = (Math.sin(p.t) + 1) / 2;
                ctx.globalAlpha = 0.2 + a * 0.8; ctx.fillStyle = '#fde68a';
                ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.283); ctx.fill();
                if (p.r > 1.6 && a > 0.85) { ctx.strokeStyle = '#fef3c7'; ctx.lineWidth = 0.8; ctx.beginPath(); ctx.moveTo(p.x - p.r * 3, p.y); ctx.lineTo(p.x + p.r * 3, p.y); ctx.moveTo(p.x, p.y - p.r * 3); ctx.lineTo(p.x, p.y + p.r * 3); ctx.stroke(); }
            }
        },
        balloons: {
            colors: ['#ef4444', '#3b82f6', '#10b981', '#f59e0b', '#a855f7', '#ec4899'],
            init: function () { for (var i = 0; i < density(14); i++) parts.push(this.make(true)); },
            make: function (any) { return { x: rnd(20, W - 20), y: any ? rnd(0, H) : H + 60, s: rnd(14, 22), vy: -rnd(0.5, 1.0), sw: rnd(0, 6.28), c: this.colors[(Math.random() * this.colors.length) | 0] }; },
            step: function (p, dt, i) {
                p.sw += 0.02 * dt; p.y += p.vy * dt; p.x += Math.sin(p.sw) * 0.4 * dt;
                if (p.y < -80) parts[i] = this.make(false);
                var s = p.s; ctx.globalAlpha = 0.85;
                ctx.strokeStyle = 'rgba(255,255,255,.4)'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(p.x, p.y + s * 1.2); ctx.quadraticCurveTo(p.x + Math.sin(p.sw) * 6, p.y + s * 2, p.x, p.y + s * 2.8); ctx.stroke();
                ctx.fillStyle = p.c; ctx.beginPath(); ctx.ellipse(p.x, p.y, s * 0.85, s * 1.1, 0, 0, 6.283); ctx.fill();
                ctx.beginPath(); ctx.moveTo(p.x - 3, p.y + s * 1.15); ctx.lineTo(p.x + 3, p.y + s * 1.15); ctx.lineTo(p.x, p.y + s * 1.05); ctx.fill();
                ctx.fillStyle = 'rgba(255,255,255,.35)'; ctx.beginPath(); ctx.ellipse(p.x - s * 0.3, p.y - s * 0.4, s * 0.18, s * 0.3, -0.5, 0, 6.283); ctx.fill();
            }
        },
        none: { init: function () {}, step: function () {} },
        fireworks: {
            colors: ['#f59e0b', '#ef4444', '#22d3ee', '#a3e635', '#f472b6', '#fde047', '#ffffff'],
            init: function () { this.next = 0; },
            spawn: function () {
                var x = rnd(W * 0.15, W * 0.85), y = rnd(H * 0.12, H * 0.5), c = this.colors[(Math.random() * this.colors.length) | 0], n = Math.round(60 * intensity);
                for (var i = 0; i < n; i++) {
                    var a = 6.283 * i / n, v = rnd(1.2, 3.6);
                    parts.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, life: 1, c: Math.random() < 0.2 ? '#fff' : c });
                }
            },
            tick: function (dt) { this.next -= dt; if (this.next <= 0) { this.spawn(); this.next = rnd(25, 70) / intensity; } },
            step: function (p, dt, i) {
                p.x += p.vx * dt; p.y += p.vy * dt; p.vy += 0.035 * dt; p.vx *= 0.985; p.vy *= 0.985; p.life -= 0.012 * dt;
                if (p.life <= 0) { p.dead = true; return; }
                ctx.globalAlpha = Math.max(0, p.life); ctx.fillStyle = p.c;
                ctx.beginPath(); ctx.arc(p.x, p.y, 1.8, 0, 6.283); ctx.fill();
            }
        }
    };

    var fx = FX[effect];
    if (!fx) return;

    function frame(ts) {
        var dt = last ? Math.min(3, (ts - last) / 16.67) : 1; last = ts;
        ctx.clearRect(0, 0, W, H);
        if (fx.tick) fx.tick(dt);
        for (var i = 0; i < parts.length; i++) fx.step(parts[i], dt, i);
        if (effect === 'fireworks') parts = parts.filter(function (p) { return !p.dead; });
        ctx.globalAlpha = 1;
        raf = requestAnimationFrame(frame);
    }

    function start() {
        if (reduced || off || canvas || effect === 'none') return;
        canvas = document.createElement('canvas');
        canvas.setAttribute('aria-hidden', 'true');
        canvas.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:55';
        document.body.appendChild(canvas);
        ctx = canvas.getContext('2d');
        resize(); parts = []; fx.init();
        last = 0; raf = requestAnimationFrame(frame);
    }

    function stop() {
        if (raf) cancelAnimationFrame(raf);
        raf = null;
        if (canvas) { canvas.remove(); canvas = null; }
    }

    btn.onclick = function () {
        off = !off;
        localStorage.setItem(key, off ? '1' : '0');
        label();
        off ? stop() : start();
    };
    window.addEventListener('resize', function () { if (canvas) resize(); });
    document.addEventListener('visibilitychange', function () {
        if (!canvas) return;
        if (document.hidden) { cancelAnimationFrame(raf); raf = null; } else if (!raf) { last = 0; raf = requestAnimationFrame(frame); }
    });
    if (reduced || effect === 'none') btn.style.display = 'none';
    start();
})();
