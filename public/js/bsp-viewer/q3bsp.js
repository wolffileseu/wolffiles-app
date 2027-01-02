/*
 * q3bsp.js - Zeigt eine Map (.bsp) von Quake 3, RtCW oder ET mit WebGL
 * Zeichnen für Wolffiles.eu neu geschrieben, Aufbau und Kollision stammen von Brandon Jones.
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

q3bsp_base_folder = (typeof window !== 'undefined' && window.q3bspBaseFolder) ? window.q3bspBaseFolder : '/et-assets';

var q3GAMMA = 1.3;              // r_gamma, Grundeinstellung des Spiels
var q3BACKGROUND = [0.05, 0.063, 0.115];
var q3SKY_SIZE = 200;           // halbe Kante des Himmelswürfels, liegt immer vor der Sichtgrenze

q3bsp = function(gl) {
    var map = this;
    this.gl = gl;
    q3glshader.init(gl);

    this.onbsp = this.onentitiesloaded = this.onerror = null;
    this.entities = null;
    this.showLoadStatus();

    this.worker = new Worker('/js/bsp-viewer/q3bsp_worker.js?v=' + Date.now());
    this.worker.onmessage = function(msg) {
        try {
            map.onMessage(msg);
        } catch (e) {
            console.error(e);
            map.fail('load'); // sonst bliebe der Ladebalken für immer stehen
        }
    };
    // Skript nicht geladen oder Speicher voll
    this.worker.onerror = function() { map.fail('load'); };

    this.surfaces = null;
    this.draws = [];        // Flächen in der Reihenfolge des Spiels
    this.fogs = null;
    this.haze = null;       // Nebel nach Entfernung (fogvars)
    this.sky = null;
    this.atlas = null;
    this.coronas = [];
    this.bspTree = null;
    this.farClip = 4096;    // so weit reicht die Map
    this.wireframe = false;
    this.startTime = performance.now();
    this.matrix = new Float32Array(6);
    this.rgba = new Float32Array(4);
    this.planes = new Float32Array(24);
};

q3bsp.prototype.fail = function(reason) {
    if (this.onerror) { this.onerror(reason); }
};

// Worker beenden und nichts mehr nachladen
q3bsp.prototype.destroy = function() {
    this.worker.onmessage = this.worker.onerror = null;
    this.worker.terminate();
    q3glshader.queue = [];
    if (q3glshader.gl === this.gl) { q3glshader.gl = null; }
};

q3bsp.prototype.onMessage = function(msg) {
    var d = msg.data;
    switch (d.type) {
        case 'entities':
            this.entities = d.entities; // braucht auch das Laufen: Türen, Kisten, Aufzüge
            this.readCoronas(d.entities.corona || []);
            if (this.onentitiesloaded) { this.onentitiesloaded(d.entities); }
            break;
        case 'lightmap': this.buildAtlas(d.size, d.pixels); break;
        case 'geometry':
            this.buildBuffers(d.vertices, d.indices);
            this.surfaces = d.surfaces;
            this.measure(); // gleich, denn die Shader kommen manchmal erst nach dem Start
            break;
        case 'models': this.addModels(d); break;
        case 'fogs':
            this.fogs = d.fogs;
            this.mapName = d.mapName;
            this.bindShaders();
            break;
        case 'bsp':
            this.bspTree = new q3bsptree(d.bsp);
            if (this.onbsp) { this.onbsp(this.bspTree); }
            this.clearLoadStatus();
            break;
        case 'visibility':
            for (var i = 0; i < this.surfaces.length; ++i) { this.surfaces[i].visible = d.visible[i] === 1; }
            break;
        case 'status': this.onLoadStatus('', d.step, d.part, d.bytes); break;
        case 'error': this.fail(d.reason); break;
    }
};

q3bsp.prototype.showLoadStatus = function() {
    var loading = document.getElementById('bsp-loading');
    if (loading) { loading.style.display = 'flex'; }
};

q3bsp.prototype.onLoadStatus = function() {};

q3bsp.prototype.clearLoadStatus = function() {
    var loading = document.getElementById('bsp-loading');
    if (loading) { loading.style.display = 'none'; }
};

q3bsp.prototype.load = function(url) {
    this.worker.postMessage({ type: 'load', url: url, models: window.bspCustomTextureBase || '' });
};

q3bsp.prototype.loadShaders = function(sources) {
    var map = this;
    sources = sources.map(function(source) { // ganze Adressen bleiben, der Rest liegt im Spielordner
        return /^(\/|https?:\/\/)/i.test(source) ? source : q3bsp_base_folder + '/' + source;
    });
    q3shader.loadList(sources, function() {
        map.shadersReady = true;
        map.bindShaders();
    });
};

q3bsp.prototype.updateVisibility = function(pos) {
    if (this.lastPos && this.lastPos[0] === pos[0] && this.lastPos[1] === pos[1] && this.lastPos[2] === pos[2]) { return; }
    this.lastPos = [pos[0], pos[1], pos[2]];
    this.worker.postMessage({ type: 'visibility', pos: this.lastPos });
};

// ── Daten auf die Grafikkarte ───────────────────────────────────────────────

q3bsp.prototype.buffer = function(target, bytes) {
    var gl = this.gl, buffer = gl.createBuffer();
    gl.bindBuffer(target, buffer);
    gl.bufferData(target, bytes, gl.STATIC_DRAW);
    return buffer;
};

q3bsp.prototype.buildBuffers = function(vertices, indices) {
    var gl = this.gl;
    this.vertices = vertices;       // nur bis bindShaders, für Flächen, die sich zur Kamera drehen
    this.triIndices = indices;      // für Wireframe (Linien werden erst bei Bedarf gebaut)
    this.vertexBuffer = this.buffer(gl.ARRAY_BUFFER, vertices);
    this.indexBuffer = this.buffer(gl.ELEMENT_ARRAY_BUFFER, indices);
};

q3bsp.prototype.buildAtlas = function(size, pixels) {
    var gl = this.gl;
    this.atlas = { tex: gl.createTexture() };
    gl.bindTexture(gl.TEXTURE_2D, this.atlas.tex);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, size, size, 0, gl.RGBA, gl.UNSIGNED_BYTE, pixels);
    // Keine kleineren Stufen: Darin liefen benachbarte Lichtkarten ineinander
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
};

// Kanten statt Flächen: jedes Dreieck wird zu 3 Linien, Anfang und Anzahl verdoppeln sich
q3bsp.prototype.setWireframe = function(on) {
    if (on && !this.lineIndexBuffer && this.triIndices) {
        var t = this.triIndices, l = new Uint32Array(t.length * 2);
        for (var i = 0, j = 0; i + 2 < t.length; i += 3) {
            l[j++] = t[i]; l[j++] = t[i + 1];
            l[j++] = t[i + 1]; l[j++] = t[i + 2];
            l[j++] = t[i + 2]; l[j++] = t[i];
        }
        this.lineIndexBuffer = this.buffer(this.gl.ELEMENT_ARRAY_BUFFER, l);
    }
    this.wireframe = !!on && !!this.lineIndexBuffer;
    return this.wireframe;
};

// Wie groß ist die Map? So weit muss man sehen können
q3bsp.prototype.measure = function() {
    var min = [1e9, 1e9, 1e9], max = [-1e9, -1e9, -1e9];
    this.surfaces.forEach(function(s) {
        for (var i = 0; i < 3; ++i) { min[i] = Math.min(min[i], s.min[i]); max[i] = Math.max(max[i], s.max[i]); }
    });
    if (max[0] >= min[0]) { this.farClip = Math.hypot(max[0] - min[0], max[1] - min[1], max[2] - min[2]) || 4096; }
};

// ── Shader den Flächen zuordnen ─────────────────────────────────────────────

q3bsp.prototype.bindShaders = function() {
    if (!this.fogs || !this.shadersReady) { return; } // kommt noch einmal, wenn der Rest da ist
    var map = this, materials = {};

    this.fogs.forEach(function(fog, i) {
        var shader = q3shader.get(fog.shaderName), parms = shader && shader.fogParms;
        fog.id = i;
        fog.color = parms && parms.color;
        fog.depth = parms && parms.depth;
        if (fog.global && parms) { map.globalFog = fog; }
    });

    this.surfaces.forEach(function(s) {
        var shader = q3shader.get(s.shaderName);
        if (shader && shader.fogVars) { map.haze = shader.fogVars; }
        if (shader && shader.sky) {
            if (!map.sky) { map.buildSky(shader); }
            return;
        }
        if (shader && !shader.stages.length && !shader.implicit && shader.fogParms) { return; }
        var get = function(lit) {
            var key = s.shaderName + (lit ? '|1' : '|0');
            return materials[key] || (materials[key] = q3glshader.material(shader, q3shader.key(s.shaderName), lit));
        };
        s.fogInfo = map.fogs[s.fog] && map.fogs[s.fog].color ? map.fogs[s.fog] : null;
        s.light = s.lightmap === -2 ? map.atlas : null;
        map.dress(s, get(!!s.light));
        // Licht aus einer Datei: bis sie da ist (oder wenn sie fehlt), gilt das Licht der Punkte
        if (s.lightmap >= 0 && map.mapName) {
            var file = q3glshader.texture('maps/' + map.mapName + '/lm_' + ('000' + s.lightmap).slice(-4), { light: true });
            file.users = file.users || [];
            file.users.push(function() { s.light = file; map.dress(s, get(true)); map.order(); });
            file.done = function() { if (!file.missing) { file.users.forEach(function(use) { use(); }); } };
        }
        map.draws.push(s);
    });
    if (this.models) { this.bindModels(); }

    if (this.globalFog) { this.farClip = Math.min(this.farClip, this.globalFog.depth); }
    if (this.haze && this.haze.density > 1) { this.farClip = Math.min(this.farClip, this.haze.density); }
    this.vertices = null;
    this.order();
};

// Modelle kommen später und aus eigenen Speichern; ihr Licht steckt schon in den Punkten
q3bsp.prototype.addModels = function(d) {
    var gl = this.gl;
    this.models = d.surfaces;
    this.modelBuffers = { vertices: this.buffer(gl.ARRAY_BUFFER, d.vertices), indices: this.buffer(gl.ELEMENT_ARRAY_BUFFER, d.indices) };
    if (this.draws.length) { this.bindModels(); this.order(); }
};

q3bsp.prototype.bindModels = function() {
    var map = this, materials = {};
    this.models.forEach(function(s) {
        var name = s.shaderName, shader = q3shader.get(name);
        s.own = { vertices: map.modelBuffers.vertices, indices: map.modelBuffers.indices, offset: s.indexOffset };
        s.fogInfo = map.globalFog || null;
        map.dress(s, materials[name] = materials[name] || q3glshader.material(shader, q3shader.key(name), false));
        map.draws.push(s);
    });
    this.models = null;
};

q3bsp.prototype.order = function() {
    this.draws.sort(function(a, b) { return a.material.sort - b.material.sort || a.order - b.order || a.lightmap - b.lightmap; });
};

// Nebel im selben Durchgang, wo es geht; Flächen aus mehreren Durchgängen bekommen am Ende einen eigenen
q3bsp.prototype.dress = function(s, material) {
    var fogged = s.fogInfo && !material.noFog, solid = material.sort <= 3, map = this;
    s.material = material;
    s.fogPass = fogged && solid && material.passes.length > 1;
    var shared = this.shapeDefines(material);
    s.programs = material.passes.map(function(pass) {
        var defines = pass.defines.concat(shared), names = pass.blendNames && pass.blendNames.join();
        if (map.haze && pass.fog && !material.noFog) { defines.push('HAZE'); }
        if (fogged && !s.fogPass) {
            var kind = !names ? 'FOGMIX' : { 'ONE,ONE': 'FOGRGB', 'ZERO,ONE_MINUS_SRC_COLOR': 'FOGRGB', 'ONE,ONE_MINUS_SRC_COLOR': 'FOGRGB', 'SRC_ALPHA,ONE_MINUS_SRC_ALPHA': 'FOGALPHA', 'SRC_ALPHA,ONE': 'FOGALPHA' }[names];
            if (kind) { defines.push('FOG', kind); }
            if (names === 'ONE,ONE_MINUS_SRC_ALPHA') { defines.push('FOG', 'FOGRGB', 'FOGALPHA'); }
        }
        return q3glshader.program(defines);
    });
    if (s.fogPass) { s.fogProgram = q3glshader.program(['FOG', 'FOGPASS'].concat(shared)); }
    if (material.sprite && !s.own) { this.buildSprites(s, material.sprite); }
};

q3bsp.prototype.shapeDefines = function(material) {
    if (material.sprite) { return [material.sprite === 'autosprite' ? 'SPRITE' : 'SPRITE2']; }
    return material.deforms.length ? ['DEFORM'] : [];
};

// autosprite: Vierecke, die zur Kamera schauen. Mitte und Abstand je Ecke ausrechnen und eigens ablegen.
q3bsp.prototype.buildSprites = function(s, type) {
    if (!this.vertices) { return; }
    var first = this.triIndices.subarray(s.indexOffset / 4, s.indexOffset / 4 + s.elementCount), low = Infinity, high = 0, i, k;
    first.forEach(function(n) { low = Math.min(low, n); high = Math.max(high, n); });
    var bytes = this.vertices.slice(low * 40, (high + 1) * 40), f = new Float32Array(bytes), n16 = new Int16Array(bytes);
    for (var q = 0; q + 3 < high - low + 1; q += 4) {
        var p = [], mid = [0, 0, 0];
        for (i = 0; i < 4; ++i) {
            p.push([f[(q + i) * 10], f[(q + i) * 10 + 1], f[(q + i) * 10 + 2]]);
            for (k = 0; k < 3; ++k) { mid[k] += p[i][k] / 4; }
        }
        // kürzeste und die dazu senkrechte längere Kante
        var edges = [[0, 1], [1, 2], [2, 3], [3, 0], [0, 2], [1, 3]].map(function(e) {
            var v = [p[e[1]][0] - p[e[0]][0], p[e[1]][1] - p[e[0]][1], p[e[1]][2] - p[e[0]][2]];
            return { v: v, length: Math.hypot(v[0], v[1], v[2]) };
        }).sort(function(a, b) { return a.length - b.length; });
        var radius = edges[5].length / 2 * Math.SQRT1_2, axis = edges[2].v.map(function(x) { return x / (edges[2].length || 1); });
        var nx = n16[q * 20 + 16] / 32767, ny = n16[q * 20 + 17] / 32767, nz = n16[q * 20 + 18] / 32767;
        var side = [axis[1] * nz - axis[2] * ny, axis[2] * nx - axis[0] * nz, axis[0] * ny - axis[1] * nx];
        for (i = 0; i < 4; ++i) {
            var o = (q + i) * 10, d = [p[i][0] - mid[0], p[i][1] - mid[1], p[i][2] - mid[2]];
            var across = d[0] * side[0] + d[1] * side[1] + d[2] * side[2], along = d[0] * axis[0] + d[1] * axis[1] + d[2] * axis[2];
            for (k = 0; k < 3; ++k) { f[o + k] = mid[k]; }
            if (type === 'autosprite') { // Ecke wie im Spiel nach dem Bild ausrichten
                f[o + 5] = (f[o + 3] < 0.5 ? -1 : 1) * radius;
                f[o + 6] = (f[o + 4] < 0.5 ? 1 : -1) * radius;
            } else {
                f[o + 5] = across; f[o + 6] = along;
                for (k = 0; k < 3; ++k) { n16[o * 2 + 16 + k] = axis[k] * 32767; }
            }
        }
    }
    var gl = this.gl, indices = new Uint32Array(s.elementCount);
    for (i = 0; i < s.elementCount; ++i) { indices[i] = first[i] - low; }
    s.own = { vertices: this.buffer(gl.ARRAY_BUFFER, bytes), indices: this.buffer(gl.ELEMENT_ARRAY_BUFFER, indices), offset: 0 };
};

// ── Himmel ──────────────────────────────────────────────────────────────────

q3bsp.prototype.buildSky = function(shader) {
    var gl = this.gl, E = q3SKY_SIZE, verts = [], self = this;
    var sky = this.sky = { box: [], clouds: null, sun: null };
    function put(x, y, z, s, t) { verts.push([x, y, z, s, t]); }
    function quad(a, b, c, d) { [a, b, c, a, c, d].forEach(function(p) { put(p[0], p[1], p[2], p[3], p[4]); }); }

    // Seiten so gedreht wie im Spiel: rt = +X, lf = -X, bk = +Y, ft = -Y
    quad([E, E, E, 0, 0], [E, -E, E, 1, 0], [E, -E, -E, 1, 1], [E, E, -E, 0, 1]);
    quad([-E, -E, E, 0, 0], [-E, E, E, 1, 0], [-E, E, -E, 1, 1], [-E, -E, -E, 0, 1]);
    quad([-E, E, E, 0, 0], [E, E, E, 1, 0], [E, E, -E, 1, 1], [-E, E, -E, 0, 1]);
    quad([E, -E, E, 0, 0], [-E, -E, E, 1, 0], [-E, -E, -E, 1, 1], [E, -E, -E, 0, 1]);
    quad([-E, E, E, 0, 0], [-E, -E, E, 1, 0], [E, -E, E, 1, 1], [E, E, E, 0, 1]);
    quad([E, E, -E, 0, 0], [E, -E, -E, 1, 0], [-E, -E, -E, 1, 1], [-E, E, -E, 0, 1]);
    if (shader.outerBox) {
        sky.box = ['rt', 'lf', 'bk', 'ft', 'up', 'dn'].map(function(side) {
            return q3glshader.texture(shader.outerBox + '_' + side, { clamp: true });
        });
    }

    // Wolken: Kugel mit dem Radius der Welt (4096) plus Wolkenhöhe, gesehen durch ein Gitter aus 8 x 8 Feldern je Seite
    sky.cloudStart = verts.length;
    var R = 4096, H = shader.cloudHeight || 512;
    function cloud(x, y, z) {
        var vv = x * x + y * y + z * z, k = (-z * R + Math.sqrt(z * z * R * R + vv * (2 * R * H + H * H))) / vv;
        var p = [x * k, y * k, z * k + R], length = Math.hypot(p[0], p[1], p[2]);
        return [x, y, z, Math.acos(p[0] / length), Math.acos(p[1] / length)];
    }
    var faces = [[1, 0], [-1, 0], [0, 1], [0, -1], null];
    faces.forEach(function(n) {
        function at(u, v) { return n ? cloud(n[0] * E - n[1] * u, n[1] * E + n[0] * u, v) : cloud(u, v, E); }
        for (var i = 0; i < 8; ++i) {
            for (var j = 0; j < 8; ++j) {
                var u = (i / 4 - 1) * E, v = (j / 4 - 1) * E, d = E / 4;
                quad(at(u, v), at(u + d, v), at(u + d, v + d), at(u, v + d));
            }
        }
    });
    sky.cloudCount = verts.length - sky.cloudStart;
    if (shader.stages.length) { sky.clouds = q3glshader.material(shader, shader.name, false); }

    // Sonne oder Mond: Viereck in Richtung der letzten q3map_sun-Zeile
    var sun = shader.sunShader && shader.sunDir;
    sky.sunStart = verts.length;
    if (sun) {
        var small = [0, 1, 2].sort(function(a, b) { return Math.abs(sun[a]) - Math.abs(sun[b]); })[0], left = [0, 0, 0];
        left[small] = 1;
        left = left.map(function(x, i) { return x - sun[i] * sun[small]; });
        var l = Math.hypot(left[0], left[1], left[2]);
        left = left.map(function(x) { return x / l; });
        var up = [sun[1] * left[2] - sun[2] * left[1], sun[2] * left[0] - sun[0] * left[2], sun[0] * left[1] - sun[1] * left[0]];
        var corner = function(a, b, s, t) { return [0, 1, 2].map(function(i) { return E * (sun[i] + 0.2 * (a * left[i] + b * up[i])); }).concat(s, t); };
        quad(corner(1, 1, 0, 0), corner(-1, 1, 1, 0), corner(-1, -1, 1, 1), corner(1, -1, 0, 1));
        sky.sun = q3glshader.material(q3shader.get(shader.sunShader), q3shader.key(shader.sunShader), false);
    }

    var bytes = new ArrayBuffer(verts.length * 40), f = new Float32Array(bytes), b = new Uint8Array(bytes);
    verts.forEach(function(v, i) {
        f.set(v, i * 10);
        b.fill(255, i * 40 + 28, i * 40 + 32);
    });
    sky.buffer = this.buffer(gl.ARRAY_BUFFER, bytes);
    sky.plain = q3glshader.program([]);
    [sky.clouds, sky.sun].forEach(function(m) {
        if (m) { m.programs = m.passes.map(function(pass) { return q3glshader.program(pass.defines); }); }
    });
    self.skyMat = mat4.create();
};

q3bsp.prototype.drawSky = function(view, proj, time) {
    var gl = this.gl, sky = this.sky, m = this.skyMat, self = this;
    mat4.copy(m, view);
    m[12] = m[13] = m[14] = 0; // der Himmel bleibt immer gleich weit weg
    gl.disable(gl.DEPTH_TEST);
    gl.depthMask(false);
    gl.disable(gl.CULL_FACE);
    this.bindAttributes(sky.buffer);

    if (sky.box.length) {
        this.usePlain(sky.plain, m, proj);
        this.blend(null);
        sky.box.forEach(function(side, i) {
            if (side.missing || side.tex === q3glshader.grey) { return; }
            gl.bindTexture(gl.TEXTURE_2D, side.tex);
            gl.drawArrays(gl.TRIANGLES, i * 6, 6);
        });
    }
    [[sky.clouds, sky.cloudStart, sky.cloudCount], [sky.sun, sky.sunStart, 6]].forEach(function(part) {
        if (!part[0]) { return; }
        part[0].passes.forEach(function(pass, i) {
            self.usePass(part[0].programs[i], pass, null, time, m, proj, [0, 0, 0]);
            gl.drawArrays(gl.TRIANGLES, part[1], part[2]);
        });
    });
    gl.enable(gl.DEPTH_TEST);
    this.frame++; // eigene Kameradaten, danach für die Welt neu setzen
};

// ── Lichtscheine (corona) ───────────────────────────────────────────────────

q3bsp.prototype.readCoronas = function(entities) {
    this.coronas = entities.filter(function(e) { return e.origin && !(parseInt(e.spawnflags, 10) & 1); }).map(function(e) {
        var color = (e._color || e.color || '').trim().split(/\s+/).map(Number);
        if (color.length < 3 || !(color[0] > 0 || color[1] > 0 || color[2] > 0)) { color = [1, 1, 1]; }
        return { origin: e.origin, color: color, scale: parseFloat(e.scale) || 1, seen: false, glow: 0 };
    });
};

var q3coronaVertex = 'precision highp float; attribute vec3 aPos; uniform vec4 uBox; varying vec2 vTex;' +
    'void main() { vTex = aPos.xy * 0.5 + 0.5; gl_Position = vec4(uBox.xy + aPos.xy * uBox.zw, 0.0, 1.0); }';
var q3coronaFragment = 'precision mediump float; uniform sampler2D uTex; uniform vec4 uColor; varying vec2 vTex;' +
    'void main() { gl_FragColor = texture2D(uTex, vTex) * uColor; }';

q3bsp.prototype.drawCoronas = function(dt) {
    if (!this.coronas.length || !this.bspTree || this.wireframe) { return; }
    var gl = this.gl, eye = this.eye, mvp = this.mvp, w = this.width, h = this.height, tests = 0, n = this.coronas.length, ready = false;
    if (!this.corona) {
        this.corona = {
            program: q3glshader.compile(q3coronaVertex, q3coronaFragment), next: 0, image: q3glshader.texture('gfx/misc/flare5', { clamp: true }),
            quad: this.buffer(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 0, 1, -1, 0, -1, 1, 0, 1, 1, 0]))
        };
    }
    var state = this.corona, from = state.next;
    if (state.image.missing || state.image.tex === q3glshader.grey) { return; }
    for (var i = 0; i < n; ++i) {
        var index = (from + i) % n, c = this.coronas[index], o = c.origin;
        var d = Math.hypot(o[0] - eye[0], o[1] - eye[1], o[2] - eye[2]);
        var cw = mvp[3] * o[0] + mvp[7] * o[1] + mvp[11] * o[2] + mvp[15];
        if (d > 1536 || cw < 1) { c.seen = false; c.glow = 0; continue; } // cg_coronafardist 1536
        if (tests < 8) { // Sicht prüfen kostet Zeit: reihum wenige je Bild
            tests++;
            state.next = index + 1;
            c.seen = this.bspTree.trace([eye[0], eye[1], eye[2]], [o[0], o[1], o[2]], 0).fraction >= 1;
        }
        c.glow = Math.max(0, Math.min(1, c.glow + (c.seen ? 5 : -5) * dt)); // r_flareFade 5
        if (!c.glow) { continue; }
        if (!ready) {
            ready = true;
            gl.useProgram(state.program);
            gl.uniform1i(state.program.u.uTex, 0);
            gl.bindTexture(gl.TEXTURE_2D, state.image.tex);
            gl.bindBuffer(gl.ARRAY_BUFFER, state.quad);
            for (var a = 1; a < 5; ++a) { gl.disableVertexAttribArray(a); }
            gl.vertexAttribPointer(0, 3, gl.FLOAT, false, 12, 0);
            gl.disable(gl.DEPTH_TEST);
            gl.disable(gl.CULL_FACE);
            this.blend([gl.SRC_ALPHA, gl.ONE]);
        }
        var size = w * (c.scale / 16 + 8 / cw); // r_flareSize 40 auf 640 Punkte Breite, nah größer
        gl.uniform4f(state.program.u.uBox, (mvp[0] * o[0] + mvp[4] * o[1] + mvp[8] * o[2] + mvp[12]) / cw,
            (mvp[1] * o[0] + mvp[5] * o[1] + mvp[9] * o[2] + mvp[13]) / cw, 2 * size / w, 2 * size / h);
        gl.uniform4f(state.program.u.uColor, c.color[0], c.color[1], c.color[2], c.glow);
        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    }
    if (ready) { gl.enable(gl.DEPTH_TEST); }
};

// ── Zeichnen ────────────────────────────────────────────────────────────────

q3bsp.prototype.bindAttributes = function(buffer) {
    var gl = this.gl;
    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    [[3, gl.FLOAT, false, 0], [2, gl.FLOAT, false, 12], [2, gl.FLOAT, false, 20], [4, gl.UNSIGNED_BYTE, true, 28], [3, gl.SHORT, true, 32]].forEach(function(a, i) {
        gl.enableVertexAttribArray(i);
        gl.vertexAttribPointer(i, a[0], a[1], a[2], 40, a[3]);
    });
};

q3bsp.prototype.blend = function(pair) {
    var gl = this.gl;
    if (!pair) { gl.disable(gl.BLEND); return; }
    gl.enable(gl.BLEND);
    gl.blendFunc(pair[0], pair[1]);
};

// Programm wählen und, einmal je Bild, die Kamera setzen
q3bsp.prototype.use = function(program, view, proj, eye) {
    var gl = this.gl, u = program.u;
    if (this.current !== program) { gl.useProgram(program); this.current = program; }
    if (program.frame === this.frame) { return; }
    program.frame = this.frame;
    program.fog = null;
    gl.uniformMatrix4fv(u.uView, false, view);
    gl.uniformMatrix4fv(u.uProj, false, proj);
    if (u.uTex) { gl.uniform1i(u.uTex, 0); }
    if (u.uLight) { gl.uniform1i(u.uLight, 1); }
    if (u.uEye) { gl.uniform3f(u.uEye, eye[0], eye[1], eye[2]); }
    if (u.uHaze) { var h = this.haze; gl.uniform4f(u.uHaze, h.color[0], h.color[1], h.color[2], h.density > 1 ? -h.density : h.density); }
};

q3bsp.prototype.usePlain = function(program, view, proj) {
    var gl = this.gl;
    this.use(program, view, proj, [0, 0, 0]);
    gl.uniform3f(program.u.uS, 1, 0, 0);
    gl.uniform3f(program.u.uT, 0, 1, 0);
    gl.uniform4f(program.u.uRgb, 1, 1, 1, 0);
    gl.uniform2f(program.u.uAlpha, 1, 0);
};

q3bsp.prototype.usePass = function(program, pass, surface, time, view, proj, eye) {
    var gl = this.gl, u = program.u, m, c = this.rgba, t = pass.textures;
    this.use(program, view, proj, eye);
    gl.bindTexture(gl.TEXTURE_2D, pass.light ? surface.light.tex : t[t.length > 1 ? Math.floor(time * pass.freq) % t.length : 0].tex);
    if (u.uLight) {
        gl.activeTexture(gl.TEXTURE1);
        gl.bindTexture(gl.TEXTURE_2D, surface.light.tex);
        gl.activeTexture(gl.TEXTURE0);
    }
    if (u.uCut) { gl.uniform1f(u.uCut, pass.cut); }
    if (pass.vector) {
        gl.uniform3fv(u.uVecS, pass.vector.s);
        gl.uniform3fv(u.uVecT, pass.vector.t);
    }
    m = q3glshader.matrix(pass.mods, time, this.matrix);
    gl.uniform3f(u.uS, m[0], m[1], m[2]);
    gl.uniform3f(u.uT, m[3], m[4], m[5]);
    if (pass.turb) {
        m = q3glshader.matrix(pass.after, time, this.matrix);
        gl.uniform3f(u.uS2, m[0], m[1], m[2]);
        gl.uniform3f(u.uT2, m[3], m[4], m[5]);
        gl.uniform2f(u.uTurb, pass.turb.amp, (pass.turb.phase + time * pass.turb.freq) % 1);
    }
    q3glshader.color(pass.rgb, time, c);
    gl.uniform4f(u.uRgb, c[0], c[1], c[2], c[3]);
    q3glshader.opacity(pass.alpha, time, c);
    if (u.uAlpha) { gl.uniform2f(u.uAlpha, c[0], c[1]); }
    if (u.uFade) { gl.uniform3f(u.uFade, pass.alpha.value, pass.alpha.from, pass.alpha.to); }
    this.blend(pass.blend);
};

q3bsp.prototype.useDeforms = function(u, deforms, time) {
    var gl = this.gl, move = [0, 0, 0], wave = [0, 0, 0, 0], func = 0, base = 0, bulge = [0, 0, 0];
    deforms.forEach(function(d) {
        if (d.type === 'move') {
            var k = q3glshader.wave(d.wave, time);
            for (var i = 0; i < 3; ++i) { move[i] += d.vector[i] * k; }
        } else if (d.type === 'wave') {
            func = q3glshader.WAVES[d.wave.func] || 0;
            base = d.wave.base;
            wave = [d.wave.amp, (d.wave.phase + time * Math.abs(d.wave.freq)) % 1, d.wave.freq ? d.spread : 0, 0];
        } else {
            bulge = [d.width, d.height, (time * d.speed) % (2 * Math.PI)];
        }
    });
    gl.uniform3fv(u.uMove, move);
    gl.uniform4fv(u.uWave, wave);
    gl.uniform1f(u.uWaveFunc, func);
    gl.uniform1f(u.uBase, base);
    gl.uniform3fv(u.uBulge, bulge);
};

q3bsp.prototype.useFog = function(program, fog) {
    if (program.fog === fog) { return; }
    program.fog = fog;
    var gl = this.gl, u = program.u, k = 1 / fog.depth, p = fog.plane, eye = this.eye, c = fog.color;
    if (u.uFogColor) { gl.uniform3f(u.uFogColor, c[0], c[1], c[2]); }
    if (!p) {
        gl.uniform4f(u.uFogPlane, 0, 0, 0, 1);
        gl.uniform2f(u.uFogScale, k, 0);
        return;
    }
    // Tiefe unter der Oberfläche des Nebels; steht man selbst darin, zählt die eigene Tiefe mit
    var own = (p[3] - p[0] * eye[0] - p[1] * eye[1] - p[2] * eye[2]) * k;
    gl.uniform4f(u.uFogPlane, -p[0] * k, -p[1] * k, -p[2] * k, p[3] * k);
    gl.uniform2f(u.uFogScale, k, Math.max(0, own));
};

// Sechs Ebenen des Sichtfelds, damit unsichtbare Gruppen keinen Aufruf kosten
q3bsp.prototype.setFrustum = function() {
    var m = this.mvp, p = this.planes;
    for (var i = 0; i < 6; ++i) {
        var row = i >> 1, sign = i & 1 ? -1 : 1;
        for (var k = 0; k < 4; ++k) { p[i * 4 + k] = m[k * 4 + 3] + sign * m[k * 4 + row]; }
    }
};

q3bsp.prototype.inView = function(s) {
    var p = this.planes, pad = s.material.deforms.length ? 64 : 0;
    for (var i = 0; i < 24; i += 4) {
        var d = p[i + 3];
        for (var k = 0; k < 3; ++k) { d += p[i + k] * (p[i + k] > 0 ? s.max[k] + pad : s.min[k] - pad); }
        if (d < 0) { return false; }
    }
    return true;
};

q3bsp.prototype.draw = function(view, proj) {
    if (!this.surfaces || !this.triIndices) { return; }
    var gl = this.gl, now = performance.now(), time = (now - this.startTime) / 1000, dt = Math.min(0.1, (now - (this.lastDraw || now)) / 1000);
    this.lastDraw = now;
    this.width = gl.drawingBufferWidth;
    this.height = gl.drawingBufferHeight;
    this.frame = (this.frame || 0) + 1;
    this.current = null;
    this.mvp = mat4.multiply(this.mvp || mat4.create(), proj, view);
    this.eye = this.eye || [0, 0, 0];
    for (var k = 0; k < 3; ++k) { this.eye[k] = -(view[k * 4] * view[12] + view[k * 4 + 1] * view[13] + view[k * 4 + 2] * view[14]); }
    this.setFrustum();
    this.updateVisibility(this.eye); // vom Auge aus, nicht von den Füßen: Die stecken oft in einem anderen Raum

    var screen = this.beginPicture(), back = this.globalFog ? this.globalFog.color : this.haze ? this.haze.color : q3BACKGROUND;
    gl.viewport(0, 0, this.width, this.height);
    gl.clearColor(back[0], back[1], back[2], 1);
    gl.depthMask(true);
    gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    gl.activeTexture(gl.TEXTURE0);

    // Dichter Nebel (fogvars über 1) verdeckt den Himmel ganz
    if (this.sky && !(this.haze && this.haze.density > 1)) { this.drawSky(view, proj, time); }
    this.bindAttributes(this.vertexBuffer);
    this.drawWorld(view, proj, time);
    this.drawCoronas(dt);
    if (screen) { this.endPicture(); }
};

q3bsp.prototype.drawWorld = function(view, proj, time) {
    var gl = this.gl, lines = this.wireframe, mode = lines ? gl.LINES : gl.TRIANGLES, factor = lines ? 2 : 1;
    var cull = null, offset = false, bound = this.vertexBuffer, indexBuffer = lines ? this.lineIndexBuffer : this.indexBuffer;
    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, indexBuffer);
    for (var i = 0; i < this.draws.length; ++i) {
        var s = this.draws[i], m = s.material;
        if (!s.elementCount || !(s.visible || s.moving) || (lines && s.own) || !this.inView(s)) { continue; }
        var vertices = s.own ? s.own.vertices : this.vertexBuffer;
        if (vertices !== bound) {
            bound = vertices;
            this.bindAttributes(vertices);
            gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, s.own ? s.own.indices : indexBuffer);
        }
        if (m.cull !== cull) {
            cull = m.cull;
            if (cull === 'none') { gl.disable(gl.CULL_FACE); }
            else { gl.enable(gl.CULL_FACE); gl.cullFace(cull === 'back' ? gl.BACK : gl.FRONT); } // Vorderseiten laufen hier im Uhrzeigersinn
        }
        if (m.offset !== offset) {
            offset = m.offset;
            if (offset) { gl.enable(gl.POLYGON_OFFSET_FILL); gl.polygonOffset(-1, -2); }
            else { gl.disable(gl.POLYGON_OFFSET_FILL); }
        }
        for (var j = 0; j <= m.passes.length; ++j) {
            var pass = m.passes[j], program = pass ? s.programs[j] : s.fogPass && s.fogProgram;
            if (!program) { continue; }
            if (pass) {
                this.usePass(program, pass, s, time, view, proj, this.eye);
                gl.depthMask(pass.depthWrite);
                gl.depthFunc(pass.depthFunc);
            } else {
                this.use(program, view, proj, this.eye);
                this.blend([gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA]);
                gl.depthMask(false);
                gl.depthFunc(gl.EQUAL);
            }
            if (program.u.uMove) { this.useDeforms(program.u, m.deforms, time); }
            if (program.u.uFogPlane) { this.useFog(program, s.fogInfo); }
            if (s.own) { gl.drawElements(gl.TRIANGLES, s.elementCount, gl.UNSIGNED_INT, s.own.offset); }
            else { gl.drawElements(mode, s.elementCount * factor, gl.UNSIGNED_INT, s.indexOffset * factor); }
        }
    }
    gl.disable(gl.POLYGON_OFFSET_FILL);
    gl.depthFunc(gl.LEQUAL);
    gl.depthMask(true);
};

// ── Helligkeit wie im Spiel ─────────────────────────────────────────────────
// Das Spiel hellt das fertige Bild mit r_gamma auf. Darum erst in eine Textur zeichnen, dann umrechnen.

var q3screenVertex = 'attribute vec3 aPos; varying vec2 vTex; void main() { vTex = aPos.xy * 0.5 + 0.5; gl_Position = vec4(aPos, 1.0); }';
var q3screenFragment = 'precision mediump float; uniform sampler2D uTex; uniform float uGamma; varying vec2 vTex;' +
    'void main() { gl_FragColor = vec4(pow(texture2D(uTex, vTex).rgb, vec3(uGamma)), 1.0); }';

q3bsp.prototype.beginPicture = function() {
    var gl = this.gl, p = this.picture, two = q3glshader.webgl2;
    if (p && p.failed) { return false; }
    if (!p || p.width !== this.width || p.height !== this.height) {
        if (p) {
            gl.deleteTexture(p.tex); gl.deleteFramebuffer(p.target);
            p.parts.forEach(function(part) { gl.deleteRenderbuffer(part); });
            if (p.smooth) { gl.deleteFramebuffer(p.smooth); }
        }
        p = this.picture = {
            width: this.width, height: this.height, tex: gl.createTexture(), target: gl.createFramebuffer(), parts: [], smooth: null,
            program: p ? p.program : q3glshader.compile(q3screenVertex, q3screenFragment),
            quad: p ? p.quad : this.buffer(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 0, 3, -1, 0, -1, 3, 0]))
        };
        // Kantenglättung nur auf groben Bildschirmen: Auf feinen sieht man sie kaum, sie kostet aber viel Speicher
        var samples = two && (window.devicePixelRatio || 1) < 1.5 ? Math.min(4, gl.getParameter(gl.MAX_SAMPLES)) : 0;
        var store = function(format, attachment) {
            var part = gl.createRenderbuffer();
            p.parts.push(part);
            gl.bindRenderbuffer(gl.RENDERBUFFER, part);
            if (samples) { gl.renderbufferStorageMultisample(gl.RENDERBUFFER, samples, format, p.width, p.height); }
            else { gl.renderbufferStorage(gl.RENDERBUFFER, format, p.width, p.height); }
            gl.framebufferRenderbuffer(gl.FRAMEBUFFER, attachment, gl.RENDERBUFFER, part);
        };
        gl.bindTexture(gl.TEXTURE_2D, p.tex);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, p.width, p.height, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
        gl.bindFramebuffer(gl.FRAMEBUFFER, p.target);
        gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, p.tex, 0);
        if (samples) {
            p.smooth = gl.createFramebuffer();
            gl.bindFramebuffer(gl.FRAMEBUFFER, p.smooth);
            store(gl.RGBA8, gl.COLOR_ATTACHMENT0);
        }
        // 24 Bit Tiefe: WebGL 1 kennt sie nur zusammen mit Stencil
        store(two ? gl.DEPTH_COMPONENT24 : gl.DEPTH_STENCIL, two ? gl.DEPTH_ATTACHMENT : gl.DEPTH_STENCIL_ATTACHMENT);
        if (gl.checkFramebufferStatus(gl.FRAMEBUFFER) !== gl.FRAMEBUFFER_COMPLETE) {
            p.failed = true; // dann eben ohne: dunkler, aber man sieht etwas
            gl.bindFramebuffer(gl.FRAMEBUFFER, null);
            return false;
        }
    }
    gl.bindFramebuffer(gl.FRAMEBUFFER, p.smooth || p.target);
    return true;
};

q3bsp.prototype.endPicture = function() {
    var gl = this.gl, p = this.picture;
    if (p.smooth) {
        gl.bindFramebuffer(gl.READ_FRAMEBUFFER, p.smooth);
        gl.bindFramebuffer(gl.DRAW_FRAMEBUFFER, p.target);
        gl.blitFramebuffer(0, 0, p.width, p.height, 0, 0, p.width, p.height, gl.COLOR_BUFFER_BIT, gl.NEAREST);
        gl.invalidateFramebuffer(gl.READ_FRAMEBUFFER, [gl.COLOR_ATTACHMENT0, gl.DEPTH_ATTACHMENT]);
    } else if (q3glshader.webgl2) {
        gl.invalidateFramebuffer(gl.FRAMEBUFFER, [gl.DEPTH_ATTACHMENT]);
    }
    gl.bindFramebuffer(gl.FRAMEBUFFER, null);
    gl.disable(gl.DEPTH_TEST);
    gl.disable(gl.CULL_FACE);
    gl.disable(gl.BLEND);
    gl.useProgram(p.program);
    gl.uniform1i(p.program.u.uTex, 0);
    gl.uniform1f(p.program.u.uGamma, 1 / q3GAMMA);
    gl.bindTexture(gl.TEXTURE_2D, p.tex);
    gl.bindBuffer(gl.ARRAY_BUFFER, p.quad);
    for (var a = 1; a < 5; ++a) { gl.disableVertexAttribArray(a); }
    gl.enableVertexAttribArray(0);
    gl.vertexAttribPointer(0, 3, gl.FLOAT, false, 12, 0);
    gl.drawArrays(gl.TRIANGLES, 0, 3);
    gl.enable(gl.DEPTH_TEST);
};

//
// BSP Tree Collision Detection
//
// Q3/ET surface flags (surfaceflags.h). Used to tag what a trace collided with.
var SURF_LADDER = 0x8;

q3bsptree = function(bsp) {
    this.bsp = bsp;
};

q3bsptree.prototype.trace = function(start, end, radius) {
    var output = {
        allSolid: false,
        startSolid: false,
        fraction: 1.0,
        endPos: end,
        plane: null,
        surfaceFlags: 0,   // flags of the brush surface we hit (SURF_LADDER etc.)
        contents: 0,       // contents of the brush surface we hit
        isLadder: false    // convenience: (surfaceFlags & SURF_LADDER) on the hit
    };
    
    if(!this.bsp) { return output; }
    if(!radius) { radius = 0; }
    
    this.traceNode(0, 0, 1, start, end, radius, output);
    
    if(output.fraction != 1.0) { // collided with something
        for (var i = 0; i < 3; i++) {
            output.endPos[i] = start[i] + output.fraction * (end[i] - start[i]);
        }
    }
    
    return output;
};

var q3bsptree_trace_offset = 0.03125;

q3bsptree.prototype.traceNode = function(nodeIdx, startFraction, endFraction, start, end, radius, output) {
    if (nodeIdx < 0) { // Leaf node?
        var leaf = this.bsp.leaves[-(nodeIdx + 1)];
        for (var i = 0; i < leaf.leafBrushCount; i++) {
            var brush = this.bsp.brushes[this.bsp.leafBrushes[leaf.leafBrush + i]];
            var surface = this.bsp.surfaces[brush.shader];
            if (brush.brushSideCount > 0 && surface.contents & 1) {
                this.traceBrush(brush, surface, start, end, radius, output);
            }
        }
        return;
    }
    
    // Tree node
    var node = this.bsp.nodes[nodeIdx];
    var plane = this.bsp.planes[node.plane];
    
    var startDist = vec3.dot(plane.normal, start) - plane.distance;
    var endDist = vec3.dot(plane.normal, end) - plane.distance;
    
    if (startDist >= radius && endDist >= radius) {
        this.traceNode(node.children[0], startFraction, endFraction, start, end, radius, output );
    } else if (startDist < -radius && endDist < -radius) {
        this.traceNode(node.children[1], startFraction, endFraction, start, end, radius, output );
    } else {
        var side;
        var fraction1, fraction2, middleFraction;
        var middle = [0, 0, 0];

        if (startDist < endDist) {
            side = 1; // back
            var iDist = 1 / (startDist - endDist);
            fraction1 = (startDist - radius + q3bsptree_trace_offset) * iDist;
            fraction2 = (startDist + radius + q3bsptree_trace_offset) * iDist;
        } else if (startDist > endDist) {
            side = 0; // front
            var iDist = 1 / (startDist - endDist);
            fraction1 = (startDist + radius + q3bsptree_trace_offset) * iDist;
            fraction2 = (startDist - radius - q3bsptree_trace_offset) * iDist;
        } else {
            side = 0; // front
            fraction1 = 1;
            fraction2 = 0;
        }
        
        if (fraction1 < 0) fraction1 = 0;
        else if (fraction1 > 1) fraction1 = 1;
        if (fraction2 < 0) fraction2 = 0;
        else if (fraction2 > 1) fraction2 = 1;
        
        middleFraction = startFraction + (endFraction - startFraction) * fraction1;
        
        for (var i = 0; i < 3; i++) {
            middle[i] = start[i] + fraction1 * (end[i] - start[i]);
        }
        
        this.traceNode(node.children[side], startFraction, middleFraction, start, middle, radius, output );
        
        middleFraction = startFraction + (endFraction - startFraction) * fraction2;
        
        for (var i = 0; i < 3; i++) {
            middle[i] = start[i] + fraction2 * (end[i] - start[i]);
        }
        
        this.traceNode(node.children[side===0?1:0], middleFraction, endFraction, middle, end, radius, output );
    }
};

q3bsptree.prototype.traceBrush = function(brush, surface, start, end, radius, output) {
    var startFraction = -1;
    var endFraction = 1;
    var startsOut = false;
    var endsOut = false;
    var collisionPlane = null;
    
    for (var i = 0; i < brush.brushSideCount; i++) {
        var brushSide = this.bsp.brushSides[brush.brushSide + i];
        var plane = this.bsp.planes[brushSide.plane];
        
        var startDist = vec3.dot( start, plane.normal ) - (plane.distance + radius);
        var endDist = vec3.dot( end, plane.normal ) - (plane.distance + radius);

        if (startDist > 0) startsOut = true;
        if (endDist > 0) endsOut = true;

        // make sure the trace isn't completely on one side of the brush
        if (startDist > 0 && endDist > 0) { return; }
        if (startDist <= 0 && endDist <= 0) { continue; }

        if (startDist > endDist) { // line is entering into the brush
            var fraction = (startDist - q3bsptree_trace_offset) / (startDist - endDist);
            if (fraction > startFraction) {
                startFraction = fraction;
                collisionPlane = plane;
            }
        } else { // line is leaving the brush
            var fraction = (startDist + q3bsptree_trace_offset) / (startDist - endDist);
            if (fraction < endFraction)
                endFraction = fraction;
        }
    }
    
    if (startsOut === false) {
        output.startSolid = true;
        if (endsOut === false)
            output.allSolid = true;
        return;
    }

    if (startFraction < endFraction) {
        if (startFraction > -1 && startFraction < output.fraction) {
            output.plane = collisionPlane;
            if (startFraction < 0)
                startFraction = 0;
            output.fraction = startFraction;
            // Tag the collided surface so movement can react to it
            // (ladder climbing, slick floors, etc.).
            output.surfaceFlags = surface ? (surface.flags | 0) : 0;
            output.contents     = surface ? (surface.contents | 0) : 0;
            output.isLadder     = (output.surfaceFlags & SURF_LADDER) !== 0;
        }
    }
    
    return;
};
