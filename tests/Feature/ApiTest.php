<?php

use App\Http\Middleware\LogApiRequests;
use App\Models\File;
use App\Support\ApiDocs;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\ApiSchema;

beforeEach(function () {
    app()->forgetInstance(Illuminate\Cache\RateLimiter::class); // beim Start schon mit dem Speicher "database" gebaut
    config(['filesystems.disks.s3' => ['driver' => 'local', 'root' => sys_get_temp_dir(), 'url' => 'https://cdn.example']]);
    createFileTables();
    Schema::create('users', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('email')->nullable(), $t->timestamps(), $t->softDeletes()]);
    DB::table('users')->insert(['id' => 1, 'name' => 'Hochlader']);
    DB::table('categories')->insert([['id' => 1, 'name' => 'Maps', 'slug' => 'maps', 'parent_id' => null], ['id' => 2, 'name' => 'CTF', 'slug' => 'maps-ctf', 'parent_id' => 1], ['id' => 3, 'name' => 'Mods', 'slug' => 'mods', 'parent_id' => null]]);

    foreach ([
        ['title' => 'Alpha', 'map_type' => 'ctf', 'released' => '2004-05', 'youtube_id' => 'aaaaaaaaaaa', 'original_author' => 'Ann_X', 'category_id' => 2, 'download_count' => 5, 'objectives' => json_encode(['en' => ['axis' => ['Hold'], 'goals' => ['Win']]])],
        ['title' => 'Bravo', 'map_type' => 'objective', 'released' => '2006', 'released_approx' => true, 'category_id' => 1, 'download_count' => 50],
        ['title' => 'Charlie b1', 'map_type' => 'ctf', 'released' => '2005', 'original_author' => 'AnnoX', 'category_id' => 1, 'download_count' => 500, 'family_id' => 4],
        ['title' => 'Charlie final', 'map_type' => 'ctf', 'released' => '2007-01-02', 'original_author' => 'Ben', 'category_id' => 1, 'download_count' => 7, 'family_id' => 4],
        ['title' => 'Delta', 'category_id' => 3, 'game' => 'RtCW', 'download_count' => 1],
        ['title' => 'Echo', 'status' => 'pending', 'category_id' => 3],
    ] as $i => $row) {
        DB::table('files')->insert($row + ['user_id' => 1, 'slug' => 'f'.($i + 1), 'map_name' => strtolower($row['title']), 'game' => 'ET', 'file_size' => 2048, 'average_rating' => '0.00', 'published_at' => now()->subDays(10 - $i), 'created_at' => now(), 'updated_at' => now()]
            + ['family_id' => null, 'released' => null, 'released_approx' => false, 'youtube_id' => null, 'original_author' => null, 'map_type' => null, 'objectives' => null, 'status' => 'approved']);
    }
});

/** Die Nummern der Treffer, in Reihenfolge */
function apiIds($response): array
{
    return array_column($response->assertOk()->json('results'), 'id');
}

it('filters and sorts the list, newest version only', function (string $query, array $ids) {
    expect(apiIds($this->getJson('/api/v1/files?'.$query)))->toBe($ids);
})->with([
    'alles' => ['', [5, 4, 2, 1]],
    'Spielart' => ['type=ctf', [4, 1]],
    'Video' => ['video=1', [1]],
    'Autor, _ ist kein Platzhalter' => ['author=ann_x', [1]],
    'Autor einer älteren Version' => ['author=annox', [4]],
    'Jahr' => ['year=2004', [1]],
    'Spiel' => ['game=RtCW', [5]],
    'Hauptkategorie mit Unterkategorien' => ['category=maps', [4, 2, 1]],
    'Unterkategorie' => ['category=maps-ctf', [1]],
    'unbekannte Kategorie' => ['category=gibtsnicht', []],
    'Downloads' => ['sort=downloads', [2, 4, 1, 5]],
    'Name' => ['sort=name_desc', [5, 4, 2, 1]],
    'Erscheinungsdatum' => ['sort=released_desc&type=ctf', [4, 1]],
    'Suche nach alter Version' => ['q=Charlie b1', [4]],
    'Blättern' => ['limit=2&offset=1', [4, 2]],
]);

it('takes the same filters in the other lists', function () {
    expect(apiIds($this->getJson('/api/v1/files/latest?type=ctf')))->toBe([4, 1])
        ->and(apiIds($this->getJson('/api/v1/files/top?period=all&year=2006')))->toBe([2])
        ->and(apiIds($this->getJson('/api/v1/files/trending?video=1')))->toBe([1])
        ->and(apiIds($this->getJson('/api/v1/files/search?q=charlie&author=ben')))->toBe([4])
        ->and($this->getJson('/api/v1/files/random?type=objective')->json('file.id'))->toBe(2);
    $this->getJson('/api/v1/files/random?type=race')->assertNotFound()->assertJson(['error' => 'No files found']);
});

it('says whether there is more and caps the limit', function () {
    expect($this->getJson('/api/v1/files/latest?limit=3')->json('meta'))->toBe(['count' => 3, 'limit' => 3, 'offset' => 0, 'has_more' => true])
        ->and($this->getJson('/api/v1/files/latest?limit=3&offset=3')->json('meta'))->toBe(['count' => 1, 'limit' => 3, 'offset' => 3, 'has_more' => false])
        ->and($this->getJson('/api/v1/files/latest?limit=-1')->json('count'))->toBe(1) // gab früher alles aus
        ->and($this->getJson('/api/v1/files/top?period=all&limit=9999')->json('meta.limit'))->toBe(25);
});

it('answers as described', function (string $id, string $url) {
    $data = $this->getJson($url)->assertOk()->json();
    expect(ApiSchema::check($data, ApiDocs::schema(ApiDocs::endpoints()[$id]['returns'])))->toBe([]);
})->with([
    ['files', '/api/v1/files'], ['files_search', '/api/v1/files/search?q=alpha'], ['files_latest', '/api/v1/files/latest'], ['files_top', '/api/v1/files/top?period=all'],
    ['files_trending', '/api/v1/files/trending'], ['files_random', '/api/v1/files/random'], ['files_show', '/api/v1/files/4'], ['files_show', '/api/v1/files/f1'], ['files_by_map', '/api/v1/files/by-map/ALPHA.bsp'],
]);

it('shows all versions with one file', function () {
    $data = $this->getJson('/api/v1/files/3')->assertOk()->json();
    expect($data['family_id'])->toBe(4)
        ->and(array_column($data['versions'], 'is_newest', 'id'))->toBe([4 => true, 3 => false]);
    expect($this->getJson('/api/v1/files/1')->json())->toMatchArray(['family_id' => null, 'versions' => [], 'released' => '2004-05', 'map_type' => 'ctf', 'youtube_id' => 'aaaaaaaaaaa', 'original_author' => 'Ann_X', 'objectives' => ['en' => ['axis' => ['Hold'], 'goals' => ['Win']]]]);
    $this->getJson('/api/v1/files/6')->assertNotFound(); // noch nicht freigegeben
});

it('needs the same number of queries for many files', function () {
    $count = function (string $url) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk();

        return count(DB::getQueryLog());
    };
    expect($count('/api/v1/files/latest?limit=4'))->toBeLessThanOrEqual($count('/api/v1/files/latest?limit=1') + 1);
});

it('caches public answers and tells their age', function () {
    $first = $this->getJson('/api/v1/files/latest?limit=2&type=ctf');
    $etag = $first->headers->get('ETag');
    expect($first->headers->get('Cache-Control'))->toContain('max-age=60', 'public')->and($first->headers->get('Age'))->toBe('0')->and($etag)->not->toBeEmpty();

    DB::table('files')->where('id', 1)->update(['title' => 'Neu']);
    $again = $this->getJson('/api/v1/files/latest?type=ctf&limit=2'); // andere Reihenfolge, gleiche Antwort
    expect($again->getContent())->toBe($first->getContent());

    $same = $this->getJson('/api/v1/files/latest?limit=2&type=ctf', ['If-None-Match' => $etag]);
    expect($same->getStatusCode())->toBe(304)->and($same->getContent())->toBe('');

    Cache::flush();
    $fresh = $this->getJson('/api/v1/files/latest?limit=2&type=ctf', ['If-None-Match' => $etag]);
    expect($fresh->getStatusCode())->toBe(200)->and($fresh->headers->get('ETag'))->not->toBe($etag);

    expect($this->getJson('/api/v1/files/random')->headers->get('Cache-Control'))->toContain('no-store');
    expect($this->getJson('/api/v1/files/99')->assertNotFound()->headers->get('Cache-Control'))->not->toContain('public'); // Fehler nie
});

it('limits searches with 429 and Retry-After, without blocking the rest', function () {
    for ($i = 0; $i < 120; $i++) {
        $last = $this->get('/api/v1/files/search?q=alpha');
    }
    $last->assertOk();
    $blocked = $this->get('/api/v1/files/search?q=alpha')->assertStatus(429);
    expect((int) $blocked->headers->get('Retry-After'))->toBeGreaterThan(0)->and($blocked->json('message'))->not->toBeEmpty();
    $this->get('/api/v1/files/latest')->assertOk();
});

it('always answers errors as json', function () {
    $this->get('/api/v1/files/search')->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['q']]);
    $this->get('/api/v1/files?sort=quatsch')->assertStatus(422)->assertJsonStructure(['errors' => ['sort']]);
    $this->get('/api/v1/tracker/maps?q[]=x')->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['q']]); // war ein Fehler 500
    $this->get('/api/v1/files/top?period=%FF%FE')->assertStatus(422);
    $this->get('/api/v1/files/gibtsnicht')->assertNotFound()->assertJson(['message' => 'File not found.']);
    $this->get('/api/v1/tracker/players/abc')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    $this->get('/api/v1/files/my')->assertStatus(401)->assertJsonStructure(['message']); // wurde als Datei "my" gesucht
});

it('keeps hidden players and bots out of the player endpoints', function () {
    Schema::create('tracker_players', function (Blueprint $t) {
        $t->id();
        foreach (['name', 'name_clean', 'name_html', 'country', 'country_code', 'guid'] as $c) {
            $t->string($c)->nullable();
        }
        foreach (['total_kills', 'total_deaths', 'total_xp', 'total_play_time_minutes', 'total_sessions'] as $c) {
            $t->integer($c)->default(0);
        }
        $t->decimal('elo_rating')->default(1000);
        $t->decimal('elo_peak')->default(1000);
        $t->string('status')->default('active');
        $t->boolean('is_bot')->default(false);
        $t->unsignedBigInteger('merged_into')->nullable();
        $t->timestamp('first_seen_at')->nullable();
        $t->timestamp('last_seen_at')->nullable();
        $t->timestamps();
    });
    Schema::create('tracker_player_sessions', fn (Blueprint $t) => [$t->id(), $t->integer('player_id'), $t->integer('server_id')->nullable(), $t->timestamp('started_at')->nullable()]);
    foreach ([['id' => 1, 'elo_rating' => 1500], ['id' => 2, 'elo_rating' => 1900, 'is_bot' => true], ['id' => 3, 'elo_rating' => 1800, 'status' => 'hidden'], ['id' => 4, 'elo_rating' => 1700, 'merged_into' => 1, 'status' => 'merged']] as $p) {
        DB::table('tracker_players')->insert($p + ['name' => 'ninja'.$p['id'], 'name_clean' => 'ninja'.$p['id'], 'is_bot' => false, 'status' => 'active', 'merged_into' => null, 'last_seen_at' => now()]);
    }

    expect(array_column($this->getJson('/api/v1/tracker/players/top')->assertOk()->json('players'), 'id'))->toBe([1])
        ->and(array_column($this->getJson('/api/v1/tracker/players/search?q=ninja')->json('players'), 'id'))->not->toContain(3, 4)
        ->and($this->getJson('/api/v1/tracker/players/4')->json('id'))->toBe(1);
    $this->getJson('/api/v1/tracker/players/3')->assertNotFound()->assertJson(['error' => 'player_not_found']);
});

it('does not publish the contact data of clans', function () {
    Schema::create('tracker_clans', function (Blueprint $t) {
        $t->id();
        foreach (['tag', 'tag_clean', 'name', 'description', 'website', 'discord', 'country', 'country_code', 'clan_email', 'status'] as $c) {
            $t->string($c)->nullable();
        }
        foreach (['member_count', 'active_member_count', 'total_play_time_minutes', 'is_verified', 'claimed_by_user_id', 'is_locked'] as $c) {
            $t->integer($c)->default(0);
        }
        $t->decimal('avg_elo')->default(0);
        $t->timestamp('first_seen_at')->nullable();
        $t->timestamp('last_seen_at')->nullable();
        $t->timestamps();
    });
    DB::table('tracker_clans')->insert(['tag' => '=X=', 'tag_clean' => '=X=', 'clan_email' => 'clan@example.com', 'status' => 'active', 'member_count' => 3, 'active_member_count' => 3]);

    $response = $this->getJson('/api/v1/tracker/clans')->assertOk();
    expect($response->json('data'))->toHaveCount(1)
        ->and($response->getContent())->not->toContain('clan@example.com', 'claimed_by_user_id', 'is_locked');
});

it('does not write keys into the request log', function () {
    Schema::create('api_request_logs', function (Blueprint $t) {
        $t->id();
        foreach (['method', 'query_string', 'ip_hash', 'user_agent', 'endpoint', 'client_type'] as $c) {
            $t->text($c)->nullable();
        }
        $t->integer('status_code');
        $t->integer('response_ms');
        $t->timestamps();
    });
    $this->getJson('/api/v1/files/latest?api_key=geheim123');
    expect(DB::table('api_request_logs')->count())->toBe(1)
        ->and(json_encode(DB::table('api_request_logs')->get()))->not->toContain('geheim123');
});
