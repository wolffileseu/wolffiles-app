/*
 * q3bsp_worker.js - Liest Maps (.bsp) im Hintergrund und baut daraus die Daten für WebGL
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

// Ein Punkt belegt 40 Byte: Ort 3f, Textur 2f, Lichtkarte 2f, Farbe 4 x ub, Normale 4 x s
var STRIDE = 40;
var SURF_NODRAW = 0x80;
var ATLAS = 128;            // Kantenlänge der Lichtkarten in der Map
var CURVE_ERROR = 1;        // so weit (Einheiten) darf eine Kurve von der echten Form abweichen; im Spiel r_subdivisions 4

var data, lumps, shaders, leaves, leafFaces, nodes, planes, vis, faceSurface, surfaceCount, lastCluster = -2;

onmessage = function(msg) {
    if (msg.data.type === 'load') { load(msg.data.url, msg.data.models); }
    else if (msg.data.type === 'visibility' && leaves) { sendVisibility(msg.data.pos); }
};

function status(step, part, bytes) {
    postMessage({ type: 'status', step: step, part: part, bytes: bytes });
}

function load(url, modelBase) {
    var request = new XMLHttpRequest();
    request.onload = function() {
        if (request.status !== 200 || !request.response) { postMessage({ type: 'error', reason: 'load' }); return; }
        try {
            // Externe Lichtkarten liegen unter maps/<Name der Map>/
            parse(request.response, decodeURIComponent(request.getResponseHeader('X-Map-Name') || ''), modelBase);
        } catch (e) {
            console.error('Map nicht lesbar:', e.message);
            postMessage({ type: 'error', reason: /alloc|memory/i.test(e.message) ? 'memory' : 'format' });
        }
    };
    request.onerror = function() { postMessage({ type: 'error', reason: 'load' }); };
    request.onprogress = function(e) { status('download', e.lengthComputable ? e.loaded / e.total : 0.5, e.loaded); };
    request.open('GET', url, true);
    request.responseType = 'arraybuffer';
    request.send(null);
}

function parse(buffer, mapName, modelBase) {
    status('build');
    data = new DataView(buffer);
    var version = data.getInt32(4, true);
    if (data.getUint32(0, true) !== 0x50534249 || (version !== 46 && version !== 47)) {
        postMessage({ type: 'error', reason: 'format' });
        return;
    }
    lumps = [];
    for (var i = 0; i < 17; ++i) {
        lumps.push({ offset: data.getInt32(8 + i * 8, true), length: data.getInt32(12 + i * 8, true) });
    }

    var all = readEntities(), entities = all.list, moved = readMoved(entities);
    postMessage({ type: 'entities', entities: all.byClass });
    shaders = readList(1, 72, function(o) {
        return { shaderName: text(o, 64), flags: int(o + 64), contents: int(o + 68) };
    });
    var atlas = readLightmaps();
    compile(moved, atlas);
    var models = readModels(entities);
    postMessage({ type: 'fogs', mapName: mapName, fogs: readFogs() });
    status('finish');

    planes = readList(2, 16, function(o) { return { normal: [float(o), float(o + 4), float(o + 8)], distance: float(o + 12) }; });
    nodes = readList(3, 36, function(o) { return { plane: int(o), children: [int(o + 4), int(o + 8)], min: ints(o + 12), max: ints(o + 24) }; });
    leaves = readList(4, 48, function(o) {
        return {
            cluster: int(o), area: int(o + 4), min: ints(o + 8), max: ints(o + 20),
            leafFace: int(o + 32), leafFaceCount: int(o + 36), leafBrush: int(o + 40), leafBrushCount: int(o + 44)
        };
    });
    leafFaces = readList(5, 4, int);
    if (lumps[16].length > 8) {
        vis = { size: int(lumps[16].offset + 4), bits: new Uint8Array(buffer, lumps[16].offset + 8, lumps[16].length - 8).slice() };
    }
    postMessage({
        type: 'bsp',
        bsp: {
            planes: planes, nodes: nodes, leaves: leaves, leafFaces: leafFaces,
            leafBrushes: readList(6, 4, int),
            brushes: readList(8, 12, function(o) { return { brushSide: int(o), brushSideCount: int(o + 4), shader: int(o + 8) }; }),
            brushSides: readList(9, 8, function(o) { return { plane: int(o), shader: int(o + 4) }; }),
            surfaces: shaders,
            models: readList(7, 40, function(o) { return { min: floats(o), max: floats(o + 12), face: int(o + 24), faceCount: int(o + 28), brush: int(o + 32), brushCount: int(o + 36) }; }),
            patches: readPatches()
        }
    });
    data = null;
    if (modelBase && models.length) { loadModels(modelBase, models); }
}

function int(o) { return data.getInt32(o, true); }
function ints(o) { return [int(o), int(o + 4), int(o + 8)]; }
function float(o) { return data.getFloat32(o, true); }
function floats(o) { return [float(o), float(o + 4), float(o + 8)]; }
function text(o, max) {
    var s = '';
    for (var c; s.length < max && (c = data.getUint8(o + s.length)); ) { s += String.fromCharCode(c); }
    return s;
}
function readList(lump, size, read) {
    var out = [], count = Math.floor(lumps[lump].length / size);
    for (var i = 0; i < count; ++i) { out.push(read(lumps[lump].offset + i * size)); }
    return out;
}

// Nur fürs Laufen (bsp-walk.js): die Punkte fester gebogener Flächen
function readPatches() {
    var patches = [], face = 0;
    readList(13, 104, function(o) {
        var patch = { face: face++, width: int(o + 96), height: int(o + 100), points: [], lo: [Infinity, Infinity, Infinity], hi: [-Infinity, -Infinity, -Infinity] };
        var shader = shaders[int(o)];
        if (int(o + 8) !== 2 || !shader || !(shader.contents & 0x10001) || patch.width < 3 || patch.height < 3) { return; }
        for (var j = 0; j < patch.width * patch.height; ++j) {
            var pos = floats(lumps[10].offset + (int(o + 12) + j) * 44);
            patch.points.push(pos);
            for (var k = 0; k < 3; ++k) {
                patch.lo[k] = Math.min(patch.lo[k], pos[k]);
                patch.hi[k] = Math.max(patch.hi[k], pos[k]);
            }
        }
        patch.contents = shader.contents;
        patch.flags = shader.flags;
        patches.push(patch);
    });
    return patches;
}

function readEntities() {
    var list = [], byClass = { targets: {} };
    text(lumps[0].offset, lumps[0].length).replace(/\{([^}]*)\}/g, function(all, body) {
        var entity = { classname: 'unknown' };
        body.replace(/"([^"]*)"\s+"([^"]*)"/g, function(pair, key, value) {
            entity[key.toLowerCase()] = key === 'origin' ? value.trim().split(/\s+/).map(Number) : key === 'angle' ? parseFloat(value) : value;
        });
        list.push(entity);
        if (entity.targetname) { byClass.targets[entity.targetname] = entity; }
        (byClass[entity.classname] = byClass[entity.classname] || []).push(entity);
    });
    return { list: list, byClass: byClass };
}

// Bewegliche Teile (Türen, Bauteile): Ort, und was beim Start der Map noch nicht zu sehen ist.
// Ergebnis: je Fläche der Map { origin, hidden } oder nichts, wenn sie zur festen Welt gehört.
function readMoved(entities) {
    var moved = [], parts = {};
    entities.forEach(function(e) {
        if (e.classname !== 'func_constructible') { return; }
        ((e.constages || '') + ';' + (e.desstages || '')).split(';').forEach(function(name) { if (name) { parts[name] = true; } });
    });
    entities.forEach(function(e) {
        var n = /^\*(\d+)$/.exec(e.model || ''), flags = parseInt(e.spawnflags, 10) || 0;
        if (!n || (+n[1] + 1) * 40 > lumps[7].length) { return; }
        var o = lumps[7].offset + n[1] * 40, first = int(o + 24), count = int(o + 28);
        var hidden = (e.classname === 'func_constructible' && !(flags & 1))
            || (/^(func_explosive|script_mover)$/.test(e.classname) && (flags & 1) === 1)
            || (e.targetname && parts[e.targetname] === true);
        e.hidden = !!hidden; // dann ist es auch beim Laufen nicht da (bsp-walk.js)
        for (var i = 0; i < count; ++i) { moved[first + i] = { origin: e.origin || [0, 0, 0], hidden: hidden }; }
    });
    return moved;
}

function readFogs() {
    var sides = lumps[9], brushes = lumps[8];
    return readList(12, 72, function(o) {
        var fog = { shaderName: text(o, 64), global: int(o + 64) < 0, plane: null }, side = int(o + 68);
        if (!fog.global && side >= 0) {
            var p = int(sides.offset + (int(brushes.offset + int(o + 64) * 12) + side) * 8);
            p = lumps[2].offset + p * 16;
            fog.plane = [float(p), float(p + 4), float(p + 8), float(p + 12)];
        }
        return fog;
    });
}

// Licht heller stellen wie das Spiel (r_mapOverBrightBits 2): mal vier, zu Helles behält seinen Farbton
var light = [0, 0, 0];
function brighten(r, g, b) {
    var max = Math.max(r, g, b) * 4, f = max > 255 ? 1020 / max : 4;
    light[0] = r * f; light[1] = g * f; light[2] = b * f;
}

// Alle Lichtkarten der Map in ein Bild legen. Ohne eigene Lichtkarten: null, dann liegen sie als Dateien bei.
function readLightmaps() {
    var size = ATLAS * ATLAS * 3, count = Math.floor(lumps[14].length / size), grid = 1;
    if (!count) { return null; }
    while (grid * grid < count) { grid *= 2; }
    var width = grid * ATLAS, pixels = new Uint8Array(width * width * 4);
    for (var i = 0; i < count; ++i) {
        var src = lumps[14].offset + i * size, left = (i % grid) * ATLAS, top = Math.floor(i / grid) * ATLAS;
        for (var y = 0; y < ATLAS; ++y) {
            for (var x = 0, o = ((top + y) * width + left) * 4; x < ATLAS; ++x, src += 3, o += 4) {
                brighten(data.getUint8(src), data.getUint8(src + 1), data.getUint8(src + 2));
                pixels[o] = light[0]; pixels[o + 1] = light[1]; pixels[o + 2] = light[2]; pixels[o + 3] = 255;
            }
        }
    }
    postMessage({ type: 'lightmap', size: width, pixels: pixels }, [pixels.buffer]);
    return { grid: grid, count: count };
}

// Flächen nach Shader, Lichtkarte, Nebel und Beweglichkeit zusammenfassen: Jede Gruppe wird mit einem Aufruf gezeichnet.
function compile(moved, atlas) {
    var groups = {}, surfaces = [], vertexCount = 0, indexCount = 0, faceLump = lumps[13].offset;
    var faceCount = Math.floor(lumps[13].length / 104);
    faceSurface = new Int32Array(faceCount).fill(-1);

    for (var i = 0; i < faceCount; ++i) {
        var o = faceLump + i * 104, type = int(o + 8), m = moved[i];
        var shader = shaders[int(o)];
        if (!shader || (shader.flags & SURF_NODRAW) || (m && m.hidden) || type < 1 || type === 4 || type > 5) { continue; }
        var face = {
            type: type, vertex: int(o + 12), vertexCount: int(o + 16), index: int(o + 20), indexCount: int(o + 24),
            size: [int(o + 96), int(o + 100)], origin: m ? m.origin : null
        };
        if (type === 2) {
            face.curve = planCurve(face);
            vertexCount += face.curve.vertices; indexCount += face.curve.indices;
        } else if (type === 5) { // Bewuchs: ein Büschel (size[1] Punkte), danach size[0] Standorte
            vertexCount += face.size[0] * face.size[1]; indexCount += face.size[0] * face.indexCount;
        } else {
            vertexCount += face.vertexCount; indexCount += face.indexCount;
        }
        // Lichtkarte: -1 = Licht steht in den Punkten, -2 = Sammelbild, sonst Nummer der Datei
        var lightmap = type === 5 ? -1 : int(o + 28);
        face.cell = atlas && lightmap >= 0 && lightmap < atlas.count ? lightmap : -1;
        lightmap = lightmap < 0 ? -1 : face.cell >= 0 ? -2 : lightmap;
        var fog = int(o + 4), key = [int(o), lightmap, fog, m ? 1 : 0].join();
        var surface = groups[key];
        if (!surface) {
            surface = groups[key] = {
                shaderName: shader.shaderName, order: int(o), lightmap: lightmap, fog: fog, moving: !!m, visible: true,
                faces: [], indexOffset: 0, elementCount: 0, min: [1e9, 1e9, 1e9], max: [-1e9, -1e9, -1e9]
            };
            surfaces.push(surface);
        }
        faceSurface[i] = surfaces.indexOf(surface);
        surface.faces.push(face);
    }

    var out = new Output(vertexCount, indexCount, atlas);
    surfaces.forEach(function(surface, n) {
        surface.indexOffset = out.index * 4; // in Byte
        surface.faces.forEach(function(face) { out.add(face, surface); });
        surface.elementCount = out.index - surface.indexOffset / 4;
        delete surface.faces;
        if (n % 32 === 0) { status('build', n / surfaces.length); }
    });
    surfaceCount = surfaces.length;
    postMessage({ type: 'geometry', vertices: out.buffer, indices: out.indices, surfaces: surfaces }, [out.buffer, out.indices.buffer]);
}

function Output(vertices, indices, atlas) {
    this.buffer = new ArrayBuffer(vertices * STRIDE);
    this.f = new Float32Array(this.buffer);
    this.b = new Uint8Array(this.buffer);
    this.s = new Int16Array(this.buffer);
    this.indices = new Uint32Array(indices);
    this.vertex = 0;
    this.index = 0;
    this.atlas = atlas;
}

// p = Ort 3, Textur 2, Lichtkarte 2, Normale 3, Farbe 4 (0..255)
Output.prototype.put = function(p, face, surface) {
    var f = this.vertex * (STRIDE / 4), b = this.vertex * STRIDE, s = this.vertex * (STRIDE / 2), i;
    for (i = 0; i < 3; ++i) {
        var x = p[i] + (face.origin ? face.origin[i] : 0);
        this.f[f + i] = x;
        if (x < surface.min[i]) { surface.min[i] = x; }
        if (x > surface.max[i]) { surface.max[i] = x; }
    }
    this.f[f + 3] = p[3];
    this.f[f + 4] = p[4];
    if (face.cell >= 0) {
        this.f[f + 5] = (p[5] + face.cell % this.atlas.grid) / this.atlas.grid;
        this.f[f + 6] = (p[6] + Math.floor(face.cell / this.atlas.grid)) / this.atlas.grid;
    } else {
        this.f[f + 5] = p[5];
        this.f[f + 6] = p[6];
    }
    brighten(p[10], p[11], p[12]);
    for (i = 0; i < 3; ++i) { this.b[b + 28 + i] = light[i]; }
    this.b[b + 31] = p[13];
    for (i = 0; i < 3; ++i) { this.s[s + 16 + i] = Math.max(-1, Math.min(1, p[7 + i])) * 32767; }
    this.vertex++;
};

function readVertex(n, p) {
    var o = lumps[10].offset + n * 44, i;
    for (i = 0; i < 10; ++i) { p[i] = float(o + i * 4); }
    for (i = 0; i < 4; ++i) { p[10 + i] = data.getUint8(o + 40 + i); }
    return p;
}

var point = new Float64Array(14), stand = new Float64Array(14);

Output.prototype.add = function(face, surface) {
    var first = this.vertex, i, n, base = lumps[11].offset + face.index * 4;
    if (face.type === 2) { this.addCurve(face, surface); return; }
    if (face.type === 5) {
        for (n = 0; n < face.size[0]; ++n) {
            readVertex(face.vertex + face.size[1] + n, stand);
            first = this.vertex;
            for (i = 0; i < face.size[1]; ++i) {
                readVertex(face.vertex + i, point);
                for (var k = 0; k < 3; ++k) { point[k] += stand[k]; point[10 + k] = stand[10 + k]; }
                point[13] = 255;
                this.put(point, face, surface);
            }
            for (i = 0; i < face.indexCount; ++i) { this.indices[this.index++] = first + int(base + i * 4); }
        }
        return;
    }
    for (i = 0; i < face.vertexCount; ++i) { this.put(readVertex(face.vertex + i, point), face, surface); }
    for (i = 0; i < face.indexCount; ++i) { this.indices[this.index++] = first + int(base + i * 4); }
};

// Kurven: je 3 Stützpunkte ein Bogen. So viele Stücke, dass der Fehler klein bleibt – gerade Teile bekommen nur eins.
function planCurve(face) {
    var w = face.size[0], h = face.size[1], points = [], i;
    for (i = 0; i < w * h; ++i) { points.push(readVertex(face.vertex + i, new Float64Array(14))); }
    function steps(across, along, step, stepAlong) {
        var out = [];
        for (var c = 0; c + 2 < across; c += 2) {
            for (var r = 0, max = 0; r < along; ++r) {
                var a = points[c * step + r * stepAlong], b = points[(c + 1) * step + r * stepAlong], d = points[(c + 2) * step + r * stepAlong];
                max = Math.max(max, Math.hypot(a[0] - 2 * b[0] + d[0], a[1] - 2 * b[1] + d[1], a[2] - 2 * b[2] + d[2]) / 4);
            }
            for (var n = 1; n < 16 && max / (n * n) > CURVE_ERROR; ) { n *= 2; }
            out.push(n);
        }
        return out;
    }
    var cols = steps(w, h, 1, w), rows = steps(h, w, w, 1), sum = function(a, b) { return a + b; };
    var x = cols.reduce(sum, 0), y = rows.reduce(sum, 0);
    return { points: points, width: w, cols: cols, rows: rows, across: x + 1, vertices: (x + 1) * (y + 1), indices: x * y * 6 };
}

// Stellen auf der Kurve: [Nummer des Bogens, Gewichte der drei Stützpunkte]
function curvePlaces(steps) {
    var out = [];
    steps.forEach(function(n, arc) {
        for (var i = arc ? 1 : 0; i <= n; ++i) {
            var t = i / n;
            out.push([arc * 2, (1 - t) * (1 - t), 2 * t * (1 - t), t * t]);
        }
    });
    return out;
}

Output.prototype.addCurve = function(face, surface) {
    var c = face.curve, first = this.vertex, xs = curvePlaces(c.cols), ys = curvePlaces(c.rows), self = this;
    ys.forEach(function(y) {
        xs.forEach(function(x) {
            point.fill(0);
            for (var j = 0; j < 3; ++j) {
                for (var i = 0; i < 3; ++i) {
                    var weight = y[1 + j] * x[1 + i], p = c.points[(y[0] + j) * c.width + x[0] + i];
                    for (var k = 0; weight && k < 14; ++k) { point[k] += p[k] * weight; }
                }
            }
            var length = Math.hypot(point[7], point[8], point[9]) || 1;
            for (var n = 7; n < 10; ++n) { point[n] /= length; }
            self.put(point, face, surface);
        });
    });
    for (var row = 0; row + 1 < ys.length; ++row) {
        for (var col = 0; col + 1 < xs.length; ++col) {
            var a = first + row * c.across + col, b = a + c.across;
            this.indices.set([a + 1, a, b, a + 1, b, b + 1], this.index);
            this.index += 6;
        }
    }
    face.curve = null;
};

// Was man von diesem Ort aus sehen kann (PVS); außerhalb der Map alles
function sendVisibility(pos) {
    var index = 0;
    while (index >= 0) {
        var node = nodes[index], n = planes[node.plane].normal;
        index = node.children[n[0] * pos[0] + n[1] * pos[1] + n[2] * pos[2] >= planes[node.plane].distance ? 0 : 1];
    }
    var cluster = leaves[-index - 1].cluster;
    if (cluster === lastCluster) { return; }
    lastCluster = cluster;
    var seen = new Uint8Array(surfaceCount).fill(cluster < 0 || !vis ? 1 : 0);
    for (var i = 0; i < leaves.length && cluster >= 0 && vis; ++i) {
        var leaf = leaves[i];
        if (leaf.cluster < 0 || !(vis.bits[cluster * vis.size + (leaf.cluster >> 3)] & (1 << (leaf.cluster & 7)))) { continue; }
        for (var j = 0; j < leaf.leafFaceCount; ++j) {
            var surface = faceSurface[leafFaces[leaf.leafFace + j]];
            if (surface >= 0) { seen[surface] = 1; }
        }
    }
    postMessage({ type: 'visibility', visible: seen });
}

// ── Modelle (.md3), die nicht in der Map selbst stecken: Lampen, Möbel, Fahrzeuge ──

// Was beim Start der Map zu sehen ist. Modelle mit Namen schaltet oder bewegt ein Script, das hier fehlt:
// Von denen stehen nur geschlossene Funkstationen sicher da. Fahrzeuge bleiben weg, ihr Platz steht nur im Script.
var CABINETS = {
    misc_cabinet_health: { file: 'models/mapobjects/supplystands/stand_health.md3', box: 'models/multiplayer/supplies/healthbox_wm.md3' },
    misc_cabinet_supply: { file: 'models/mapobjects/supplystands/stand_ammo.md3', box: 'models/multiplayer/supplies/ammobox_wm.md3' }
};

function readModels(entities) {
    var grid = readGrid(entities[0] || {}), out = [];
    entities.forEach(function(e) {
        var cabinet = CABINETS[e.classname], file = cabinet ? cabinet.file : e.model || '', at = e.origin || [0, 0, 0], item = /^team_ctf_/i.test(e.classname);
        var shown = item || cabinet || (e.classname === 'misc_gamemodel' && (!e.targetname || /compost\w*closed\.md3$/i.test(file)));
        if (!shown || !/^models\/[^\s]+\.md3$/i.test(file) || out.length > 1000) { return; }
        if (item && !(e.spawnflags & 1)) { at = drop(at); }
        var shine = grid(cabinet ? [at[0], at[1], at[2] + 16] : at);
        if (cabinet) { shine.ambient = shine.ambient.map(function(x) { return x + 32; }); }
        out.push({
            box: cabinet && cabinet.box, file: file.toLowerCase(), skin: (e.skin || '').toLowerCase(), origin: at,
            size: numbers(e.modelscale_vec, 3) || [1, 1, 1].fill(parseFloat(e.modelscale) || 1),
            angles: numbers(e.angles, 3) || [0, e.angle || 0, 0], light: shine
        });
    });
    return out;
}

// Gegenstände fallen beim Start der Map nach unten, bis sie aufliegen (Kasten 20 x 20 x 5)
function drop(at) {
    var best = 4096;
    for (var n = 0, o = lumps[8].offset; n < lumps[8].length / 12; ++n, o += 12) {
        var shader = shaders[int(o + 8)], into = 0, out = 4096;
        if (!shader || !(shader.contents & 1)) { continue; }
        for (var i = 0; i < int(o + 4) && into < out; ++i) {
            var p = lumps[2].offset + int(lumps[9].offset + (int(o) + i) * 8) * 16, x = float(p), y = float(p + 4), z = float(p + 8);
            var above = x * at[0] + y * at[1] + z * at[2] - float(p + 12) - 10 * Math.abs(x) - 10 * Math.abs(y) + Math.min(0, 5 * z);
            if (Math.abs(z) < 1e-6) { if (above > 0) { into = out; } }
            else if (z > 0) { into = Math.max(into, above / z); }
            else { out = Math.min(out, above / z); }
        }
        if (into > 0 && into < out) { best = Math.min(best, into); }
    }
    return best < 4096 ? [at[0], at[1], at[2] - best] : at;
}

function numbers(value, count) {
    var list = (value || '').trim().split(/\s+/).map(Number);
    return list.length === count && list.every(isFinite) ? list : null;
}

// Licht an einem Ort: aus dem Lichtgitter der Map, zwischen den acht nächsten Punkten gemittelt
function readGrid(world) {
    var step = numbers(world.gridsize, 3) || [64, 64, 128], box = lumps[7].offset, bytes = lumps[15], low = [], count = [];
    for (var i = 0; i < 3; ++i) {
        low.push(Math.ceil(float(box + i * 4) / step[i]));
        count.push(Math.floor(float(box + 12 + i * 4) / step[i]) - low[i] + 1);
    }
    if (!bytes.length || count[0] * count[1] * count[2] * 8 !== bytes.length) { // ohne Gitter nimmt das Spiel dieses Licht
        var d = Math.hypot(1, 1, 1.25);
        return function() { return { ambient: [64, 64, 96], direct: [255, 232, 224], dir: [-1 / d, 1 / d, 1.25 / d] }; };
    }
    var raw = new Uint8Array(data.buffer, bytes.offset, bytes.length);
    return function(at) {
        var cell = [], part = [], out = { ambient: [0, 0, 0], direct: [0, 0, 0], dir: [0, 0, 0] }, sum = 0, k;
        for (k = 0; k < 3; ++k) {
            var v = at[k] / step[k] - low[k], n = Math.floor(v);
            part.push(v - n);
            cell.push(Math.max(0, Math.min(count[k] - 1, n)));
        }
        for (var corner = 0; corner < 8; ++corner) {
            var w = 1, c = [];
            for (k = 0; k < 3; ++k) {
                var far = corner >> k & 1;
                w *= far ? part[k] : 1 - part[k];
                c.push(Math.min(count[k] - 1, cell[k] + far));
            }
            var o = ((c[2] * count[1] + c[1]) * count[0] + c[0]) * 8;
            if (!(raw[o] + raw[o + 1] + raw[o + 2])) { continue; } // steckt in einer Wand
            sum += w;
            brighten(raw[o], raw[o + 1], raw[o + 2]);
            for (k = 0; k < 3; ++k) { out.ambient[k] += light[k] * w; }
            brighten(raw[o + 3], raw[o + 4], raw[o + 5]);
            for (k = 0; k < 3; ++k) { out.direct[k] += light[k] * w; }
            direction(raw[o + 6], raw[o + 7]).forEach(function(x, i) { out.dir[i] += x * w; });
        }
        var length = Math.hypot(out.dir[0], out.dir[1], out.dir[2]) || 1;
        for (k = 0; k < 3; ++k) {
            out.ambient[k] *= 0.5 / (sum || 1); // r_ambientScale 0.5
            out.direct[k] /= sum || 1;
            out.dir[k] /= length;
        }
        return out;
    };
}

// Richtung aus zwei Bytes: Winkel von oben und rundherum
function direction(down, around) {
    down *= Math.PI / 128; around *= Math.PI / 128;
    return [Math.cos(around) * Math.sin(down), Math.sin(around) * Math.sin(down), Math.cos(down)];
}

function loadModels(base, models) {
    var files = {}, open = 0;
    function get(path) {
        if (!path || files[path] !== undefined) { return; }
        files[path] = null;
        open++;
        fetch(base + '/' + path.split('/').map(encodeURIComponent).join('/')).then(function(r) {
            return r.ok ? r.arrayBuffer() : null;
        }).catch(function() { return null; }).then(function(bytes) {
            files[path] = bytes;
            if (--open === 0) { buildModels(files, models); }
        });
    }
    models.forEach(function(m) { get(m.file); get(m.skin); get(m.box); });
}

// .md3 lesen (nur das erste Bild der Bewegung); kaputte Dateien ergeben nichts
function readModel(buffer) {
    var v = buffer && buffer.byteLength > 108 && new DataView(buffer), parts = [];
    if (!v || v.getUint32(0, true) !== 0x33504449) { return parts; }
    function name(o) {
        var s = '';
        for (var c; s.length < 64 && (c = v.getUint8(o + s.length)); ) { s += String.fromCharCode(c); }
        return s;
    }
    try {
        for (var n = Math.min(32, v.getInt32(84, true)), o = v.getInt32(100, true); n > 0; --n, o += v.getInt32(o + 104, true)) {
            var points = v.getInt32(o + 80, true), triangles = v.getInt32(o + 84, true);
            var indices = o + v.getInt32(o + 88, true), names = o + v.getInt32(o + 92, true), tex = o + v.getInt32(o + 96, true), xyz = o + v.getInt32(o + 100, true);
            if (points < 1 || triangles < 1 || points > 65536 || triangles > 65536) { continue; }
            var part = { name: name(o + 4).toLowerCase(), shader: v.getInt32(o + 76, true) > 0 ? name(names) : '', points: [], indices: [] };
            for (var i = 0; i < points; ++i) {
                part.points.push({
                    at: [v.getInt16(xyz + i * 8, true) / 64, v.getInt16(xyz + i * 8 + 2, true) / 64, v.getInt16(xyz + i * 8 + 4, true) / 64],
                    normal: direction(v.getUint8(xyz + i * 8 + 6), v.getUint8(xyz + i * 8 + 7)),
                    tex: [v.getFloat32(tex + i * 8, true), v.getFloat32(tex + i * 8 + 4, true)]
                });
            }
            for (i = 0; i < triangles * 3; ++i) { part.indices.push(Math.min(points - 1, v.getUint32(indices + i * 4, true))); }
            parts.push(part);
        }
    } catch (e) { console.warn('Modell nicht lesbar:', e.message); }
    return parts;
}

// Marken für aufgestellte Teile: je 12 Zahlen, Ort und drei Achsen
function readTags(buffer) {
    var v = buffer && buffer.byteLength > 108 && new DataView(buffer), tags = [];
    for (var i = 0, count = v ? Math.min(6, v.getInt32(80, true)) : 0, o = count && v.getInt32(96, true) + 64; i < count; ++i, o += 112) {
        if (o < 0 || o + 48 > buffer.byteLength) { break; }
        for (var k = 0, tag = []; k < 12; ++k) { tag.push(v.getFloat32(o + k * 4, true)); }
        tags.push(tag);
    }
    return tags;
}

// Alle Modelle stehen fest: an ihren Ort rechnen, Licht gleich in die Punkte, nach Shader und Gegend zusammenfassen
function buildModels(files, models) {
    var parsed = {}, groups = {}, vertexCount = 0, indexCount = 0;
    models.slice().forEach(function(m) { // volle Schränke: an jeder Marke ein Kästchen
        if (!m.box) { return; }
        var axes = turn(m.angles);
        readTags(files[m.file]).forEach(function(tag) {
            function out(v) { return [0, 1, 2].map(function(k) { return axes[0][k] * v[0] + axes[1][k] * v[1] + axes[2][k] * v[2]; }); }
            models.push({
                file: m.box, origin: out(tag.slice(0, 3)).map(function(x, k) { return x + m.origin[k]; }),
                axes: [out(tag.slice(3, 6)), out(tag.slice(6, 9)), out(tag.slice(9, 12))], size: [1, 1, 1], light: m.light
            });
        });
    });
    models.forEach(function(m) {
        var parts = parsed[m.file] = parsed[m.file] || readModel(files[m.file]), skin = {};
        if (m.skin && files[m.skin]) {
            String.fromCharCode.apply(null, new Uint8Array(files[m.skin]).subarray(0, 8192)).split(/[\r\n]+/).forEach(function(line) {
                var pair = line.split(',');
                if (pair.length === 2) { skin[pair[0].trim().toLowerCase()] = pair[1].trim().replace(/"/g, ''); }
            });
        }
        parts.forEach(function(part) {
            var shader = skin[part.name] || part.shader;
            if (!shader || /nodraw$/i.test(shader) || vertexCount > 2e6) { return; }
            var key = [shader, Math.floor(m.origin[0] / 2048), Math.floor(m.origin[1] / 2048)].join();
            (groups[key] = groups[key] || { shader: shader, items: [] }).items.push({ part: part, model: m });
            vertexCount += part.points.length;
            indexCount += part.indices.length;
        });
    });
    if (!vertexCount) { return; }
    var out = new Output(vertexCount, indexCount, null), p = new Float64Array(14), plain = { origin: null, cell: -1 };
    var surfaces = Object.keys(groups).map(function(key) {
        var surface = {
            shaderName: groups[key].shader, order: 1e6, lightmap: -1, fog: -1, moving: true, visible: true,
            indexOffset: out.index * 4, elementCount: 0, min: [1e9, 1e9, 1e9], max: [-1e9, -1e9, -1e9]
        };
        groups[key].items.forEach(function(item) {
            var m = item.model, axes = m.axes || turn(m.angles), first = out.vertex, k;
            item.part.points.forEach(function(point) {
                var n = [0, 0, 0];
                for (k = 0; k < 3; ++k) {
                    p[k] = m.origin[k];
                    for (var a = 0; a < 3; ++a) {
                        p[k] += axes[a][k] * point.at[a] * m.size[a];
                        n[k] += axes[a][k] * point.normal[a];
                    }
                    p[7 + k] = n[k];
                }
                p[3] = point.tex[0]; p[4] = point.tex[1];
                var hit = Math.max(0, n[0] * m.light.dir[0] + n[1] * m.light.dir[1] + n[2] * m.light.dir[2]);
                // put() stellt heller (mal vier), hier ist das Licht schon fertig
                for (k = 0; k < 3; ++k) { p[10 + k] = Math.min(255, m.light.ambient[k] + m.light.direct[k] * hit) / 4; }
                p[13] = 255;
                out.put(p, plain, surface);
            });
            item.part.indices.forEach(function(i) { out.indices[out.index++] = first + i; });
        });
        surface.elementCount = out.index - surface.indexOffset / 4;
        return surface;
    });
    postMessage({ type: 'models', vertices: out.buffer, indices: out.indices, surfaces: surfaces }, [out.buffer, out.indices.buffer]);
}

// Achsen eines gedrehten Modells (Neigung, Drehung, Rollen in Grad): vorn, links, oben
function turn(angles) {
    var r = angles.map(function(a) { return a * Math.PI / 180; });
    var sp = Math.sin(r[0]), cp = Math.cos(r[0]), sy = Math.sin(r[1]), cy = Math.cos(r[1]), sr = Math.sin(r[2]), cr = Math.cos(r[2]);
    return [
        [cp * cy, cp * sy, -sp],
        [sr * sp * cy - cr * sy, sr * sp * sy + cr * cy, sr * cp],
        [cr * sp * cy + sr * sy, cr * sp * sy - sr * cy, cr * cp]
    ];
}
