/*
 * q3glshader.js - Macht aus einem Q3/ET-Shader Zustände, Programme und Texturen für WebGL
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

// Ein Quelltext für alles; die #defines im Schlüssel schalten nur ein, was eine Fläche braucht.
var q3vertexSource = `
precision highp float;
invariant gl_Position;
attribute vec3 aPos; attribute vec2 aTex; attribute vec2 aLight; attribute vec4 aColor; attribute vec3 aNormal;
uniform mat4 uView, uProj;
uniform vec3 uEye;
uniform vec3 uS, uT;
uniform vec4 uRgb;      // Farbe, Anteil der Punktfarbe
uniform vec2 uAlpha;    // Deckkraft, Anteil der Deckkraft des Punktes
varying vec2 vTex, vLight; varying vec4 vColor; varying vec2 vFog; varying float vDepth;
#ifdef TURB
uniform vec3 uS2, uT2; uniform vec2 uTurb;
#endif
#ifdef VECTOR
uniform vec3 uVecS, uVecT;
#endif
#ifdef DEFORM
uniform vec3 uMove; uniform vec4 uWave; uniform float uWaveFunc; uniform vec3 uBulge; uniform float uBase;
#endif
#ifdef FADE
uniform vec3 uFade;
#endif
#ifdef FOG
uniform vec4 uFogPlane; uniform vec2 uFogScale;
#endif
float wave(float kind, float x) {
    x = fract(x);
    if (kind < 0.5) return sin(x * 6.2831853);
    if (kind < 1.5) return x < 0.5 ? 1.0 : -1.0;
    if (kind < 2.5) return x < 0.25 ? x * 4.0 : x < 0.75 ? 2.0 - x * 4.0 : x * 4.0 - 4.0;
    return kind < 3.5 ? x : 1.0 - x;
}
void main() {
    vec3 pos = aPos, normal = aNormal;
#ifdef SPRITE
    // Mitte liegt in aPos, der Abstand der Ecke in aLight
    vec3 right = vec3(uView[0][0], uView[1][0], uView[2][0]), up = vec3(uView[0][1], uView[1][1], uView[2][1]);
    pos += right * aLight.x + up * aLight.y;
#endif
#ifdef SPRITE2
    // dreht sich nur um die lange Achse (aNormal)
    pos += normalize(cross(aNormal, uEye - aPos)) * aLight.x + aNormal * aLight.y;
#endif
#ifdef DEFORM
    pos += uMove + normal * (uBase + uWave.x * wave(uWaveFunc, uWave.y + (pos.x + pos.y + pos.z) * uWave.z)
        + uBulge.y * sin(aTex.x * uBulge.x + uBulge.z));
#endif
    vec4 eye = uView * vec4(pos, 1.0);
    vDepth = -eye.z;
    gl_Position = uProj * eye;
    vec2 tc = aTex;
#ifdef TCLIGHT
    tc = aLight;
#endif
#ifdef ENV
    vec3 view = normalize(uEye - pos);
    vec3 mirror = normal * 2.0 * dot(normal, view) - view;
    tc = vec2(0.5 + mirror.y * 0.5, 0.5 - mirror.z * 0.5);
#endif
#ifdef VECTOR
    tc = vec2(dot(pos, uVecS), dot(pos, uVecT));
#endif
    tc = vec2(dot(vec3(tc, 1.0), uS), dot(vec3(tc, 1.0), uT));
#ifdef TURB
    tc += uTurb.x * sin(6.2831853 * (vec2(pos.x + pos.z, pos.y) / 1024.0 + uTurb.y));
    tc = vec2(dot(vec3(tc, 1.0), uS2), dot(vec3(tc, 1.0), uT2));
#endif
    vTex = tc;
    vLight = aLight;
    vColor = vec4(uRgb.rgb + uRgb.a * aColor.rgb, uAlpha.x + uAlpha.y * aColor.a);
#ifdef SPECULAR
    vec3 toLight = normalize(vec3(-960.0, 1980.0, 96.0) - pos);
    float shine = max(0.0, dot(normal * 2.0 * dot(normal, toLight) - toLight, normalize(uEye - pos)));
    vColor.a = shine * shine * shine * shine;
#endif
#ifdef FADE
    vColor.a = uFade.x * clamp((normal.z - uFade.y) / (uFade.z - uFade.y), 0.0, 1.0);
#endif
#ifdef PORTAL
    vColor.a = clamp(distance(uEye, pos) * uAlpha.x, 0.0, 1.0);
#endif
    vFog = vec2(0.0, 1.0);
#ifdef FOG
    float depth = dot(uFogPlane, vec4(pos, 1.0));
    vFog = vec2(vDepth * uFogScale.x, depth + uFogScale.y);
#endif
}`;

var q3fragmentSource = `
precision highp float;
uniform sampler2D uTex, uLight;
uniform vec3 uFogColor;
uniform vec4 uHaze;     // Nebel nach Entfernung (fogvars): Farbe, Dichte; Dichte unter 0 = gleichmäßig bis -Dichte
uniform float uCut;
varying vec2 vTex, vLight; varying vec4 vColor; varying vec2 vFog; varying float vDepth;
void main() {
#ifdef FOG
    float fog = clamp((vFog.x - 0.03125) * 1.0588 * clamp(vFog.y - 0.03125, 0.0, 0.9375), 0.0, 1.0);
#endif
#ifdef FOGPASS
    gl_FragColor = vec4(uFogColor, fog);
#else
    vec4 c = texture2D(uTex, vTex) * clamp(vColor, 0.0, 1.0);
#ifdef CUT
    if (uCut > 0.0 ? c.a < uCut : c.a >= -uCut) discard;
#endif
#ifdef LIGHT
    c.rgb *= texture2D(uLight, vLight).rgb;
#endif
#ifdef HAZE
    c.rgb = mix(uHaze.rgb, c.rgb, uHaze.a < 0.0 ? clamp(1.0 + vDepth / uHaze.a, 0.0, 1.0) : exp(-uHaze.a * max(vDepth, 0.0)));
#endif
#ifdef FOGMIX
    c.rgb = mix(c.rgb, uFogColor, fog);
#endif
#ifdef FOGRGB
    c.rgb *= 1.0 - fog;
#endif
#ifdef FOGALPHA
    c.a *= 1.0 - fog;
#endif
    gl_FragColor = c;
#endif
}`;

var q3glshader = {
    WAVES: { sin: 0, square: 1, triangle: 2, sawtooth: 3, inversesawtooth: 4 },
    ATTRIBS: ['aPos', 'aTex', 'aLight', 'aColor', 'aNormal']
};

q3glshader.init = function(gl) {
    var coarse = typeof matchMedia === 'function' && matchMedia('(pointer: coarse)').matches;
    var anisotropic = gl.getExtension('EXT_texture_filter_anisotropic') || gl.getExtension('WEBKIT_EXT_texture_filter_anisotropic');
    q3glshader.gl = gl;
    q3glshader.webgl2 = typeof WebGL2RenderingContext !== 'undefined' && gl instanceof WebGL2RenderingContext;
    q3glshader.anisotropic = anisotropic;
    q3glshader.anisotropy = anisotropic ? Math.min(coarse ? 2 : 8, gl.getParameter(anisotropic.MAX_TEXTURE_MAX_ANISOTROPY_EXT)) : 1;
    // Handys: kleinere Bilder, sonst reicht der Speicher nicht (das Spiel halbiert mit r_picmip 1 auch)
    q3glshader.maxSize = Math.min(coarse ? 512 : 2048, gl.getParameter(gl.MAX_TEXTURE_SIZE));
    q3glshader.programs = {};
    q3glshader.textures = {};
    q3glshader.queue = [];
    q3glshader.loads = 0;
    q3glshader.white = { tex: q3glshader.solid(gl, [255, 255, 255, 255]) };
    q3glshader.grey = q3glshader.solid(gl, [88, 88, 84, 255]); // bis das Bild da ist
};

// ── Texturen ────────────────────────────────────────────────────────────────

q3glshader.solid = function(gl, color) {
    var texture = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, texture);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array(color));
    return texture;
};

// Jedes Bild nur einmal laden. Ergebnis füllt sich später: { tex, missing }
q3glshader.texture = function(path, options) {
    if (path === '$white') { return q3glshader.white; }
    options = options || {};
    var clean = path.replace(/\\/g, '/').replace(/^\/+/, '').replace(/\.(png|tga|jpe?g)$/i, '');
    var key = clean.toLowerCase() + (options.clamp ? '|c' : '') + (options.flat ? '|f' : '') + (options.light ? '|l' : '');
    var entry = q3glshader.textures[key];
    if (!entry) {
        entry = q3glshader.textures[key] = { tex: q3glshader.grey, missing: false, done: null };
        var base = window.bspCustomTextureBase || q3bsp_base_folder;
        q3glshader.queue.push({ gl: q3glshader.gl, url: base + '/' + clean.split('/').map(encodeURIComponent).join('/') + (options.light ? '.png' : '.jpg'), entry: entry, options: options });
        q3glshader.nextLoad();
    }
    return entry;
};

q3glshader.nextLoad = function() {
    while (q3glshader.loads < 12 && q3glshader.queue.length) {
        q3glshader.loads++;
        q3glshader.load(q3glshader.queue.shift());
    }
};

q3glshader.load = function(job) {
    var gl = job.gl, entry = job.entry, exact = { premultiplyAlpha: 'none', colorSpaceConversion: 'none' };
    fetch(job.url).then(function(r) {
        entry.missing = !r.ok || r.headers.get('X-Texture-Missing') === '1';
        if (!r.ok) { throw new Error('kein Bild'); }
        return r.blob();
    }).then(function(blob) {
        return window.createImageBitmap ? createImageBitmap(blob, exact).catch(function() { return q3glshader.decode(blob); }) : q3glshader.decode(blob);
    }).then(function(image) {
        if (gl.isContextLost()) { return; } // Ansicht schon geschlossen
        var w = image.width, h = image.height, max = Math.max(w, h), scale = Math.min(1, q3glshader.maxSize / max);
        var pot = !q3glshader.webgl2 && ((w & (w - 1)) || (h & (h - 1)));
        if (scale === 1 && !pot) { return image; }
        // WebGL 1 kann nur Zweierpotenzen kacheln; das Spiel rechnet solche Bilder auch um
        w = Math.max(1, Math.round(w * scale)); h = Math.max(1, Math.round(h * scale));
        if (pot) { w = Math.pow(2, Math.floor(Math.log2(w))); h = Math.pow(2, Math.floor(Math.log2(h))); }
        return q3glshader.resize(image, w, h, exact);
    }).then(function(image) {
        if (!image || gl.isContextLost()) { return; }
        entry.tex = q3glshader.upload(gl, image, job.options);
        if (image.close) { image.close(); }
    }).catch(function() { entry.missing = true; }).then(function() {
        if (gl !== q3glshader.gl) { return; } // gehört zu einer geschlossenen Ansicht
        q3glshader.loads--;
        q3glshader.nextLoad();
        if (entry.done) { entry.done(entry); }
    });
};

q3glshader.decode = function(blob) {
    return new Promise(function(resolve, reject) {
        var image = new Image(), url = URL.createObjectURL(blob);
        image.onload = function() { URL.revokeObjectURL(url); resolve(image); };
        image.onerror = function() { URL.revokeObjectURL(url); reject(new Error('kein Bild')); };
        image.src = url;
    });
};

q3glshader.resize = function(image, w, h, exact) {
    var viaCanvas = function() {
        var canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        canvas.getContext('2d').drawImage(image, 0, 0, w, h);
        return canvas;
    };
    if (!window.createImageBitmap) { return viaCanvas(); }
    return createImageBitmap(image, { resizeWidth: w, resizeHeight: h, resizeQuality: 'medium', premultiplyAlpha: exact.premultiplyAlpha })
        .then(function(small) { return small.width === w ? small : viaCanvas(); }, viaCanvas);
};

q3glshader.upload = function(gl, image, options) {
    var texture = gl.createTexture(), wrap = options.clamp || options.light ? gl.CLAMP_TO_EDGE : gl.REPEAT, mipmaps = !options.flat && !options.light;
    if (options.light) { image = q3glshader.brighten(image); }
    gl.bindTexture(gl.TEXTURE_2D, texture);
    gl.pixelStorei(gl.UNPACK_COLORSPACE_CONVERSION_WEBGL, gl.NONE);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, image);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, wrap);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, wrap);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, mipmaps ? gl.LINEAR_MIPMAP_LINEAR : gl.LINEAR);
    if (mipmaps) {
        gl.generateMipmap(gl.TEXTURE_2D);
        if (q3glshader.anisotropy > 1) { gl.texParameterf(gl.TEXTURE_2D, q3glshader.anisotropic.TEXTURE_MAX_ANISOTROPY_EXT, q3glshader.anisotropy); }
    }
    return texture;
};

// Lichtkarte aus einer Datei so aufhellen wie die in der Map (siehe brighten in q3bsp_worker.js)
q3glshader.brighten = function(image) {
    var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });
    canvas.width = image.width; canvas.height = image.height;
    ctx.drawImage(image, 0, 0);
    var pixels = ctx.getImageData(0, 0, canvas.width, canvas.height), d = pixels.data;
    for (var i = 0; i < d.length; i += 4) {
        var max = Math.max(d[i], d[i + 1], d[i + 2]) * 4, f = max > 255 ? 1020 / max : 4;
        d[i] *= f; d[i + 1] *= f; d[i + 2] *= f;
    }
    return pixels;
};

// ── Shader übersetzen ───────────────────────────────────────────────────────

q3glshader.stage = function(values) {
    return Object.assign({
        maps: ['$white'], freq: 0, clamp: false, lightmap: false, blend: null, depthWrite: false, depthEqual: false,
        alphaFunc: null, rgbGen: null, alphaGen: null, tcGen: null, tcMods: [], fog: true
    }, values);
};

// Aus einem Shader (oder null = nur ein Bild mit diesem Namen) die Durchgänge machen.
// lit: Die Fläche hat eine Lichtkarte. Sonst steht das Licht in den Farben der Punkte.
q3glshader.material = function(shader, name, lit) {
    var stage = q3glshader.stage, light = stage({ lightmap: true, blend: ['DST_COLOR', 'ZERO'] });
    shader = shader || { cull: 'front', sort: 0, deforms: [], stages: [], mipmaps: true, implicit: { kind: 'map', map: name } };
    var stages = shader.stages, implicit = shader.implicit;
    if (!stages.length && !shader.skipped && !shader.sky && !shader.fogParms) {
        // Kurzform: ein Bild, dazu das Licht
        var base = { maps: [implicit ? implicit.map : name], depthWrite: true };
        if (implicit && implicit.kind === 'mask') { base.alphaFunc = 'GE128'; }
        if (implicit && implicit.kind === 'blend') { base.blend = ['SRC_ALPHA', 'ONE_MINUS_SRC_ALPHA']; }
        light.depthEqual = !!implicit && implicit.kind !== 'map';
        stages = [stage(base), light];
    }

    var passes = [], blended = false;
    for (var i = 0; i < stages.length; ++i) {
        var s = stages[i], next = stages[i + 1];
        // Bild mal Licht (oder Licht mal Bild) in einem Durchgang, wie es auch das Spiel zusammenfasst
        if (next && s.lightmap !== next.lightmap && !s.blend && q3glshader.isFilter(next) && !next.alphaFunc && !(s.lightmap && s.alphaFunc)) {
            var picture = s.lightmap ? next : s, lamp = s.lightmap ? s : next;
            if (!lamp.tcMods.length && !/wave|const/.test(lamp.rgbGen && lamp.rgbGen.type) && (lit || !/vertex/i.test(picture.rgbGen && picture.rgbGen.type))) {
                s = Object.assign({}, picture, {
                    blend: null, depthWrite: true, depthEqual: false, lit: lit, alphaFunc: s.alphaFunc,
                    rgbGen: lit ? picture.rgbGen : { type: 'litvertex', by: picture.rgbGen }
                });
                i++;
            }
        }
        passes.push(q3glshader.pass(s, shader, lit));
    }
    passes.forEach(function(p) { blended = blended || !!p.blend; });

    var sort = shader.sort, first = passes[0];
    if (!sort && shader.polygonOffset) { sort = 4; }
    if (!sort) { sort = first && first.blend ? (first.depthWrite ? 5 : 9) : 3; }
    return {
        passes: passes, sort: sort, cull: shader.cull, offset: !!shader.polygonOffset, noFog: !!shader.noFog, deforms: shader.deforms,
        sprite: (shader.deforms.find(function(d) { return /^autosprite/.test(d.type); }) || {}).type || ''
    };
};

q3glshader.isFilter = function(s) {
    return !!s.blend && ((s.blend[0] === 'DST_COLOR' && s.blend[1] === 'ZERO') || (s.blend[0] === 'ZERO' && s.blend[1] === 'SRC_COLOR'));
};

q3glshader.pass = function(s, shader, lit) {
    var gl = q3glshader.gl, turb = s.tcMods.findIndex(function(m) { return m.type === 'turb'; });
    var rgb = s.rgbGen || { type: 'identity' }, alpha = s.alphaGen, defines = [];
    // Reine Lichtstufe ohne Lichtkarte: weiß mal Farbe der Punkte
    if (s.lightmap && !lit) { rgb = { type: 'exactvertex' }; }
    if (!alpha && rgb.type === 'vertex') { alpha = { type: 'vertex' }; }
    alpha = alpha || { type: 'identity' };
    var pass = {
        light: s.lightmap && lit, freq: s.freq, blend: null, depthWrite: s.depthWrite || !s.blend, depthFunc: s.depthEqual ? gl.EQUAL : gl.LEQUAL,
        cut: { GT0: 1 / 255, LT128: -128 / 255, GE128: 128 / 255 }[s.alphaFunc] || 0, rgb: rgb, alpha: alpha, fog: s.fog,
        vector: s.tcGen && s.tcGen.type === 'vector' ? s.tcGen : null, blendNames: s.blend,
        mods: turb < 0 ? s.tcMods : s.tcMods.slice(0, turb), turb: turb < 0 ? null : s.tcMods[turb], after: turb < 0 ? null : s.tcMods.slice(turb + 1)
    };
    pass.textures = pass.light ? [] : s.maps.map(function(map) {
        return q3glshader.texture(map, { clamp: s.clamp, flat: !shader.mipmaps, light: /^maps\/[^\/]+\/lm_\d+/i.test(map) });
    });
    if (s.blend && gl[s.blend[0]] !== undefined && gl[s.blend[1]] !== undefined) { pass.blend = [gl[s.blend[0]], gl[s.blend[1]]]; }
    if (pass.light || (s.tcGen && /^lightmap$/.test(s.tcGen.type))) { defines.push('TCLIGHT'); }
    if (s.lit) { defines.push('LIGHT'); }
    if (pass.cut) { defines.push('CUT'); }
    if (pass.vector) { defines.push('VECTOR'); }
    if (s.tcGen && /^(environment|firerisenv)/.test(s.tcGen.type)) { defines.push('ENV'); }
    if (pass.turb) { defines.push('TURB'); }
    if (alpha.type === 'lightingspecular') { defines.push('SPECULAR'); }
    if (alpha.type === 'normalzfade') { defines.push('FADE'); }
    if (alpha.type === 'portal') { defines.push('PORTAL'); }
    pass.defines = defines;
    return pass;
};

// ── Programme ───────────────────────────────────────────────────────────────

q3glshader.program = function(defines) {
    var key = defines.slice().sort().join(), head = defines.map(function(d) { return '#define ' + d + '\n'; }).join('');
    return q3glshader.programs[key] || (q3glshader.programs[key] = q3glshader.compile(head + q3vertexSource, head + q3fragmentSource));
};

q3glshader.compile = function(vertexSource, fragmentSource) {
    var gl = q3glshader.gl, program = gl.createProgram();
    [[gl.VERTEX_SHADER, vertexSource], [gl.FRAGMENT_SHADER, fragmentSource]].forEach(function(part) {
        var shader = gl.createShader(part[0]);
        gl.shaderSource(shader, part[1]);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS) && !gl.isContextLost()) { console.error(gl.getShaderInfoLog(shader)); }
        gl.attachShader(program, shader);
        gl.deleteShader(shader);
    });
    // Feste Plätze: Die Punktdaten müssen je Bild nur einmal angemeldet werden
    q3glshader.ATTRIBS.forEach(function(name, i) { gl.bindAttribLocation(program, i, name); });
    gl.linkProgram(program);
    program.u = {};
    for (var i = 0, n = gl.getProgramParameter(program, gl.ACTIVE_UNIFORMS) || 0; i < n; ++i) {
        var name = gl.getActiveUniform(program, i).name;
        program.u[name] = gl.getUniformLocation(program, name);
    }
    return program;
};

// ── Zeitabhängige Werte ─────────────────────────────────────────────────────

q3glshader.wave = function(w, time) {
    var x = w.phase + time * w.freq, v;
    x -= Math.floor(x);
    switch (w.func) {
        case 'square': v = x < 0.5 ? 1 : -1; break;
        case 'triangle': v = x < 0.25 ? x * 4 : x < 0.75 ? 2 - x * 4 : x * 4 - 4; break;
        case 'sawtooth': v = x; break;
        case 'inversesawtooth': v = 1 - x; break;
        case 'noise': // Flackern: zufällige Werte, dazwischen weich
            var n = (time + w.phase) * w.freq, i = Math.floor(n), f = n - i, random = function(k) { var r = Math.sin(k * 127.1) * 43758.5453; return (r - Math.floor(r)) * 2 - 1; };
            v = random(i) + (random(i + 1) - random(i)) * f;
            break;
        default: v = Math.sin(x * 2 * Math.PI);
    }
    return w.base + w.amp * v;
};

// tcMod-Folge als eine Abbildung: s' = m[0]s + m[1]t + m[2], t' = m[3]s + m[4]t + m[5]
q3glshader.matrix = function(mods, time, m) {
    m[0] = m[4] = 1; m[1] = m[2] = m[3] = m[5] = 0;
    for (var i = 0; i < mods.length; ++i) {
        var mod = mods[i], v = mod.v, a = 1, b = 0, c = 0, d = 0, e = 1, f = 0, x;
        switch (mod.type) {
            case 'scale': a = v[0]; e = v[1]; break;
            case 'scroll': c = v[0] * time; f = v[1] * time; c -= Math.floor(c); f -= Math.floor(f); break;
            case 'stretch': a = e = 1 / (q3glshader.wave(mod.wave, time) || 1); c = f = 0.5 - 0.5 * a; break;
            case 'transform': a = v[0]; d = v[1]; b = v[2]; e = v[3]; c = v[4]; f = v[5]; break;
            case 'swap': a = e = 0; b = d = 1; break;
            case 'rotate':
                x = -v[0] * time * Math.PI / 180;
                a = e = Math.cos(x); d = Math.sin(x); b = -d;
                c = 0.5 - 0.5 * a - 0.5 * b; f = 0.5 - 0.5 * d - 0.5 * e;
                break;
            default: continue;
        }
        var m0 = m[0], m1 = m[1], m2 = m[2], m3 = m[3], m4 = m[4], m5 = m[5];
        m[0] = a * m0 + b * m3; m[1] = a * m1 + b * m4; m[2] = a * m2 + b * m5 + c;
        m[3] = d * m0 + e * m3; m[4] = d * m1 + e * m4; m[5] = d * m2 + e * m5 + f;
    }
    return m;
};

// Farbe einer Stufe: out[0..2] feste Farbe, out[3] Anteil der Punktfarbe
q3glshader.color = function(gen, time, out) {
    var v = 1, part = 0;
    switch (gen.type) {
        case 'litvertex': // Licht aus den Punkten mal der Farbe der Stufe
            q3glshader.color(gen.by || { type: 'identity' }, time, out);
            out[3] = out[0]; // Farbton der Stufe geht hier verloren, kommt in Maps nicht vor
            out[0] = out[1] = out[2] = 0;
            return out;
        case 'vertex': case 'exactvertex': case 'lightingdiffuse': v = 0; part = 1; break;
        case 'oneminusvertex': part = -1; break;
        case 'wave': v = Math.max(0, Math.min(1, q3glshader.wave(gen.wave, time))); break;
        case 'const': out[0] = gen.color[0]; out[1] = gen.color[1]; out[2] = gen.color[2]; out[3] = 0; return out;
    }
    out[0] = out[1] = out[2] = v; out[3] = part;
    return out;
};

q3glshader.opacity = function(gen, time, out) {
    out[0] = 1; out[1] = 0;
    switch (gen.type) {
        case 'vertex': out[0] = 0; out[1] = 1; break;
        case 'oneminusvertex': out[1] = -1; break;
        case 'wave': out[0] = Math.max(0, Math.min(1, q3glshader.wave(gen.wave, time))); break;
        case 'const': out[0] = gen.value; break;
        case 'portal': out[0] = 1 / gen.range; break;
    }
    return out;
};
