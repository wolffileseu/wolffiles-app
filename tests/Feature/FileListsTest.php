<?php

use App\Http\Middleware\TrackUserActivity;
use App\Jobs\GenerateUserDataExport;
use App\Models\Favorite;
use App\Models\File;
use App\Models\FileList;
use App\Models\User;
use App\Support\FileFamily;
use App\Support\FileLists;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

beforeEach(function () {
    DB::statement('PRAGMA foreign_keys = ON');
    createFileTables();
    createFileRelationTables();
    Schema::table('files', fn (Blueprint $t) => $t->boolean('has_historical_symbols')->default(false));
    Schema::table('favorites', fn (Blueprint $t) => $t->integer('user_id')->nullable());
    (require database_path('migrations/2026_02_10_122517_create_permission_tables.php'))->up();
    $tables = [
        'users' => ['deleted_by', 'name', 'email', 'locale', 'last_activity_at', 'bio', 'website', 'avatar', 'clan', 'favorite_games', 'discord_username', 'telegram_username', 'notification_preferences', 'birthday_day', 'birthday_month', 'password', 'data_export_ready'],
        'activity_logs' => ['user_id', 'action', 'subject_type', 'subject_id', 'properties', 'ip_address'],
        'reports' => ['user_id', 'reportable_type', 'reportable_id', 'reason', 'description', 'status'],
        'lua_scripts' => ['user_id', 'status'], 'tracker_players' => ['claimed_by_user_id', 'last_seen_at'], 'tracker_servers' => ['claimed_by_user_id', 'is_online', 'last_seen_at'],
        'clans' => ['name'], 'clan_managers' => ['clan_id', 'user_id'], 'forum_posts' => ['user_id', 'body'],
        'badges' => ['slug', 'name', 'description', 'icon', 'color', 'criteria_type', 'is_active', 'sort_order', 'criteria_value'], 'user_badges' => ['user_id', 'badge_id', 'earned_at'],
        'notifications' => ['type', 'notifiable_type', 'notifiable_id', 'data', 'read_at'], 'pm_conversations' => ['last_message_at'], 'pm_messages' => ['sender_id', 'body'],
        'pm_conversation_participants' => ['conversation_id', 'user_id', 'left_at', 'last_read_at', 'muted'],
        'wallpapers' => ['is_active', 'sort_order'], 'menus' => ['location'], 'site_stats' => ['key', 'value'], 'partner_links' => ['is_active', 'sort_order'],
        'fastdl_clans' => ['leader_user_id', 'is_active'], 'fastdl_clan_admins' => ['clan_id', 'user_id'], 'settings' => ['key', 'type', 'value'], 'seasonal_events' => ['is_active', 'starts_at', 'ends_at'],
    ];
    foreach ($tables as $name => $columns) {
        Schema::create($name, function (Blueprint $t) use ($name, $columns) {
            $t->id();
            array_map(fn ($c) => $t->text($c)->nullable(), $columns);
            $name === 'users' && $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });
    }
    (require database_path('migrations/2026_05_10_130006_create_pm_user_blocks_table.php'))->up();
    (require database_path('migrations/2027_01_02_180000_create_file_lists_tables.php'))->up();

    Storage::fake('s3');
    Role::create(['name' => 'moderator', 'guard_name' => 'web']);
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    app()->forgetInstance(RateLimiter::class);
    $this->withoutVite();
    $this->withoutMiddleware(TrackUserActivity::class);

    foreach (['owner' => 'Wolf', 'other' => 'Anna', 'mod' => 'Mod'] as $key => $name) {
        $this->$key = (new User)->forceFill(['name' => $name, 'email' => "{$key}@example.com", 'password' => 'x', 'locale' => 'en']);
        $this->$key->save();
    }
    $this->mod->assignRole('moderator');
    DB::table('categories')->insert(['id' => 1, 'slug' => 'maps', 'name' => 'Maps']);
    $bsp = fn (string ...$maps) => json_encode(['file_list' => array_map(fn ($m) => ['name' => "maps/{$m}.bsp"], $maps)]);
    foreach ([1 => ['Oasis Night', 'ET', $bsp('oasis_night', 'bonus')], 2 => ['Falkenstein', 'ET', $bsp('falken', 'evil;quit')], 3 => ['Tram Siege', 'RtCW', $bsp('mp_tram2')], 4 => ['Top Secret Map', 'ET', null], 5 => ['Skin Pack', 'ET', null]] as $id => [$title, $game, $meta]) {
        DB::table('files')->insert(['id' => $id, 'title' => $title, 'slug' => "file-{$id}", 'game' => $game, 'category_id' => 1, 'file_name' => "f{$id}.pk3", 'file_extension' => 'pk3', 'file_size' => 1048576,
            'map_type' => 'objective', 'extracted_metadata' => $meta, 'download_count' => $id * 10, 'map_name' => $id === 4 ? 'secret' : null, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** Liste mit Dateien; Sichtbarkeit wie gewünscht. */
function fileList(User $user, string $name = 'Server maps', array $files = [1, 2, 3], string $visibility = 'private'): FileList
{
    $list = FileLists::create($user, ['name' => $name, 'visibility' => $visibility]);
    array_map(fn ($id) => FileLists::add($list, $id), $files);

    return $list->fresh();
}

function listFiles(FileList $list): array
{
    return $list->items()->pluck('file_id')->all();
}

it('shows private lists to nobody but their owner', function () {
    $list = fileList($this->owner);
    $this->get("/my/lists/{$list->id}")->assertRedirect('/login');
    $this->get("/lists/{$list->token}")->assertNotFound();

    foreach ([$this->other, $this->mod] as $user) {
        $this->actingAs($user);
        $this->get("/my/lists/{$list->id}")->assertNotFound();
        $this->get("/lists/{$list->token}")->assertNotFound();
        $this->get("/lists/{$list->token}/maps")->assertNotFound();
        $this->post("/lists/{$list->token}/copy")->assertNotFound();
        $this->post("/lists/{$list->token}/hide", ['hidden' => 1])->assertNotFound();
        $this->post('/reports', ['reportable_type' => FileList::class, 'reportable_id' => $list->id, 'reason' => 'spam'])->assertNotFound();
        $this->get(route('profile.show', $this->owner))->assertOk()->assertDontSee('Server maps');
    }
    $this->actingAs($this->owner)->get("/my/lists/{$list->id}")->assertOk()->assertSee('Server maps')->assertSee('Falkenstein');
    $this->get("/lists/{$list->token}")->assertRedirect("/my/lists/{$list->id}");
    $this->get('/my/favorites')->assertOk()->assertSee('Server maps')->assertSee('3 files');
    expect(DB::table('activity_logs')->count())->toBe(0); // private Listen stehen nirgends im Protokoll
});

it('lets nobody change the list of someone else', function () {
    $list = fileList($this->owner);
    $mine = fileList($this->other, 'Mine', [1]);
    $item = $list->items()->first()->id;
    $base = "/my/lists/{$list->id}";

    foreach ([$this->other, $this->mod] as $user) {
        $this->actingAs($user);
        $this->putJson($base, ['name' => 'x'])->assertNotFound();
        $this->deleteJson($base)->assertNotFound();
        $this->putJson("{$base}/order", ['items' => [$item]])->assertNotFound();
        $this->putJson("{$base}/files/4")->assertNotFound();
        $this->deleteJson("{$base}/files/1")->assertNotFound();
        $this->patchJson("{$base}/items/{$item}", ['note' => 'x'])->assertNotFound();
        $this->deleteJson("{$base}/items/{$item}")->assertNotFound();
        $this->postJson("{$base}/items/{$item}/restore")->assertNotFound();
        $this->postJson("{$base}/items/{$item}/newest")->assertNotFound();
        $this->getJson("{$base}/maps")->assertNotFound();
    }
    $this->actingAs($this->other);
    // Fremder Eintrag über die eigene Liste, eigener Eintrag in eine fremde Liste
    $this->patchJson("/my/lists/{$mine->id}/items/{$item}", ['note' => 'x'])->assertNotFound();
    $this->postJson("/my/lists/{$mine->id}/items/{$item}/move", ['list' => $mine->id])->assertStatus(422);
    $this->postJson("/my/lists/{$mine->id}/items/{$mine->items()->first()->id}/move", ['list' => $list->id])->assertNotFound();
    $this->getJson('/my/lists/file/1')->assertJsonCount(1, 'lists')->assertJsonPath('lists.0.name', 'Mine');

    expect(listFiles($list))->toBe([1, 2, 3])->and($list->fresh()->name)->toBe('Server maps')
        ->and(DB::table('file_list_items')->whereNotNull('note')->count())->toBe(0);
});

it('shares by link without search engines and changes the address with the visibility', function () {
    $list = fileList($this->owner, visibility: 'link');
    $old = $list->token;
    expect($old)->toMatch('/^[a-z0-9]{32}$/');
    $this->get("/lists/{$old}")->assertOk()->assertSee('Server maps')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('profile.show', $this->owner))->assertOk()->assertDontSee('Server maps');
    $this->get("/my/lists/{$list->id}")->assertRedirect('/login');

    $this->actingAs($this->owner)->put("/my/lists/{$list->id}", ['name' => 'Renamed', 'visibility' => 'link'])->assertRedirect();
    expect($list->fresh()->token)->toBe($old);
    $this->put("/my/lists/{$list->id}", ['name' => 'Renamed', 'visibility' => 'private']);
    $this->put("/my/lists/{$list->id}", ['name' => 'Renamed', 'visibility' => 'public']);
    auth()->logout();
    $this->get("/lists/{$old}")->assertNotFound();
    $this->get("/lists/{$list->fresh()->token}")->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertSee('Renamed')->assertSee('Wolf');
});

it('shows public lists on the profile, but not for blocked people or closed accounts', function () {
    $list = fileList($this->owner, visibility: 'public');
    $address = "/lists/{$list->token}";
    $profile = route('profile.show', $this->owner, false);
    $this->get($profile)->assertOk()->assertSee('Server maps');
    $this->get($address)->assertOk();

    foreach ([[$this->owner, $this->other], [$this->other, $this->owner]] as [$blocker, $blocked]) {
        DB::table('pm_user_blocks')->delete();
        DB::table('pm_user_blocks')->insert(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id]);
        $this->actingAs($this->other)->get($address)->assertNotFound();
        $this->post("{$address}/copy")->assertNotFound();
        $this->get($profile)->assertOk()->assertDontSee('Server maps');
    }
    $this->actingAs($this->mod)->get($address)->assertOk();

    DB::table('users')->where('id', $this->owner->id)->update(['is_active' => false]);
    $this->get($address)->assertNotFound();
    $this->get($profile)->assertDontSee('Server maps');
    DB::table('users')->where('id', $this->owner->id)->update(['is_active' => true, 'deleted_at' => now(), 'deleted_by' => 'admin']);
    $this->get($address)->assertNotFound();
    DB::table('users')->where('id', $this->owner->id)->update(['deleted_by' => 'self']); // selbst gelöscht: die Liste bleibt
    $this->get($address)->assertOk()->assertSee('User Deleted')->assertDontSee('Wolf<', false);
});

it('lets moderators hide a public list that was reported', function () {
    $list = fileList($this->owner, visibility: 'public');
    $address = "/lists/{$list->token}";
    $this->actingAs($this->other)->post('/reports', ['reportable_type' => FileList::class, 'reportable_id' => $list->id, 'reason' => 'spam'])->assertRedirect();
    expect(DB::table('reports')->where('reportable_id', $list->id)->value('status'))->toBe('pending');
    $this->post("{$address}/hide", ['hidden' => 1])->assertNotFound();

    $changed = $list->updated_at;
    $this->travel(5)->minutes();
    $this->actingAs($this->mod)->get($address)->assertSee('Hide list');
    $this->post("{$address}/hide")->assertSessionHasErrors('hidden');
    foreach ([1, 2] as $click) {
        $this->post("{$address}/hide", ['hidden' => 1])->assertRedirect();
    }
    expect($list->fresh()->updated_at->equalTo($changed))->toBeTrue()->and($list->fresh()->hidden_by)->toEqual($this->mod->id)
        ->and(DB::table('activity_logs')->where('action', 'list_hide')->count())->toBe(1);
    $this->get($address)->assertOk()->assertSee('Show list again')->assertSee('name="hidden" value="0"', false);
    $this->actingAs($this->other)->get($address)->assertNotFound();
    $this->get(route('profile.show', $this->owner))->assertDontSee('Server maps');
    $this->actingAs($this->owner)->get($address)->assertNotFound();
    $this->get("/my/lists/{$list->id}")->assertOk()->assertSee('A moderator has hidden this list');

    $this->actingAs($this->mod);
    foreach ([1, 2] as $click) {
        $this->post("{$address}/hide", ['hidden' => 0])->assertRedirect();
    }
    expect($list->fresh()->hidden_at)->toBeNull()->and(DB::table('activity_logs')->where('action', 'list_show')->count())->toBe(1);

    // Privat gestellt ist die Liste auch für Moderatoren zu
    $this->actingAs($this->owner)->put("/my/lists/{$list->id}", ['name' => 'Server maps', 'visibility' => 'private']);
    $this->actingAs($this->mod)->get('/lists/'.$list->fresh()->token)->assertNotFound();
});

it('creates a list from the small window and survives double clicks', function () {
    $this->actingAs($this->owner);
    $this->postJson('/my/lists', ['name' => '  Fun 🔥 ', 'file' => 1])->assertCreated()->assertJson(['list' => ['name' => 'Fun 🔥', 'has' => true, 'count' => 1, 'visibility' => 'private']]);
    $this->postJson('/my/lists', ['name' => 'Fun 🔥', 'file' => 1])->assertStatus(422)->assertJsonValidationErrors('name');
    $id = FileList::sole()->id;
    foreach ([1, 2] as $click) {
        $this->putJson("/my/lists/{$id}/files/2")->assertOk()->assertExactJson(['count' => 2]);
    }
    foreach ([1, 2] as $click) {
        $this->deleteJson("/my/lists/{$id}/files/1")->assertOk()->assertExactJson(['count' => 1]);
    }
    $this->getJson('/my/lists/file/2')->assertOk()->assertJsonPath('lists.0.has', true)->assertHeader('Cache-Control', 'no-store, private');

    // Gesperrte oder fehlende Dateien kommen nicht hinein, auch nicht über eine neue Liste
    DB::table('files')->where('id', 4)->update(['status' => 'pending']);
    $this->putJson("/my/lists/{$id}/files/4")->assertNotFound();
    $this->putJson("/my/lists/{$id}/files/999")->assertNotFound();
    $this->postJson('/my/lists', ['name' => 'Secret', 'file' => 4])->assertNotFound();
    expect(FileList::count())->toBe(1);

    expect(fn () => DB::table('file_list_items')->insert(['file_list_id' => $id, 'file_id' => 2]))->toThrow(Illuminate\Database\UniqueConstraintViolationException::class)
        ->and(fn () => DB::table('file_lists')->insert(['user_id' => $this->owner->id, 'name' => 'Fun 🔥', 'token' => 'x']))->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});

it('keeps the limits', function () {
    $this->actingAs($this->owner);
    foreach ([['name' => ''], ['name' => "\u{200B}"], ['name' => str_repeat('a', 81)], ['name' => ['a']], ['name' => 'a', 'description' => str_repeat('a', 501)], ['name' => 'a', 'visibility' => 'all'], ['name' => 'a', 'file' => 'x']] as $bad) {
        $this->postJson('/my/lists', $bad)->assertStatus(422);
    }
    $list = fileList($this->owner, 'Full', [1]);
    $this->patchJson("/my/lists/{$list->id}/items/{$list->items()->first()->id}", ['note' => str_repeat('a', 201)])->assertStatus(422);

    DB::table('files')->insert(array_map(fn ($i) => ['id' => $i, 'title' => "F{$i}", 'slug' => "f{$i}"], range(1001, 1499)));
    DB::table('file_list_items')->insert(array_map(fn ($i) => ['file_list_id' => $list->id, 'file_id' => $i, 'position' => $i], range(1001, 1499)));
    $this->putJson("/my/lists/{$list->id}/files/2")->assertStatus(422)->assertJsonValidationErrors('file');
    $other = fileList($this->owner, 'Small', [3]);
    $this->postJson("/my/lists/{$other->id}/items/{$other->items()->first()->id}/move", ['list' => $list->id])->assertStatus(422);
    expect($list->items()->count())->toBe(500)->and(listFiles($other))->toBe([3]);

    DB::table('file_lists')->insert(array_map(fn ($i) => ['user_id' => $this->owner->id, 'name' => "L{$i}", 'token' => "t{$i}"], range(1, 48)));
    $this->postJson('/my/lists', ['name' => 'One too many'])->assertStatus(422)->assertJsonFragment(['name' => ['You can have up to 50 lists.']]);

    // 500 Dateien ordnen, auch das muss in einem Rutsch gehen
    $ids = $list->items()->pluck('id')->reverse()->values()->all();
    $this->putJson("/my/lists/{$list->id}/order", ['items' => $ids])->assertOk();
    expect($list->items()->pluck('id')->all())->toBe($ids);
    $this->putJson("/my/lists/{$list->id}/order", ['items' => range(1, 501)])->assertStatus(422);
});

it('slows down too many new lists', function () {
    $this->actingAs($this->owner);
    foreach (range(1, 20) as $n) {
        $this->postJson('/my/lists', ['name' => "List {$n}"])->assertCreated();
    }
    $this->postJson('/my/lists', ['name' => 'List 21'])->assertStatus(429);
});

it('keeps the order, also when another window changed the list', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner);
    [$a, $b, $c] = $list->items()->pluck('id')->all();
    $foreign = fileList($this->other, 'Foreign', [1])->items()->first();
    FileLists::add($list, 4);

    $this->putJson("/my/lists/{$list->id}/order", ['items' => [$c, $a, $a, 99999, $foreign->id, $b]])->assertOk();
    expect(listFiles($list))->toBe([3, 1, 2, 4])->and($list->items()->pluck('position')->all())->toBe([1, 2, 3, 4])
        ->and($foreign->fresh()->position)->toBe(1);
    $this->putJson("/my/lists/{$list->id}/order", ['items' => [['x']]])->assertStatus(422);
});

it('searches and sorts inside a list', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner, files: [1, 3, 2]);
    $order = fn (string $sort, string $q = '') => FileLists::rows($list, $q, $sort)->pluck('file_id')->all();
    expect($order('own'))->toBe([1, 3, 2])->and($order('title'))->toBe([2, 1, 3])->and($order('downloads'))->toBe([3, 2, 1])
        ->and($order('added'))->toBe([2, 3, 1])->and($order('type'))->toBe([2, 1, 3])->and($order('own', 'FALKEN'))->toBe([2]);
    $this->get("/my/lists/{$list->id}?q=tram&sort=title")->assertOk()->assertSee('Tram Siege')->assertDontSee('Falkenstein')->assertSee('To change the order');
    $this->get("/my/lists/{$list->id}?q[]=a&sort[]=b")->assertOk()->assertSee('Objective')->assertSee('RtCW')->assertSee('Maps');
});

it('keeps the place of a missing file without telling its title', function () {
    $list = fileList($this->owner, files: [1, 4, 2], visibility: 'public');
    $item = $list->items()->where('file_id', 4)->first();
    $item->update(['note' => 'Note about the secret']);
    DB::table('files')->where('id', 4)->update(['status' => 'rejected']);

    $this->get("/lists/{$list->token}")->assertOk()->assertSee('No longer available')->assertDontSee('Top Secret Map')->assertDontSee('file-4')->assertDontSee('about the secret');
    $this->get("/lists/{$list->token}?q=Secret")->assertOk()->assertSee('Nothing found in this list');
    $this->getJson("/lists/{$list->token}/maps")->assertOk()->assertDontSee('secret');
    $this->actingAs($this->owner)->get("/my/lists/{$list->id}")->assertSee('No longer available')->assertDontSee('Top Secret Map')->assertSee('about the secret');

    File::find(1)->delete();
    expect(listFiles($list))->toBe([null, 4, 2]);
    $this->get("/my/lists/{$list->id}")->assertOk()->assertDontSee('Oasis Night');
    $this->deleteJson("/my/lists/{$list->id}/items/{$list->items()->first()->id}")->assertOk()->assertExactJson(['count' => 2]);
    expect(File::count())->toBe(4);
});

it('offers the newest version and keeps the chosen one', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner, files: [1, 3]);
    $list->update(['cover_file_id' => 1]);
    FileFamily::join(2, [1]);
    $item = $list->items()->first();

    $this->get("/my/lists/{$list->id}")->assertSee('Oasis Night')->assertSee('There is a newer version')->assertSee('Falkenstein');
    $this->postJson("/my/lists/{$list->id}/items/{$item->id}/newest")->assertOk();
    expect(listFiles($list))->toBe([2, 3])->and($list->fresh()->cover_file_id)->toBe(2);

    // Steht die neueste schon in der Liste, bleibt eine übrig
    FileLists::add($list, 1);
    $this->postJson("/my/lists/{$list->id}/items/{$list->items()->where('file_id', 1)->value('id')}/newest")->assertOk();
    expect(listFiles($list))->toBe([2, 3]);
});

it('moves files between lists without doubles', function () {
    $this->actingAs($this->owner);
    $from = fileList($this->owner, 'From', [1, 2]);
    $to = fileList($this->owner, 'To', [2]);
    [$one, $two] = $from->items()->pluck('id')->all();
    $this->patchJson("/my/lists/{$from->id}/items/{$one}", ['note' => " good\u{202E} one "])->assertOk()->assertExactJson(['note' => 'good one']);
    $this->postJson("/my/lists/{$from->id}/items/{$one}/move", ['list' => $to->id])->assertOk()->assertExactJson(['count' => 1]);
    $this->postJson("/my/lists/{$from->id}/items/{$two}/move", ['list' => $to->id])->assertOk()->assertExactJson(['count' => 0]);
    expect(listFiles($to))->toBe([2, 1])->and($to->items()->pluck('note')->all())->toBe([null, 'good one']);
});

it('shows the chosen picture, otherwise the first one', function () {
    DB::table('file_screenshots')->insert([['file_id' => 2, 'path' => 'two.jpg'], ['file_id' => 3, 'path' => 'three.jpg'], ['file_id' => 5, 'path' => 'five.jpg']]);
    $list = fileList($this->owner, files: [1, 2, 3]);
    $cover = fn () => basename((string) FileLists::covers(FileList::whereKey($list->id)->get())->first()->cover_url);
    expect($cover())->toBe('two.jpg');

    $this->actingAs($this->owner)->patchJson("/my/lists/{$list->id}/items/{$list->items()->where('file_id', 3)->value('id')}", ['cover' => true])->assertOk();
    expect($cover())->toBe('three.jpg');
    DB::table('files')->where('id', 3)->update(['has_historical_symbols' => true]);
    expect($cover())->toBe('two.jpg');
    DB::table('files')->where('id', 2)->update(['status' => 'pending']);
    expect($cover())->toBe('');
});

it('copies a public list once, without the texts of the other person', function () {
    $list = fileList($this->owner, files: [1, 4, 2], visibility: 'public');
    $list->update(['description' => 'My words']);
    $list->items()->first()->update(['note' => 'My note']);
    DB::table('files')->where('id', 4)->update(['status' => 'pending']);
    $this->post("/lists/{$list->token}/copy")->assertRedirect('/login');
    fileList($this->other, 'Server maps', []);

    $this->actingAs($this->other);
    $first = $this->post("/lists/{$list->token}/copy")->assertRedirect()->headers->get('Location');
    expect($this->post("/lists/{$list->token}/copy")->headers->get('Location'))->toBe($first);
    $copy = $this->other->fileLists()->where('name', 'Server maps (2)')->sole();
    expect(listFiles($copy))->toBe([1, 2])->and($copy->visibility)->toBe('private')->and($copy->description)->toBeNull()
        ->and($copy->items()->whereNotNull('note')->count())->toBe(0);

    $list->update(['visibility' => 'link']);
    $this->post("/lists/{$list->token}/copy")->assertNotFound();
    $this->actingAs($this->owner);
    $list->update(['visibility' => 'public']);
    $this->post("/lists/{$list->token}/copy")->assertNotFound();
});

it('gives only real and harmless map names and opens them in the campaign creator', function () {
    $list = fileList($this->owner, "Wölfe's", [3, 2, 1, 5, 4], 'public');
    $games = $this->getJson("/lists/{$list->token}/maps")->assertOk()->json('games');
    expect($games['et']['maps'])->toBe(['falken', 'oasis_night', 'bonus', 'secret'])->and($games['rtcw']['maps'])->toBe(['mp_tram2']);

    $node = (new ExecutableFinder)->find('node');
    if (! $node) {
        test()->markTestSkipped('node fehlt');
    }
    $run = new Process([$node, '-e', 'eval(require("fs").readFileSync(process.argv[1], "utf8")); const s = CampaignTool.decode(process.argv[2]); console.log(JSON.stringify([s.game, s.mode, s.campaigns[0].name, s.campaigns[0].maps.map((m) => m.map)]))',
        public_path('js/campaign-tool.js'), explode('#s=', $games['et']['url'])[1]]);
    $run->run();
    expect(json_decode($run->getOutput(), true))->toBe(['et', 'objective', "Wölfe's", ['falken', 'oasis_night', 'bonus', 'secret']], $run->getErrorOutput());
});

it('never shows texts of users as HTML', function () {
    $bad = '<img src=x onerror=alert(1)>"\'';
    $list = fileList($this->owner, $bad, [1], 'public');
    $list->update(['description' => "{$bad}</textarea>"]);
    $list->items()->first()->update(['note' => $bad]);
    DB::table('files')->where('id', 1)->update(['title' => "{$bad}');alert(2)//"]);
    DB::table('users')->where('id', $this->owner->id)->update(['name' => $bad]);
    fileList($this->owner, $bad.'2', [1]);

    foreach ([[null, "/lists/{$list->token}"], [$this->other, "/lists/{$list->token}"], [$this->owner, "/my/lists/{$list->id}"], [$this->owner, '/my/favorites'], [null, "/user/{$this->owner->id}"]] as [$user, $address]) {
        $user ? $this->actingAs($user->fresh()) : auth()->logout();
        $html = $this->get($address)->assertOk()->getContent();
        expect($html)->toContain('&lt;img src=x')->not->toContain('<img src=x')->not->toContain('"\'</textarea>');
    }
    foreach (Illuminate\Support\Facades\File::allFiles(resource_path('views/frontend/lists')) as $view) {
        expect($view->getContents())->not->toContain('x-html');
    }
    expect(file_get_contents(resource_path('js/components/file-lists.js')))->not->toContain('innerHTML');
});

it('accepts changes only with the token of the page', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner, visibility: 'public');
    foreach (collect(Route::getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'lists.') && $r->methods() !== ['GET', 'HEAD']) as $route) {
        expect($route->gatherMiddleware())->toContain('web', 'auth')->and($route->excludedMiddleware())->toBe([]);
    }
    // Im Test ist die Prüfung sonst aus
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->delete("/my/lists/{$list->id}")->assertStatus(419);
    $this->putJson("/my/lists/{$list->id}/files/4")->assertStatus(419);
    $this->post('/my/lists', ['name' => 'x'])->assertStatus(419);
    $this->withSession(['_token' => 'abc'])->putJson("/my/lists/{$list->id}/files/4", [], ['X-CSRF-TOKEN' => 'abc'])->assertOk();
});

it('leaves the heart alone', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner, files: [1]);
    expect(Favorite::count())->toBe(0);
    $this->post('/files/file-2/favorite')->assertRedirect();
    expect(Favorite::sole()->file_id)->toEqual(2)->and(listFiles($list))->toBe([1]);
    $this->get('/my/favorites')->assertOk()->assertSee('Falkenstein')->assertSee('My favorites')->assertSee('data-add-to-list="2"', false);

    $this->delete("/my/lists/{$list->id}")->assertRedirect('/my/favorites');
    expect(Favorite::count())->toBe(1)->and(File::count())->toBe(5)->and(DB::table('file_list_items')->count())->toBe(0);
    auth()->logout();
    $this->get('/my/favorites')->assertRedirect('/login');
});

it('puts the lists into the export and removes them with the user row', function () {
    $list = fileList($this->owner, files: [1, 4], visibility: 'public');
    $list->items()->where('file_id', 4)->first()->update(['note' => 'mine']);
    DB::table('files')->where('id', 4)->update(['status' => 'rejected']);
    DB::table('forum_posts')->insert(['user_id' => $this->owner->id, 'body' => 'Hello']);
    app()->useStoragePath($dir = sys_get_temp_dir().'/wf-lists-'.bin2hex(random_bytes(6)));
    (new GenerateUserDataExport($this->owner))->handle();
    $zip = new ZipArchive;
    $zip->open("{$dir}/app/exports/export_{$this->owner->id}.zip");
    $data = json_decode($zip->getFromName('wolffiles_daten.json'), true);
    $zip->close();
    Illuminate\Support\Facades\File::deleteDirectory($dir);
    expect($data['file_lists'][0]['name'])->toBe('Server maps')->and($data['file_lists'][0]['files'][0]['title'])->toBe('Oasis Night')
        ->and($data['file_lists'][0]['files'][1])->toMatchArray(['title' => null, 'url' => null, 'note' => 'mine'])->and($data['forum_posts'][0]['body'])->toBe('Hello');

    // Konto löschen auf beiden Seiten: DeleteAccountTest
    $this->owner->fileLists()->delete();
    fileList($this->other, 'Gone with the row', [1]);
    DB::table('users')->where('id', $this->other->id)->delete();
    expect(FileList::count())->toBe(0);
});

it('brings a removed file back with its note and its place', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner, files: [1, 4, 2]);
    $base = "/my/lists/{$list->id}";
    $item = $list->items()->where('file_id', 4)->first();
    $item->update(['note' => 'Keep me']);
    DB::table('files')->where('id', 4)->update(['status' => 'rejected']); // auch ein nicht mehr verfügbarer Eintrag kommt zurück
    $this->postJson("{$base}/items/{$item->id}/restore")->assertNotFound();
    $this->deleteJson("{$base}/items/{$item->id}")->assertOk()->assertExactJson(['count' => 2]);
    $this->actingAs($this->other)->postJson("{$base}/items/{$item->id}/restore")->assertNotFound();
    $this->actingAs($this->owner)->postJson("{$base}/items/{$item->id}/restore")->assertOk()->assertExactJson(['count' => 3, 'restored' => true]);
    expect(listFiles($list))->toBe([1, 4, 2])->and($item->fresh()->note)->toBe('Keep me')->and($item->fresh()->created_at->equalTo($item->created_at))->toBeTrue();
    $this->postJson("{$base}/items/{$item->id}/restore")->assertNotFound();

    // Steht die Datei inzwischen wieder in der Liste, bleibt es bei einer
    $first = $list->items()->first()->id;
    $this->deleteJson("{$base}/items/{$first}")->assertOk();
    FileLists::add($list, 1);
    $this->postJson("{$base}/items/{$first}/restore")->assertOk()->assertExactJson(['count' => 3, 'restored' => false]);

    // Ganz gelöschte Datei: der Platz kommt als „nicht mehr verfügbar“ zurück
    $second = $list->items()->where('file_id', 2)->value('id');
    $this->deleteJson("{$base}/items/{$second}")->assertOk();
    DB::table('files')->where('id', 2)->delete();
    $this->postJson("{$base}/items/{$second}/restore")->assertOk()->assertJsonPath('restored', true);
    expect(listFiles($list))->toContain(null)->toHaveCount(3);
});

it('copies again when the copy was deleted, and says when there is no room', function () {
    $list = fileList($this->owner, visibility: 'public');
    $this->actingAs($this->other);
    $this->post("/lists/{$list->token}/copy")->assertRedirect();
    $this->other->fileLists()->sole()->delete();
    $this->post("/lists/{$list->token}/copy")->assertRedirect('/my/lists/'.$this->other->fileLists()->sole()->id);

    $this->other->fileLists()->delete();
    DB::table('file_lists')->insert(array_map(fn ($i) => ['user_id' => $this->other->id, 'name' => "L{$i}", 'token' => "t{$i}"], range(1, 50)));
    $this->from("/lists/{$list->token}")->followingRedirects()->post("/lists/{$list->token}/copy")->assertOk()->assertSee('You can have up to 50 lists.');
});

it('brings guests back to the list after the login', function () {
    $list = fileList($this->owner, visibility: 'public');
    $login = "/lists/{$list->token}/login";
    $this->get("/lists/{$list->token}")->assertOk()->assertSee($login, false);
    $this->get($login)->assertRedirect('/login');
    expect(session('url.intended'))->toEndWith($login);
    $this->actingAs($this->other)->get($login)->assertRedirect("/lists/{$list->token}");
});

it('survives absurd page numbers', function () {
    $list = fileList($this->owner, visibility: 'public');
    foreach (['9223372036854775807', '99', '-1', 'x'] as $page) {
        $this->get("/lists/{$list->token}?page={$page}")->assertOk()->assertSee('Falkenstein');
    }
});

it('offers sharing on a private list and the link on a shared one', function () {
    $this->actingAs($this->owner);
    $list = fileList($this->owner);
    $this->get("/my/lists/{$list->id}")->assertSee('🔗</span> Share', false)->assertDontSee('Copy link');
    $list->update(['visibility' => 'link']);
    $this->get("/my/lists/{$list->id}")->assertSee('Copy link')->assertDontSee('🔗</span> Share', false);
});

it('counts visits to lists without their address and ignores the small requests', function () {
    $this->withMiddleware(TrackUserActivity::class);
    DB::table('site_stats')->insert(['key' => 'total_pageviews', 'value' => 0]);
    Schema::create('site_analytics', function (Blueprint $t) {
        $t->id();
        foreach (['ip', 'country', 'path', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'browser', 'os', 'device', 'locale', 'user_id', 'is_unique_today', 'created_at'] as $column) {
            $t->text($column)->nullable();
        }
    });
    $list = fileList($this->owner, visibility: 'link');
    $own = "/my/lists/{$list->id}";
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Firefox/140.0'])->actingAs($this->owner);
    $this->getJson('/my/lists/file/5')->assertOk();
    $this->putJson("{$own}/files/5")->assertOk();
    $this->getJson("{$own}/maps")->assertOk();
    $this->getJson("/lists/{$list->token}/maps")->assertOk();
    $this->postJson('/my/lists', ['name' => 'Quiet'])->assertCreated();
    expect(DB::table('site_analytics')->count())->toBe(0)->and((int) DB::table('site_stats')->value('value'))->toBe(0);

    $this->get("/lists/{$list->token}")->assertOk();
    $this->get("{$own}?q=secret")->assertOk();
    $this->get('/my/favorites', ['Referer' => "http://localhost/lists/{$list->token}?page=2"]);
    $this->get('/my/favorites', ['Referer' => "http://localhost{$own}?q=secret"]);
    $this->get('/my/favorites', ['Referer' => 'https://example.com/page?from=/lists/x']);
    expect(DB::table('site_analytics')->orderBy('id')->pluck('path')->all())->toBe(['/lists/…', '/my/lists/…', '/my/favorites', '/my/favorites', '/my/favorites'])
        ->and(DB::table('site_analytics')->orderBy('id')->pluck('referrer')->all())->toBe([null, null, 'http://localhost/lists/…', 'http://localhost/my/lists/…', 'https://example.com/page?from=/lists/x']);
});

/** Fährt die Fenster-Logik in node ab; fetch antwortet erst, wenn das Skript es sagt. */
function runFileLists(string $script): array
{
    $node = (new ExecutableFinder)->find('node');
    if (! $node) {
        test()->markTestSkipped('node fehlt');
    }
    $code = str_replace('export function', 'function', file_get_contents(resource_path('js/components/file-lists.js')));
    $setup = <<<'JS'
        globalThis.document = { querySelector: () => null, addEventListener() {} };
        const calls = [], waiting = [];
        globalThis.fetch = (url, o) => { calls.push(`${o.method} ${url} ${o.body ?? ''}`.trim()); return new Promise((r) => waiting.push((data) => r({ ok: true, json: async () => data }))); };
        const answer = async (data) => { waiting.shift()(data); await new Promise((r) => setTimeout(r)); };
        const d = fileListDialog({ added: 'added :list', removed: 'removed :list' }, { base: '/b', menu: '/m/0' });
        d.$refs = { dialog: { showModal() {}, querySelector: () => null } };
        d.$nextTick = () => {};
        const open = async (file, lists) => { d.open({ dataset: { addToList: file, title: 'x' } }); await answer({ lists }); };
    JS;
    $run = new Process([$node, '--input-type=module', '-e', "{$code}\n{$setup}\n{$script}"]);
    $run->mustRun();

    return json_decode($run->getOutput(), true);
}

it('never changes another file when the window moves on before the answer', function () {
    $out = runFileLists(<<<'JS'
        await open(1, [{ id: 7, name: 'A', count: 1, has: true }]);
        const list = d.lists[0];
        d.toggle(list, { checked: false });
        d.toggle(list, { checked: true });
        d.open({ dataset: { addToList: 2, title: 'y' } });
        await answer({ count: 0 });
        await answer({ lists: [{ id: 7, name: 'A', count: 0, has: false }] });
        await answer({ count: 1 });
        console.log(JSON.stringify({ calls, has: d.lists[0].has, say: d.say }));
    JS);
    expect($out['calls'])->toBe(['GET /m/1', 'DELETE /b/7/files/1', 'GET /m/2', 'PUT /b/7/files/1'])->and($out['has'])->toBeFalse()->and($out['say'])->toBe('');

    $out = runFileLists(<<<'JS'
        await open(1, []);
        d.name = 'New';
        d.create();
        d.open({ dataset: { addToList: 2, title: 'y' } });
        await answer({ list: { id: 8, name: 'New', count: 1, has: true } });
        await answer({ lists: [{ id: 8, name: 'New', count: 1, has: false }] });
        console.log(JSON.stringify({ calls, lists: d.lists, say: d.say, saving: d.saving }));
    JS);
    expect($out['calls'][1])->toBe('POST /b {"name":"New","file":1}')->and($out['lists'])->toHaveCount(1)
        ->and($out['lists'][0]['has'])->toBeFalse()->and($out['say'])->toBe('')->and($out['saving'])->toBeFalse();
});
