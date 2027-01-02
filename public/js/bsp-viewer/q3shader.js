/*
 * q3shader.js - Liest Shader-Skripte (.shader) von Quake 3, RtCW und ET
 * Für Wolffiles.eu neu geschrieben, der Aufbau stammt von Brandon Jones.
 */

/*
 * Copyright (c) 2009 Brandon Jones
 *
 * This software is provided 'as-is', without any express or implied
 * warranty. In no event will the authors be held liable for any damages
 * arising from the use of this software.
 *
 * Permission is granted to anyone to use this software for any purpose,
 * including commercial applications, and to alter it and redistribute it
 * freely, subject to the following restrictions:
 *
 *    1. The origin of this software must not be misrepresented; you must not
 *    claim that you wrote the original software. If you use this software
 *    in a product, an acknowledgment in the product documentation would be
 *    appreciated but is not required.
 *
 *    2. Altered source versions must be plainly marked as such, and must not
 *    be misrepresented as being the original software.
 *
 *    3. This notice may not be removed or altered from any source
 *    distribution.
 */

// Die Skripte werden nur in Blöcke zerlegt; ausgewertet wird ein Shader erst, wenn die Map ihn benutzt.
var q3shader = { texts: {}, parsed: {} };

// Alle Dateien holen, spätere überschreiben frühere. onload kommt genau einmal, auch wenn Dateien fehlen.
q3shader.loadList = function(urls, onload) {
    q3shader.texts = {};
    q3shader.parsed = {};
    var abort = new AbortController();
    var timer = setTimeout(function() { abort.abort(); }, 20000);
    Promise.all(urls.map(function(url) {
        return fetch(url, { signal: abort.signal })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .catch(function() { return ''; });
    })).then(function(texts) {
        clearTimeout(timer);
        texts.forEach(q3shader.split);
        onload();
    });
};

q3shader.key = function(name) {
    return name.replace(/\\/g, '/').replace(/\.[^.\/]*$/, '').toLowerCase();
};

q3shader.split = function(src) {
    src = src.replace(/\/\*[\s\S]*?\*\//g, ' ').replace(/(^|[\s{}])\/\/[^\n\r]*/g, '$1');
    var block = /([^\s{}]+)\s*\{/g, match, brace = /[{}]/g;
    while ((match = block.exec(src))) {
        var depth = 1, end;
        brace.lastIndex = block.lastIndex;
        while (depth > 0 && (end = brace.exec(src))) { depth += end[0] === '{' ? 1 : -1; }
        if (!end) { break; }
        q3shader.texts[q3shader.key(match[1].replace(/"/g, ''))] = src.slice(block.lastIndex, end.index);
        block.lastIndex = brace.lastIndex;
    }
};

// Ausgewerteter Shader oder null, wenn kein Skript ihn beschreibt
q3shader.get = function(name) {
    var key = q3shader.key(name);
    if (!(key in q3shader.parsed)) {
        var text = Object.prototype.hasOwnProperty.call(q3shader.texts, key) ? q3shader.texts[key] : null;
        q3shader.parsed[key] = text === null ? null : q3shader.parse(key, text);
    }
    return q3shader.parsed[key];
};

q3shader.SORT = {
    portal: 1, sky: 2, environment: 2, opaque: 3, decal: 4, seethrough: 5, banner: 6, fog: 7, underwater: 8,
    additive: 10, nearest: 16
};

// Wörter mit Zeilenende als eigenem Zeichen; take() bleibt wie im Spiel in der Zeile
function q3tokens(text) {
    this.list = text.replace(/[{}()]/g, ' $& ').match(/\n|"[^"]*"|[^\s"]+/g) || [];
    this.at = 0;
}
q3tokens.prototype.next = function() {
    while (this.list[this.at] === '\n') { this.at++; }
    return this.list[this.at++];
};
q3tokens.prototype.take = function() {
    var t = this.list[this.at];
    if (t === undefined || t === '\n' || t === '}' || t === '{') { return ''; }
    this.at++;
    return t.replace(/"/g, '');
};
q3tokens.prototype.rest = function() {
    var out = [], t;
    while ((t = this.take()) !== '') { out.push(t); }
    return out;
};
q3tokens.prototype.number = function() { return parseFloat(this.take()) || 0; };
q3tokens.prototype.vector = function() {
    var out = [], t = this.take();
    if (t && t !== '(') { this.at--; }
    while (out.length < 3 && (t = this.take()) !== '' && t !== ')') { out.push(parseFloat(t) || 0); }
    if (out.length === 3 && this.list[this.at] === ')') { this.at++; }
    while (out.length < 3) { out.push(0); }
    return out;
};
q3tokens.prototype.wave = function() {
    return { func: this.take().toLowerCase(), base: this.number(), amp: this.number(), phase: this.number(), freq: this.number() };
};

q3shader.parse = function(name, text) {
    var t = new q3tokens(text), word, shader = {
        name: name, cull: 'front', sort: 0, polygonOffset: false, noFog: false, mipmaps: true, picmip: true,
        deforms: [], stages: [], sky: false, outerBox: '', cloudHeight: 0, sunShader: '', sunDir: null,
        fogParms: null, fogVars: null, implicit: null, skipped: false
    };
    while ((word = t.next()) !== undefined) {
        switch (word.toLowerCase()) {
            case '{':
                var stage = q3shader.parseStage(t);
                if (stage) { shader.stages.push(stage); }
                else { shader.skipped = true; } // Stufe ohne Bild, zum Beispiel ein Film (videoMap)
                break;
            case 'cull':
                word = t.take().toLowerCase();
                shader.cull = /^(none|twosided|disable)$/.test(word) ? 'none' : /^back/.test(word) ? 'back' : 'front';
                break;
            case 'surfaceparm': if (t.take().toLowerCase() === 'sky') { shader.sky = true; } break;
            case 'skyparms':
                var sky = t.rest();
                shader.sky = true;
                shader.outerBox = sky[0] && sky[0] !== '-' ? sky[0] : '';
                shader.cloudHeight = parseFloat(sky[1]) || 512;
                break;
            case 'sunshader': shader.sunShader = t.take(); break;
            case 'sun':
            case 'q3map_sun':
            case 'q3map_sunext':
                var sun = t.rest().map(parseFloat), a = sun[4] * Math.PI / 180, b = sun[5] * Math.PI / 180;
                if (sun.length > 5) { shader.sunDir = [Math.cos(a) * Math.cos(b), Math.sin(a) * Math.cos(b), Math.sin(b)]; }
                break;
            case 'fogparms': shader.fogParms = { color: t.vector(), depth: Math.max(1, t.number()) }; t.rest(); break;
            case 'fogvars': shader.fogVars = { color: t.vector(), density: t.number() || 1 }; break;
            case 'nofog': shader.noFog = true; break;
            case 'nomipmap':
            case 'nomipmaps': shader.mipmaps = false; break;
            case 'nopicmip': shader.picmip = false; break;
            case 'polygonoffset': shader.polygonOffset = true; break;
            case 'portal': shader.sort = 1; break;
            case 'sort':
                word = t.take().toLowerCase();
                shader.sort = q3shader.SORT[word] || parseFloat(word) || 0;
                break;
            case 'deformvertexes': q3shader.parseDeform(t, shader); break;
            case 'implicitmap':
            case 'implicitmask':
            case 'implicitblend':
                shader.implicit = { kind: word.toLowerCase().slice(8), map: t.take() };
                if (shader.implicit.map === '-' || !shader.implicit.map) { shader.implicit.map = name; }
                // Maske und Überblendung zeigt das Spiel von beiden Seiten
                if (shader.implicit.kind !== 'map') { shader.cull = 'none'; }
                break;
            default: t.rest(); // Angaben für Editor und q3map
        }
    }
    return shader;
};

q3shader.parseDeform = function(t, shader) {
    var type = t.take().toLowerCase(), d = { type: type };
    if (type === 'wave') {
        d.spread = 1 / (t.number() || 100);
        d.wave = t.wave();
    } else if (type === 'move') {
        d.vector = [t.number(), t.number(), t.number()];
        d.wave = t.wave();
    } else if (type === 'bulge') {
        d.width = t.number(); d.height = t.number(); d.speed = t.number();
    } else if (!/^autosprite2?$/.test(type)) {
        t.rest();
        return;
    }
    shader.deforms.push(d);
};

q3shader.BLENDS = {
    add: ['ONE', 'ONE'], filter: ['DST_COLOR', 'ZERO'], blend: ['SRC_ALPHA', 'ONE_MINUS_SRC_ALPHA']
};

q3shader.parseStage = function(t) {
    var word, detail = false, mode, stage = {
        maps: [], freq: 0, clamp: false, lightmap: false, blend: null, depthWrite: false, depthEqual: false,
        alphaFunc: null, rgbGen: null, alphaGen: null, tcGen: null, tcMods: [], fog: true
    };
    while ((word = t.next()) !== undefined && word !== '}') {
        switch (word.toLowerCase()) {
            case 'map': case 'map16': case 'map32': case 'mapcomp': case 'mapnocomp': case 'clampmap': case 'lightmap':
                mode = word.toLowerCase();
                word = t.take();
                if (mode === 'mapnocomp' && stage.maps.length) { break; } // die erste Angabe gilt
                if (/^\$lightmap$/i.test(word)) { stage.lightmap = true; stage.maps = ['$white']; }
                else { stage.maps = [/^(\$whiteimage|\*white)$/i.test(word) ? '$white' : word]; }
                stage.clamp = mode === 'clampmap';
                break;
            case 'animmap':
                stage.freq = t.number();
                stage.maps = t.rest().slice(0, 16);
                break;
            case 'blendfunc':
                word = t.take().toLowerCase();
                stage.blend = q3shader.BLENDS[word] || [word, t.take()].map(function(f) { return f.toUpperCase().replace(/^GL_/, ''); });
                if (stage.blend[0] === 'ONE' && stage.blend[1] === 'ZERO') { stage.blend = null; }
                break;
            case 'alphafunc': stage.alphaFunc = t.take().toUpperCase(); break;
            case 'depthfunc': stage.depthEqual = t.take().toLowerCase() === 'equal'; break;
            case 'depthwrite': stage.depthWrite = true; break;
            case 'detail': detail = true; break;
            case 'fog': stage.fog = t.take().toLowerCase() !== 'off'; break;
            case 'rgbgen':
                mode = t.take().toLowerCase();
                stage.rgbGen = mode === 'wave' ? { type: 'wave', wave: t.wave() } : mode === 'const' ? { type: 'const', color: t.vector() } : { type: mode };
                break;
            case 'alphagen':
                mode = t.take().toLowerCase();
                stage.alphaGen = mode === 'wave' ? { type: 'wave', wave: t.wave() } : mode === 'const' ? { type: 'const', value: t.number() }
                    : mode === 'normalzfade' ? { type: mode, value: t.number(), from: t.number(), to: t.number() }
                    : mode === 'portal' ? { type: mode, range: t.number() || 256 } : { type: mode };
                break;
            case 'tcgen': case 'texgen':
                mode = t.take().toLowerCase();
                stage.tcGen = mode === 'vector' ? { type: mode, s: t.vector(), t: t.vector() } : { type: mode };
                break;
            case 'tcmod':
                mode = t.take().toLowerCase();
                stage.tcMods.push(mode === 'turb' ? { type: mode, base: t.number(), amp: t.number(), phase: t.number(), freq: t.number() }
                    : mode === 'stretch' ? { type: mode, wave: t.wave() }
                    : { type: mode, v: t.rest().map(function(n) { return parseFloat(n) || 0; }) });
                break;
            default: t.rest();
        }
    }
    if (!stage.maps.length) { return null; }
    return stage;
};
