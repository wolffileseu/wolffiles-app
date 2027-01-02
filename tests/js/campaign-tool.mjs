// Aufruf: node tests/js/campaign-tool.mjs (ohne node übersprungen, siehe tests/Feature/CampaignCreatorTest.php)
import assert from 'node:assert/strict';
import { deflateRawSync } from 'node:zlib';

await import('../../public/js/campaign-tool.js');
const T = globalThis.CampaignTool;
const maps = (...names) => names.map((map) => ({ map, stock: true }));
const state = (o = {}) => T.clean({ game: 'et', mode: 'campaign', pack: 'Mein Päckchen', campaigns: [{ name: '^1Süd^7front', desc: 'Zeile "eins"\nZeile\\zwei', maps: maps('oasis', 'battery') }], ...o });
const codes = (s) => T.check(s).map((w) => w.code);
const tests = {
    'schreibt eine Kampagne, die derselbe Leser wieder versteht'() {
        const text = T.campaignFile(state()), { campaigns, problems } = T.parseCampaigns(text);
        assert.deepEqual(problems, []);
        assert.deepEqual(campaigns, [{ name: '^1Sued^7front', short: 'cmp_suedfront', desc: "Zeile 'eins'\nZeile/zwei", tc: [374, 374], maps: ['oasis', 'battery'] }]);
        assert.ok(text.startsWith('{') && /^[\x09\x0a\x20-\x7e]*$/.test(text));
        assert.ok(text.indexOf('shortname') < text.indexOf('\tmaps')); // sonst kennt der Server die Maps nicht
    },
    'kein Text bricht aus dem Anführungszeichen aus'() {
        const evil = '"}\n{ name "x\\" ; quit // /* ^';
        const { campaigns, problems } = T.parseCampaigns(T.campaignFile(state({ campaigns: [{ name: evil, desc: evil, maps: maps('oasis') }, { name: '', desc: '\\', maps: maps('radar') }] })));
        assert.deepEqual([campaigns.length, problems.length, campaigns[1].maps[0]], [2, 0, 'radar']);
    },
    'baut die Kette für mehrere Kampagnen und beginnt mit der ersten Map'() {
        const cfg = T.cycleFile(state({ campaigns: [{ name: 'A', maps: maps('oasis', 'battery') }, { name: 'leer', maps: [] }, { name: 'B', maps: maps('radar') }] }));
        assert.match(cfg, /^set d1 "campaign cmp_a ; set nextcampaign vstr d2"$/m);
        assert.match(cfg, /^set d2 "campaign cmp_b ; set nextcampaign vstr d1"$/m);
        assert.match(cfg, /^set d_initial "set g_gametype 4 ; map oasis ; vstr d1"\nvstr d_initial$/m); // „map oasis“ allein startet North Africa
        for (const line of cfg.split('\n')) assert.ok(!line.startsWith('//') || !/[;"]/.test(line), line); // alte Server führen den Rest hinter ; aus
        assert.match(T.cycleFile(state()), /d1 "campaign cmp_suedfront ; set nextcampaign vstr d1"/);
    },
    'baut Rotationen für alle Spielmodi'() {
        const objective = T.cycleFile(state({ mode: 'objective' }));
        assert.match(objective, /set d1 "set g_gametype 2 ; map oasis ; set nextmap vstr d2"\nset d2 "set g_gametype 2 ; map battery ; set nextmap vstr d1"\n\nvstr d1/);
        assert.match(T.cycleFile(state({ mode: 'stopwatch' })), /map oasis ; set nextmap vstr d1b"\nset d1b "map_restart 0 ; set nextmap vstr d2"/);
        const rtcw = state({ game: 'rtcw', mode: 'stopwatch', campaigns: [{ maps: [{ map: 'mp_beach', stock: true, modes: [5, 6] }, { map: 'mp_destruction', stock: true, modes: [7] }] }] });
        assert.match(T.cycleFile(rtcw), /g_gametype 6 ; map mp_beach ; set nextmap vstr d1b/);
        assert.match(T.cycleFile(rtcw), /g_gametype 7 ; map mp_destruction ; set nextmap vstr d1"/); // kann nur Checkpoint
        assert.deepEqual([codes(rtcw), T.cfgName(rtcw)], [['other_mode'], 'objectivecycle.cfg']);
    },
    'nimmt \\n als neue Zeile und lange Mapnamen nur, soweit sie in einen Dateipfad passen'() {
        const s = state({ campaigns: [{ name: 'A\\nB', desc: 'eins\\nzwei', maps: ['oasis', 'x'.repeat(54), 'x'.repeat(55)] }] });
        assert.match(T.campaignFile(s), /"A B"[^]*"eins\*zwei"/);
        assert.deepEqual(codes(s), ['bad_map']);
    },
    'teilt ohne Verlust und begrenzt die ganze Liste'() {
        const s = state({ campaigns: Array(20).fill({ name: 'A', maps: ['oasis'] }) });
        s.campaigns[19].maps = maps(...Array(13).fill('radar'));
        T.fix(s, T.check(s).find((w) => w.code === 'too_many'));
        assert.equal(s.campaigns[19].maps.length, 13);
        assert.equal(T.allMaps(T.clean({ campaigns: Array(20).fill({ maps: Array(200).fill('m') }) })).length, 200);
    },
    'warnt vor Maps ohne .arena nur bei Kampagnen und nur, wenn es sicher ist'() {
        const list = [{ map: 'a', arena: false }, { map: 'b', arena: true }, { map: 'c' }];
        assert.deepEqual(codes(state({ campaigns: [{ name: 'A', maps: list }] })), ['no_arena']);
        assert.deepEqual(codes(state({ mode: 'objective', campaigns: [{ maps: list }] })), []);
    },
    'kein Schritt der Config wird zu lang'() {
        const long = 'x'.repeat(63), s = state({ mode: 'stopwatch', campaigns: [{ maps: Array(200).fill(long) }] });
        for (const line of T.cycleFile(s).split('\n')) assert.ok(line.length < 250);
        s.mode = 'campaign'; s.campaigns[0].short = 'y'.repeat(32);
        for (const line of T.cycleFile(s).split('\n')) assert.ok(line.length < 250);
    },
    'liest Rotationen zurück'() {
        for (const mode of ['objective', 'stopwatch', 'lms']) {
            const r = T.readText(T.cycleFile(state({ mode })));
            assert.deepEqual([r.kind, r.maps, r.type], ['cycle', ['oasis', 'battery'], T.MODES.et[mode]]);
        }
        const chain = T.readText('set a "map radar ; set nextmap vstr c"\nset b "map oasis; set nextmap vstr a" // x\nset c "map battery;set nextmap vstr b"\nvstr b');
        assert.deepEqual(chain.maps, ['oasis', 'radar', 'battery']);
        const stock = T.readText('set d1 "campaign cmpgn_northafrica ; set nextcampaign vstr d2"\nset d2 "campaign fremd ; set nextcampaign vstr d1"\nset d_initial "set g_gametype 4 ; map oasis ; set nextcampaign vstr d2"\nvstr d_initial');
        assert.deepEqual([stock.campaigns[0].maps, stock.problems], [['oasis', 'battery', 'goldrush'], [{ code: 'p_only_name', a: { name: 'fremd' } }]]);
        assert.deepEqual(T.readText('oasis, radar.bsp\nfueldump').maps, ['oasis', 'radar', 'fueldump']);
        assert.equal(T.readText('<b>!</b>').kind, 'none');
    },
    'liest Kampagnen wie das Spiel und sagt, was falsch ist'() {
        const r = T.parseCampaigns('// x\n{ NAME "a" "b" shortname "s" /* y */ maps "oasis; radar" next "z" blah mapTC 1 2 }\nmist { }');
        assert.deepEqual(r.campaigns[0], { name: 'ab', short: 's', desc: '', tc: [1, 2], maps: ['oasis', 'radar'] });
        assert.deepEqual(r.problems.map((p) => p.code), ['p_spaces', 'p_next', 'p_key', 'p_type', 'p_outside']);
        assert.deepEqual(T.parseCampaigns('{ name "offen\n type "wolfmp"').problems.map((p) => p.code), ['p_quote', 'p_brace']);
    },
    'findet jeden Fehler, und die Abhilfe behebt ihn'() {
        const s = state({ campaigns: [
            { name: '', short: 'cmpgn_northafrica', desc: 'ä'.repeat(900), tc: null, maps: [...Array(12)].map((_, i) => ({ map: 'map' + i })) },
            { name: 'n'.repeat(140), short: 'a b', maps: [{ map: 'bad;quit' }, { map: 'oasis' }, { map: 'OASIS' }, { map: 'nix', known: false }, { map: 'mp_x', game: 'rtcw', known: true }] },
            { name: 'x', maps: [] },
        ] });
        assert.deepEqual(new Set(codes(s)), new Set(['too_many', 'no_name', 'desc_long', 'no_tc', 'short_stock', 'name_long', 'short_bad', 'bad_map', 'unknown', 'other_game', 'twice', 'no_maps', 'chars']));
        for (let k = 0; k < 50; k++) {
            const w = T.check(s).find((x) => x.fix && x.fix !== 'search');
            if (!w) break;
            T.fix(s, w, 'Meine');
        }
        assert.deepEqual(codes(s).filter((c) => !['unknown', 'name_wide', 'desc_tall'].includes(c)), []);
        assert.deepEqual(s.campaigns.map((c) => c.maps.length), [10, 2, 2]);
        assert.deepEqual(codes(T.clean({})), ['empty', 'no_name']);
    },
    'geteilte Kampagnen erben keinen Schlüssel der Oberfläche'() {
        const s = state({ campaigns: [{ name: 'A', maps: [...Array(25)].map((_, i) => 'm' + i) }] });
        s.campaigns[0].k = 7;
        T.fix(s, T.check(s)[0]);
        assert.deepEqual(s.campaigns.map((c) => [c.k, c.maps.length]), [[7, 10], [undefined, 10], [undefined, 5]]);
    },
    'Dateinamen sind sicher'() {
        assert.deepEqual(['Mein Päckchen', '../../x', 'pak0', 'zz_top.pk3', '', '^1Rot ^7Weiß!', '...'].map(T.packName), ['mein_paeckchen', 'x', 'campaign_pak0', 'campaign_zz_top', 'my_campaign', 'rot_weiss', 'my_campaign']);
        assert.equal(T.cleanMap(' maps/Böse map.bsp'), 'Bsemap');
        assert.deepEqual(T.shorts(state({ campaigns: [{ name: 'A' }, { name: 'a!' }, { name: 'B', short: 'cmp_b' }, { name: 'b' }] })), ['cmp_a', 'cmp_a_2', 'cmp_b', 'cmp_b_2']);
    },
    'nennt pk3 nur, wenn sie bekannt sind'() {
        const f = T.needed(state({ campaigns: [{ maps: [{ map: 'oasis', stock: true }, { map: 'a', id: 5, pk3: 'x.pk3', size: 7 }, { map: 'b', id: 5, pk3: 'x.pk3', size: 7 }, { map: 'c', id: 6 }, { map: 'd' }] }] }));
        assert.deepEqual(f.map((x) => [x.id, x.maps, x.pk3s, x.unsure]), [[5, ['a', 'b'], ['x.pk3'], false], [6, ['c'], [], true], [null, ['d'], [], true]]);
    },
    'bricht Texte um und färbt sie'() {
        assert.deepEqual(T.lines('^1ab ^2cd*^^x', 3), [[{ c: '#FF0000', t: 'ab' }], [{ c: '#00FF00', t: 'cd' }], [{ c: '#00FF00', t: '^' }]]);
        assert.equal(T.lines('x'.repeat(50), 23).length, 3);
    },
    'teilt über den Link nur Texte und Namen'() {
        const s = state({ campaigns: [{ name: 'Łódź <b>', desc: 'ä', maps: [{ map: 'oasis', stock: true }, { map: 'x', id: 4, thumb: 'https://a/b' }] }] }), back = T.decode(T.encode(s));
        assert.deepEqual([back.campaigns[0].name, back.campaigns[0].maps.map((m) => [m.map, m.id, m.thumb])], ['Łódź <b>', [['oasis', null, null], ['x', null, null]]]);
        for (const bad of ['', '!!', 'AAAA', btoa('[1]'), btoa('[1,"et","campaign","",[[1,2,3,4,5]]]'), btoa('{"__proto__":1}'), 'x'.repeat(70000)]) assert.equal(T.decode(bad), null);
    },
    'übernimmt nur bekannte Felder'() {
        const m = T.cleanEntry({ map: 'a/b', thumb: 'javascript:alert(1)', slug: 5, id: '7', evil: 1, size: -4 });
        assert.deepEqual([m.map, m.thumb, m.slug, m.id, m.evil, m.size], ['b', null, null, 7, undefined, 0]);
        assert.equal(T.clean({ mode: 'constructor', campaigns: 'x' }).mode, 'campaign');
        assert.equal(T.cleanEntry({ map: 'a', thumb: '//evil.example/x' }).thumb, null);
        assert.deepEqual(T.clean({ campaigns: [{ tc: [99999, -5] }] }).campaigns[0].tc, [374, 0]);
    },
    async 'packt ein pk3 und liest es wieder'() {
        const s = state(), pk3 = T.zip([{ name: 'scripts/x.campaign', data: T.campaignFile(s) }]), r = await T.readFile('x.pk3', new Blob([pk3]));
        assert.deepEqual([r.kind, r.campaigns[0].maps], ['campaign', ['oasis', 'battery']]);
        const all = await T.readFile('alles.zip', new Blob([T.zip([{ name: 'x.pk3', data: pk3 }, { name: 'campaigncycle.cfg', data: T.cycleFile(s) }])]));
        assert.deepEqual([all.kind, all.campaigns.length], ['campaign', 1]);
        const map = await T.readFile('C:\\Meine Map.pk3', new Blob([T.zip([{ name: 'maps/neu.bsp', data: 'x' }, { name: 'maps/neu/lm.tga', data: 'x' }])]));
        assert.deepEqual([map.kind, map.maps, map.files], ['maps', ['neu'], { neu: 'Meine Map.pk3' }]);
        assert.equal(T.crc32(new TextEncoder().encode('123456789')), 0xcbf43926);
    },
    async 'entpackt komprimierte Dateien, aber keine Bomben'() {
        const plain = Buffer.alloc(5e6, 'a'), packed = deflateRawSync(plain), blob = new Blob([T.zip([{ name: 'a', data: new Uint8Array(packed) }])]);
        const [e] = await T.zipList(blob);
        assert.equal((await T.zipRead(blob, { ...e, method: 8 }, 6e6)).length, 5e6);
        await assert.rejects(T.zipRead(blob, { ...e, method: 8 }, 1e5));
        await assert.rejects(T.readFile('x.pk3', new Blob(['PK\x03\x04kaputt'])));
    },
    'bleibt bei Unsinn schnell'() {
        const t = Date.now();
        for (const x of [' ', '\n', '/*', '//', '"', '{', 'set a "', ';', '\\', '^']) T.readText(x.repeat(262144 / x.length));
        assert.ok(Date.now() - t < 5000, `${Date.now() - t} ms`);
    },
};
let failed = 0;
for (const [name, run] of Object.entries(tests)) {
    try { await run(); console.log('ok  ' + name); } catch (e) { failed++; console.log(`FEHLER ${name}\n${e.stack}`); }
}
process.exit(failed ? 1 : 0);
