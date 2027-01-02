<?php

use App\Filament\Pages\SymbolReview;
use App\Http\Middleware\TrackUserActivity;
use App\Models\SymbolScanImage;
use App\Support\SymbolGroups;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Gezeichnetes Bild: Kreis auf Grund, in der Mitte ein Kreuz oder ein Balken. */
function symbolPicture(string $sign = 'cross', int $light = 0, int $quality = 90): string
{
    $im = imagecreatetruecolor(192, 192);
    $c = fn (int $r, int $g, int $b) => imagecolorallocate($im, $r + $light, $g + $light, $b + $light);
    imagefill($im, 0, 0, $c(120, 20, 20));
    imagefilledrectangle($im, 0, 0, 191, 30, $c(60, 60, 60));
    imagefilledellipse($im, 96, 96, 60, 60, $c(200, 200, 200));
    $sign === 'plain' || imagefilledrectangle($im, 92, 76, 100, 116, $c(10, 10, 10));
    $sign !== 'cross' || imagefilledrectangle($im, 76, 92, 116, 100, $c(10, 10, 10));
    ob_start();
    imagejpeg($im, null, $quality);

    return ob_get_clean();
}

beforeEach(function () {
    createFileTables();
    Schema::table('files', fn ($t) => $t->boolean('has_historical_symbols')->default(false));
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')]);
    Schema::create('symbol_scan_images', function ($t) {
        $t->id();
        $t->string('hash')->unique();
        $t->string('sample_path')->default('textures/a.jpg');
        foreach (['score', 'geo_score', 'clip_score'] as $c) {
            $t->float($c)->default(0);
        }
        $t->string('label')->nullable();
        $t->string('source')->default('image');
        $t->string('status')->default('pending');
        $t->integer('reviewed_by')->nullable();
        $t->timestamp('reviewed_at')->nullable();
        $t->timestamps();
        $t->binary('thumb')->nullable();
        $t->binary('preview')->nullable();
    });
    Schema::create('symbol_scan_occurrences', fn ($t) => [$t->id(), $t->integer('image_id'), $t->integer('file_id'), $t->string('path')->default('x'), $t->unique(['image_id', 'file_id'])]);
    (require database_path('migrations/2027_01_02_160000_add_groups_to_symbol_scan_images.php'))->up();

    DB::table('users')->insert([['id' => 1, 'name' => 'Anna'], ['id' => 2, 'name' => 'Bert']]);
    foreach (range(1, 4) as $id) {
        DB::table('files')->insert(['id' => $id, 'title' => "Map {$id}", 'slug' => "map-{$id}", 'map_name' => "mp_{$id}", 'status' => $id === 4 ? 'pending' : 'approved']);
    }
    // 1 und 2 liegen auf einem Stapel
    foreach ([1 => [1.3, 'pending', 1, [1, 2]], 2 => [0.95, 'pending', 1, [2]], 3 => [0.85, 'pending', 3, [3, 4]], 4 => [0.9, 'safe', 4, [3]]] as $id => [$score, $status, $group, $files]) {
        DB::table('symbol_scan_images')->insert(['id' => $id, 'hash' => "h{$id}", 'score' => $score, 'status' => $status, 'group_id' => $group, 'label' => $id === 3 ? 'a swastika' : 'SS runes logo',
            'sample_path' => "textures/t{$id}.jpg", 'thumb' => "bild{$id}", 'reviewed_by' => $status === 'safe' ? 2 : null, 'reviewed_at' => $status === 'safe' ? '2026-12-30 10:00:00' : null]);
        foreach ($files as $file) {
            DB::table('symbol_scan_occurrences')->insert(['image_id' => $id, 'file_id' => $file]);
        }
    }
});

$login = function (string $role = 'admin', int $id = 1) {
    $user = new class extends App\Models\User
    {
        public static string $role = '';

        public function hasRole($roles, ?string $guard = null): bool
        {
            return $roles === self::$role;
        }
    };
    $user::$role = $role;
    $user->forceFill(['id' => $id, 'name' => $id === 1 ? 'Anna' : 'Bert']);
    test()->actingAs($user);
};
$decide = fn (array $changes, int $user = 1) => test()->postJson(route('symbol-review.decide'), ['user' => $user, 'changes' => $changes]);
$marked = fn () => DB::table('files')->where('has_historical_symbols', true)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
$status = fn () => DB::table('symbol_scan_images')->orderBy('id')->pluck('status')->all();

it('lets only admins in, and keeps every answer out of shared caches', function () use ($login) {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'symbol-review.'));
    expect($routes)->toHaveCount(5);

    $address = fn ($r) => $r->getName() === 'symbol-review.image' ? route($r->getName(), ['thumb', 1]) : route($r->getName(), $r->getName() === 'symbol-review.list' ? [] : ['ids' => '1']);
    foreach ($routes as $route) {
        $this->json($route->methods()[0], $address($route))->assertUnauthorized();
        // Jedes Vorschaubild würde sonst als Seitenaufruf gezählt
        expect($route->gatherMiddleware())->toContain('web', 'auth')
            ->and(app('router')->gatherRouteMiddleware($route))->not->toContain(TrackUserActivity::class);
    }
    foreach (['moderator' => false, 'user' => false, 'admin' => true, 'super_admin' => true] as $role => $allowed) {
        $login($role);
        foreach ($routes as $route) {
            $response = $this->json($route->methods()[0], $address($route), ['user' => 1, 'changes' => [[1, 'pending', 'pending']]]);
            $allowed ? $response->assertOk() : $response->assertForbidden();
            if ($allowed) {
                expect($response->headers->get('Cache-Control'))->toContain('private')->not->toContain('public')
                    ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex');
            }
        }
        expect(SymbolReview::canAccess())->toBe($allowed);
    }
    $this->get(route('symbol-review.image', ['thumb', 1]))->assertOk()->assertContent('bild1');
    $this->get(route('symbol-review.image', ['preview', 99]))->assertNotFound();
    $this->get('/admin-tools/symbol-review/hash/1')->assertNotFound();
});

it('lists stacks, filters and says how decisions went in each score range', function () use ($login) {
    $login();
    $list = fn (array $f = []) => $this->getJson(route('symbol-review.list', $f))->assertOk()->json();

    $all = $list();
    expect($all['stacks'])->toBe([[1, 2], [3]])
        ->and($all['stats'])->toBe(['counts' => ['pending' => 3, 'safe' => 1, 'flagged' => 0], 'today' => 0, 'mine' => 0, 'files' => 0])
        ->and(collect($all['ranges'])->firstWhere('range', 9))->toMatchArray(['from' => 0.9, 'to' => 1, 'pending' => 1, 'safe' => 1, 'flagged' => 0]);

    expect($list(['range' => 8])['stacks'])->toBe([[3]])
        ->and($list(['range' => 12])['stacks'])->toBe([[1]])
        ->and($list(['label' => 'a swastika'])['stacks'])->toBe([[3]])
        ->and($list(['q' => 'Map 1'])['stacks'])->toBe([[1]])
        ->and($list(['q' => 't3.jpg'])['stacks'])->toBe([[3]])
        ->and($list(['q' => '%'])['stacks'])->toBe([])
        ->and($list(['files' => 2, 'sort' => 'score_asc'])['stacks'])->toBe([[3], [1]])
        ->and($list(['status' => 'safe'])['stacks'])->toBe([[4]])
        ->and($list(['hint' => 1])['stacks'])->toBe([]);

    DB::table('symbol_scan_images')->where('id', 2)->update(['status' => 'flagged']);
    expect($list(['hint' => 1])['stacks'])->toBe([[1]]);
    $item = $this->getJson(route('symbol-review.items', ['ids' => '1,4']))->json('items');
    expect($item[0])->toMatchArray(['id' => 1, 'files' => [1, 2], 'by' => null])
        ->and($item[0]['twins'])->toHaveCount(1)->and($item[0]['twins'][0])->toMatchArray(['id' => 2, 'status' => 'flagged', 'count' => 1])
        ->and($item[1]['by'])->toBe('Bert')->and($item[1]['at'])->toStartWith('2026-12-30T10:00:00');
    // Bilder gehen nie in diesen Antworten mit
    expect(json_encode([$item, $all]))->not->toContain('bild', 'thumb');

    $this->getJson(route('symbol-review.list', ['status' => 'x']))->assertUnprocessable();
    $this->getJson(route('symbol-review.items', ['ids' => '1;2']))->assertUnprocessable();
});

it('saves several decisions at once and marks exactly the right files', function () use ($login, $decide, $marked, $status) {
    $login();
    $decide([[1, 'pending', 'flagged'], [2, 'pending', 'flagged'], [3, 'pending', 'safe']])->assertOk()
        ->assertJson(['conflicts' => [], 'stats' => ['counts' => ['pending' => 0, 'flagged' => 2, 'safe' => 2], 'today' => 3, 'mine' => 3, 'files' => 2]]);
    expect($marked())->toBe([1, 2])->and(SymbolScanImage::find(1)->reviewed_by)->toBe(1);

    // Datei 2 enthält auch Bild 2, bleibt also markiert
    $decide([[1, 'flagged', 'safe']])->assertOk();
    expect($marked())->toBe([2]);
    $decide([[2, 'flagged', 'pending']])->assertOk();
    expect($marked())->toBe([])->and($status())->toBe(['safe', 'pending', 'safe', 'safe'])
        ->and(SymbolScanImage::find(2)->reviewed_by)->toBeNull()->and(SymbolScanImage::find(2)->reviewed_at)->toBeNull();
});

it('accepts the same decisions twice, and a decision with its undo in one go', function () use ($login, $decide, $marked, $status) {
    $login();
    $decide([[1, 'pending', 'flagged']])->assertOk();
    // Die erste Anfrage kam an, die Antwort nicht; inzwischen brach die Markierung ab
    DB::table('files')->update(['has_historical_symbols' => false]);
    $decide([[1, 'pending', 'flagged']])->assertOk()->assertJson(['conflicts' => []]);
    expect($marked())->toBe([1, 2]);

    $decide([[1, 'pending', 'flagged'], [1, 'flagged', 'pending']])->assertOk()->assertJson(['conflicts' => []]);
    expect($status()[0])->toBe('pending')->and($marked())->toBe([]);

    // Dreimal umentschieden, Antwort verloren: die Wiederholung ist kein Streit mit sich selbst
    $steps = [[1, 'pending', 'flagged'], [1, 'flagged', 'safe']];
    $decide($steps)->assertOk()->assertJson(['conflicts' => [], 'saved' => 1]);
    $decide($steps)->assertOk()->assertJson(['conflicts' => [], 'saved' => 0]);
    expect($status()[0])->toBe('safe')->and($marked())->toBe([]);

    // Beim Schließen kommt alles zusammen, vor oder nach der Anfrage, die noch unterwegs war: der letzte Klick gilt
    foreach ([[0, 1], [1, 0]] as $order) {
        DB::table('symbol_scan_images')->where('id', 1)->update(['status' => 'pending', 'reviewed_by' => null]);
        foreach ($order as $i) {
            $decide([[$steps[0]], $steps][$i])->assertOk();
        }
        expect($status()[0])->toBe('safe')->and($marked())->toBe([]);
    }
});

it('never overwrites the decision of another admin silently', function () use ($login, $decide, $status) {
    $login('admin', 2);
    $decide([[1, 'pending', 'flagged']], 2)->assertOk();
    $login();
    $answer = $decide([[1, 'pending', 'safe'], [3, 'pending', 'safe']])->assertOk()->json('conflicts');
    expect($answer)->toHaveCount(1)->and($answer[0])->toMatchArray(['id' => 1, 'status' => 'flagged', 'by' => 'Bert'])
        ->and($status())->toBe(['flagged', 'pending', 'safe', 'safe']);

    // Auch nicht, wenn die eigenen Klicks zwischendurch auf demselben Stand waren
    $decide([[1, 'pending', 'flagged'], [1, 'flagged', 'safe']])->assertJsonCount(1, 'conflicts');
    expect($status()[0])->toBe('flagged');

    // Gleich entschieden: kein Streit, der Erste bleibt stehen
    $decide([[1, 'pending', 'flagged']])->assertJson(['conflicts' => []]);
    expect(SymbolScanImage::find(1)->reviewed_by)->toBe(2);
    // Wer den neuen Stand kennt, darf ihn ändern
    $decide([[1, 'flagged', 'safe']])->assertJson(['conflicts' => []]);
    expect($status()[0])->toBe('safe');
});

it('gives an image a new address when the scanner delivers a better one', function () use ($login) {
    $login();
    $version = fn () => $this->getJson(route('symbol-review.items', ['ids' => '1']))->json('items.0.v');
    $before = $version();
    expect($version())->toBe($before);
    DB::table('symbol_scan_images')->where('id', 1)->update(['preview' => 'groß']);
    expect($version())->not->toBe($before);
});

it('rejects wrong data and another person in the same browser', function () use ($login, $decide, $status) {
    $login();
    foreach ([[[1, 'pending']], [[1, 'pending', 'weg']], [['1', 'pending', 'safe']], [[1, 'pending', ['safe']]], ['x'], []] as $changes) {
        $decide($changes)->assertUnprocessable();
    }
    $decide([[1, 'pending', 'safe']], 2)->assertUnauthorized();
    expect($status())->toBe(['pending', 'pending', 'pending', 'safe']);
});

it('shows the files of an image, with a link only for those online', function () use ($login) {
    $login();
    $data = $this->getJson(route('symbol-review.files', ['ids' => '1,2,3']))->assertOk()->json();
    expect($data['total'])->toBe(4)->and(array_column($data['files'], 'title'))->toBe(['Map 1', 'Map 2', 'Map 3', 'Map 4'])
        ->and($data['files'][0]['url'])->toEndWith('/files/map-1')->and($data['files'][3]['url'])->toBeNull();
});

it('stacks the same picture but not one with another sign', function () {
    $cross = symbolPicture();
    // Der Abdruck allein hält das kleine Zeichen für gleich
    expect(SymbolGroups::distance(SymbolGroups::fingerprint($cross), SymbolGroups::fingerprint(symbolPicture('bar'))))->toBeLessThanOrEqual(SymbolGroups::MAX_DISTANCE)
        ->and(SymbolGroups::sameDetails($cross, symbolPicture('bar')))->toBeFalse()
        ->and(SymbolGroups::sameDetails($cross, symbolPicture('plain')))->toBeFalse()
        ->and(SymbolGroups::sameDetails($cross, symbolPicture('cross', 30, 70)))->toBeTrue()
        ->and(SymbolGroups::fingerprint('kein Bild'))->toBeNull()
        ->and(SymbolGroups::distance(str_repeat('0', 64), str_repeat('0', 62).'0f'))->toBe(4);

    DB::table('symbol_scan_images')->delete();
    foreach ([1 => $cross, 2 => symbolPicture('bar'), 3 => symbolPicture('cross', 30, 70), 4 => 'kaputt', 5 => null] as $id => $thumb) {
        DB::table('symbol_scan_images')->insert(['id' => $id, 'hash' => "n{$id}", 'thumb' => $thumb, 'status' => $id === 1 ? 'flagged' : 'pending']);
    }
    Artisan::call('symbols:group');
    expect(DB::table('symbol_scan_images')->orderBy('id')->pluck('group_id')->map(fn ($g) => (int) $g)->all())->toBe([1, 2, 1, 4, 5])
        // Zusammenlegen entscheidet nichts
        ->and(DB::table('symbol_scan_images')->where('status', 'pending')->count())->toBe(4);
});

it('puts newly imported images on the stacks and keeps decisions', function () {
    DB::table('symbol_scan_images')->delete();
    $file = tempnam(sys_get_temp_dir(), 'sym');
    $import = function (array $rows) use ($file) {
        file_put_contents($file, implode("\n", array_map(fn ($r) => json_encode(['hash' => $r[0], 'path' => 'a.jpg', 'score' => 1, 'thumb' => base64_encode($r[1]), 'occ' => [[1, 'a.jpg'], [99, 'weg']]]), $rows)));
        Artisan::call('symbols:import', ['path' => $file]);

        return DB::table('symbol_scan_images')->orderBy('id')->pluck('group_id', 'hash')->map(fn ($g) => (int) $g)->all();
    };
    $first = $import([['a', symbolPicture()]]);
    DB::table('symbol_scan_images')->update(['status' => 'flagged']);
    $groups = $import([['a', symbolPicture()], ['b', symbolPicture('cross', 30, 70)]]);
    expect($groups)->toBe(['a' => $first['a'], 'b' => $first['a']])
        ->and(DB::table('symbol_scan_images')->pluck('status', 'hash')->all())->toBe(['a' => 'flagged', 'b' => 'pending'])
        ->and((bool) DB::table('files')->where('id', 1)->value('has_historical_symbols'))->toBeTrue();

    // Das erste Bild bekommt ein ganz anderes Vorschaubild: der Stapel löst sich auf
    $groups = $import([['a', symbolPicture('plain')]]);
    expect($groups['a'])->not->toBe($groups['b']);
    unlink($file);
});

it('gives the browser every text it asks for', function () {
    $code = file_get_contents(resource_path('js/symbol-review.js')).file_get_contents(resource_path('views/filament/pages/symbol-review.blade.php'));
    preg_match_all("/\bt\('([a-z_]+)'/", $code, $m);
    $texts = array_keys(trans('symbols.js', locale: 'en'));
    expect(array_values(array_diff(array_unique($m[1]), $texts)))->toBe([])
        // und keiner steht umsonst in acht Sprachen da
        ->and(array_values(array_filter($texts, fn ($key) => ! str_contains($code, "'{$key}'"))))->toBe([]);
});
