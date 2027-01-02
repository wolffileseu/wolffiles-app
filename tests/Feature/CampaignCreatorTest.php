<?php

use App\Http\Controllers\Frontend\CampaignCreatorController;
use App\Models\File;
use App\Support\CampaignMaps;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

beforeEach(function () {
    createFileTables();
    config(['cache.default' => 'array']);
    app()->forgetInstance(RateLimiter::class); // hält sonst noch den alten Speicher
    config(['filesystems.disks.s3.url' => 'https://cdn.example']);
    DB::table('categories')->insert([['id' => 1, 'slug' => 'maps'], ['id' => 2, 'slug' => 'mods'], ['id' => 3, 'slug' => 'rtcw-maps-mp'], ['id' => 4, 'slug' => 'rtcw-maps-sp']]);
    $list = fn (string ...$maps) => array_map(fn ($m) => ['name' => "maps/{$m}.bsp", 'size' => 1], $maps);
    $add = fn (int $id, string $map, string $file, ?array $meta = null, array $more = []) => DB::table('files')->insert($more + [
        'id' => $id, 'title' => ucfirst($map), 'slug' => "{$map}-{$id}", 'map_name' => $map, 'file_name' => $file, 'file_extension' => pathinfo($file, PATHINFO_EXTENSION), 'category_id' => 1,
        'game' => 'ET', 'file_size' => 1000 * $id, 'download_count' => $id, 'map_type' => 'objective', 'extracted_metadata' => $meta ? json_encode($meta) : null, 'created_at' => now(),
    ]);
    $add(1, 'adlernest', 'adlernest.zip', ['contained_pk3s' => ['ET/etmain/Adler Nest_v1.pk3', 'bonus.pk3'], 'pk3_contents' => ['ET/etmain/Adler Nest_v1.pk3' => $list('adlernest'), 'bonus.pk3' => $list('bonus_map')]], ['family_id' => 2]);
    $add(2, 'adlernest_2', 'adler nest 2.pk3', ['file_list' => $list('adlernest_2')], ['family_id' => 2, 'objectives' => json_encode(['en' => ['allies' => ['Steal the documents']]])]);
    $add(3, 'supply', 'supply.zip', null, ['download_count' => 99]);
    $add(4, 'adler_mod', 'mod.pk3', null, ['category_id' => 2]);
    $add(5, 'mp_adler', 'mp_adler.pk3', null, ['category_id' => 3, 'game' => 'RtCW']);
    $add(6, 'sp_adler', 'sp_adler.pk3', null, ['category_id' => 4, 'game' => 'RtCW']);
    $add(7, 'adler_secret', 'x.pk3', null, ['status' => 'pending']);
    $add(8, 'maps\\evil', 'evil.pk3', null, ['title' => '^1<img src=x onerror=alert(1)>', 'map_type' => 'ctf']);
});

$search = fn (array $in = []) => test()->getJson(route('tools.campaign-creator.search-maps', $in));

it('shows one card per map with all versions and the real pk3 names', function () use ($search) {
    $maps = $search(['q' => 'adlernest'])->assertOk()->json('maps');

    expect($maps)->toHaveCount(1)
        ->and($maps[0]['id'])->toBe(2)
        ->and(array_map(fn ($o) => [$o['map'], $o['pk3'], $o['id']], $maps[0]['options']))->toBe([
            ['adlernest_2', 'adler_nest_2.pk3', 2], // so heißt die Datei beim Herunterladen
            ['adlernest', 'Adler Nest_v1.pk3', 1],
            ['bonus_map', 'bonus.pk3', 1],
        ])
        ->and($maps[0]['pick'])->toBe(1)
        ->and($maps[0]['goals'])->toBe(['allies' => ['Steal the documents']]);
});

it('never invents a pk3 name', function () use ($search) {
    expect($search(['q' => 'supply'])->json('maps.0.options.0.pk3'))->toBeNull();
    $file = new File(['map_name' => 'x', 'file_name' => 'x.rar', 'file_extension' => 'rar', 'extracted_metadata' => ['contained_pk3s' => ['a/real.pk3']]]);
    expect(CampaignMaps::maps($file))->toBe(['x' => 'real.pk3']);
    $file->extracted_metadata = ['contained_pk3s' => ['a.pk3', 'b.pk3']];
    expect(CampaignMaps::maps($file))->toBe(['x' => null]);
});

it('knows from the file list whether a map has its .arena file', function () use ($search) {
    DB::table('files')->where('id', 2)->update(['extracted_metadata' => json_encode(['file_list' => [['name' => 'maps/Adlernest_2.bsp'], ['name' => 'scripts/adlernest_2.ARENA']]])]);
    expect(array_column($search(['q' => 'adlernest'])->json('maps.0.options'), 'arena'))->toBe([true, false, false])
        ->and($search(['q' => 'supply'])->json('maps.0.options.0.arena'))->toBeNull();
});

it('finds maps that are only the second one in a package', function () use ($search) {
    $r = $search(['q' => 'bonus'])->json('maps.0');
    expect($r['options'][$r['pick']]['map'])->toBe('bonus_map');
});

it('shows the most popular maps first and keeps games, mods and hidden files apart', function () use ($search) {
    $ids = fn (array $in) => array_column($search($in)->json('maps'), 'id');

    expect($ids([]))->toBe([3, 8, 2])
        ->and($ids(['q' => 'adler']))->toBe([2])
        ->and($ids(['q' => 'adler', 'game' => 'rtcw']))->toBe([5])
        ->and($ids(['type' => 'ctf']))->toBe([8])
        ->and($ids(['q' => '%']))->toBe([]);
});

it('looks up exact names, also from folders and from the other game', function () use ($search) {
    $found = $search(['names' => 'ADLERNEST,evil,mp_adler,bonus_map,nix,adler_secret'])->assertOk()->json('found');

    expect(array_map(fn ($f) => [$f['options'][$f['pick']]['map'], $f['game']], $found))->toEqual([
        'adlernest' => ['adlernest', 'et'], 'evil' => ['evil', 'et'], 'mp_adler' => ['mp_adler', 'rtcw'], 'bonus_map' => ['bonus_map', 'et'],
    ]);
    expect($search(['names' => ''])->assertOk()->json())->toHaveKey('maps');
    expect($search(['names' => 'nix'])->getContent())->toBe('{"found":{}}');
});

it('rejects nonsense and is throttled', function () use ($search) {
    $search(['game' => 'quake'])->assertStatus(422);
    $search(['type' => 'x'])->assertStatus(422);
    $search(['q' => str_repeat('a', 81)])->assertStatus(422);
    test()->getJson(route('tools.campaign-creator.search-maps').'?q[]=a')->assertStatus(422);
    foreach (range(5, 90) as $n) {
        $search(['game' => 'quake'])->assertStatus(422);
    }
    $search()->assertStatus(429);
});

it('offers only the maps that really come with each game', function () {
    expect(array_keys(CampaignMaps::STOCK['et']))->toEqualCanonicalizing(['oasis', 'battery', 'goldrush', 'radar', 'railgun', 'fueldump'])
        ->and(array_filter(array_keys(CampaignMaps::STOCK['rtcw']), fn ($m) => ! str_starts_with($m, 'mp_')))->toBe([])
        ->and(CampaignMaps::STOCK['rtcw']['mp_destruction'][1])->toBe([7])
        ->and(CampaignMaps::STOCK['rtcw']['mp_ice'][1])->toBe([5, 6, 7]) // type aus mp_ice.arena
        ->and(CampaignMaps::STOCK['rtcw']['mp_tram'][1])->toBe([5, 6]);
});

it('gives the page everything it needs in the language of the reader', function () {
    app()->setLocale('de');
    $data = app(CampaignCreatorController::class)->index()->getData();

    expect($data['tool']['t']['step_3'])->toBe('Herunterladen')
        ->and($data['tool']['urls']['page'])->toEndWith('/files/-slug-')
        ->and($data['tool']['types'])->not->toHaveKey('sp')
        ->and(array_column($data['tool']['stock']['rtcw']->all(), 'thumb'))->each->toBeNull()
        ->and($data['seo']['description'])->toContain('aus 5 Map-Dateien');
});

it('has a text for every key the page uses', function () {
    $js = file_get_contents(public_path('js/campaign-creator.js'));
    $view = file_get_contents(resource_path('views/frontend/tools/campaign-creator.blade.php'));
    $tool = file_get_contents(public_path('js/campaign-tool.js'));
    preg_match_all("/\bt\('([a-z0-9_]+[a-z0-9])'/", $js.$view, $m);
    preg_match_all("/add\('(?:error|warn|info)', '(\w+)'/", $tool, $w);
    preg_match_all("/(?:problem\(|code: )'(p_\w+)'/", $tool, $p);
    preg_match_all("/^            (\w+): \(\) =>/m", $tool, $f);
    $keys = [...$m[1], ...$p[1], ...array_map(fn ($k) => "w_{$k}", $w[1]), ...array_map(fn ($k) => "f_{$k}", $f[1])];

    expect(count($keys))->toBeGreaterThan(90)
        ->and(array_values(array_filter(array_unique($keys), fn ($k) => ! trans()->has("messages.cc_{$k}", 'en', false))))->toBe([]);
});

it('loads nothing from other sites', function () {
    foreach (['js/campaign-tool.js', 'js/campaign-creator.js', 'css/campaign-creator.css'] as $file) {
        expect(file_get_contents(public_path($file)))->not->toMatch('~(src|import|url)\s*[=(]?\s*["\']?https?://~')->not->toContain('innerHTML');
    }
    $view = file_get_contents(resource_path('views/frontend/tools/campaign-creator.blade.php'));
    expect($view)->not->toContain('x-html')->not->toContain('cdnjs')->not->toContain('{!!');
});

it('builds and reads the files like the game does', function () {
    $node = (new ExecutableFinder)->find('node');
    if (! $node || version_compare(ltrim((string) shell_exec(escapeshellarg($node).' -v'), 'v'), '20', '<')) {
        test()->markTestSkipped('node 20 oder neuer fehlt');
    }
    $run = new Process([$node, base_path('tests/js/campaign-tool.mjs')]);
    $run->setTimeout(60)->run();
    expect($run->getExitCode())->toBe(0, $run->getOutput().$run->getErrorOutput());
});
