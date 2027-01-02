<?php

use App\Models\User;
use App\Services\MultipartUploadService;
use App\Support\ApiDocs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\ApiSchema;

/*
 * Ruft jede beschriebene Adresse genau so auf, wie die Doku-Seite es zeigt, und vergleicht die Antwort.
 * Alles mit GEHEIM im Text darf in keiner öffentlichen Antwort stehen.
 */
beforeEach(function () {
    app()->forgetInstance(Illuminate\Cache\RateLimiter::class); // beim Start schon mit dem Speicher "database" gebaut
    config(['filesystems.disks.s3' => ['driver' => 'local', 'root' => sys_get_temp_dir().'/api-contract', 'url' => 'https://cdn.example'], 'app.url' => 'http://localhost']);
    Queue::fake();
    DB::connection()->getPdo()->sqliteCreateFunction('FIELD', fn ($value, ...$list) => (int) array_search($value, [null, ...$list], true));

    // Echte Migrationen; was nur MySQL kann, fällt aus. files hat keine eigene Migration.
    foreach (glob(database_path('migrations/*.php')) as $file) {
        if (str_contains($file, 'add_clan_fields_to_posts')) {
            Schema::table('posts', fn ($t) => $t->unsignedBigInteger('clan_id')->nullable()); // legt keine Migration an
        }
        if (preg_match('/tracker|users|clan|posts|tokens|permission|wiki|tutorial|comment/', $file)) {
            try {
                (require $file)->up();
            } catch (RuntimeException) {
            }
        }
    }
    foreach (['tags', 'taggables', 'categories', 'file_screenshots', 'files'] as $table) {
        Schema::dropIfExists($table);
    }
    createFileTables();
    Schema::table('files', fn ($t) => [$t->boolean('virus_scanned')->nullable(), $t->boolean('virus_clean')->nullable(), $t->string('virus_scan_result')->nullable()]);
    foreach (['comments'] as $table) {
        Schema::hasTable($table) ?: Schema::create($table, fn ($t) => [$t->id(), $t->softDeletes()]);
    }
    Schema::create('lua_scripts', fn ($t) => [$t->id(), $t->string('status'), $t->softDeletes()]);
    Schema::table('categories', fn ($t) => [$t->string('type')->default('file'), $t->string('icon')->nullable(), $t->timestamps()]);
    Schema::table('tags', fn ($t) => $t->timestamps());

    $now = now()->toDateTimeString();
    $put = fn (string $table, array $row) => DB::table($table)->insert(array_merge(
        array_intersect_key(['created_at' => $now, 'updated_at' => $now], array_flip(Schema::getColumnListing($table))), $row));

    $put('users', ['id' => 1, 'name' => 'uploader', 'email' => 'GEHEIM@example.com', 'password' => bcrypt('passwort1')]);
    $put('roles', ['id' => 1, 'name' => 'user', 'guard_name' => 'web']);
    $put('categories', ['id' => 1, 'name' => 'Enemy Territory', 'slug' => 'et', 'type' => 'game']);
    $put('categories', ['id' => 10, 'name' => 'Maps', 'slug' => 'maps', 'parent_id' => 1]);
    $file = ['user_id' => 1, 'category_id' => 10, 'game' => 'ET', 'file_size' => 2048, 'file_path' => 'files/GEHEIM.pk3', 'file_hash' => 'GEHEIM', 'published_at' => $now, 'released' => '2004-05', 'average_rating' => '4.50'];
    $put('files', $file + ['id' => 1, 'title' => 'Goldrush', 'slug' => 'goldrush', 'map_name' => 'goldrush', 'map_type' => 'ctf', 'is_featured' => true, 'extracted_metadata' => json_encode(['file_list' => [['name' => 'x/goldrush.way'], ['name' => 'x/goldrush.gm']]])]);
    $put('files', $file + ['id' => 2, 'title' => 'Oasis', 'slug' => 'oasis', 'map_name' => 'oasis', 'map_type' => 'trickjump']);
    $put('files', $file + ['id' => 3, 'title' => 'GEHEIM ctf goldrush oasis', 'slug' => 'GEHEIM', 'map_name' => 'oasis', 'map_type' => 'ctf', 'status' => 'pending', 'is_featured' => true, 'extracted_metadata' => json_encode(['file_list' => [['name' => 'x/goldrush.way']]])]);
    omnibotStorage(['et/nav/goldrush.way' => wayFile(), 'et/nav/goldrush_goals.gm' => goalsFile()]);
    (require database_path('migrations/2027_01_02_160000_create_omnibot_tables.php'))->up();
    $put('file_screenshots', ['file_id' => 1, 'path' => 's/1.jpg', 'is_primary' => true]);
    $put('wiki_articles', ['title' => 'Mapping', 'slug' => 'mapping', 'content' => 'x', 'user_id' => 1, 'status' => 'published', 'published_at' => $now]);
    $put('wiki_articles', ['title' => 'GEHEIM mapping', 'slug' => 'GEHEIM', 'content' => 'x', 'user_id' => 1, 'status' => 'draft']);
    $put('tutorials', ['title' => 'Install', 'slug' => 'install', 'content' => 'x', 'user_id' => 1, 'status' => 'published', 'published_at' => $now]);
    $put('tutorials', ['title' => 'GEHEIM install', 'slug' => 'GEHEIM', 'content' => 'x', 'user_id' => 1, 'status' => 'draft']);

    DB::table('tracker_games')->delete();
    $put('tracker_games', ['id' => 2, 'name' => 'ET Legacy', 'slug' => 'etl', 'short_name' => 'ETL', 'protocol_version' => 84, 'default_port' => 27960]);
    foreach ([270, 152, 26707] as $i => $id) {
        $put('tracker_servers', ['id' => $id, 'game_id' => 2, 'ip' => '10.0.0.'.$i, 'port' => 27960, 'hostname' => 'Legacy '.$id, 'hostname_clean' => 'Legacy '.$id, 'slug' => 's'.$id, 'current_map' => 'oasis', 'current_players' => 3, 'max_players' => 20,
            'is_online' => true, 'status' => 'active', 'last_seen_at' => $now, 'last_poll_at' => $now, 'enhanced_source_ip' => 'GEHEIM', 'server_email' => 'GEHEIM@example.com']);
        $put('tracker_server_map_stats', ['server_id' => $id, 'map_name' => 'oasis', 'times_played' => 3, 'total_time_minutes' => 90, 'avg_players' => 4.5, 'peak_players' => 9, 'last_played_at' => $now]);
    }
    foreach ([11 => 'ninja', 379 => 'ninja 2', 46614 => 'ninja 3', 50 => 'GEHEIM ninja'] as $id => $name) {
        $put('tracker_players', ['id' => $id, 'name' => $name, 'name_clean' => $name, 'guid_hash' => 'GEHEIM'.$id, 'real_guid_hash' => 'GEHEIM', 'elo_rating' => 1500 + $id, 'elo_peak' => 1600, 'total_xp' => 100 + $id, 'total_sessions' => 1, 'status' => $id === 50 ? 'hidden' : 'active',
            'first_seen_at' => $now, 'last_seen_at' => $now, 'has_enhanced_data' => true]);
        $put('tracker_player_aliases', ['player_id' => $id, 'name' => $name, 'name_clean' => $name, 'guid_hash' => 'GEHEIM', 'times_used' => 2, 'first_seen_at' => $now, 'last_seen_at' => $now]);
        $put('tracker_player_sessions', ['player_id' => $id, 'server_id' => 270, 'game_id' => 2, 'started_at' => $now, 'map_name' => 'oasis', 'team' => 'axis', 'score' => 3]);
        $put('tracker_player_weapon_stats', ['player_id' => $id, 'weapon_bit' => 3, 'total_hits' => 5, 'total_atts' => 10, 'total_kills' => 2]);
        $put('tracker_server_top_players', ['server_id' => 270, 'player_id' => $id, 'rank' => $id, 'name_clean' => $name, 'total_xp' => 10, 'total_minutes' => 20, 'computed_at' => $now]);
        $put('tracker_clan_members', ['clan_id' => 3, 'player_id' => $id, 'role' => 'member', 'role_label' => 'Member', 'joined_at' => $now, 'is_active' => true]);
        foreach (['daily', 'weekly', 'monthly', 'alltime'] as $period) {
            $put('tracker_rankings', ['player_id' => $id, 'period' => $period, 'period_date' => '2027-01-01', 'rank' => $id, 'elo_rating' => 1500]);
        }
    }
    foreach ([33812, 25941] as $id) {
        $put('tracker_matches', ['id' => $id, 'server_id' => 270, 'map_name' => 'oasis', 'started_at' => $now, 'ended_at' => $now, 'duration_seconds' => 900, 'player_count_max' => 2]);
        foreach ([11, 379] as $slot => $player) {
            $put('tracker_player_match_stats', ['match_id' => $id, 'server_id' => 270, 'player_id' => $player, 'guid_hash' => 'GEHEIM', 'name_snapshot' => 'ninja', 'name_clean_snapshot' => 'ninja', 'slot' => $slot, 'kills' => 3, 'score' => 10, 'team' => 1, 'class' => 1, 'accuracy_pct' => 20.5]);
            $put('tracker_match_player_weapon_stats', ['match_id' => $id, 'player_id' => $player, 'weapon_bit' => 3, 'hits' => 5, 'atts' => 10, 'kills' => 3]);
        }
    }
    $put('tracker_rtcw_kills', ['server_id' => 26707, 'match_id' => 25941, 'killer_slot' => 1, 'victim_slot' => 2, 'killer_player_id' => 46614, 'victim_player_id' => 11, 'mod_index' => 3, 'weapon_key' => 'mp40', 'category' => 'weapon', 'killed_at' => $now]);
    $put('tracker_maps', ['id' => 1, 'name' => 'oasis', 'name_clean' => 'oasis', 'first_seen_at' => $now, 'last_seen_at' => $now]);
    $put('tracker_server_history', ['server_id' => 270, 'map' => 'oasis', 'players' => 3, 'max_players' => 20, 'polled_at' => $now]);
    $put('tracker_server_rankings', ['server_id' => 270, 'game_id' => 2, 'rank' => 1, 'total_in_game' => 3, 'avg_players_30d' => 4.5, 'polls_counted' => 9, 'computed_at' => $now]);
    $put('tracker_clans', ['id' => 3, 'tag' => '=X=', 'tag_clean' => '=X=', 'name' => 'X', 'clan_email' => 'GEHEIM@example.com', 'member_count' => 3, 'active_member_count' => 3, 'first_seen_at' => $now, 'last_seen_at' => $now, 'status' => 'active']);
    $put('tracker_clan_squads', ['id' => 1, 'clan_id' => 3, 'name' => 'Main']);
    $put('tracker_elo_history', ['player_id' => 11, 'game_id' => 2, 'elo_before' => 1000, 'elo_after' => 1010, 'change' => 10, 'reason' => 'session', 'recorded_at' => $now]);
    $put('tracker_player_daily_stats', ['player_id' => 11, 'game_id' => 2, 'date' => '2027-01-01']);
    $put('clans', ['id' => 7, 'tracker_clan_id' => 3, 'name' => 'X', 'tag' => '=X=', 'slug' => 'x', 'is_active' => true]);
    $put('clan_api_keys', ['clan_id' => 7, 'key' => 'clan-schluessel', 'is_active' => true]);
});

function contractErrors(string $id, $response): array
{
    $endpoint = ApiDocs::endpoints()[$id];
    if ($response->getStatusCode() !== $endpoint['status']) {
        return ["$id: {$response->getStatusCode()} statt {$endpoint['status']} ".mb_substr($response->exception?->getMessage() ?? $response->getContent(), 0, 300)];
    }

    return array_map(fn ($e) => "$id: $e", ApiSchema::check($response->json(), ApiDocs::schema($endpoint['returns'])));
}

it('answers every public example as described, without secrets', function () {
    $errors = [];
    foreach (ApiDocs::endpoints() as $id => $e) {
        if ($e['method'] !== 'GET' || $e['auth'] || $e['type']) {
            continue;
        }
        $response = $this->get(ApiDocs::exampleUrl($e));
        array_push($errors, ...contractErrors($id, $response));
        if (str_contains($response->getContent(), 'GEHEIM')) {
            $errors[] = "$id verrät: ".substr(strstr($response->getContent(), 'GEHEIM'), 0, 60);
        }
        foreach (['data', 'results', 'players', 'servers', 'points'] as $list) {
            if ($response->json($list) === []) {
                $errors[] = "$id: $list ist leer, nichts verglichen";
            }
        }
    }
    expect($errors)->toBe([]);
});

/** Ein S3, das nur so tut */
function fakeMultipart(): void
{
    app()->instance(MultipartUploadService::class, new class extends MultipartUploadService
    {
        public function initiate(string $key, ?string $contentType = null): array
        {
            return ['uploadId' => 'up-'.md5($key), 'key' => $key];
        }

        public function signPart(string $uploadId, string $key, int $partNumber): string
        {
            return 'https://s3.example/'.$key;
        }

        public function complete(string $uploadId, string $key, array $parts): string
        {
            return 'https://s3.example/'.$key;
        }

        public function abort(string $uploadId, string $key): void {}
    });
}

it('runs the account and upload endpoints as described', function () {
    fakeMultipart();
    $call = fn (string $id, array $body, array $headers = []) => $this->json(ApiDocs::endpoints()[$id]['method'], ApiDocs::exampleUrl(ApiDocs::endpoints()[$id]), $body, $headers);
    $errors = [];
    $check = function (string $id, $response) use (&$errors) {
        array_push($errors, ...contractErrors($id, $response));
        $cache = (string) $response->headers->get('Cache-Control');
        if (str_contains($cache, 'public') || ! str_contains($cache, 'private')) {
            $errors[] = "$id: persönliche Antwort mit Cache-Control $cache";
        }

        return $response;
    };

    $check('register', $call('register', ['name' => 'neuer', 'email' => 'neu@example.com', 'password' => 'passwort2', 'password_confirmation' => 'passwort2']));
    $token = $check('login', $call('login', ['email' => 'uploader', 'password' => 'passwort1']))->json('token');
    $auth = ['Authorization' => 'Bearer '.$token];
    $check('me', $call('me', [], $auth));

    $init = $check('upload_init', $call('upload_init', ['filename' => 'my_map.pk3', 'size' => 734003200, 'target' => 'files'], $auth))->json();
    $check('upload_sign', $call('upload_sign', $init + ['partNumber' => 1], $auth));
    $done = $check('upload_complete', $call('upload_complete', $init + ['parts' => [['PartNumber' => 1, 'ETag' => 'x']]], $auth))->json();
    $check('files_store', $call('files_store', ['title' => 'My map', 'category_id' => 10, 'game' => 'et', 'tags' => ['a'], 'file_s3_key' => $done['key'], 'file_filename' => $done['filename'], 'file_size' => $done['size']], $auth));
    $check('files_store', $this->post('/api/v1/files', ['title' => 'My map', 'category_id' => 10, 'file' => Illuminate\Http\UploadedFile::fake()->create('my_map.pk3', 4)], $auth));
    $second = $call('upload_init', ['filename' => 'b.pk3', 'size' => 5, 'target' => 'files'], $auth)->json();
    $check('upload_abort', $call('upload_abort', $second, $auth));
    $mine = $check('files_my', $call('files_my', [], $auth));
    expect($mine->json('total'))->toBe(5)->and($mine->getContent())->not->toContain('file_path', 'file_hash', 'example.com');

    $check('logout', $call('logout', [], $auth));
    app('auth')->forgetGuards();
    $call('me', [], $auth)->assertStatus(401);
    expect($errors)->toBe([]);
});

it('runs the clan tool endpoints as described', function () {
    $errors = [];
    foreach (ApiDocs::endpoints() as $id => $e) {
        if ($e['auth'] !== 'clan') {
            continue;
        }
        $body = array_filter($e['try'], fn ($name) => $e['params'][$name]['in'] === 'body', ARRAY_FILTER_USE_KEY);
        array_push($errors, ...contractErrors($id, $this->json($e['method'], $e['path'], $body, ['X-Clan-Api-Key' => 'clan-schluessel'])));
        $this->json($e['method'], $e['path'], $body)->assertStatus(401);
        $this->json($e['method'], $e['path'].'?_clan[id]=7', $body, ['X-Clan-Api-Key' => 'falsch'])->assertStatus(403);
    }
    expect($errors)->toBe([])->and(DB::table('posts')->where('is_published', true)->count())->toBe(0);
});

it('takes only finished uploads of the same user', function () {
    fakeMultipart();
    [$me, $other] = [User::find(1), User::create(['name' => 'fremd', 'email' => 'f@example.com', 'password' => 'x'])];
    $upload = function (User $user, string $target = 'files') {
        $init = $this->actingAs($user, 'sanctum')->postJson('/api/v1/upload-api/init', ['filename' => 'a.pk3', 'size' => 5, 'target' => $target])->json();

        return $this->postJson('/api/v1/upload-api/complete', $init + ['parts' => [['PartNumber' => 1, 'ETag' => 'x']]])->assertOk()->json('key');
    };
    $store = fn (User $user, string $key) => $this->actingAs($user, 'sanctum')->postJson('/api/v1/files', ['title' => 'x', 'category_id' => 10, 'file_s3_key' => $key, 'file_filename' => 'a.pk3', 'file_size' => 5]);

    $mine = $upload($me);
    $store($me, $mine)->assertCreated();
    foreach ([$upload($other), $upload($me, 'demos'), 'backups/datenbank.sql.gz', 'files/GEHEIM.pk3'] as $key) {
        $store($me, $key)->assertStatus(422)->assertJsonStructure(['errors' => ['file_s3_key']]);
    }

    // Auch beim Abschließen und Abbrechen zählt nur der eigene key
    foreach (['complete', 'abort'] as $step) {
        $init = $this->actingAs($me, 'sanctum')->postJson('/api/v1/upload-api/init', ['filename' => 'a.pk3', 'size' => 5, 'target' => 'files'])->json();
        $this->postJson('/api/v1/upload-api/'.$step, ['uploadId' => $init['uploadId'], 'key' => 'backups/datenbank.sql.gz', 'parts' => [['PartNumber' => 1, 'ETag' => 'x']]])->assertStatus(403);
    }
});

it('ignores unknown parameters in the cache', function () {
    $this->getJson('/api/v1/tracker/servers/270?x=1')->assertOk();
    DB::table('tracker_servers')->where('id', 270)->update(['current_map' => 'neu']);
    // Sonst legt jede erfundene Adresse eine eigene Kopie an und fragt die Datenbank neu
    expect($this->getJson('/api/v1/tracker/servers/270?x=2&utm_source=y')->json('current_map'))->toBe('oasis');
});

it('takes parameters only from the address, not from a body', function () {
    $json = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    // Sonst bekämen alle anderen unter dieser Adresse die Antwort für "oasis"
    $this->call('GET', '/api/v1/files/search?q=goldrush', [], [], [], $json, '{"q":"oasis"}')->assertOk();
    expect($this->getJson('/api/v1/files/search?q=goldrush')->json('results.0.title'))->toBe('Goldrush');
    $this->call('GET', '/api/v1/tracker/clans', [], [], [], $json, '{"q":{"a":1}}')->assertOk();
});

it('limits the expensive waypoint search like the other searches', function () {
    for ($i = 0; $i < 120; $i++) {
        $this->get('/api/v1/bots/map'.$i);
    }
    $this->get('/api/v1/bots/goldrush')->assertStatus(429);
});

it('keeps the parameters in the links to the next page', function () {
    $next = $this->getJson('/api/v1/tracker/rankings?period=weekly&limit=2')->json('next_page_url');
    expect($next)->toContain('period=weekly', 'limit=2', 'page=2')
        ->and($this->getJson($next)->json('data'))->toHaveCount(1);
});

it('sends only the waypoints of approved files', function () {
    $source = tempnam(sys_get_temp_dir(), 'way');
    $zip = new ZipArchive;
    $zip->open($source, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (['x/goldrush.way', 'x/goldrush.gm', 'x/liesmich.txt'] as $name) {
        $zip->addFromString($name, 'Inhalt');
    }
    $zip->close();
    Storage::disk('s3')->put('files/GEHEIM.pk3', file_get_contents($source));

    $response = $this->get(ApiDocs::exampleUrl(ApiDocs::endpoints()['bots_download']))->assertOk()->assertHeader('Content-Type', 'application/zip');
    file_put_contents($source, $response->getContent());
    $zip->open($source);
    expect($zip->numFiles)->toBe(2)->and($zip->getFromName('goldrush.way'))->toBe('Inhalt');
    unlink($source);
    $this->get('/api/v1/bots/goldrush/download?file=3')->assertNotFound(); // noch nicht freigegeben
});

it('keeps a fixed order between entries with the same value', function () {
    // kills ist bei allen 0: ohne feste Reihenfolge stünden Spieler beim Blättern doppelt da oder fehlten
    $ids = fn (string $url, string $field) => array_map(fn ($offset) => $this->getJson($url.(str_contains($url, '?') ? '&' : '?')."limit=1&offset=$offset")->assertOk()->json($field), [0, 1]);
    expect($ids('/api/v1/tracker/leaderboards/kills', 'data.0.player.id'))->toBe([46614, 379])
        ->and($ids('/api/v1/tracker/leaderboards/kills?period=weekly', 'data.0.player.id'))->toBe([46614, 379])
        ->and($ids('/api/v1/tracker/players/11/matches', 'data.0.match_id'))->toBe([25941, 33812])
        ->and($ids('/api/v1/tracker/servers/search?game=etl', 'data.0.id'))->toBe([26707, 270]);
});
