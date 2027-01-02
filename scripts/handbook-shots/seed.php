<?php

// Erfundene Demo-Daten für die Bilder im Handbuch. Alle Nutzer, Maps und Texte sind ausgedacht.
// Die pk3-Dateien entstehen hier und laufen durch dieselbe Analyse wie echte Uploads.
use App\Jobs\AnalyzeUploadedFile;
use App\Models\File;
use App\Models\FileVersionSuggestion;
use App\Models\User;
use App\Support\FileFamily;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
str_ends_with((string) config('database.connections.mysql.unix_socket'), '/db.sock') || exit("Das ist nicht die Demo-Datenbank\n");

$run = getenv('HANDBOOK_RUN');
Illuminate\Support\Facades\Http::fake(); // nichts verlässt den Rechner
(new Database\Seeders\DatabaseSeeder)->run(); // 10 = Maps, 12 = Bots, wie auf der Live-Seite
DB::table('users')->where('email', 'admin@wolffiles.eu')->update(['name' => 'Team Admin', 'email' => 'admin@example.org', 'password' => bcrypt(Str::random(40))]);

// Rechte der Rolle moderator wie auf der Live-Seite
$rights = ['file' => 'view_any view create update', 'lua::script' => 'view_any view create update', 'tracker::claim' => 'view_any view create update',
    'post' => 'view_any view create update delete delete_any', 'report' => 'view_any view', 'comment' => 'view_any view', 'pm::message::report' => 'view_any view update',
    'wiki::article' => 'view_any view', 'category' => 'view_any view', 'tag' => 'view_any view', 'user' => 'view_any view'];
foreach ($rights as $subject => $list) {
    foreach (explode(' ', $list) as $right) {
        Role::findByName('moderator')->givePermissionTo(Permission::findOrCreate("{$right}_{$subject}"));
    }
}

/** Profilbild: Anfangsbuchstabe auf Farbe, damit kein fremder Dienst gefragt wird. */
$avatar = function (string $name, array $rgb): string {
    $im = imagecreatetruecolor(160, 160);
    imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
    $small = imagecreatetruecolor(9, 15);
    imagefill($small, 0, 0, imagecolorallocate($small, ...$rgb));
    imagestring($small, 5, 0, 0, $name[0], imagecolorallocate($small, 255, 255, 255));
    imagecopyresized($im, $small, 44, 20, 0, 0, 72, 120, 9, 15);
    ob_start();
    imagepng($im);
    Storage::disk('s3')->put($path = 'avatars/'.Str::slug($name).'.png', ob_get_clean());

    return $path;
};
$user = function (string $name, string $email, string $locale, array $rgb, array $more = []) use ($avatar): User {
    $u = (new User)->forceFill($more + ['name' => $name, 'email' => $email, 'locale' => $locale, 'password' => bcrypt('handbook-demo'), 'email_verified_at' => now(),
        'is_active' => true, 'avatar' => $avatar($name, $rgb), 'created_at' => now()->subYears(2), 'last_login_at' => now()->subHours(3)]);
    $u->saveQuietly();

    return $u;
};
foreach (['de', 'fr', 'en'] as $l) {
    $user('MarbleFox', "moderator-{$l}@example.org", $l, [180, 83, 9], ['discord_id' => '10000000000000000'.ord($l[0]), 'discord_username' => 'marblefox'])->assignRole('moderator');
}
$tilia = $user('Tilia_K', 'uploader-de@example.org', 'de', [21, 128, 61]);
$pine = $user('PineWalker', 'uploader-fr@example.org', 'fr', [29, 78, 216]);
$lars = $user('LarsVektor', 'uploader-en@example.org', 'en', [126, 34, 206]);
$nord = $user('Nordwind77', 'nordwind@example.org', 'de', [15, 118, 110]);

$pk3 = function (string $map, ?string $level, string $readme = '', array $more = []) use ($run): string {
    @mkdir("{$run}/build", 0700, true);
    $zip = new ZipArchive;
    $zip->open($path = "{$run}/build/{$map}.pk3", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString("maps/{$map}.bsp", str_repeat(random_bytes(1024), 3200));
    $zip->addFromString("maps/{$map}.script", "game_manager\n{\n\tspawn\n\t{\n\t\twm_axis_respawntime 30\n\t\twm_allied_respawntime 20\n\t\twm_set_round_timelimit 20\n\t}\n}\n");
    $zip->addFromString("scripts/{$map}.arena", "{\nmap \"{$map}\"\nlongname \"".Str::headline($map)."\"\ntype \"wolfmp wolfsw\"\ntimelimit 20\naxisRespawnTime 30\nalliedRespawnTime 20\n}\n");
    $zip->addFromString("scripts/{$map}.shader", "textures/{$map}/wall01\n{\n\tqer_editorimage textures/{$map}/wall01.jpg\n}\n");
    foreach (['wall01', 'wall02', 'floor01', 'metal03'] as $t) {
        $zip->addFromString("textures/{$map}/{$t}.jpg", random_bytes(random_int(90000, 260000)));
    }
    $level && $zip->addFile("{$run}/levels/{$level}.jpg", "levelshots/{$map}.jpg");
    $readme && $zip->addFromString('readme.txt', $readme);
    foreach ($more as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
};
$pack = function (string $name, array $files) use ($run): string {
    $zip = new ZipArchive;
    $zip->open($path = "{$run}/build/{$name}", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $inner => $content) {
        is_file($content) ? $zip->addFile($content, $inner) : $zip->addFromString($inner, $content);
    }
    $zip->close();

    return $path;
};
$add = function (User $by, string $title, string $path, array $with = [], array $levels = []) use ($run): File {
    $key = 'files/2027/01/'.Str::uuid().'.'.($ext = pathinfo($path, PATHINFO_EXTENSION));
    Storage::disk('s3')->put($key, file_get_contents($path));
    $file = new File;
    $file->forceFill($with + ['user_id' => $by->id, 'title' => $title, 'category_id' => 10, 'game' => 'ET', 'status' => 'pending', 'file_path' => $key, 'file_name' => basename($path),
        'file_extension' => $ext, 'file_size' => filesize($path), 'file_hash' => hash_file('sha256', $path), 'mime_type' => 'application/zip',
        'virus_scanned' => true, 'virus_clean' => true, 'virus_scan_result' => 'Clean', 'created_at' => now()->subHours(2)]);
    File::withoutTimestamps(fn () => $file->save());
    AnalyzeUploadedFile::dispatchSync($file);
    foreach ($levels as $i => $level) {
        $image = new Illuminate\Http\UploadedFile("{$run}/levels/{$level}.jpg", "{$level}.jpg", 'image/jpeg', null, true);
        app(App\Services\FileUploadService::class)->uploadScreenshot($file, $image, $i + 5);
    }

    return $file->fresh();
};
$online = fn (int $days, int $downloads = 0) => ['status' => 'approved', 'created_at' => now()->subDays($days), 'published_at' => now()->subDays($days), 'reviewed_at' => now()->subDays($days), 'download_count' => $downloads];
$story = fn (string $text) => $text."\n\nAllies attack, Axis defend. 20 minutes, 6 to 20 players.";

// ---- Schon online
$add($nord, 'Old Mill', $pk3('oldmill', 'village', "Old Mill\nAuthor: Nordwind77\nVersion: final\n\nAllies steal the documents from the mill and bring them to the truck."), $online(210, 1843) + ['version' => 'Final', 'original_author' => 'Nordwind77', 'released' => '2024-06', 'description' => $story('A small village with a mill. Steal the documents and bring them to the truck.')]);
$add($tilia, 'Harbour Raid B2', $pk3('harbour_raid_b2', 'harbour', "Harbour Raid, beta 2\nAuthor: Tilia_K"), $online(95, 412) + ['version' => 'B2', 'original_author' => 'Tilia_K', 'description' => $story('Night raid on a harbour. Blow up the crane and escape by boat.')]);
$add($pine, 'Signal Beach', $pk3('signal_beach', 'beach', "Signal Beach\nAuthor: PineWalker"), $online(60, 977) + ['version' => '1.0', 'original_author' => 'PineWalker', 'description' => $story('Land on the beach, take the bunker and send the signal.')]);
$add($lars, 'Wadi Outpost', $pk3('wadi_outpost', 'desert', "Wadi Outpost\nAuthor: LarsVektor"), $online(33, 655) + ['version' => '1.2', 'original_author' => 'LarsVektor', 'description' => $story('A lonely outpost in the desert with a well and a fuel depot.')]);
$add($nord, 'Old Mill Bot Files', $pack('oldmill_bots.zip', ['omni-bot/et/nav/oldmill.gm' => '// goals', 'omni-bot/et/nav/oldmill.way' => random_bytes(40000), 'omni-bot/et/nav/oldmill_goals.gm' => '// goals']), $online(200, 320) + ['category_id' => 12, 'original_author' => 'Nordwind77', 'description' => 'Waypoints for Omni-Bot for the map Old Mill.']);

// ---- Wartend, jede mit einem typischen Fall
$add($nord, 'Frostwerk', $pk3('frostwerk', 'winter', "FROSTWERK\n=========\nAuthor:   Nordwind77\nVersion:  final\nPlayers:  6-24\n\nAllies must blow up the main door of the bunker,\nsteal the radio codes and send them from the tower.\n\nYou may share this map freely as long as this readme\nstays with it."), ['version' => 'Final', 'original_author' => 'Nordwind77', 'released' => '2027-01', 'map_type' => 'objective', 'description' => $story("A bunker in deep snow. Blow up the main door, steal the radio codes and send them from the tower."), 'created_at' => now()->subMinutes(50)], ['winter']);
$b3 = $add($tilia, 'Harbour Raid B3', $pk3('harbour_raid_b3', 'harbour', "Harbour Raid, beta 3\nAuthor: Tilia_K\n\nNew: second way to the crane, better light."), ['version' => 'B3', 'original_author' => 'Tilia_K', 'description' => $story('Third beta: a second way to the crane and better light.'), 'created_at' => now()->subMinutes(95)]);
FileVersionSuggestion::query()->where('file_id', $b3->id)->update(['by_uploader' => true]);
$add($pine, 'Station 44 Mappack', $pack('station44_pack.zip', ['station44.pk3' => $pk3('station44', 'station', "Station 44\nAuthor: PineWalker"), 'station44_night.pk3' => $pk3('station44_night', 'harbour'), 'readme.txt' => "Two maps in one pack:\n- station44\n- station44_night"]), ['original_author' => 'PineWalker', 'description' => $story('Two versions of a railway station: day and night.'), 'virus_scanned' => false, 'virus_clean' => null, 'virus_scan_result' => null, 'created_at' => now()->subMinutes(4)]);
$add($lars, 'wadi map new', $pk3('wadi_tarek', null), ['game' => 'RtCW', 'description' => 'my new map', 'created_at' => now()->subHours(5)]);
$add($tilia, 'Waypoints Old Mill v2', $pack('oldmill_bots_v2.zip', ['omni-bot/et/nav/oldmill.gm' => '// goals 2', 'omni-bot/et/nav/oldmill.way' => random_bytes(42000), 'readme.txt' => 'Copy the folder omni-bot into your server folder.']), ['category_id' => 12, 'original_author' => 'Tilia_K', 'description' => 'New waypoints, the bots now use the cellar.', 'created_at' => now()->subHours(7)]);
$add($pine, 'Config Helper', $pack('config_helper.zip', ['config_helper.exe' => random_bytes(300000), 'readme.txt' => 'Start the program and choose your config.']), ['category_id' => App\Models\Category::where('name', 'Tools')->value('id'), 'description' => 'Small program that edits your config.', 'virus_clean' => false, 'virus_scan_result' => 'INFECTED: Win.Test.EICAR_HDB-1', 'created_at' => now()->subHours(9)]);

// ---- Abgelehnt: so sieht es der Hochlader
foreach ([[$tilia, 'de'], [$pine, 'fr'], [$lars, 'en']] as [$u, $l]) {
    $add($u, 'Night Convoy', $pack("night_convoy_{$l}.zip", ['night_convoy.pk3' => random_bytes(200000)]), ['status' => 'rejected', 'rejection_reason' => __('review.reason.broken.text', locale: $l), 'created_at' => now()->subDays(3)]);
}
foreach (['Objective', 'Snow', 'Night', 'Desert', 'Small', 'Medium', 'Large', 'Sniper'] as $tag) {
    App\Models\Tag::firstOrCreate(['slug' => Str::slug($tag)], ['name' => $tag]);
}
File::firstWhere('title', 'Frostwerk')->tags()->sync(App\Models\Tag::whereIn('name', ['Objective', 'Snow'])->pluck('id'));

// ---- Lua, Meldungen, Kommentare, Ansprüche
$now = ['created_at' => now()->subHours(6), 'updated_at' => now()];
Storage::disk('s3')->put('lua-scripts/welcome.lua', "-- welcome message\n");
DB::table('lua_scripts')->insert(['user_id' => $lars->id, 'title' => 'Welcome Message', 'slug' => 'welcome-message', 'description' => '<p>Greets every player by name.</p>', 'file_path' => 'lua-scripts/welcome.lua', 'file_name' => 'welcome.lua',
    'file_size' => 2210, 'version' => '1.1', 'compatible_mods' => '["legacy","nitmod"]', 'status' => 'pending', 'category_id' => App\Models\Category::where('type', 'lua')->value('id')] + $now);
$beach = File::firstWhere('title', 'Signal Beach')->id;
DB::table('reports')->insert(['user_id' => $nord->id, 'reportable_type' => File::class, 'reportable_id' => $beach, 'reason' => 'broken', 'description' => 'The archive stops at 80 %.', 'status' => 'pending'] + $now);
foreach ([[$lars, 'Great light in the tunnel!'], [$tilia, 'Played it with 12 people, a lot of fun.']] as [$u, $text]) {
    DB::table('comments')->insert(['user_id' => $u->id, 'commentable_type' => File::class, 'commentable_id' => $beach, 'body' => $text, 'is_approved' => true] + $now);
}
$board = DB::table('forum_categories')->insertGetId(['name' => 'Mapping', 'slug' => 'mapping', 'description' => 'Questions about making maps', 'sort_order' => 1] + $now);
$thread = DB::table('forum_threads')->insertGetId(['forum_category_id' => $board, 'user_id' => $tilia->id, 'title' => 'How do I light a tunnel?', 'slug' => 'how-do-i-light-a-tunnel', 'posts_count' => 2, 'last_post_at' => now(), 'last_post_user_id' => $nord->id] + $now);
foreach ([[$tilia, 'My tunnel is too dark. What do you use?'], [$nord, 'Small lights close to the lamps, and one weak light in the middle.']] as [$u, $text]) {
    DB::table('forum_posts')->insert(['forum_thread_id' => $thread, 'user_id' => $u->id, 'body' => $text] + $now);
}
File::where('title', 'wadi map new')->update(['virus_scanned' => true, 'virus_clean' => null, 'virus_scan_result' => 'ERROR: timeout']);
DB::statement('SET FOREIGN_KEY_CHECKS=0');
$player = DB::table('tracker_players')->insertGetId(['name' => 'Tilia_K', 'name_clean' => 'Tilia_K', 'guid_hash' => hash('sha256', 'demo')] + $now);
DB::table('tracker_claims')->insert(['user_id' => $tilia->id, 'claimable_type' => 'player', 'claimable_id' => $player, 'message' => 'This is my player name since 2019.', 'proof_type' => 'screenshot', 'status' => 'pending'] + $now);
// Eine gemeldete private Nachricht, ebenfalls erfunden
$talk = DB::table('pm_conversations')->insertGetId(['subject' => 'Hello', 'created_by' => $pine->id, 'last_message_at' => now(), 'message_count' => 1] + $now);
$spam = App\Models\Pm\PmMessage::forceCreate(['conversation_id' => $talk, 'sender_id' => $pine->id, 'body' => 'Buy cheap game accounts in my shop! Only today!'] + $now);
DB::table('pm_message_reports')->insert(['reporter_id' => $lars->id, 'message_id' => $spam->id, 'conversation_id' => $talk, 'reason_code' => 'spam', 'reason_text' => 'He sends this to everybody.', 'status' => 'open'] + $now);
DB::table('jobs')->truncate();
Illuminate\Support\Facades\Cache::flush();
echo File::count()." Dateien, ".User::count()." Nutzer\n";
foreach (File::orderBy('id')->get() as $f) {
    echo "{$f->id} {$f->status} {$f->title} | {$f->map_name} | Bilder {$f->screenshots()->count()} | Dateien ".($f->extracted_metadata['total_files'] ?? '-').' | '.($f->versionSuggestion()?->other->title ?? '')."\n";
}
