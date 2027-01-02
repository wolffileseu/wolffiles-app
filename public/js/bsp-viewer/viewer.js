// Wolffiles.eu – 3D-Ansicht einer Map: Fenster, Steuerung (Tastatur, Maus, Finger), Bildschleife, Fehler.
// Das HTML liefert _map_viewer.blade.php, Adressen und Texte stehen in window.bspConfig.
// Alle Ereignisse werden genau einmal beim Laden der Seite angemeldet und tun nichts, solange das Fenster zu ist.
var bspViewer = {
    open: false, active: false, touch: false, locked: false,
    map: null, walk: null, gl: null, canvas: null, projMat: null,
    yaw: 3, pitch: 0, cameraPosition: [0, 0, 0], velocity: [0, 0, 0], spawn: null,
    keys: {}, hold: { up: false, down: false }, sprint: false, jumpTap: false,
    joystick: { id: null, x: 0, y: 0, dx: 0, dy: 0 },
    look: { id: null, x: 0, y: 0 },
    moveSpeed: 400, farClip: 4096, noclip: true, ratio: 1
};

(function () {
    'use strict';

    var v = bspViewer, config = window.bspConfig, text = config.text;
    var MAX_RATIO = 2;          // mehr Bildpunkte sieht man kaum, sie kosten auf dem Handy aber viel
    var SLOW_FPS = 28;
    var STALL_MS = 90000;       // so lange darf beim Laden nichts passieren
    var JOY_RADIUS = 50;
    var MOUSE = 5 * 0.022 * Math.PI / 180; // wie im Spiel: sensitivity 5, m_yaw 0.022 Grad
    var EYES = 40;              // Augen über dem Ursprung der Spielfigur
    var $ = function (id) { return document.getElementById(id); };
    var root = $('bsp-viewer'), stage = $('bsp-stage');
    var frame = 0, stallTimer = 0, shaderRequest = null, closeWatcher = null, pageState = null;
    var fps = { frames: 0, since: 0, slow: 0, ignoreUntil: 0 };

    function setClass(name, on) { root.classList.toggle(name, !!on); }
    function clamp(n, min, max) { return Math.min(max, Math.max(min, n)); }
    function remember(key, value) {
        try { return value === undefined ? localStorage.getItem(key) : localStorage.setItem(key, value); } catch (e) { return null; }
    }

    // ── Öffnen und Schließen ────────────────────────────────────────────────

    window.openBspViewer = function () {
        if (v.open) return;
        v.open = true;
        lockPage();
        root.hidden = false;
        root.focus({ preventScroll: true });
        setTouch(window.matchMedia('(pointer: coarse)').matches);
        setBrightness(remember('bspBrightness') || 100);
        v.noclip = true;
        v.farClip = 4096;
        v.moveSpeed = 400;
        v.ratio = Math.min(window.devicePixelRatio || 1, MAX_RATIO);
        // Zurück-Taste von Android schließt die Ansicht statt die Seite zu verlassen
        if (v.touch && 'CloseWatcher' in window) {
            closeWatcher = new CloseWatcher();
            closeWatcher.onclose = closeViewer;
        }
        start(false);
    };

    function closeViewer() {
        if (!v.open) return;
        v.open = false;
        stop();
        if (fullscreenElement()) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
        if (closeWatcher) { closeWatcher.destroy(); closeWatcher = null; }
        toggleMenu(false);
        $('bsp-hint').hidden = $('bsp-error').hidden = root.hidden = true;
        unlockPage();
        $('bsp-open').focus({ preventScroll: true });
    }

    // Seite dahinter festhalten (iPhones scrollen trotz overflow:hidden) und einen Seitenzoom aufheben
    function lockPage() {
        var meta = document.querySelector('meta[name=viewport]');
        pageState = { y: window.scrollY, css: document.body.style.cssText, meta: meta, content: meta && meta.content };
        document.body.style.cssText += ';position:fixed;left:0;right:0;width:100%;overflow:hidden;top:-' + pageState.y + 'px';
        // Mit Tab oder Vorlesehilfe nicht auf die verdeckte Seite geraten
        pageState.inert = Array.from(document.body.children).filter(function (el) { return el !== root && !el.inert; });
        pageState.inert.forEach(function (el) { el.inert = true; });
        if (meta) meta.content = 'width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover';
    }

    function unlockPage() {
        document.body.style.cssText = pageState.css;
        pageState.inert.forEach(function (el) { el.inert = false; });
        if (pageState.meta) pageState.meta.content = pageState.content;
        window.scrollTo({ top: pageState.y, left: 0, behavior: 'instant' });
    }

    // ── Laden ───────────────────────────────────────────────────────────────

    function start(keepPosition) {
        stop();
        $('bsp-error').hidden = true;
        $('bsp-loading').hidden = false;
        showProgress(0, text.start);
        if (!keepPosition) { v.yaw = 3; v.pitch = 0; v.cameraPosition = [0, 0, 0]; }

        var canvas = v.canvas = document.createElement('canvas');
        canvas.id = 'bsp-canvas';
        stage.insertBefore(canvas, stage.firstChild);
        setBrightness($('bsp-bright').value);
        canvas.addEventListener('webglcontextlost', function (e) {
            e.preventDefault();
            if (v.canvas !== canvas) return;
            v.ratio = 1; // beim nächsten Versuch weniger Speicher brauchen
            fail('memory');
        });

        var options = { antialias: false }; // Kanten glättet q3bsp selbst, bevor es die Helligkeit umrechnet
        var gl = v.gl = canvas.getContext('webgl2', options) || canvas.getContext('webgl', options);
        // Große Maps brauchen 32-Bit-Nummern (in WebGL 2 eingebaut); ohne sie bliebe das Bild leer
        if (!gl || !(window.WebGL2RenderingContext && gl instanceof WebGL2RenderingContext || gl.getExtension('OES_element_index_uint'))) return fail('webgl');
        gl.clearColor(0.1, 0.12, 0.19, 1.0);
        gl.clearDepth(1.0);
        gl.enable(gl.DEPTH_TEST);
        gl.enable(gl.BLEND);
        gl.enable(gl.CULL_FACE);
        v.projMat = mat4.create();
        resize();

        window.bspCustomTextureBase = config.textures;
        var map = v.map = new q3bsp(gl);
        map.onentitiesloaded = function (entities) { if (!keepPosition) goToSpawn(entities); };
        map.onbsp = function (bsp) { play(bsp, keepPosition); };
        map.onLoadStatus = function (message, step, part, bytes) {
            watchLoading();
            var range = { download: [5, 45], build: [45, 85], finish: [90, 100] }[step];
            if (!range) return;
            var megabytes = bytes ? ' ' + (bytes / 1048576).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 1, minimumFractionDigits: 1 }) + ' MB' : '';
            showProgress(range[0] + (range[1] - range[0]) * (part || 0), text[step] + megabytes);
        };
        map.onerror = function (reason) { if (v.map === map && !v.active) fail(reason); };
        watchLoading();

        // Die eigenen Shader der Map erst hier holen: Stockt der Speicher, wartet sonst die ganze Seite.
        // Ohne Antwort in 8 Sekunden startet die Ansicht ohne sie.
        var request = shaderRequest = new AbortController();
        var timer = setTimeout(function () { request.abort(); }, 8000);
        fetch(config.shaders, { signal: request.signal })
            .then(function (r) { return r.ok ? r.json() : []; })
            .catch(function () { return []; })
            .then(function (own) {
                clearTimeout(timer);
                if (v.map !== map) return; // inzwischen geschlossen
                map.loadShaders(config.fallbackShaders.concat('scripts/all_shaders.shader', own.map(function (url) { return location.origin + url; })));
                showProgress(5, text.download);
                map.load(config.bsp);
            });
    }

    function watchLoading() {
        clearTimeout(stallTimer);
        stallTimer = setTimeout(function () { fail('load'); }, STALL_MS);
    }

    function showProgress(percent, message) {
        $('bsp-progress-bar').style.width = percent + '%';
        $('bsp-progress-text').textContent = message;
    }

    function goToSpawn(entities) {
        v.spawn = findSpawn(entities, ['info_player_deathmatch', 'info_player_start', 'team_CTF_bluespawn', 'info_player_allied', 'info_player_intermission']);
        if (v.spawn) lookFrom(v.spawn);
    }

    function findSpawn(entities, names) {
        for (var i = 0; i < names.length; i++) {
            var spawn = entities && entities[names[i]] && entities[names[i]][0];
            if (!spawn || !spawn.origin) continue;
            var turned = spawn.angles ? String(spawn.angles).split(' ')[1] : spawn.angle; // ohne Angabe 0
            // Der Ursprung einer Spielfigur liegt 24 über ihren Füßen; das Spiel setzt sie 9 höher ab
            return { origin: [spawn.origin[0], spawn.origin[1], spawn.origin[2] + 9], yaw: (parseFloat(turned) || 0) * Math.PI / 180 };
        }
        return null;
    }

    function lookFrom(spawn) {
        v.cameraPosition = [spawn.origin[0], spawn.origin[1], spawn.origin[2] + EYES];
        v.yaw = spawn.yaw;
    }

    function play(bsp, keepPosition) {
        clearTimeout(stallTimer);
        if (v.gl.getError() === v.gl.OUT_OF_MEMORY) return fail('memory');
        v.walk = new BSPWalk(bsp, v.map.entities);
        v.walk.safe = v.spawn && v.spawn.origin;
        v.walk.calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!v.noclip) v.walk.place(v.cameraPosition);
        $('bsp-loading').hidden = true;
        v.active = true;
        setClass('is-playing', true);
        // So weit sehen, wie die Map reicht; Handys bleiben bei 4096
        if (!keepPosition && !v.touch) v.farClip = clamp(Math.pow(2, Math.ceil(Math.log2(v.map.farClip))), 4096, 65536);
        showValues();
        resize();
        v.lastTime = fps.since = performance.now();
        fps.frames = fps.slow = 0;
        fps.ignoreUntil = fps.since + 4000; // am Anfang laden noch Texturen
        frame = requestAnimationFrame(loop);
        if (v.touch && !keepPosition && !remember('bspTouchHint')) $('bsp-hint').hidden = false;
    }

    // Alles anhalten und den Grafikspeicher freigeben; Ort und Blick bleiben für „Erneut versuchen“
    function stop() {
        cancelAnimationFrame(frame);
        clearTimeout(stallTimer);
        if (shaderRequest) shaderRequest.abort();
        if (document.pointerLockElement) document.exitPointerLock();
        var canvas = v.canvas, gl = v.gl;
        if (v.map) v.map.destroy();
        v.active = v.locked = false;
        v.map = v.walk = v.gl = v.canvas = shaderRequest = null;
        v.velocity = [0, 0, 0];
        setSprint(false);
        releaseAll();
        ['is-playing', 'is-locked', 'is-lockless'].forEach(function (name) { setClass(name, false); });
        $('bsp-stamina').hidden = true;
        $('bsp-wire').setAttribute('aria-pressed', 'false');
        $('bsp-fps').textContent = '-- FPS';
        if (!canvas) return;
        canvas.remove();
        var lose = gl && gl.getExtension('WEBGL_lose_context');
        if (lose) lose.loseContext();
        canvas.width = canvas.height = 0;
    }

    function fail(reason) {
        var wasPlaying = v.active;
        stop();
        toggleMenu(false);
        $('bsp-loading').hidden = $('bsp-hint').hidden = true;
        $('bsp-error-text').textContent = text['error_' + reason] || text.error_load;
        $('bsp-retry').onclick = function () { start(wasPlaying); };
        $('bsp-error').hidden = false;
    }

    // ── Bild ────────────────────────────────────────────────────────────────

    function resize() {
        if (!v.canvas || !v.gl) return;
        var box = stage.getBoundingClientRect();
        var w = Math.max(1, Math.round(box.width * v.ratio)), h = Math.max(1, Math.round(box.height * v.ratio));
        if (v.canvas.width !== w || v.canvas.height !== h) { v.canvas.width = w; v.canvas.height = h; }
        setProjection();
        if (v.active) draw(); // neue Größe leert das Bild, sonst flackert es beim Drehen
    }

    // Wie ET: Legacy: 90° Breite bei 4:3, also fest 73,74° von oben nach unten, breite Bildschirme sehen seitlich mehr.
    // Im Hochformat mehr, damit es von links nach rechts mindestens 50° bleiben.
    function setProjection() {
        var aspect = v.canvas.width / v.canvas.height;
        var fov = Math.max(2 * Math.atan(0.75), Math.min(100 * Math.PI / 180, 2 * Math.atan(Math.tan(25 * Math.PI / 180) / aspect)));
        mat4.perspective(v.projMat, fov, aspect, 3, v.farClip);
    }

    function loop(now) {
        frame = requestAnimationFrame(loop);
        now = performance.now();
        var dt = Math.min((now - v.lastTime) / 1000, 0.1);
        v.lastTime = now;
        measure(now);
        move(dt);
        if (!v.noclip && fps.frames % 6 === 0) showValues(); // Tempo mitzeigen
        draw();
    }

    // Bilder je Sekunde zeigen; bleibt es langsam, gröber zeichnen
    function measure(now) {
        fps.frames++;
        var seconds = (now - fps.since) / 1000;
        if (seconds < 1) return;
        var rate = Math.round(fps.frames / seconds);
        fps.frames = 0;
        fps.since = now;
        if (seconds > 3) return; // Tab war im Hintergrund
        $('bsp-fps').textContent = rate + ' FPS';
        if (now < fps.ignoreUntil || v.ratio <= 1) return;
        fps.slow = rate < SLOW_FPS ? fps.slow + 1 : 0;
        if (fps.slow >= 2) {
            fps.slow = 0;
            v.ratio = Math.max(1, v.ratio * 0.75);
            resize();
        }
    }

    function move(dt) {
        var k = v.keys;
        var forward = (k.w ? 1 : 0) - (k.s ? 1 : 0) - v.joystick.dy;
        var side = (k.d ? 1 : 0) - (k.a ? 1 : 0) + v.joystick.dx;
        var up = k[' '] || v.hold.up, down = k.c || v.hold.down;
        var sprint = k.shift || v.sprint;
        if (v.noclip) fly(Math.min(dt, 0.05), forward, side, up, down, sprint);
        else walk(dt, forward, side, up, down, sprint);
    }

    function walk(dt, forward, side, up, down, sprint) {
        // Schräg voll ausgeschlagen heißt im Spiel beide Tasten: den Kreis des Joysticks auf ein Quadrat ziehen
        var most = Math.max(Math.abs(forward), Math.abs(side)), stretch = most && Math.min(Math.hypot(forward, side), 1) / most;
        var steps = v.walk.advance(dt, {
            forward: forward * stretch, side: side * stretch, jump: !!up || v.jumpTap, crouch: !!down, sprint: !!sprint, yaw: v.yaw, pitch: v.pitch
        });
        if (steps) v.jumpTap = false;
        v.cameraPosition = v.walk.eye;
        if (v.sprint && v.walk.stamina <= 50) setSprint(false); // Knopf springt heraus, sonst käme die Ausdauer nie zurück
        var left = v.walk.stamina / BSPWalk.MAX_STAMINA;
        $('bsp-stamina').hidden = left === 1;
        $('bsp-stamina').firstElementChild.style.transform = 'scaleX(' + left + ')';
    }

    function fly(dt, forward, side, up, down, sprint) {
        // Q3: X = vorne, Y = links, Z = oben. Vorwärts bleibt waagerecht, auch beim Blick nach unten.
        var cos = Math.cos(v.yaw), sin = Math.sin(v.yaw);
        var wish = [cos * forward + sin * side, sin * forward - cos * side, (up ? 1 : 0) - (down ? 1 : 0)];

        var length = Math.hypot(wish[0], wish[1], wish[2]);
        var hasInput = length > 0;
        var speed = v.moveSpeed * (sprint ? 2.5 : 1) / Math.max(1, length); // halber Ausschlag = halbes Tempo
        for (var i = 0; i < 3; i++) {
            if (hasInput) {
                v.velocity[i] += (wish[i] * speed - v.velocity[i]) * Math.min(1, 12 * dt);
            } else {
                v.velocity[i] *= Math.max(0, 1 - 8 * dt);
                if (Math.abs(v.velocity[i]) < 0.5) v.velocity[i] = 0;
            }
            v.cameraPosition[i] += v.velocity[i] * dt;
        }
    }

    function draw() {
        // Q3-Koordinaten nach OpenGL drehen, dann zur Kamera schieben
        var view = mat4.create(), gl = v.gl, p = v.cameraPosition, sway = !v.noclip && v.walk;
        if (sway) mat4.rotateZ(view, view, sway.viewRoll);
        mat4.rotateX(view, view, v.pitch + (sway ? sway.viewPitch : 0) - Math.PI / 2);
        mat4.rotateZ(view, view, -v.yaw + Math.PI / 2);
        mat4.translate(view, view, [-p[0], -p[1], -p[2]]);
        gl.viewport(0, 0, v.canvas.width, v.canvas.height);
        gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
        v.map.draw(view, v.projMat);
    }

    // ── Einstellungen ───────────────────────────────────────────────────────

    function showValues() {
        var values = { noclip: v.noclip ? text.on : text.off, far: v.farClip, speed: Math.round(v.noclip || !v.walk ? v.moveSpeed : v.walk.speed) };
        root.querySelectorAll('[data-bsp]').forEach(function (el) { el.textContent = values[el.dataset.bsp]; });
        $('bsp-noclip').setAttribute('aria-pressed', String(v.noclip));
        $('bsp-up').setAttribute('aria-label', v.noclip ? text.up : text.jump);
        $('bsp-down').setAttribute('aria-label', v.noclip ? text.down : text.crouch);
        setClass('is-walking', !v.noclip);
    }

    function setSprint(on) {
        v.sprint = on;
        $('bsp-sprint').setAttribute('aria-pressed', String(on));
    }

    function toggleNoclip() {
        if (!v.active) return;
        v.noclip = !v.noclip;
        v.velocity = [0, 0, 0];
        v.jumpTap = false;
        $('bsp-stamina').hidden = true;
        if (!v.noclip) {
            // Noch nicht geflogen: Der erste Blick auf die Map hängt oft in der Luft, das Spiel beginnt beim Team
            var p = v.cameraPosition, first = v.spawn && v.spawn.origin;
            var team = first && p[0] === first[0] && p[1] === first[1] && p[2] === first[2] + EYES && findSpawn(v.map.entities, ['team_CTF_bluespawn', 'team_CTF_redspawn']);
            if (team) lookFrom(team);
            v.walk.place(v.cameraPosition);
        }
        showValues();
    }

    function setFarClip(value) {
        if (!v.active) return;
        v.farClip = clamp(value, 512, 65536);
        setProjection();
        showValues();
    }

    // Filter auf der Zeichenfläche: wirkt auf alles ohne Neuladen, im Browser gemerkt
    function setBrightness(value) {
        value = clamp(parseInt(value, 10) || 100, 50, 250);
        remember('bspBrightness', value);
        if (v.canvas) v.canvas.style.filter = value === 100 ? '' : 'brightness(' + value / 100 + ')';
        $('bsp-bright').value = value;
        $('bsp-bright-val').textContent = value + '%';
    }

    function toggleWireframe() {
        if (v.active) $('bsp-wire').setAttribute('aria-pressed', String(v.map.setWireframe(!v.map.wireframe)));
    }

    function toggleMenu(on) {
        setClass('is-menu', on);
        $('bsp-menu').setAttribute('aria-expanded', String(on));
    }

    function fullscreenElement() { return document.fullscreenElement || document.webkitFullscreenElement; }

    // Auf dem iPhone fehlt Vollbild, anderswo darf der Browser es ablehnen: Dann bleibt alles, wie es ist.
    function toggleFullscreen() {
        var on = !fullscreenElement(), target = on ? root : document;
        var action = on ? root.requestFullscreen || root.webkitRequestFullscreen : document.exitFullscreen || document.webkitExitFullscreen;
        var result = action && action.call(target);
        if (result && result.catch) result.catch(function () {});
        toggleMenu(false);
    }

    function hideHint() {
        $('bsp-hint').hidden = true;
        remember('bspTouchHint', '1');
    }

    // ── Eingaben ────────────────────────────────────────────────────────────

    // Nicht am Namen des Browsers festmachen: Es zählt, womit gerade bedient wird (iPads geben sich als Mac aus).
    function setTouch(on) {
        if (v.touch !== on) releaseAll();
        v.touch = on;
        setClass('is-touch', on);
        if (!on) { toggleMenu(false); $('bsp-hint').hidden = true; }
    }

    function turn(dx, dy, factor) {
        v.yaw -= dx * factor;
        v.pitch = clamp(v.pitch + dy * factor, -Math.PI / 2 + 0.01, Math.PI / 2 - 0.01);
    }

    function releaseJoystick() {
        v.joystick = { id: null, x: 0, y: 0, dx: 0, dy: 0 };
        $('bsp-joy').classList.remove('is-down');
        $('bsp-joy').style.cssText = $('bsp-joy-stick').style.cssText = '';
    }

    function releaseAll() {
        v.keys = {};
        v.jumpTap = false;
        v.hold.up = v.hold.down = false;
        v.look.id = null;
        $('bsp-up').classList.remove('is-down');
        $('bsp-down').classList.remove('is-down');
        releaseJoystick();
    }

    stage.addEventListener('pointerdown', function (e) {
        if (!v.open) return;
        setTouch(e.pointerType !== 'mouse');
        toggleMenu(false);
        if (!v.active || v.locked || (!v.touch && e.button !== 0)) return;
        try { stage.setPointerCapture(e.pointerId); } catch (err) { /* Finger schon wieder weg */ }
        var box = stage.getBoundingClientRect(), x = e.clientX - box.left, y = e.clientY - box.top;
        if (v.touch && v.joystick.id === null && x < box.width * 0.45) {
            v.joystick = { id: e.pointerId, x: x, y: y, dx: 0, dy: 0 };
            $('bsp-joy').style.cssText = 'bottom:auto;left:' + (x - 60) + 'px;top:' + (y - 60) + 'px';
            $('bsp-joy').classList.add('is-down');
        } else if (v.look.id === null) {
            v.look = { id: e.pointerId, x: e.clientX, y: e.clientY };
        }
    });

    stage.addEventListener('pointermove', function (e) {
        if (e.pointerId === v.look.id && !v.locked) {
            turn(e.clientX - v.look.x, e.clientY - v.look.y, 0.005);
            v.look.x = e.clientX;
            v.look.y = e.clientY;
        } else if (e.pointerId === v.joystick.id) {
            var box = stage.getBoundingClientRect(), j = v.joystick;
            var dx = (e.clientX - box.left - j.x) / JOY_RADIUS, dy = (e.clientY - box.top - j.y) / JOY_RADIUS;
            var length = Math.hypot(dx, dy);
            if (length > 1) { dx /= length; dy /= length; }
            j.dx = length < 0.12 ? 0 : dx;
            j.dy = length < 0.12 ? 0 : dy;
            $('bsp-joy-stick').style.transform = 'translate(' + dx * JOY_RADIUS + 'px,' + dy * JOY_RADIUS + 'px)';
        }
    });

    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (type) {
        stage.addEventListener(type, function (e) {
            if (e.pointerId === v.look.id) v.look.id = null;
            if (e.pointerId === v.joystick.id) releaseJoystick();
        });
        ['up', 'down'].forEach(function (name) {
            $('bsp-' + name).addEventListener(type, function () {
                v.hold[name] = false;
                this.classList.remove('is-down');
            });
        });
    });

    ['up', 'down'].forEach(function (name) {
        $('bsp-' + name).addEventListener('pointerdown', function (e) {
            try { this.setPointerCapture(e.pointerId); } catch (err) { /* Finger schon wieder weg */ }
            v.hold[name] = true;
            if (name === 'up') v.jumpTap = true; // auch ein ganz kurzer Druck zählt
            this.classList.add('is-down');
        });
    });

    // Lupe, Scrollen und Zoomen der Seite auf älteren iPhones
    ['touchstart', 'touchmove'].forEach(function (type) {
        [stage, $('bsp-pad')].forEach(function (el) {
            el.addEventListener(type, function (e) { if (e.cancelable) e.preventDefault(); }, { passive: false });
        });
    });
    ['gesturestart', 'contextmenu'].forEach(function (type) {
        root.addEventListener(type, function (e) { e.preventDefault(); });
    });

    // Knöpfe: Solange ein Finger liegt, melden Browser für den zweiten keinen Klick – darum auch touchend.
    function onPress(id, action) {
        var el = $(id);
        el.addEventListener('click', action);
        el.addEventListener('touchend', function (e) {
            if (e.cancelable) e.preventDefault(); // sonst trifft der Klick danach die Seite dahinter
            var t = e.changedTouches[0], box = el.getBoundingClientRect();
            if (t.clientX >= box.left && t.clientX <= box.right && t.clientY >= box.top && t.clientY <= box.bottom) el.click();
        }, { passive: false });
    }
    onPress('bsp-close', closeViewer);
    onPress('bsp-menu', function () { toggleMenu(!root.classList.contains('is-menu')); });
    onPress('bsp-sprint', function () { setSprint(!v.sprint); });
    $('bsp-error-close').addEventListener('click', closeViewer);
    $('bsp-hint-ok').addEventListener('click', hideHint);
    $('bsp-show-hint').addEventListener('click', function () { toggleMenu(false); if (v.active) $('bsp-hint').hidden = false; });
    $('bsp-noclip').addEventListener('click', toggleNoclip);
    $('bsp-far-less').addEventListener('click', function () { setFarClip(v.farClip / 2); });
    $('bsp-far-more').addEventListener('click', function () { setFarClip(v.farClip * 2); });
    $('bsp-wire').addEventListener('click', toggleWireframe);
    $('bsp-bright').addEventListener('input', function () { setBrightness(this.value); });
    $('bsp-full').addEventListener('click', toggleFullscreen);
    $('bsp-full').hidden = !(document.fullscreenEnabled || document.webkitFullscreenEnabled);
    ['fullscreenchange', 'webkitfullscreenchange'].forEach(function (type) {
        document.addEventListener(type, function () { $('bsp-full').setAttribute('aria-pressed', String(!!fullscreenElement())); });
    });

    // Maus: Klick fängt sie ein. Geht das nicht, schaut man mit gedrückter Taste um.
    stage.addEventListener('click', function () {
        if (!v.active || v.touch || v.locked) return;
        if (!('onpointerlockchange' in document)) return setClass('is-lockless', true);
        var result = v.canvas.requestPointerLock();
        if (result && result.catch) result.catch(function () {}); // kurz nach ESC lehnt Chrome ab, der Hinweis bleibt dann stehen
    });
    document.addEventListener('pointerlockchange', function () {
        v.locked = !!v.canvas && document.pointerLockElement === v.canvas;
        v.look.id = null;
        setClass('is-locked', v.locked);
    });
    document.addEventListener('mousemove', function (e) { if (v.locked) turn(e.movementX, e.movementY, MOUSE); });
    stage.addEventListener('wheel', function (e) {
        e.preventDefault();
        if (!v.noclip) return; // beim Laufen gilt das Tempo des Spiels
        v.moveSpeed = clamp(v.moveSpeed - e.deltaY * 0.5, 50, 2000);
        showValues();
    }, { passive: false });

    window.addEventListener('keydown', function (e) {
        if (!v.open || e.metaKey) return; // mit Cmd meldet macOS das Loslassen nicht, die Taste bliebe hängen
        var key = e.key.toLowerCase();
        if (key === 'escape') {
            if (v.locked) return; // gibt nur die Maus frei
            if (!$('bsp-hint').hidden) return hideHint();
            if (root.classList.contains('is-menu')) return toggleMenu(false);
            return closeViewer();
        }
        v.keys[key] = true;
        if (key === ' ' && !e.repeat) v.jumpTap = true;
        if (e.target === $('bsp-bright') && key.indexOf('arrow') === 0) return;
        if (['w', 'a', 's', 'd', ' ', 'arrowup', 'arrowdown', 'arrowleft', 'arrowright', '+', '=', '-', '_'].indexOf(key) >= 0) e.preventDefault();
        if (key === 'v' && !e.repeat) toggleNoclip();
        if (key === '+' || key === '=') setFarClip(v.farClip * 2);
        if (key === '-' || key === '_') setFarClip(v.farClip / 2);
    });
    window.addEventListener('keyup', function (e) { if (v.open) v.keys[e.key.toLowerCase()] = false; });

    // Anderes Fenster, Anruf, App-Wechsel: nichts gedrückt lassen
    window.addEventListener('blur', releaseAll);
    document.addEventListener('visibilitychange', releaseAll);

    // Drehen, Adressleiste, Vollbild, Fenstergröße: Alles ändert die Zeichenfläche
    new ResizeObserver(resize).observe(stage);
})();
