<?php

use App\Filament\Pages\OmnibotReview;
use App\Models\File;
use App\Models\OmnibotSubmission;
use App\Services\Omnibot\Catalog;
use App\Services\Omnibot\GitHub;
use App\Services\Omnibot\Library;
use App\Services\Omnibot\ScriptFile;
use App\Services\Omnibot\WayFile;
use App\Services\OmnibotWaypointService;
use App\Support\WaypointFiles;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

const UNRAR = "\nunrar-free 0.1.1  Copyright (C) 2004  Ben Asselstine, Jeroen Dekkers\n\n\nExtracting from /tmp/ob_scan_x\n";

beforeEach(function () {
    app()->forgetInstance(Illuminate\Cache\RateLimiter::class); // beim Start schon mit dem Speicher "database" gebaut
    createFileTables();
    Schema::table('files', fn ($t) => $t->string('map_name_clean')->nullable());
    Schema::create('tracker_map_peaks', fn ($t) => [$t->id(), $t->integer('server_id'), $t->string('map_name'), $t->integer('peak')]);
    (require database_path('migrations/2027_01_02_160000_create_omnibot_tables.php'))->up();
    DB::table('categories')->insert(['id' => 10, 'slug' => 'maps', 'name' => 'Maps']);
    config(['services.omnibot' => ['github_repo' => 'wolffileseu/omnibot-waypoints', 'github_token' => 'testtesttest', 'clone_url' => null]]);
    $this->service = fn () => app(OmnibotWaypointService::class);
    $this->withoutVite()->withoutMiddleware(App\Http\Middleware\TrackUserActivity::class);
});

/** Freigegebener Upload mit einem Archiv aus Name => Inhalt. */
function botUpload(int $id, array $entries, string $game = 'ET'): File
{
    $tmp = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $data) {
        $zip->addFromString($name, $data);
    }
    $zip->close();
    Storage::disk('s3')->put("files/{$id}.zip", file_get_contents($tmp));
    unlink($tmp);
    DB::table('files')->insert(['id' => $id, 'title' => "Upload {$id}", 'slug' => "upload-{$id}", 'status' => 'approved', 'game' => $game, 'category_id' => 10, 'file_path' => "files/{$id}.zip", 'file_name' => "{$id}.zip", 'file_extension' => 'zip', 'file_size' => 1000,
        'extracted_metadata' => json_encode(['file_list' => array_map(fn ($n) => ['name' => $n], array_keys($entries))])]);
    WaypointFiles::rebuild();

    return File::find($id);
}

/** Echtes Git-Repository als GitHub-Ersatz. */
function botRepo(array $commits): string
{
    $dir = dirname(storage_path()).'/'.basename(storage_path()).'/origin';
    is_dir($dir) || Process::run(['git', 'init', '-q', '-b', 'main', $dir])->throw();
    foreach ($commits as $message => $files) {
        foreach ($files as $path => $data) {
            is_dir(dirname("{$dir}/{$path}")) || mkdir(dirname("{$dir}/{$path}"), 0777, true);
            $data === null ? unlink("{$dir}/{$path}") : file_put_contents("{$dir}/{$path}", $data);
        }
        Process::path($dir)->run(['git', 'add', '-A'])->throw();
        Process::path($dir)->run(['git', '-c', 'user.name=t', '-c', 'user.email=t@example.com', 'commit', '-q', '-m', $message])->throw();
    }
    config(['services.omnibot.clone_url' => $dir]);

    return $dir;
}

/** GitHub-API; $tree = was dort schon liegt (Pfad => Kennung). */
function fakeGitHub(array $tree = [], int $refStatus = 200): void
{
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(function ($request) use ($tree, $refStatus) {
        $path = explode('omnibot-waypoints/', strtok($request->url(), '?'))[1];

        return match (true) {
            $path === 'git/ref/heads/main' => Http::response(['object' => ['sha' => 'kopf']]),
            $path === 'git/commits/kopf' => Http::response(['tree' => ['sha' => 'baum']]),
            $path === 'git/trees/baum' => Http::response(['truncated' => false, 'tree' => array_map(fn ($p) => ['path' => $p, 'sha' => $tree[$p]], array_keys($tree))]),
            $path === 'git/blobs' => Http::response(['sha' => Library::sha(base64_decode($request['content']))], 201),
            $path === 'git/trees' => Http::response(['sha' => 'baum2'], 201),
            $path === 'git/commits' => Http::response(['sha' => str_repeat('c', 40)], 201),
            $path === 'git/refs/heads/main' => Http::response(['message' => 'Nein testtesttest'], $refStatus),
            $path === 'releases' => Http::response([], 201),
        };
    });
}

function zipOf($response): array
{
    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $out = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $out[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }

    return $out;
}

it('reads waypoint files and recognises what is none', function () {
    expect(WayFile::inspect(wayFile(5)))->toBe(['ok' => true, 'nodes' => 5, 'links' => 4, 'version' => 9, 'saved' => '2015-05-31', 'error' => null])
        ->and(WayFile::inspect(UNRAR)['error'])->toBe('unpack_log')
        ->and(WayFile::inspect('<h1>Not Found</h1>')['error'])->toBe('web_page')
        ->and(WayFile::inspect('')['error'])->toBe('empty')
        ->and(WayFile::inspect('Hallo')['error'])->toBe('not_way')
        ->and(WayFile::inspect(wayFile(0))['error'])->toBe('no_nodes')
        ->and(WayFile::inspect(substr(wayFile(5), 0, -1))['error'])->toBe('damaged')
        ->and(WayFile::inspect(substr(wayFile(1), 0, -1)."\x81\x8a")['error'])->toBe('damaged') // Verbindung ins Leere
        ->and(WayFile::inspect(wayFile(5).'MZ')['error'])->toBe('damaged') // etwas angehängt
        ->and(WayFile::inspect("\x09\xff\xff\xff\xff".substr(wayFile(1), 5))['error'])->toBe('damaged')
        ->and(WayFile::inspect(str_repeat('x', WayFile::MAX_BYTES + 1))['error'])->toBe('too_large');
    for ($i = 0; $i < 300; $i++) { // beliebiger Müll darf nie abstürzen
        WayFile::inspect(substr(wayFile(3), 0, 293).random_bytes(random_int(1, 90)));
    }
});

it('reads waypoint files of the older format', function () {
    $point = fn (int $to) => pack('g3', 0, 0, 0).str_repeat("\0", 8).pack('V', 2).'ab'."\x01\x01k\x01v"."\x01".pack('VV', $to, 0).str_repeat("\0", 24);
    $file = fn (int $to) => pack('CVa32a232', 8, 2, '', '').str_repeat("\0", 24).pack('V', 3).$point(1).$point($to);
    expect(WayFile::inspect($file(0)))->toMatchArray(['ok' => true, 'nodes' => 2, 'links' => 2, 'version' => 8, 'saved' => null])
        ->and(WayFile::inspect($file(2))['error'])->toBe('damaged');
});

it('checks scripts without running them', function () {
    expect(ScriptFile::inspect(goalsFile(3), true))->toMatchArray(['ok' => true, 'goals' => 3, 'warnings' => []])
        ->and(ScriptFile::inspect("// GoalType = 1 (\nx = \"GoalType = ( \";", true))->toMatchArray(['ok' => true, 'goals' => 0])
        ->and(ScriptFile::inspect("bot.ExecCommand(\"kill\");\nbot.ExecCommand( 'vsay_team FTAttack' ); /* ServerCommand(\"quit\") */")['warnings'])->toBe([])
        ->and(ScriptFile::inspect('x = "mehrere'."\n".'Zeilen";')['ok'])->toBeTrue();

    $bad = ScriptFile::inspect("a = 1;\nServerCommand(\"rcon_password x\");\nf = File ();\nbot.ExecCommand(\"quit\");\nbot.ExecCommand(\"kill\" + x);");
    expect($bad['ok'])->toBeTrue()->and($bad['warnings'])->toHaveCount(4)->and($bad['warnings'][0])->toBe('2: ServerCommand("rcon_password x");')
        ->and(ScriptFile::inspect("global _MG = { };\nx = function() { };", true)['warnings'])->toHaveCount(1);

    // Versteckte Aufrufe fallen auch ohne Klammer auf, und nach 30 Zeilen steht da, dass noch mehr kommt
    expect(ScriptFile::inspect("f = ServerCommand;\nglobals()[\"Server\" + \"Command\"](\"quit\");\ndoString(x);\nx.SetCvarX = 1;")['warnings'])->toHaveCount(3)
        ->and(ScriptFile::inspect(str_repeat("bot.ExecCommand(\"x\");\n", 30).'ServerCommand("quit");')['warnings'][30])->toBe('… + 1')
        // Kurze Ziel-Dateien ab 0.93 haben kein GoalType; Tabellen in Tabellen zählen nicht
        ->and(ScriptFile::inspect("global _MG =\n{\n\tA = { P = Vec3(1, 2), L = { X = { } } },\n\tB = { },\n};", true)['goals'])->toBe(2);
    foreach (["\\'", '\"', '`', '/*', '"', "'"] as $sign) { // darf nicht minutenlang rechnen
        $start = microtime(true);
        ScriptFile::inspect(str_repeat($sign, intdiv(500_000, strlen($sign))));
        expect(microtime(true) - $start)->toBeLessThan(5);
    }

    foreach (['x = { ( };', 'x = "offen;', '/* offen', 'x = { ;', '} {'] as $broken) {
        expect(ScriptFile::inspect($broken)['error'])->toBe('syntax', $broken);
    }
    expect(ScriptFile::inspect("x = 1;\0")['error'])->toBe('not_text')->and(ScriptFile::inspect(UNRAR)['error'])->toBe('unpack_log')
        ->and(ScriptFile::inspect(str_repeat('a ', 300_000))['error'])->toBe('too_large')
        ->and(ScriptFile::inspect(str_repeat('/* x */ "y" ', 40_000))['ok'])->toBeTrue(); // keine Grenze der Suchmuster
});

it('says honestly in which state every map is', function () {
    omnibotStorage([
        'et/nav/good.way' => wayFile(), 'et/nav/good.gm' => 'x = 1;', 'et/nav/good_goals.gm' => goalsFile(),
        'et/nav/noscript.way' => wayFile(), 'et/nav/noscript_goals.gm' => goalsFile(),
        'et/nav/nogoals.way' => wayFile(), 'et/nav/nogoals.gm' => 'x = 1;', 'et/nav/nogoals_goals.gm' => "global _MG =\n{\n};\n",
        'et/nav/badgoals.way' => wayFile(), 'et/nav/badgoals.gm' => 'x = 1;', 'et/nav/badgoals_goals.gm' => UNRAR,
        'et/nav/broken.way' => UNRAR, 'et/nav/onlyscript.gm' => 'x = 1;',
        'et/nav/half.way' => UNRAR, 'et/incomplete_navs/no_script/half.way' => wayFile(7),
        'et/nav/case.way' => UNRAR, 'et/nav/Case.way' => wayFile(), 'et/nav/Case_goals.gm' => goalsFile(), 'et/nav/Case.gm' => 'x = 1;',
        'et/incomplete_navs/with_script/wip.way' => wayFile(), 'et/incomplete_navs/with_script/wip_goals.gm' => goalsFile(), 'et/incomplete_navs/no_script/half_goals.gm' => goalsFile(),
        // dieselben Wegpunkte liegen auch bei den unfertigen; dort neuere, und die Ziele nur in nav
        'et/nav/copy.way' => wayFile(), 'et/nav/copy.gm' => 'x = 1;', 'et/nav/copy_goals.gm' => goalsFile(), 'et/incomplete_navs/no_script/copy.way' => wayFile(),
        'et/nav/newer.way' => wayFile(), 'et/nav/newer_goals.gm' => goalsFile(), 'et/incomplete_navs/no_script/newer.way' => wayFile(8, 'Mon Jan  6 01:42:41 2025'),
        'et/nav/loose.way' => str_replace("\x81\x82", "\x80", wayFile()), // Punkte ohne Verbindung
        'et/nav/readme.txt' => 'x', 'et/nav/.hidden.way' => wayFile(),
        'rtcw/nav/mp_x.way' => wayFile(),
    ]);
    $library = app(Library::class);
    $maps = $library->index('et')['maps']; // baut sich beim ersten Mal selbst
    expect(array_map(fn ($m) => $m['state'], $maps))->toEqual(['badgoals' => 'no_goals', 'broken' => 'broken', 'case' => 'complete', 'good' => 'complete', 'half' => 'incomplete',
        'nogoals' => 'no_goals', 'noscript' => 'no_script', 'onlyscript' => 'broken', 'wip' => 'incomplete', 'copy' => 'incomplete', 'newer' => 'incomplete', 'loose' => 'broken'])
        ->and($maps['good'])->toMatchArray(['nodes' => 3, 'goals' => 2, 'date' => '2015-05-31', 'version' => 9, 'published' => false])
        ->and($maps['badgoals']['broken'])->toBe(['badgoals_goals.gm' => 'unpack_log'])
        ->and($maps['case']['label'])->toBe('Case')->and($maps['case'])->not->toHaveKey('broken')
        ->and($maps['half']['nodes'])->toBe(7)
        ->and($maps['newer'])->toMatchArray(['nodes' => 8, 'paths' => ['et/incomplete_navs/no_script/newer.way', 'et/nav/newer_goals.gm']])
        ->and($maps['loose']['broken'])->toBe(['loose.way' => 'no_links'])
        ->and(array_keys($library->index('rtcw')['maps']))->toBe(['mp_x']);
});

it('takes the fresh index after a change and never trusts the old format', function () {
    $root = omnibotStorage(['et/nav/a.way' => wayFile(), 'waypoint-index.json' => json_encode(['maps' => [['name' => 'a', 'files' => ['a.way'], 'status' => 'complete']]])]);
    expect(app(Library::class)->find('et', 'A')['state'])->toBe('no_goals');
    file_put_contents($root.'/et/nav/b.way', wayFile());
    $library = app(Library::class);
    $library->rebuild('et');
    expect($library->find('et', 'b'))->not->toBeNull()->and(glob($root.'/*.tmp'))->toBe([]);
});

it('serves archives that fit into the omni-bot folder', function () {
    omnibotStorage([
        'et/nav/Good.way' => wayFile(), 'et/nav/Good.gm' => 'x = 1;', 'et/nav/Good_goals.gm' => goalsFile(),
        'et/nav/broken.way' => UNRAR, 'et/nav/bad.way' => wayFile(), 'et/nav/bad.gm' => UNRAR,
        'et/incomplete_navs/with_script/wip.way' => wayFile(), 'rtcw/nav/mp_x.way' => wayFile(),
    ]);
    $one = zipOf($this->get('/tools/omni-bot/download/good')->assertOk()->assertDownload('omnibot_et_Good.zip'));
    expect(array_keys($one))->toBe(['WOLFFILES-README.txt', 'et/nav/Good.gm', 'et/nav/Good.way', 'et/nav/Good_goals.gm'])
        ->and($one['et/nav/Good.way'])->toBe(wayFile())->and($one['WOLFFILES-README.txt'])->toContain('Good ', '3 waypoints, 2 goals', 'omni-bot/et/nav');
    expect(array_keys(zipOf($this->get('/tools/omni-bot/download/bad'))))->toBe(['WOLFFILES-README.txt', 'et/nav/bad.way'])
        ->and(array_keys(zipOf($this->get('/tools/omni-bot/download/wip'))))->toContain('et/nav/wip.way')
        ->and(zipOf($this->get('/tools/omni-bot/download/mp_x?game=rtcw')))->toHaveKey('rtcw/nav/mp_x.way');
    $this->get('/tools/omni-bot/download/broken')->assertNotFound();
    $this->get('/tools/omni-bot/download/..%2f..%2f.env')->assertNotFound();
    $this->get('/tools/omni-bot/download/good?game[]=x')->assertOk();

    $all = zipOf($this->get('/tools/omni-bot/download-all')->assertDownload('omnibot-et-waypoints.zip'));
    expect(array_keys($all))->toBe(['WOLFFILES-README.txt', 'et/nav/Good.gm', 'et/nav/Good.way', 'et/nav/Good_goals.gm', 'et/nav/bad.way', 'et/incomplete_navs/with_script/wip.way'])
        ->and(app(Library::class)->fullZip('et'))->toBe(app(Library::class)->fullZip('et'));
});

it('uses an own temporary file for every visitor', function () {
    $root = omnibotStorage(['et/nav/a.way' => wayFile()]);
    $library = app(Library::class);
    $map = $library->find('et', 'a');
    [$x, $y] = [$library->zip('et', [$map]), $library->zip('et', [$map])];
    expect($x)->not->toBe($y)->and(file_exists($x) && file_exists($y))->toBeTrue()->and($x)->toStartWith($root);
});

it('packs the maps of a rotation into one zip', function () {
    omnibotStorage(['et/nav/supply.way' => wayFile(), 'et/nav/radar.way' => wayFile(), 'et/nav/broken.way' => UNRAR]);
    $zip = zipOf($this->post('/tools/omni-bot/selection', ['maps' => "Supply.pk3, radar\nbroken fehlt"])->assertDownload('omnibot_et_2_maps.zip'));
    expect(array_keys($zip))->toBe(['WOLFFILES-README.txt', 'et/nav/supply.way', 'et/nav/radar.way'])->and($zip['WOLFFILES-README.txt'])->toContain("NO WAYPOINTS KNOWN FOR\r\n  broken\r\n  fehlt");

    $this->post('/tools/omni-bot/selection', ['maps' => "radar\nnix", 'check' => 1])->assertExactJson(['found' => [['name' => 'radar', 'state' => 'no_goals']], 'missing' => ['nix']]);
    $this->post('/tools/omni-bot/selection', ['maps' => 'nix'])->assertRedirect('/tools/omni-bot#selection')->assertSessionHas('omnibot_error');
    $this->post('/tools/omni-bot/selection', ['maps' => ['x']])->assertRedirect();

    for ($i = 1; $i < 20; $i++) {
        $this->post('/tools/omni-bot/selection', ['maps' => 'radar'])->assertOk();
    }
    $this->post('/tools/omni-bot/selection', ['maps' => 'radar'])->assertStatus(429); // packen kostet, nachfragen nicht
    $this->post('/tools/omni-bot/selection', ['maps' => 'radar', 'check' => 1])->assertOk();

    expect(Catalog::parseList("set d1 \"set g_gametype 2 ; map oasis ; set nextmap vstr d2\" // map nein\nset d2 \"map Supply_b4; set nextmap vstr d1\"\nvstr d1"))->toBe(['oasis', 'supply_b4'])
        ->and(Catalog::parseList('a;b,,a "c" ../../etc/passwd <script>'))->toBe(['a', 'b', 'c', 'passwd'])
        ->and(Catalog::parseList(implode(' ', range(1, 999))))->toHaveCount(300);
});

it('shows, searches and sorts the maps with their file pages', function () {
    Storage::fake('s3');
    $files = [];
    for ($i = 1; $i <= 45; $i++) {
        $files[sprintf('et/nav/map%02d.way', $i)] = wayFile();
    }
    omnibotStorage($files + ['et/nav/supply.way' => wayFile(9), 'et/nav/supply.gm' => 'x = 1;', 'et/nav/supply_goals.gm' => goalsFile(), 'et/nav/broken.way' => UNRAR, 'rtcw/nav/mp_x.way' => wayFile()]);
    DB::table('files')->insert([
        ['id' => 1, 'title' => 'Alter Nachschub', 'slug' => 'alt', 'map_name_clean' => 'supply_b9', 'category_id' => 10, 'game' => 'ET', 'download_count' => 999, 'map_type' => null, 'status' => 'approved'],
        ['id' => 2, 'title' => 'Map Zwei', 'slug' => 'zwei', 'map_name_clean' => 'map02', 'category_id' => 10, 'game' => 'ET', 'download_count' => 50, 'map_type' => null, 'status' => 'approved'],
        ['id' => 3, 'title' => 'Geheim', 'slug' => 'geheim', 'map_name_clean' => 'wartet', 'category_id' => 10, 'game' => 'ET', 'download_count' => 9999, 'map_type' => null, 'status' => 'pending'],
        ['id' => 4, 'title' => 'Sprung', 'slug' => 'tj', 'map_name_clean' => 'tj_map', 'category_id' => 10, 'game' => 'ET', 'download_count' => 9999, 'map_type' => 'trickjump', 'status' => 'approved'],
        ['id' => 5, 'title' => 'Kaputt', 'slug' => 'kaputt', 'map_name_clean' => 'broken', 'category_id' => 10, 'game' => 'ET', 'download_count' => 5, 'map_type' => null, 'status' => 'approved'],
        ['id' => 6, 'title' => 'RtCW', 'slug' => 'r', 'map_name_clean' => 'mp_y', 'category_id' => 10, 'game' => 'RtCW', 'download_count' => 5000, 'map_type' => null, 'status' => 'approved'],
    ]);
    DB::table('file_screenshots')->insert(['file_id' => 2, 'path' => 'a.jpg', 'thumbnail_path' => 'klein.jpg', 'is_primary' => true]);
    DB::table('tracker_map_peaks')->insert([['server_id' => 1, 'map_name' => 'Broken', 'peak' => 30], ['server_id' => 2, 'map_name' => 'broken', 'peak' => 12]]);
    Schema::create('menus', fn ($t) => [$t->id(), $t->string('location')]);

    $list = fn (string $query) => $this->get('/tools/omni-bot?partial=1&'.$query)->assertOk();
    $list('')->assertSee('47 maps')->assertSee('Map Zwei')->assertSee('klein.jpg')->assertDontSee('map45');
    $list('page=2')->assertSee('map45')->assertSee('supply');
    $list('page=99999&q[]=x&sort=quatsch')->assertSee('supply');
    $list('q=zwei')->assertSee('1 map')->assertSee('map02')->assertSee(route('files.show', 'zwei'));
    $list('q='.urlencode('<script>'))->assertSee('No map found')->assertDontSee('<script>', false);
    $list('state=complete')->assertSee('supply')->assertSee('9 waypoints · 2 goals')->assertDontSee('map02');
    $list('state=broken')->assertSee('broken')->assertDontSee('/download/');
    $list('sort=popular')->assertSeeInOrder(['map02', 'broken', 'map01']);
    $list('game=rtcw')->assertSee('mp_x')->assertDontSee('map01');

    $catalog = app(Catalog::class);
    // gefragt: kaputt mit 30 Spielern vor supply_b9 mit mehr Downloads? beide zählen gleich viel, Gleichstand trennt der kleine Rest
    expect(array_column($catalog->wanted('et'), 'name'))->toBe(['broken', 'supply_b9'])
        ->and($catalog->wanted('et')[0])->toMatchArray(['players' => 30, 'broken' => true])
        ->and(array_column($catalog->wanted('rtcw'), 'name'))->toBe(['mp_y']);
});

it('leaves maps out of the wanted list when an upload already has waypoints', function () {
    omnibotStorage();
    DB::table('files')->insert([['id' => 1, 'title' => 'A', 'slug' => 'a', 'map_name_clean' => 'aa', 'category_id' => 10, 'game' => 'ET', 'status' => 'approved'], ['id' => 2, 'title' => 'B', 'slug' => 'b', 'map_name_clean' => 'bb', 'category_id' => 10, 'game' => 'ET', 'status' => 'approved']]);
    DB::table('file_waypoints')->insert(['file_id' => 1, 'map' => 'aa', 'entries' => '["aa.way"]']);
    expect(array_column(app(Catalog::class)->wanted('et'), 'name'))->toBe(['bb']);
});

it('keeps uploads waiting until an admin approves them', function () {
    Storage::fake('s3');
    $root = omnibotStorage();
    Http::fake();
    $file = botUpload(1, ['x/NeueMap.way' => wayFile(), 'x/NeueMap.gm' => "ServerCommand(\"x\");", 'x/NeueMap_goals.gm' => goalsFile(), 'x/gui_x.way' => wayFile(), 'x/liesmich.txt' => 'x']);
    $file->update(['status' => 'pending']);
    $file->update(['status' => 'approved']); // wie im Admin-Bereich, löst die Prüfung aus

    $s = OmnibotSubmission::sole();
    expect($s->only(['game', 'map', 'kind', 'status', 'file_id']))->toBe(['game' => 'et', 'map' => 'neuemap', 'kind' => 'new', 'status' => 'pending', 'file_id' => 1])
        ->and($s->report)->toMatchArray(['nodes' => 3, 'goals' => 2])->and($s->report['warnings']['NeueMap.gm'])->toHaveCount(1)
        ->and(glob($root.'/et/nav/*'))->toBe([]);
    Http::assertNothingSent();
    expect(($this->service)()->scanFile($file)['new'])->toBe(['neuemap'])->and(OmnibotSubmission::count())->toBe(1);

    fakeGitHub();
    expect(($this->service)()->approve([$s->id], null))->toBeNull()
        ->and($s->fresh()->status)->toBe('published')->and($s->fresh()->commit)->toBe(str_repeat('c', 40))
        ->and(file_get_contents($root.'/et/nav/neuemap.way'))->toBe(wayFile()) // klein, sonst findet ET: Legacy sie nicht
        ->and(app(Library::class)->find('et', 'neuemap'))->toMatchArray(['state' => 'complete', 'published' => true, 'origin' => 'upload']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'git/trees') && array_column($r['tree'], 'path') === ['et/nav/neuemap.gm', 'et/nav/neuemap.way', 'et/nav/neuemap_goals.gm']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'refs/heads/main') && $r['force'] === false);
    Http::assertSent(fn ($r) => ! str_contains($r->url(), 'ghp_') && $r->hasHeader('Authorization', 'Bearer testtesttest'));
});

it('offers another version of a known map instead of ignoring or overwriting it', function () {
    Storage::fake('s3');
    $root = omnibotStorage(['et/nav/supply.way' => wayFile(3, 'Sun May 31 01:42:41 2015'), 'et/nav/supply.gm' => "x = 1;\n", 'et/nav/supply_goals.gm' => goalsFile(),
        'et/nav/radar.way' => UNRAR, 'et/nav/radar.gm' => 'x = 1;']);
    $scan = fn (int $id, array $files) => array_filter(($this->service)()->scanFile(botUpload($id, $files)));

    expect($scan(1, ['supply.way' => wayFile(3, 'Sun May 31 01:42:41 2015'), 'supply.gm' => "x = 1;\r\n"]))->toBe(['existing' => ['supply']])
        ->and($scan(2, ['supply.way' => wayFile(3, 'Mon Jan  6 01:42:41 2014')]))->toBe(['older' => ['supply']])
        ->and($scan(3, ['supply.way' => wayFile(8, 'Mon Jan  6 01:42:41 2025')]))->toBe(['pending' => ['supply']])
        ->and($scan(4, ['radar.way' => wayFile(4, 'Mon Jan  6 01:42:41 2003')]))->toBe(['pending' => ['radar']])
        ->and($scan(5, ['nav/radar.way' => wayFile(5), 'incomplete_navs/radar.way' => wayFile(6)]))->toBe(['pending' => ['radar']])
        ->and($scan(6, ['oasis2.way' => UNRAR]))->toBe(['invalid' => ['oasis2']]);
    expect(OmnibotSubmission::pluck('kind', 'id')->all())->toBe([1 => 'update', 2 => 'repair', 3 => 'repair', 4 => 'new'])
        ->and(OmnibotSubmission::find(3)->report['nodes'])->toBe(5)
        ->and(OmnibotSubmission::find(4)->status)->toBe('invalid')
        ->and(WayFile::inspect(file_get_contents($root.'/et/nav/supply.way'))['nodes'])->toBe(3);

    expect(($this->service)()->approve([2, 3]))->toContain('radar'); // zwei Fassungen derselben Map
    expect(($this->service)()->approve([4]))->toBeNull()->and(OmnibotSubmission::find(4)->status)->toBe('invalid');

    // Abgelehntes kommt nicht wieder, lässt sich aber zurückholen
    ($this->service)()->reject([1]);
    expect(array_filter(($this->service)()->scanFile(File::find(3))))->toBe(['existing' => ['supply']])->and(OmnibotSubmission::find(1)->status)->toBe('rejected');
    ($this->service)()->reopen(1);
    expect(OmnibotSubmission::find(1)->status)->toBe('pending');
});

it('reports what is too large or has a dangerous name', function () {
    Storage::fake('s3');
    $root = omnibotStorage();
    $r = ($this->service)()->scanFile(botUpload(1, ['big.way' => str_repeat('x', WayFile::MAX_BYTES + 5), "b\u{e4}d name.way" => wayFile(), '..\\..\\evil.way' => wayFile()]));
    expect($r['errors'])->toBe([])->and($r['invalid'])->toHaveCount(2)->and($r['new'])->toBe(['evil']); // „..“ zählt nicht als Ordner
    expect(OmnibotSubmission::where('map', 'big')->value('status'))->toBe('invalid')->and(OmnibotSubmission::where('map', 'big')->first()->report['errors'])->toBe(['big.way' => 'too_large'])
        ->and(Library::safeName('../x.way') || Library::safeName('.x.way') || Library::safeName('x.way/') || Library::safeName("x.way\n") || Library::safeName('x.php'))->toBeFalse()
        ->and(file_exists($root.'/../../evil.way'))->toBeFalse();

    Storage::disk('s3')->put('files/2.zip', 'kein Zip');
    DB::table('files')->insert(['id' => 2, 'title' => 'x', 'file_path' => 'files/2.zip', 'file_extension' => 'zip']);
    expect(($this->service)()->scanFile(File::find(2))['errors'])->toHaveCount(1);
});

it('stops reading an archive that holds far too much', function () {
    Storage::fake('s3');
    $root = omnibotStorage();
    $files = [];
    $filler = str_repeat(' ', ScriptFile::MAX_BYTES - 10).'x = 1;'; // je Map 1 MB, gepackt fast nichts
    for ($i = 0; $i < 320; $i++) {
        $files += ["m{$i}.way" => wayFile(), "m{$i}.gm" => $filler, "m{$i}_goals.gm" => $filler];
    }
    $r = ($this->service)()->scanFile(botUpload(1, $files));
    expect($r['errors'])->toHaveCount(1)->and(count($r['new']))->toBeLessThan(310);
});

it('takes nothing but files out of 7z archives', function () {
    Storage::fake('s3');
    $root = omnibotStorage(['secret.gm' => 'APP_KEY = "geheim";']);
    $dir = dirname($root).'/pack';
    mkdir($dir);
    file_put_contents("{$dir}/a.way", wayFile());
    symlink($root.'/secret.gm', "{$dir}/a.gm");
    file_put_contents("{$dir}/@b.way", $root.'/secret.gm');
    Process::path($dir)->run('7z a -snl ../x.7z ./a.way ./a.gm ./@b.way')->throw();
    $archive = new App\Services\ArchiveHelper(dirname($root).'/x.7z');
    expect($archive->getFromName('a.way'))->toBe(wayFile())->and($archive->getFromName('a.way', 10))->toBe(substr(wayFile(), 0, 10))
        ->and($archive->getFromName('a.gm'))->toBeNull()->and($archive->getFromName('@b.way'))->toBeNull()
        ->and($archive->getFromName('../omnibot/secret.gm'))->toBeNull()->and($archive->getFromName('-so.way'))->toBeNull();
    $archive->close();
})->skip(fn () => trim((string) shell_exec('command -v 7z')) === '', '7z fehlt');

it('does not unpack a bomb for the API', function () {
    omnibotStorage();
    Storage::fake('s3');
    botUpload(1, ['x/big.way' => str_repeat(' ', WayFile::MAX_BYTES + 1), 'x/big.gm' => 'x = 1;', 'y/big.gm' => 'x = 2;']);
    $zip = new ZipArchive;
    file_put_contents($tmp = tempnam(sys_get_temp_dir(), 'zip'), $this->get('/api/v1/bots/big/download')->assertOk()->getContent());
    $zip->open($tmp);
    expect($zip->numFiles)->toBe(1)->and($zip->getFromName('big.gm'))->toBe('x = 1;');
    $zip->close();
    unlink($tmp);
});

it('shows errors of GitHub without the token and tries again', function () {
    $root = omnibotStorage();
    $service = ($this->service)();
    $service->stage('et', 'neu', ['neu.way' => wayFile()]);
    fakeGitHub(refStatus: 422);
    $error = $service->approve([1]);
    expect($error)->toContain('422')->not->toContain('GEHEIM')->and(OmnibotSubmission::find(1)->only(['status', 'error']))->toBe(['status' => 'failed', 'error' => $error])
        ->and(file_exists($root.'/et/nav/neu.way'))->toBeFalse()
        ->and(GitHub::clean('https://ghp_abc@github.com x testtesttest github_pat_1A'))->toBe('https://***@github.com x *** ***');

    botRepo(['SVN' => ['et/nav/a.way' => wayFile()]]);
    fakeGitHub();
    $service->sync();
    expect(OmnibotSubmission::find(1)->status)->toBe('published')->and(file_exists($root.'/et/nav/neu.way'))->toBeTrue();

    config(['services.omnibot.github_token' => '']);
    $service->stage('et', 'ohne', ['ohne.way' => wayFile()]);
    expect($service->approve([2]))->toBe('GITHUB_TOKEN fehlt')->and($service->status()['token'])->toBeFalse();
});

it('never overwrites something newer on GitHub', function () {
    omnibotStorage();
    $service = ($this->service)();
    $service->stage('et', 'neu', ['neu.way' => wayFile()]);
    fakeGitHub(['et/nav/neu.way' => 'andere']);
    expect($service->approve([1]))->toContain('neuer als hier')->and(OmnibotSubmission::find(1)->status)->toBe('pending');
    Http::assertNotSent(fn ($r) => $r->method() !== 'GET');

    // Freigegeben, GitHub streikt, und bis zum nächsten Versuch ändert jemand dort die Map
    fakeGitHub(refStatus: 500);
    $service->approve([1]);
    expect(OmnibotSubmission::find(1)->status)->toBe('failed');
    botRepo(['x' => ['et/nav/neu.way' => wayFile(9)]]);
    fakeGitHub();
    $service->sync();
    Http::assertNothingSent();
    expect(OmnibotSubmission::find(1)->status)->toBe('pending')->and(app(Library::class)->find('et', 'neu')['nodes'])->toBe(9);
});

it('takes new, changed and deleted files from GitHub and loses nothing of its own', function () {
    $root = omnibotStorage([
        'et/nav/onlyhere.way' => wayFile(5), 'et/nav/onlyhere.gm' => 'x = 1;', // früher gescheitertes Hochladen
        'et/nav/garbage.way' => UNRAR, 'et/nav/differs.way' => wayFile(6),
    ]);
    botRepo([
        'Full Omni-Bot SVN r4032' => ['et/nav/a.way' => wayFile(3), 'et/nav/b.way' => wayFile(3), 'et/nav/c.way' => wayFile(3), 'et/nav/differs.way' => wayFile(3), 'rtcw/nav/mp_x.way' => wayFile(),
            'et/incomplete_navs/no_script/w.way' => wayFile(), 'tools/x.way' => wayFile(), 'README.md' => 'x'],
        'Add et waypoints: d' => ['et/nav/d.way' => wayFile()],
        'Neu von einem Helfer' => ['et/nav/e.way' => wayFile()],
    ]);
    Http::fake();
    $service = ($this->service)();
    $this->artisan('omnibot:sync --pull')->assertSuccessful();

    $maps = app(Library::class)->index('et')['maps'];
    expect(array_keys($maps))->toBe(['a', 'b', 'c', 'd', 'differs', 'e', 'garbage', 'onlyhere', 'w'])
        ->and([$maps['a']['origin'], $maps['d']['origin'], $maps['e']['origin'], $maps['onlyhere']['origin']])->toBe(['svn', 'upload', 'github', 'upload'])
        ->and([$maps['a']['published'], $maps['onlyhere']['published'], $maps['differs']['nodes']])->toBe([true, false, 3])
        ->and(OmnibotSubmission::orderBy('map')->get(['map', 'kind', 'status'])->toArray())->toBe([['map' => 'differs', 'kind' => 'local', 'status' => 'pending'], ['map' => 'garbage', 'kind' => 'local', 'status' => 'invalid'], ['map' => 'onlyhere', 'kind' => 'local', 'status' => 'pending']])
        ->and(glob($root.'/backup/*/et/nav/differs.way'))->toHaveCount(1);
    Http::assertNothingSent();

    botRepo(['ändern' => ['et/nav/a.way' => wayFile(8), 'et/nav/b.way' => null]]);
    $this->travel(1)->minutes();
    expect($service->sync())->toMatchArray(['added' => 0, 'changed' => 1, 'deleted' => 1])
        ->and(app(Library::class)->find('et', 'a')['nodes'])->toBe(8)->and(app(Library::class)->find('et', 'b'))->toBeNull()
        ->and(glob($root.'/backup/*/et/nav/b.way'))->toHaveCount(1)->and(OmnibotSubmission::count())->toBe(3)
        ->and($service->sync())->toMatchArray(['added' => 0, 'changed' => 0, 'deleted' => 0]);

    // Auch eine kaputte verschwindet beim Ablehnen aus der Liste
    $service->reject([OmnibotSubmission::where('map', 'garbage')->value('id')]);
    expect(app(Library::class)->find('et', 'garbage'))->toBeNull()->and(glob($root.'/backup/*/et/nav/garbage.way'))->toHaveCount(1);

    // Ablehnen nimmt eine Map, die nur hier lag, aus der Sammlung, hebt sie aber auf
    $service->reject([OmnibotSubmission::where('map', 'onlyhere')->value('id')]);
    expect(app(Library::class)->find('et', 'onlyhere'))->toBeNull()->and(glob($root.'/backup/*/et/nav/onlyhere.way'))->toHaveCount(1);
});

it('stops when the repository suddenly is almost empty or cannot be reached', function () {
    $root = omnibotStorage();
    $dir = botRepo(['x' => ['et/nav/a.way' => wayFile(), 'et/nav/b.way' => wayFile(), 'et/nav/c.way' => wayFile()]]);
    $service = ($this->service)();
    $service->sync();
    botRepo(['weg' => ['et/nav/a.way' => null, 'et/nav/b.way' => null]]);
    $this->artisan('omnibot:sync --pull')->assertFailed();
    expect(file_exists($root.'/et/nav/a.way'))->toBeTrue()->and($service->status())->toMatchArray(['ok' => false])->and($service->status()['error'])->toContain('abgebrochen');

    config(['services.omnibot.clone_url' => 'file:///gibt/es/testtesttest/nicht']);
    $this->artisan('omnibot:sync --pull')->assertFailed()->doesntExpectOutputToContain('GEHEIM');
});

it('replaces files that only differ in upper and lower case', function () {
    $root = omnibotStorage(['et/nav/d_tour.way' => UNRAR, 'et/nav/Oasis2.way' => wayFile(3)]);
    $manifest = ['files' => ['et/nav/d_tour.way' => Library::sha(UNRAR), 'et/nav/Oasis2.way' => Library::sha(wayFile(3))]];
    file_put_contents($root.'/manifest.json', json_encode($manifest));
    $service = ($this->service)();
    $service->stage('et', 'd_tour', ['D_Tour.way' => wayFile()]);
    $service->stage('et', 'oasis2', ['oasis2.way' => wayFile(7)]);
    fakeGitHub($manifest['files']);
    expect($service->approve([1, 2]))->toBeNull()
        ->and(array_map('basename', glob($root.'/et/nav/*')))->toBe(['d_tour.way', 'oasis2.way'])
        ->and(app(Library::class)->find('et', 'oasis2')['nodes'])->toBe(7)
        ->and(glob($root.'/backup/*/et/nav/*.way'))->toHaveCount(2);
});

it('finds the uploads of a map without searching all file lists', function () {
    omnibotStorage(['et/nav/supply.way' => wayFile(), 'rtcw/nav/supply.way' => UNRAR]);
    Storage::fake('s3');
    botUpload(1, ['a/Supply.way' => wayFile(), 'a/supply_goals.gm' => goalsFile(), 'a/supply_x.gm' => 'x']);
    botUpload(2, ['supply.way' => wayFile()]);
    DB::table('files')->where('id', 2)->update(['status' => 'pending']);
    DB::enableQueryLog();
    $r = $this->getJson('/api/v1/bots/SUPPLY.bsp')->assertOk();
    expect($r->json('results'))->toHaveCount(1)->and($r->json('results.0'))->toMatchArray(['id' => 1, 'files' => ['Supply.way', 'supply_goals.gm']])
        ->and($r->json('collection'))->toHaveCount(1)->and($r->json('collection.0'))->toMatchArray(['game' => 'et', 'state' => 'no_goals', 'waypoints' => 3, 'date' => '2015-05-31'])
        ->and(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('extracted_metadata');
    $this->get($r->json('collection.0.download_url'))->assertOk();

    // Ändert sich die Dateiliste, folgt die Nachschlageliste
    File::find(1)->update(['extracted_metadata' => ['file_list' => [['name' => 'b/radar.way']]]]);
    expect(WaypointFiles::forMap('supply')->all())->toBe([])->and(WaypointFiles::forMap('radar')->all())->toBe([1 => ['radar.way']]);
});

it('lets only admins decide', function () {
    $user = fn (bool $admin) => tap(new class extends App\Models\User
    {
        public bool $admin = false;

        public function hasRole($roles, ?string $guard = null): bool
        {
            return $this->admin && $roles === 'admin';
        }
    }, function ($u) use ($admin) {
        [$u->id, $u->admin] = [1, $admin];
        auth()->setUser($u);
    });
    Gate::before(fn () => true);
    Filament::setCurrentPanel('admin');
    omnibotStorage();
    ($this->service)()->stage('et', 'neu', ['neu.way' => wayFile(), 'neu.gm' => "ServerCommand(\"<b>böse\");"]);
    ($this->service)()->stage('et', 'kaputt', ['kaputt.way' => UNRAR]);
    app()->setLocale('de');

    $user(true);
    $page = Livewire::test(OmnibotReview::class)->assertOk()->assertSee('neu.gm')->assertSee('Auffällige Befehle')->assertDontSee('<b>böse', false)
        ->call('read', 1, '../../manifest.json')->assertOk()->call('read', 1, 'neu.gm')->assertSeeHtml('<pre');
    $page->call('show', 'invalid')->assertSee('Ausgabe eines Entpackers')->call('show', 'open');
    expect(OmnibotReview::getNavigationBadge())->toBe('1');
    fakeGitHub(refStatus: 403);
    $page->call('approve', ['1'])->assertSee('403')->assertDontSee('GEHEIM');
    fakeGitHub();
    $page->call('approve', ['1'])->assertDontSee('neu.gm');
    expect(OmnibotSubmission::find(1)->only(['status', 'decided_by']))->toBe(['status' => 'published', 'decided_by' => 1]);

    $user(false);
    $page->call('reject', [2])->assertForbidden();
    Livewire::test(OmnibotReview::class)->assertForbidden();
    expect(OmnibotSubmission::find(2)->status)->toBe('invalid');
});
