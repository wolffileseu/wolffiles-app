/*
 * bsp-walk.js - Laufen wie in Wolfenstein: Enemy Territory.
 *
 * Eigene Umsetzung nach Verhalten und Zahlen des Spiels, geprüft gegen das Original.
 * Alles in Koordinaten der Map (Z = oben). Die Position ist der Ursprung der Spielfigur, 24 über den Füßen.
 *
 *   var walk = new BSPWalk(bspTree, entities);
 *   walk.safe = [x, y, z];                 // Startpunkt, falls sonst kein Boden zu finden ist
 *   walk.place([x, y, z]);                 // Wechsel aus dem Flug, Ort der Augen
 *   walk.advance(dt, { forward, side, jump, crouch, sprint, yaw, pitch });
 *   walk.eye, walk.viewPitch, walk.viewRoll, walk.speed, walk.stamina
 */
(function (global) {
  'use strict';

  // ── Zahlen aus dem Spiel ──────────────────────────────────────────────────
  var STEP_MS = 8, DT = STEP_MS / 1000;      // 125 Schritte je Sekunde, egal wie viele Bilder
  var MAX_STEPS = 13;                        // mehr holt ein langsames Handy nicht nach
  var GRAVITY = 800, JUMP_SPEED = 270, JUMP_PAUSE = 850;
  var SPEED = 320, RUN = 0.8, SPRINT = 1.1, CROUCH = 0.25, SWIM = 0.5, SLIME_SWIM = 0.3;
  var STAMINA = 20000, STAMINA_JUMP = 2500;
  var STEP_HEIGHT = 18, WALKABLE = 0.7, OVERCLIP = 1.001, GAP = 0.125;
  var HALF = 18, FEET = -24, HEAD = 48, HEAD_CROUCHED = 24, EYES = 40, EYES_CROUCHED = 16;
  var SOLID = 0x1, LAVA = 0x8, SLIME = 0x10, WATER = 0x20, PLAYERCLIP = 0x10000;
  var BLOCKS = SOLID | PLAYERCLIP, LIQUID = WATER | SLIME | LAVA;
  var SLICK = 0x2, LADDER = 0x8, NODAMAGE = 0x1;
  var DROP = 128;                            // so weit fällt man höchstens beim Wechsel aus dem Flug

  function dot(a, b) { return a[0] * b[0] + a[1] * b[1] + a[2] * b[2]; }
  function length(a) { return Math.sqrt(dot(a, a)); }
  function copy(a) { return [a[0], a[1], a[2]]; }
  function add(a, b, scale) { return [a[0] + b[0] * scale, a[1] + b[1] * scale, a[2] + b[2] * scale]; }
  function cross(a, b) { return [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]]; }
  function unit(a) { var l = length(a); return l ? [a[0] / l, a[1] / l, a[2] / l] : [0, 0, 0]; }
  function near(a, b, tolerance) { return Math.abs(a[0] - b[0]) <= tolerance && Math.abs(a[1] - b[1]) <= tolerance && Math.abs(a[2] - b[2]) <= tolerance; }
  // Bewegung an einer Fläche entlang lenken
  function slide(v, n) {
    var into = dot(v, n);
    return add(v, n, -(into < 0 ? into * OVERCLIP : into / OVERCLIP));
  }
  // Auf ganze Zahlen runden, bei genau .5 zur geraden: So kürzt das Spiel das Tempo nach jedem Schritt
  function toWhole(x) { var r = Math.round(x); return r - x === 0.5 && r % 2 ? r - 1 : r; }

  // ── Zusammenstoß: Körper aus Ebenen ───────────────────────────────────────
  // Körper = { planes: [nx, ny, nz, Abstand, ...], flags je Ebene, contents, lo, hi, curve, floorOnly }

  function Collision(bsp, entities) {
    this.bsp = bsp;
    this.bodies = [];       // je Brush, erst beim ersten Berühren gebaut
    this.curves = {};       // je Fläche, ebenso
    this.movers = [];       // Türen, Aufzüge und andere Teile mit eigener Entity
    this.round = 0;
    var self = this;
    (bsp.patches || []).forEach(function (patch) { self.curves[patch.face] = { patch: patch, bodies: null }; });
    this.floor = bsp.models && bsp.models[0] ? bsp.models[0].min[2] : -65536;
    Object.keys(entities || {}).forEach(function (name) {
      if (Array.isArray(entities[name])) entities[name].forEach(function (entity) { self.addMover(entity); });
    });
  }

  // 0 = Luft, 1 = fest, 2 = sperrt nicht, trägt aber: Was im Spiel aufgeht, wegfährt, gebaut oder gesprengt wird,
  // soll niemanden aussperren. Darauf stehen und daran klettern geht trotzdem.
  function moverKind(entity) {
    var name = entity.classname, flags = parseInt(entity.spawnflags, 10) || 0;
    if (entity.hidden) return 0;             // beim Start noch nicht gebaut, also auch nicht zu sehen
    if (name === 'script_mover') return (flags & 3) === 2 ? 2 : 0;
    if (/^func_(door|secret|constructible)/.test(name)) return 2;
    if (name === 'func_explosive') return flags & 1 ? 0 : 2;
    if (name === 'func_static') return flags & 1 ? 0 : 1;
    return /^func_(plat|button|rotating|bobbing|pendulum|train)/.test(name) ? 1 : 0;
  }

  Collision.prototype.addMover = function (entity) {
    var kind = moverKind(entity), model = /^\*\d+$/.test(entity.model) && (this.bsp.models || [])[entity.model.slice(1)];
    if (!kind || !model) return;
    var origin = Array.isArray(entity.origin) ? entity.origin : [0, 0, 0], i;
    var mover = { lo: add(model.min, origin, 1), hi: add(model.max, origin, 1), bodies: [] };
    var take = function (body) { body.floorOnly = kind === 2; if (body.contents & BLOCKS) mover.bodies.push(body); };
    for (i = 0; i < model.brushCount; i++) take(this.brushBody(this.bsp.brushes[model.brush + i], origin));
    for (i = 0; i < model.faceCount; i++) {
      var curve = this.curves[model.face + i];
      if (curve) curveBodies(curve.patch, origin).forEach(take);
    }
    if (mover.bodies.length) this.movers.push(mover);
  };

  Collision.prototype.brushBody = function (brush, origin) {
    var count = brush.brushSideCount, planes = new Float64Array(count * 4), flags = [], lo = [-1e9, -1e9, -1e9], hi = [1e9, 1e9, 1e9];
    for (var i = 0; i < count; i++) {
      var side = this.bsp.brushSides[brush.brushSide + i], plane = this.bsp.planes[side.plane], n = plane.normal;
      var distance = plane.distance + (origin ? dot(n, origin) : 0);
      planes.set([n[0], n[1], n[2], distance], i * 4);
      flags.push(this.bsp.surfaces[side.shader].flags);
      for (var a = 0; a < 3; a++) {
        if (n[a] === 1) hi[a] = Math.min(hi[a], distance);
        if (n[a] === -1) lo[a] = Math.max(lo[a], -distance);
      }
    }
    return { planes: planes, flags: flags, contents: this.bsp.surfaces[brush.shader].contents, lo: lo, hi: hi, curve: false, floorOnly: false, round: 0 };
  };

  // Strecke der Figur prüfen: wie im Spiel kein Kasten, sondern eine stehende Kapsel (oben und unten rund).
  // Ergebnis: fraction (1 = frei), end, normal, flags, inside (ganz im Festen), startInside
  Collision.prototype.trace = function (start, end, mins, maxs, mask) {
    var t = this.now = { fraction: 1, end: null, normal: [0, 0, 0], flags: 0, inside: false, startInside: false };
    var half = this.half = [(maxs[0] - mins[0]) / 2, (maxs[1] - mins[1]) / 2, (maxs[2] - mins[2]) / 2];
    var middle = [(maxs[0] + mins[0]) / 2, (maxs[1] + mins[1]) / 2, (maxs[2] + mins[2]) / 2];
    this.from = add(start, middle, 1);
    this.to = add(end, middle, 1);
    this.radius = Math.min(half[0], half[2]);
    this.stem = half[2] - this.radius;      // von der Mitte bis zur Mitte der oberen und unteren Rundung
    this.still = start[0] === end[0] && start[1] === end[1] && start[2] === end[2];
    this.point = !half[0] && !half[1] && !half[2];
    this.mask = mask;
    this.lo = [];
    this.hi = [];
    for (var i = 0; i < 3; i++) {
      this.lo[i] = Math.min(this.from[i], this.to[i]) - half[i] - 1;
      this.hi[i] = Math.max(this.from[i], this.to[i]) + half[i] + 1;
    }
    this.round++;
    this.walkTree(0);
    for (i = 0; i < this.movers.length; i++) {
      if (!this.overlaps(this.movers[i])) continue;
      for (var j = 0; j < this.movers[i].bodies.length && !(t.inside || t.fraction === 0); j++) this.touch(this.movers[i].bodies[j]);
    }
    t.end = t.fraction === 1 ? copy(end) : [0, 1, 2].map(function (a) { return start[a] + t.fraction * (end[a] - start[a]); });
    return t;
  };

  // Alle Blätter, die der Kasten um die bewegte Kapsel berühren kann, das nähere zuerst
  Collision.prototype.walkTree = function (index) {
    var bsp = this.bsp, half = this.half, t = this.now;
    while (index >= 0) {
      var node = bsp.nodes[index], plane = bsp.planes[node.plane], n = plane.normal;
      var d1 = dot(n, this.from) - plane.distance, d2 = dot(n, this.to) - plane.distance;
      var axial = n[0] === 1 || n[1] === 1 || n[2] === 1;
      var reach = 1 + (axial ? n[0] * half[0] + n[1] * half[1] + n[2] * half[2] : half[0] + half[1] + half[2]);
      if (d1 >= reach && d2 >= reach) index = node.children[0];
      else if (d1 < -reach && d2 < -reach) index = node.children[1];
      else {
        var first = d1 < d2 ? 1 : 0;
        this.walkTree(node.children[first]);
        if (t.inside || t.fraction === 0) return;
        index = node.children[1 - first];
      }
    }
    var leaf = bsp.leaves[-1 - index], i;
    for (i = 0; i < leaf.leafBrushCount; i++) {
      var id = bsp.leafBrushes[leaf.leafBrush + i];
      this.touch(this.bodies[id] || (this.bodies[id] = this.brushBody(bsp.brushes[id])));
      if (t.inside || t.fraction === 0) return;
    }
    if (this.point) return;
    for (i = 0; i < leaf.leafFaceCount; i++) {
      var curve = this.curves[bsp.leafFaces[leaf.leafFace + i]];
      if (!curve || curve.round === this.round) continue;
      curve.round = this.round;
      if (!this.overlaps(curve.patch, this.still ? 64 : 1)) continue;
      if (!curve.bodies) curve.bodies = curveBodies(curve.patch);
      for (var j = 0; j < curve.bodies.length; j++) this.touch(curve.bodies[j]);
      if (t.inside || t.fraction === 0) return;
    }
  };

  Collision.prototype.overlaps = function (body, margin) {
    var lo = this.lo, hi = this.hi;
    margin = margin || 0;
    for (var i = 0; i < 3; i++) if (body.lo[i] - margin > hi[i] || body.hi[i] + margin < lo[i]) return false;
    return true;
  };

  Collision.prototype.touch = function (body) {
    if (body.round === this.round) return;
    body.round = this.round;
    if (!(body.contents & this.mask) || !body.flags.length || !this.overlaps(body)) return;
    var p = body.planes, from = this.from, to = this.to, radius = this.radius, stem = this.stem, t = this.now;
    var enter = -1, leave = 1, hit = -1, startOut = false, endOut = false;
    for (var i = 0, k = 0; k < p.length; i++, k += 4) {
      var x = p[k], y = p[k + 1], z = p[k + 2];
      // Ebene um die Kapsel nach außen schieben, dann genügt deren Mitte
      var distance = p[k + 3] + radius + Math.abs(z) * stem;
      var d1 = x * from[0] + y * from[1] + z * from[2] - distance;
      var d2 = this.still ? d1 : x * to[0] + y * to[1] + z * to[2] - distance;
      if (d1 > 0) startOut = true;
      if (d2 > 0) endOut = true;
      if (d1 > 0 && (d2 >= GAP || d2 >= d1)) return;
      if (d1 <= 0 && d2 <= 0) continue;
      if (d1 > d2) {
        var f = Math.max(0, (d1 - GAP) / (d1 - d2));
        if (f > enter) { enter = f; hit = i; }
      } else {
        leave = Math.min(leave, (d1 + GAP) / (d1 - d2));
      }
    }
    if (!startOut) {
      if (body.floorOnly || (body.curve && !this.still)) return;
      t.startInside = true;
      if (!endOut) { t.inside = true; t.fraction = 0; }
      return;
    }
    if (enter >= leave || enter < 0 || enter >= t.fraction) return;
    if (body.curve && hit === body.flags.length - 1) return;     // gebogene Flächen halten nur von vorn auf
    if (body.floorOnly && p[hit * 4 + 2] < WALKABLE && !(body.flags[hit] & LADDER)) return;
    t.fraction = enter;
    t.normal = [p[hit * 4], p[hit * 4 + 1], p[hit * 4 + 2]];
    t.flags = body.flags[hit];
  };

  Collision.prototype.leafAt = function (point) {
    var index = 0;
    while (index >= 0) {
      var node = this.bsp.nodes[index], plane = this.bsp.planes[node.plane];
      index = node.children[dot(plane.normal, point) - plane.distance < 0 ? 1 : 0];
    }
    return this.bsp.leaves[-1 - index];
  };

  // Was ist an diesem Punkt: Wasser, Festes ...
  Collision.prototype.contentsAt = function (point) {
    var leaf = this.leafAt(point), contents = 0;
    for (var i = 0; i < leaf.leafBrushCount; i++) {
      var id = this.bsp.leafBrushes[leaf.leafBrush + i], body = this.bodies[id] || (this.bodies[id] = this.brushBody(this.bsp.brushes[id]));
      var p = body.planes, inside = p.length > 0;
      for (var k = 0; inside && k < p.length; k += 4) inside = p[k] * point[0] + p[k + 1] * point[1] + p[k + 2] * point[2] <= p[k + 3];
      if (inside) contents |= body.contents;
    }
    return contents;
  };

  // ── Gebogene Flächen ──────────────────────────────────────────────────────
  // Das Spiel stößt nicht gegen die Kurve, sondern gegen ein Gitter, das höchstens 16 Einheiten abweicht.
  // Jede Masche wird ein flacher Körper, dessen Rand an den Ebenen der Nachbarn liegt.

  function flatten(columns) {
    var out = [columns[0]];
    function split(a, b, c, depth) {
      var bent = a.some(function (p, j) { return length(add(add(add([0, 0, 0], b[j], 2), p, -1), c[j], -1)) / 4 >= 16; });
      if (!bent || depth > 5) return out.push(c);
      var half = function (p, q) { return p.map(function (v, j) { return add(add([0, 0, 0], v, 0.5), q[j], 0.5); }); };
      var ab = half(a, b), bc = half(b, c), middle = half(ab, bc);
      split(a, ab, middle, depth + 1);
      split(middle, bc, c, depth + 1);
    }
    for (var i = 0; i + 2 < columns.length; i += 2) split(columns[i], columns[i + 1], columns[i + 2], 0);
    return out.filter(function (column, i) {
      if (i && column.every(function (p, j) { return near(p, out[i - 1][j], 0.1); })) { out[i] = out[i - 1]; return false; }
      return true;
    });
  }

  function transpose(grid) { return grid[0].map(function (_, j) { return grid.map(function (column) { return column[j]; }); }); }
  function isRing(grid) { return grid[0].every(function (p, j) { return near(p, grid[grid.length - 1][j], 0.1); }); }

  function curveBodies(patch, origin) {
    var columns = [], planes = [], bodies = [], i, j;
    for (i = 0; i < patch.width; i++) {
      columns.push([]);
      for (j = 0; j < patch.height; j++) columns[i].push(add(patch.points[j * patch.width + i], origin || [0, 0, 0], 1));
    }
    var ringJ = isRing(columns), rows = transpose(flatten(columns)), ringI = isRing(rows), grid = flatten(rows);
    var width = grid.length - 1, height = grid[0].length - 1;

    // Ebene durch drei Punkte; fast gleiche werden eine
    function plane(a, b, c) {
      var n = unit(cross(add(c, a, -1), add(b, a, -1)));
      if (!n[0] && !n[1] && !n[2]) return null;
      for (var k = 0; k < planes.length; k++) {
        var p = planes[k];
        if (dot(n, p) >= 0 && Math.abs(dot(a, p) - p[3]) <= 0.1 && Math.abs(dot(b, p) - p[3]) <= 0.1 && Math.abs(dot(c, p) - p[3]) <= 0.1) return p;
      }
      n.push(dot(a, n));
      planes.push(n);
      return n;
    }

    var cells = [];
    for (i = 0; i < width; i++) {
      cells.push([]);
      for (j = 0; j < height; j++) {
        cells[i].push([plane(grid[i][j], grid[i + 1][j], grid[i + 1][j + 1]), plane(grid[i + 1][j + 1], grid[i][j + 1], grid[i][j])]);
      }
    }
    function neighbour(i, j, half) {
      if (ringI) i = (i + width) % width;
      if (ringJ) j = (j + height) % height;
      return cells[i] && cells[i][j] ? cells[i][j][half] : null;
    }

    for (i = 0; i < width; i++) for (j = 0; j < height; j++) {
      var a = grid[i][j], b = grid[i + 1][j], c = grid[i + 1][j + 1], d = grid[i][j + 1];
      var one = cells[i][j][0], two = cells[i][j][1];
      if (!one && !two) continue;
      var edge = function (p, q, next, own) {
        return next && next !== own ? next : plane(p, q, add(p, own || one || two, 4));
      };
      var top = edge(a, b, neighbour(i, j - 1, 1), one), right = edge(b, c, neighbour(i + 1, j, 1), one);
      var bottom = edge(c, d, neighbour(i, j + 1, 0), two), left = edge(d, a, neighbour(i - 1, j, 0), two);
      if (one === two) addFacet([a, b, c, d], one, [top, right, bottom, left]);
      else {
        if (one) addFacet([a, b, c], one, [top, right, two || bottom || edge(c, a, null, one)]);
        if (two) addFacet([c, d, a], two, [bottom, left, one || top || edge(a, c, null, two)]);
      }
    }

    // Ebene im gemeinsamen Vorrat: dieselbe oder dieselbe umgedreht, sonst neu
    function same(p, q) { return near(p, q, 0.0001) && Math.abs(p[3] - q[3]) < 0.02; }
    function turned(p) { return [-p[0], -p[1], -p[2], -p[3]]; }
    function shared(p) {
      for (var k = 0; k < planes.length; k++) if (same(planes[k], p) || same(planes[k], turned(p))) return planes[k];
      planes.push(p);
      return p;
    }
    // Vieleck an einer Ebene abschneiden, behalten wird, was dahinter liegt
    function clip(points, p) {
      var d = points.map(function (q) { return dot(p, q) - p[3]; }), out = [];
      if (Math.max.apply(null, d) <= 0.1) return points;
      points.forEach(function (q, k) {
        var next = (k + 1) % points.length;
        if (d[k] <= 0.1) out.push(q);
        if ((d[k] > 0.1 && d[next] < -0.1) || (d[k] < -0.1 && d[next] > 0.1)) out.push(add(q, add(points[next], q, -1), d[k] / (d[k] - d[next])));
      });
      return Math.min.apply(null, d) < -0.1 ? out : [];
    }

    function addFacet(points, surface, borders) {
      var sides = [surface], used = borders.slice(), lo = [], hi = [], axis, sign, k;
      var ahead = function (p) { return points.map(function (q) { return dot(p, q) - p[3]; }); };
      for (k = 0; k < borders.length; k++) {
        if (!borders[k]) return;
        var d = ahead(borders[k]), front = Math.max.apply(null, d) > 0.1, back = Math.min.apply(null, d) < -0.1;
        if (!front && !back) return;
        sides.push(front && !back ? turned(borders[k]) : borders[k]);
      }
      // Die Masche ist das Stück ihrer Ebene zwischen den Rändern
      var up = Math.abs(surface[2]) > Math.max(Math.abs(surface[0]), Math.abs(surface[1])) ? [1, 0, 0] : [0, 0, 1];
      var across = unit(add(up, surface, -dot(up, surface))), other = cross(across, surface), middle = add([0, 0, 0], surface, surface[3]);
      points = [[1, -1], [1, 1], [-1, 1], [-1, -1]].map(function (c) { return add(add(middle, across, c[0] * 65535), other, c[1] * 65535); });
      for (k = 1; k < sides.length && points.length; k++) if (sides[k] !== surface) points = clip(points, sides[k]);
      if (points.length < 3) return;
      for (axis = 0; axis < 3; axis++) {
        var values = points.map(function (p) { return p[axis]; });
        lo.push(Math.min.apply(null, values));
        hi.push(Math.max.apply(null, values));
      }
      // Der Quader des Spielers braucht auch waagerechte, senkrechte und an den Kanten schräge Grenzen.
      // Zählt eine Ebene aus dem Vorrat schon in diese Richtung, lässt das Spiel die Grenze weg, gleich in welchem Abstand.
      for (axis = 0; axis < 3; axis++) for (sign = -1; sign <= 1; sign += 2) {
        var flat = [0, 0, 0, sign > 0 ? hi[axis] : -lo[axis]];
        flat[axis] = sign;
        if (same(flat, surface) || same(turned(flat), surface) || used.some(function (p) { return p[axis] * sign >= 0.9999; })) {
          (sign > 0 ? hi : lo)[axis] = sign * 1e9;    // ohne eigene Grenze kann die Masche hier weiter reichen
          continue;
        }
        sides.push(flat);
        used.push(shared(flat));
      }
      for (k = 0; k < points.length; k++) {
        var along = add(points[k], points[(k + 1) % points.length], -1);
        if (length(along) < 0.5) continue;
        along = unit(along);
        if (along.some(function (v) { return Math.abs(v) > 0.9999; })) continue;
        for (axis = 0; axis < 3; axis++) for (sign = -1; sign <= 1; sign += 2) {
          var way = [0, 0, 0];
          way[axis] = sign;
          var bevel = cross(along, way);
          if (length(bevel) < 0.5) continue;
          bevel = unit(bevel);
          bevel.push(dot(points[k], bevel));
          var distances = ahead(bevel), back2 = turned(bevel);
          if (Math.max.apply(null, distances) > 0.1 || Math.min.apply(null, distances) > -0.1) continue;
          if (sides.some(function (q) { return same(bevel, q) || same(back2, q); })) continue;
          sides.push(bevel);
          used.push(shared(bevel));
        }
      }
      sides.push(turned(surface));
      bodies.push({ planes: Float64Array.from([].concat.apply([], sides)), flags: sides.map(function () { return patch.flags; }), contents: patch.contents, lo: lo, hi: hi, curve: true, floorOnly: false, round: 0 });
    }
    return bodies;
  }

  // ── Spielfigur ────────────────────────────────────────────────────────────

  function BSPWalk(bspTree, entities) {
    this.world = new Collision(bspTree.bsp, entities);
    this.mins = [-HALF, -HALF, FEET];
    this.maxs = [HALF, HALF, HEAD];
    this.safe = null;       // hierhin zurück nach einem Sturz aus der Map
    this.reset([0, 0, 0]);
  }

  BSPWalk.prototype.reset = function (origin) {
    this.origin = copy(origin);
    this.velocity = [0, 0, 0];
    this.time = 0;
    this.rest = 0;
    this.ground = null;     // berührte Fläche, auch wenn sie zum Stehen zu steil ist
    this.walking = false;
    this.airborne = true;
    this.crouched = this.jumpHeld = this.onLadder = false;
    this.eyes = EYES;
    this.maxs[2] = HEAD;
    this.speed = 0;
    this.water = 0;         // 0 trocken, 1 Füße, 2 Bauch, 3 Kopf
    this.liquid = 0;
    this.lastJump = -JUMP_PAUSE;
    this.hold = 0;          // kurz nach harter Landung oder beim Sprung aus dem Wasser
    this.waterJump = false;
    this.stamina = this.stamina === undefined ? STAMINA : this.stamina;
    this.safeNext = null;
    this.safeTime = 0;
    // Kamera: jede Bewegung mit Startzeit und Größe
    this.bob = 0;
    this.lastBob = { part: 0, left: false };
    this.stepped = { time: -1e6, size: 0 };
    this.ducked = { time: -1e6, size: 0 };
    this.landed = { time: -1e6, size: 0 };
    this.eye = null;
    this.look({ yaw: 0, pitch: 0 });
    this.before = this.after;
    this.blend(1);
  };

  // Wechsel aus dem Flug: freien Platz in der Nähe suchen, nicht zu hoch über dem Boden anfangen
  BSPWalk.prototype.place = function (eye) {
    var around = [[0, 0, 1], [1, 0, 0], [-1, 0, 0], [0, 1, 0], [0, -1, 0], [0, 0, -1], [1, 1, 0], [-1, 1, 0], [1, -1, 0], [-1, -1, 0], [1, 0, 1], [-1, 0, 1], [0, 1, 1], [0, -1, 1]];
    var start = [eye[0], eye[1], eye[2] - EYES], spot = this.landing(start);
    for (var far = 16; !spot && far <= 160; far += 16) {
      for (var i = 0; !spot && i < around.length; i++) spot = this.landing(add(start, around[i], far));
    }
    // Über oder neben der Map: das nächste Stück darunter nehmen
    for (var z = start[2] - 64; !spot && z > this.world.floor; z -= 64) spot = this.landing([start[0], start[1], z]);
    this.reset(spot || (this.safe && this.landing(this.safe)) || start);
  };

  BSPWalk.prototype.landing = function (origin) {
    this.maxs[2] = HEAD;
    if (!this.inMap(origin) || this.trace(origin, origin).inside) return null;
    var down = this.world.trace(origin, [origin[0], origin[1], this.world.floor - 64], this.mins, this.maxs, BLOCKS | LIQUID);
    if (down.fraction === 1 || !this.inMap(down.end)) return null;
    return [origin[0], origin[1], Math.min(origin[2], down.end[2] + DROP)];
  };

  // Außerhalb der Wände liegt kein sichtbarer Bereich
  BSPWalk.prototype.inMap = function (point) { return this.world.leafAt(point).cluster >= 0; };

  // Bildzeit in feste Schritte teilen und dazwischen gleiten. Gibt die Zahl der Schritte zurück.
  BSPWalk.prototype.advance = function (seconds, input) {
    this.rest += seconds * 1000;
    var steps = Math.floor(this.rest / STEP_MS);
    this.rest -= steps * STEP_MS;
    steps = Math.min(steps, MAX_STEPS);
    for (var i = 0; i < steps; i++) {
      this.step(input);
      if (this.origin[2] < this.world.floor - 64) this.reset(this.safe || this.origin);
      this.before = this.after;
      this.look(input);
    }
    this.blend(this.rest / STEP_MS);
    return steps;
  };

  BSPWalk.prototype.trace = function (from, to) { return this.world.trace(from, to, this.mins, this.maxs, BLOCKS); };

  // Ein Schritt von 8 ms
  BSPWalk.prototype.step = function (input) {
    var cosPitch = Math.cos(input.pitch);
    this.time += STEP_MS;
    this.forward = [Math.cos(input.yaw) * cosPitch, Math.sin(input.yaw) * cosPitch, -Math.sin(input.pitch)];
    this.right = [Math.sin(input.yaw), -Math.cos(input.yaw), 0];
    this.input = input;
    this.up = (input.jump ? 1 : 0) - (input.crouch ? 1 : 0);
    this.fast = input.sprint && this.stamina > 50;
    this.start = { origin: copy(this.origin), fall: this.velocity[2] };
    if (this.up <= 0) this.jumpHeld = false;

    this.findWater();
    this.findPosture();
    this.findGround();
    this.findLadder();
    if (this.hold) {
      this.hold = Math.max(0, this.hold - STEP_MS);
      if (!this.hold) this.waterJump = false;
    }

    if (this.climbing) this.climb();
    else if (this.waterJump) this.leapOut();
    else if (this.water > 1) this.swim();
    else if (this.walking) this.walk();
    else this.fly();

    this.useStamina();
    this.findGround();
    this.findWater();
    this.countSteps();
    this.velocity = this.velocity.map(toWhole);
    this.rememberSafePlace();
  };

  // ── Lage feststellen ──

  BSPWalk.prototype.findWater = function () {
    var o = this.origin, height = this.eyes - FEET, self = this;
    var at = function (above) { return self.world.contentsAt([o[0], o[1], o[2] + FEET + above]) & LIQUID; };
    this.water = 0;
    this.liquid = at(1);
    if (this.liquid) this.water = !at(Math.floor(height / 2)) ? 1 : !at(height) ? 2 : 3;
  };

  BSPWalk.prototype.findPosture = function () {
    var before = this.eyes;
    if (this.up < 0 && !this.onLadder) this.crouched = true;
    else if (this.crouched) {
      this.maxs[2] = HEAD;
      if (!this.trace(this.origin, this.origin).inside) this.crouched = false; // nur aufstehen, wo Platz ist
    }
    this.maxs[2] = this.crouched ? HEAD_CROUCHED : HEAD;
    this.eyes = this.crouched ? EYES_CROUCHED : EYES;
    if (this.eyes !== before) this.ducked = { time: this.time, size: this.eyes - before };
  };

  BSPWalk.prototype.findGround = function () {
    var below = add(this.origin, [0, 0, -1], 0.25), t = this.trace(this.origin, below);
    if (t.inside) t = this.freeFromSolid(below);
    this.walking = false;
    this.ground = null;
    // Steil nach oben weg (Sprung, Rampe): kein Bodenkontakt
    if (!t || t.fraction === 1 || (this.velocity[2] > 0 && dot(this.velocity, t.normal) > 10)) {
      this.airborne = true;
      return;
    }
    this.ground = t;
    if (t.normal[2] < WALKABLE) {
      this.airborne = true;
      return;
    }
    this.walking = true;
    if (this.waterJump) { this.waterJump = false; this.hold = 0; }
    if (this.airborne) {
      this.land();
      if (this.start.fall < -200) this.hold = 250;
    }
    this.airborne = false;
  };

  // Knapp im Festen: Wenn einen Hauch daneben Platz ist, weitermachen
  BSPWalk.prototype.freeFromSolid = function (below) {
    for (var i = 0; i < 27; i++) {
      var beside = add(this.origin, [Math.floor(i / 9) - 1, Math.floor(i / 3) % 3 - 1, i % 3 - 1], 1);
      if (!this.trace(beside, beside).inside) return this.trace(this.origin, below);
    }
    return null;
  };

  BSPWalk.prototype.land = function () {
    // Tempo genau beim Aufsetzen, dazwischen lag nur ein Teil des Schritts
    var hit = this.start.fall * this.start.fall - 2 * GRAVITY * (this.origin[2] - this.start.origin[2]);
    if (hit < 0) return;
    var force = hit * 0.0001 * [1, 0.5, 0.25, 0][this.water];
    if (force < 1) return;
    if (force > 7 && !(this.ground.flags & NODAMAGE)) {
      this.landed = { time: this.time, size: force > 77 ? 0 : force > 58 ? -24 : force > 38.75 ? -16 : -8 };
    }
    if (force > 38.75) this.velocity = [0, 0, 0];  // hier täte es im Spiel weh
    this.bob = 0;
  };

  BSPWalk.prototype.findLadder = function () {
    this.climbing = this.pullToLadder = false;
    if (this.hold) return;
    this.onLadder = false;
    var ahead = unit([this.forward[0], this.forward[1], 0]), reach = this.walking ? 1 : 48;
    var t = this.trace(this.origin, add(this.origin, ahead, reach));
    if (t.fraction === 1 || !(t.flags & LADDER)) return;
    this.ladder = t.normal;
    if (!this.walking && t.fraction * reach > 1) {
      // Noch ein Stück weg: nur wenn sie auch gerade vor den Füßen liegt, dann heranziehen
      var mins = [this.mins[0], this.mins[1], -1];
      t = this.world.trace(this.origin, add(this.origin, this.ladder, -reach), mins, this.maxs, BLOCKS);
      if (t.fraction === 1 || !(t.flags & LADDER)) return;
      this.pullToLadder = true;
    }
    this.onLadder = true;
    this.climbing = !this.walking || this.input.forward > 0;
  };

  // ── Fortbewegung ──

  // Gewünschtes Tempo bei vollem Ausschlag. Hoch und runter zählen mit, daher bremst gehaltenes Springen in der Luft.
  BSPWalk.prototype.topSpeed = function () {
    var f = this.input.forward, s = this.input.side, most = Math.max(Math.abs(f), Math.abs(s), Math.abs(this.up));
    return most ? SPEED * (this.fast ? SPRINT : RUN) * most / Math.sqrt(f * f + s * s + this.up * this.up) : 0;
  };

  BSPWalk.prototype.brake = function () {
    var v = this.velocity, speed = this.walking ? Math.sqrt(v[0] * v[0] + v[1] * v[1]) : length(v);
    if (speed < 1) { v[0] = v[1] = 0; return; }
    var loss = 0;
    if (this.water <= 1 && this.walking && !(this.ground.flags & SLICK)) loss += Math.max(speed, 100) * 6;
    loss += speed * this.water;
    if (this.climbing) loss += speed * 14;
    var keep = Math.max(0, speed - loss * DT) / speed;
    this.velocity = [v[0] * keep, v[1] * keep, v[2] * keep];
  };

  BSPWalk.prototype.push = function (direction, wanted, strength) {
    var missing = wanted - dot(this.velocity, direction);
    if (missing > 0) this.velocity = add(this.velocity, direction, Math.min(missing, strength * DT * wanted));
  };

  BSPWalk.prototype.wish = function (forward, right) { return add(add([0, 0, 0], forward, this.input.forward), right, this.input.side); };

  BSPWalk.prototype.walk = function () {
    if (this.jump()) {
      this.fly();
      this.stamina = Math.max(0, this.stamina - STAMINA_JUMP);
      this.lastJump = this.time;
      return;
    }
    this.brake();
    var n = this.ground.normal, slick = this.ground.flags & SLICK;
    var wish = this.wish(unit(slide([this.forward[0], this.forward[1], 0], n)), unit(slide(this.right, n)));
    var speed = length(wish) * this.topSpeed();
    if (this.crouched) speed = Math.min(speed, SPEED * CROUCH);
    if (this.water) speed = Math.min(speed, SPEED * (1 - (1 - (this.liquid & SLIME ? SLIME_SWIM : SWIM)) * this.water / 3));
    this.push(unit(wish), speed, slick ? 1 : 10);
    if (slick) this.velocity[2] -= GRAVITY * DT;
    // Der Schräge folgen, ohne Tempo zu verlieren
    var before = length(this.velocity), along = slide(this.velocity, n);
    if (!along[0] && !along[1]) { this.velocity = along; return; }
    this.velocity = add([0, 0, 0], unit(along), before);
    this.stepMove(false);
  };

  BSPWalk.prototype.jump = function () {
    if (this.time - this.lastJump < JUMP_PAUSE || this.up <= 0) return false;
    if (this.jumpHeld) { this.up = 0; return false; }   // Taste erst loslassen
    this.ground = null;
    this.walking = false;
    this.airborne = this.jumpHeld = true;
    this.velocity[2] = JUMP_SPEED;
    return true;
  };

  BSPWalk.prototype.fly = function () {
    this.brake();
    var wish = this.wish(unit([this.forward[0], this.forward[1], 0]), this.right);
    this.push(unit(wish), length(wish) * this.topSpeed(), 1);
    if (this.ground) this.velocity = slide(this.velocity, this.ground.normal); // steile Wand: abrutschen
    this.stepMove(true);
  };

  BSPWalk.prototype.swim = function () {
    if (this.jumpOut()) return this.leapOut();
    this.brake();
    var top = this.topSpeed(), slime = this.liquid & SLIME, wish = [0, 0, -60]; // ohne Eingabe langsam sinken
    if (top) {
      wish = add([0, 0, 0], this.wish(this.forward, this.right), top);
      wish[2] += top * this.up;
    }
    this.push(unit(wish), Math.min(length(wish), SPEED * (slime ? SLIME_SWIM : SWIM)), slime ? 2 : 4);
    if (this.ground && dot(this.velocity, this.ground.normal) < 0) {
      var before = length(this.velocity);
      this.velocity = add([0, 0, 0], unit(slide(this.velocity, this.ground.normal)), before);
    }
    this.slideMove(false);
  };

  // Am Beckenrand aus dem Wasser springen: vorn fest, darüber frei
  BSPWalk.prototype.jumpOut = function () {
    if (this.hold || this.water !== 2) return false;
    var spot = add(this.origin, unit([this.forward[0], this.forward[1], 0]), 30);
    spot[2] += 4;
    if (!(this.world.contentsAt(spot) & SOLID)) return false;
    spot[2] += 16;
    if (this.world.contentsAt(spot)) return false;
    this.velocity = [this.forward[0] * 200, this.forward[1] * 200, 350];
    this.waterJump = true;
    this.hold = 2000;
    return true;
  };

  BSPWalk.prototype.leapOut = function () {
    this.stepMove(true);
    this.velocity[2] -= GRAVITY * DT;
    if (this.velocity[2] < 0) { this.waterJump = false; this.hold = 0; }
  };

  BSPWalk.prototype.climb = function () {
    if (this.pullToLadder) { this.velocity[0] = this.ladder[0] * -200; this.velocity[1] = this.ladder[1] * -200; }
    // Blick geradeaus oder hoch: nach oben, deutlich nach unten: abwärts
    var lift = Math.max(-1, Math.min(1, (this.forward[2] + 0.5) * 2.5)), top = this.topSpeed();
    var n = this.ladder, side = unit([n[1], -n[0], 0]);
    if (dot(n, this.forward) < 0) side = [-side[0], -side[1], 0];
    var wish = add([0, 0, 0.9 * lift * top * this.input.forward], side, 0.5 * top * this.input.side);
    this.brake();
    var v = this.velocity;
    if (Math.abs(v[0]) < 1) v[0] = 0;
    if (Math.abs(v[1]) < 1) v[1] = 0;
    this.push(unit(wish), length(wish), 10);
    v = this.velocity;
    if (!wish[2]) v[2] = v[2] > 0 ? Math.max(0, v[2] - GRAVITY * DT) : Math.min(0, v[2] + GRAVITY * DT);
    this.stepMove(false);
  };

  // An Hindernissen entlanggleiten. false = ohne Berührung angekommen
  BSPWalk.prototype.slideMove = function (falling) {
    var wanted = copy(this.velocity), planes = [], left = DT, bumps = 4, nudged = false, final = [0, 0, 0], i, j, k;
    if (falling) {
      // Erst mit dem mittleren Tempo des Schritts bewegen, danach gilt das volle
      final = copy(this.velocity);
      final[2] -= GRAVITY * DT;
      wanted[2] = final[2];
      this.velocity[2] = (this.velocity[2] + final[2]) / 2;
      if (this.ground) this.velocity = slide(this.velocity, this.ground.normal);
    }
    if (this.ground) planes.push(this.ground.normal);
    planes.push(unit(this.velocity));

    for (var bump = 0; bump < bumps; bump++) {
      var t = this.trace(this.origin, add(this.origin, this.velocity, left));
      if (t.inside) { this.velocity[2] = 0; return true; }
      if (t.fraction > 0) this.origin = t.end;
      if (t.fraction === 1) break;
      left -= left * t.fraction;
      if (planes.length >= 5) { this.velocity = [0, 0, 0]; return true; }

      // Dieselbe Fläche noch einmal: leicht davon wegdrücken
      if (planes.some(function (p) { return dot(t.normal, p) > 0.99; })) {
        if (nudged) this.origin = this.trace(this.origin, add(this.origin, t.normal, 1)).end;
        else { this.velocity = add(this.velocity, t.normal, 1); nudged = true; bumps++; }
        continue;
      }
      planes.push(t.normal);

      for (i = 0; i < planes.length; i++) {
        if (dot(this.velocity, planes[i]) >= 0.1) continue;
        var way = slide(this.velocity, planes[i]), end = slide(final, planes[i]);
        for (j = 0; j < planes.length; j++) {
          if (j === i || dot(way, planes[j]) >= 0.1) continue;
          way = slide(way, planes[j]);
          end = slide(end, planes[j]);
          if (dot(way, planes[i]) >= 0) continue;
          // Ecke aus zwei Flächen: an der Kante entlang
          var crease = unit(cross(planes[i], planes[j]));
          way = add([0, 0, 0], crease, dot(crease, this.velocity));
          end = add([0, 0, 0], crease, dot(crease, final));
          for (k = 0; k < planes.length; k++) {
            if (k !== i && k !== j && dot(way, planes[k]) < 0.1) { this.velocity = [0, 0, 0]; return true; }
          }
        }
        this.velocity = way;
        final = end;
        break;
      }
    }
    if (falling) this.velocity = final;
    if (this.hold) this.velocity = wanted;
    return bump !== 0;
  };

  // Wie slideMove, steigt aber Stufen bis 18 Einheiten hinauf
  BSPWalk.prototype.stepMove = function (falling) {
    var origin = copy(this.origin), velocity = copy(this.velocity);
    if (!this.slideMove(falling)) return;
    var t = this.trace(origin, add(origin, [0, 0, -1], STEP_HEIGHT));
    if (this.velocity[2] > 0 && (t.fraction === 1 || t.normal[2] < WALKABLE)) return;
    var raised = add(origin, [0, 0, 1], STEP_HEIGHT);
    if (this.trace(raised, raised).inside) return;
    this.origin = raised;
    this.velocity = velocity;
    this.slideMove(falling);
    t = this.trace(this.origin, add(this.origin, [0, 0, -1], STEP_HEIGHT));
    if (!t.inside) this.origin = t.end;
    if (t.fraction < 1) this.velocity = slide(this.velocity, t.normal);
    var height = this.origin[2] - origin[2];
    if (height > 2) {
      var size = height < 7 ? 4 : height < 11 ? 8 : height < 15 ? 12 : 16;
      this.stepped = { time: this.time, size: Math.min(32, size + this.fading(this.stepped, 200)) };
    }
  };

  // ── Ausdauer, Schritte, sicherer Ort ──

  BSPWalk.prototype.useStamina = function () {
    if (this.input.sprint && (this.input.forward || this.input.side) && !this.crouched) {
      this.stamina = Math.max(0, this.stamina - 5000 * DT);
    } else {
      this.stamina += 500 * DT;
      if (this.stamina > 5000) this.stamina += 500 * DT;
      this.stamina = Math.min(STAMINA, this.stamina);
    }
  };

  BSPWalk.prototype.countSteps = function () {
    var speed = this.speed = Math.sqrt(this.velocity[0] * this.velocity[0] + this.velocity[1] * this.velocity[1]);
    if (this.water > 2 || this.airborne) return;
    if (this.input.forward || this.input.side) this.bob = Math.floor(this.bob + (this.crouched ? 0.5 : 0.4) * STEP_MS) & 255;
    else if (speed < 5) this.bob = 0;
  };

  BSPWalk.prototype.rememberSafePlace = function () {
    if (!this.walking || this.time - this.safeTime < 1000) return;
    this.safeTime = this.time;
    // Über die Dächer nach draußen geraten: zurück
    if (!this.inMap(this.origin)) { if (this.safe && this.inMap(this.safe)) this.reset(this.safe); return; }
    if (this.crouched) return;      // im Stehen wäre man dort vielleicht im Festen
    this.safe = this.safeNext || this.safe || copy(this.origin);
    this.safeNext = copy(this.origin);
  };

  // ── Kamera ──

  BSPWalk.prototype.forward = [1, 0, 0];
  BSPWalk.prototype.calm = false;           // true = ohne Wippen und Neigen

  // Was von einer Kamerabewegung nach ihrer Dauer noch übrig ist
  BSPWalk.prototype.fading = function (change, duration) { return change.size * Math.max(0, 1 - (this.time - change.time) / duration); };

  BSPWalk.prototype.look = function (input) {
    var v = this.velocity, pitch = 0, roll = 0, rise = 0, degrees = Math.PI / 180;
    if (!this.calm) {
      var speed = Math.sqrt(v[0] * v[0] + v[1] * v[1]);
      var part = Math.abs(Math.sin((this.bob & 127) / 127 * Math.PI)), left = this.bob > 127;
      rise = Math.min(6, part * speed * 0.005);
      if (this.bob) this.lastBob = { part: part, left: left };
      else if (this.lastBob.part > 0) {     // nach dem Stehenbleiben zurück zur Mitte
        this.lastBob.part -= 0.005 * STEP_MS;
        part = this.lastBob.part;
        left = this.lastBob.left;
      }
      var sway = part * 0.002 * Math.max(200, speed) * (this.crouched ? 3 : 1);
      pitch = sway + 0.002 * dot(v, this.forward);
      roll = (left ? -sway : sway) + 0.005 * (v[0] * Math.sin(input.yaw) - v[1] * Math.cos(input.yaw));
    }
    var age = this.time - this.landed.time;
    var dip = this.landed.size * (age < 150 ? age / 150 : Math.max(0, 1 - (age - 150) / 300));
    this.after = {
      eye: add(this.origin, [0, 0, 1], this.eyes - this.fading(this.ducked, 100) - this.fading(this.stepped, 200) + dip + rise),
      pitch: pitch * degrees,
      roll: roll * degrees
    };
  };

  BSPWalk.prototype.blend = function (part) {
    var a = this.before, b = this.after;
    this.eye = add(a.eye, add(b.eye, a.eye, -1), part);
    this.viewPitch = a.pitch + (b.pitch - a.pitch) * part;
    this.viewRoll = a.roll + (b.roll - a.roll) * part;
  };

  BSPWalk.MAX_STAMINA = STAMINA;
  global.BSPWalk = BSPWalk;

})(typeof window === 'undefined' ? globalThis : window);
