<?php

use App\Console\Commands\VirusScanFiles;
use App\Http\Middleware\TrackUserActivity;
use App\Jobs\SendStaffDm;
use App\Models\BugTracker;
use App\Models\Clan;
use App\Models\ClanApplication;
use App\Models\ClanProposal;
use App\Models\Comment;
use App\Models\Demo;
use App\Models\File;
use App\Models\ForumThread;
use App\Models\LuaScript;
use App\Models\Pm\PmMessage;
use App\Models\Report;
use App\Models\Support\Category;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\Tracker\TrackerClaim;
use App\Models\Tracker\TrackerPlayer;
use App\Models\Tracker\TrackerPlayerReport;
use App\Models\Tutorial;
use App\Models\TutorialCategory;
use App\Models\User;
use App\Models\WikiArticle;
use App\Models\WikiRevision;
use App\Models\WikiTalkMessage;
use App\Services\MultipartUploadService;
use App\Services\StaffDm;
use App\Support\StaffDmMessage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Tabelle mit freien Textspalten, Zeitstempeln und deleted_at. */
function dmTable(string $name, array $columns): void
{
    Schema::create($name, function (Blueprint $t) use ($columns) {
        $t->id();
        foreach ($columns as $c) {
            $t->text($c)->nullable();
        }
        $t->timestamps();
        $t->softDeletes();
    });
}

beforeEach(function () {
    createFileTables();
    Schema::table('files', fn ($t) => [$t->integer('reviewed_by')->nullable(), $t->boolean('virus_scanned')->nullable(), $t->boolean('virus_clean')->nullable(), $t->string('virus_scan_result')->nullable(), $t->string('rejection_reason')->nullable()]);
    Schema::table('categories', fn ($t) => $t->string('name_translations')->nullable());
    (require database_path('migrations/2026_02_10_122517_create_permission_tables.php'))->up();
    dmTable('users', ['name', 'email', 'discord_id', 'discord_username', 'locale', 'notification_preferences', 'is_active', 'last_activity_at', 'bio', 'website', 'telegram_username', 'clan', 'avatar', 'favorite_games', 'profile_data', 'birthday_day', 'birthday_month', 'remember_token', 'total_uploads', 'is_trusted_uploader']);
    dmTable('badges', ['slug']);
    dmTable('favorites', ['user_id']);
    dmTable('notifications', ['notifiable_type', 'notifiable_id', 'read_at']);
    dmTable('pm_conversations', ['last_message_at']);
    dmTable('pm_conversation_participants', ['conversation_id', 'user_id', 'joined_at', 'left_at', 'last_read_at', 'muted', 'is_creator']);
    dmTable('wallpapers', ['is_active', 'sort_order']);
    dmTable('menus', ['location']);
    dmTable('site_stats', ['key', 'value']);
    dmTable('partner_links', ['is_active', 'sort_order']);
    dmTable('fastdl_clans', ['leader_user_id', 'is_active']);
    dmTable('fastdl_clan_admins', ['clan_id', 'user_id']);
    dmTable('settings', ['key', 'type', 'value']);
    dmTable('seasonal_events', ['is_active', 'starts_at', 'ends_at']);
    dmTable('profile_fields', ['key', 'is_active', 'sort_order']);
    dmTable('comments', ['user_id', 'commentable_type', 'commentable_id', 'parent_id', 'body', 'is_approved']);
    dmTable('activity_logs', ['user_id', 'action', 'subject_type', 'subject_id', 'properties', 'ip_address']);
    dmTable('forum_categories', ['name', 'slug', 'name_translations', 'is_locked']);
    dmTable('forum_threads', ['forum_category_id', 'user_id', 'title', 'slug', 'is_pinned', 'is_locked', 'posts_count', 'views_count', 'last_post_at', 'last_post_user_id']);
    dmTable('forum_posts', ['forum_thread_id', 'user_id', 'body', 'is_solution', 'edited_at', 'edited_by']);

    config(['support.discord.bot_token' => 'geheimes-token', 'app.url' => 'https://wolffiles.test', 'app.admin_domain' => null, 'services.telegram.enabled' => false]);
    $this->withoutVite();
    Queue::fake();
    Http::preventStrayRequests();
    $this->withoutMiddleware([TrackUserActivity::class, ThrottleRequests::class]);

    Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
    Role::create(['name' => 'moderator', 'guard_name' => 'web']);
    $this->anna = dmUser('Anna', array_keys(StaffDm::KINDS));
    $this->bob = dmUser('Bob', [], null);
});

function dmUser(string $name, array $kinds, ?string $role = 'super_admin', string $locale = 'de'): User
{
    $user = (new User)->forceFill(['name' => $name, 'email' => strtolower($name).'@example.com', 'locale' => $locale, 'is_active' => true,
        'discord_id' => $role ? '9000'.strlen($name).ord($name) : null, 'notification_preferences' => ['comments' => 'daily', 'discord_dm' => ['kinds' => $kinds, 'error' => null]]]);
    $user->save();
    $role && $user->assignRole($role);

    return $user;
}

function discordFake(mixed $message = null): void
{
    Http::fake(['discord.com/api/v10/users/@me/channels' => Http::response(['id' => '77']), 'discord.com/api/v10/channels/77/messages' => $message ?? Http::response(['id' => '1'])]);
}

/** Legt etwas innerhalb einer Webanfrage an. */
function duringRequest($test, ?User $as, callable $do): void
{
    $path = '/dm-test-'.Str::random(8);
    Route::post($path, function () use ($do) {
        $do();

        return 'ok';
    });
    $as && $test->actingAs($as);
    $test->post($path)->assertOk();
}

/** Arbeitet die Warteschlange ab, auch die Jobs je Empfänger. Liefert die verschickten Nachrichten. */
function sendDms(): array
{
    static $done;
    $done ??= new WeakMap;
    do {
        $jobs = Queue::pushed(SendStaffDm::class)->reject(fn ($job) => isset($done[$job]));
        foreach ($jobs as $job) {
            $done[$job] = true;
            app()->call([$job, 'handle']);
        }
    } while ($jobs->isNotEmpty());

    return dmMessages();
}

function dmMessages(): array
{
    return Http::recorded(fn ($r) => str_ends_with($r->url(), '/messages'))->map(fn ($pair) => $pair[0]->data())->values()->all();
}

function dmFile(array $data = []): File
{
    return File::create($data + ['title' => 'Oasis', 'slug' => 'oasis-'.uniqid(), 'file_name' => 'oasis.pk3', 'file_path' => 'x', 'file_size' => 2097152, 'status' => 'pending', 'user_id' => 2, 'category_id' => 1]);
}

it('announces an upload that waits for approval', function () {
    discordFake();
    config(['app.admin_domain' => 'admin.wolffiles.test']);
    DB::table('categories')->insert(['id' => 1, 'name' => 'Maps', 'slug' => 'maps', 'name_translations' => '{"de":"Karten"}']);

    duringRequest($this, $this->bob, fn () => dmFile(['description' => '**Fett** [klick](https://evil.test) @everyone '.str_repeat('a', 300)]));

    // In der Anfrage selbst geht nichts an Discord, der Job wartet das Zeitfenster ab
    Http::assertNothingSent();
    Queue::assertPushed(SendStaffDm::class, fn ($job) => $job->delay === 3 && $job->queue === config('support.queue') && $job->kind === 'uploads');

    [$message] = sendDms();
    $embed = $message['embeds'][0];
    expect($embed['title'])->toBe('Neuer Upload wartet auf Freigabe')
        ->and($embed['description'])->toContain('**Oasis**', '\*\*Fett\*\* \[klick\]\(https\://evil.test\) \@everyone')
        ->and(mb_strlen(stripslashes($embed['description'])))->toBeLessThan(215)
        ->and(array_column($embed['fields'], 'value', 'name'))->toBe(['Von' => 'Bob', 'Kategorie' => 'Karten', 'Größe' => '2.00 MB', 'Virenprüfung' => 'Noch nicht geprüft'])
        ->and($message['allowed_mentions'])->toBe(['parse' => []])
        ->and($message['enforce_nonce'])->toBeTrue()
        ->and($message['components'][0]['components'])->toBe([['type' => 2, 'style' => 5, 'label' => 'Im Admin-Bereich prüfen', 'url' => 'https://admin.wolffiles.test/files/1/edit']]);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/users/@me/channels') && $r['recipient_id'] === $this->anna->discord_id && $r->hasHeader('Authorization', 'Bot geheimes-token'));
});

it('knows files that went online without approval', function () {
    discordFake();
    duringRequest($this, $this->bob, fn () => dmFile()->update(['status' => 'approved', 'virus_scanned' => true, 'virus_clean' => true]));

    $messages = sendDms();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['embeds'][0]['title'])->toBe('Neue Datei ohne Freigabe online')
        ->and(array_column($messages[0]['embeds'][0]['fields'], 'value', 'name')['Virenprüfung'])->toBe('Sauber')
        ->and(array_column($messages[0]['components'][0]['components'], 'url')[1])->toBe('https://wolffiles.test/files/'.File::first()->slug);
});

it('says nothing when the upload is already reviewed or gone', function () {
    duringRequest($this, $this->bob, function () {
        dmFile();
        dmFile();
        dmFile();
    });
    File::find(1)->update(['status' => 'approved', 'reviewed_by' => 1]);
    File::find(2)->update(['status' => 'rejected']);
    DB::table('files')->where('id', 3)->delete();

    expect(sendDms())->toBe([]);
});

it('announces comments and forum posts through the real pages', function () {
    discordFake();
    dmFile(['status' => 'approved', 'user_id' => null]);
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping', 'is_locked' => 0]);

    $this->actingAs($this->bob)->post('/comments', ['body' => 'Tolle Map, mail an bob@example.com', 'commentable_type' => 'file', 'commentable_id' => 1])->assertSessionHasNoErrors();
    $this->post('/forum/mapping/new-thread/create', ['title' => 'Hilfe beim Terrain', 'body' => 'Mein Server 192.168.1.20:27960 stürzt ab'])->assertSessionHasNoErrors();

    $messages = sendDms();
    $thread = ForumThread::first();
    expect(array_map(fn ($m) => $m['embeds'][0]['title'], $messages))->toBe(['Neuer Kommentar', 'Neues Forenthema'])
        ->and(json_encode($messages))->not->toContain('bob@example.com', '192.168.1.20')
        ->and($messages[1]['components'][0]['components'][0]['url'])->toBe("https://wolffiles.test/forum/mapping/{$thread->slug}#post-1");
});

it('links a forum reply to its page', function () {
    discordFake();
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping', 'is_locked' => 0]);
    DB::table('forum_threads')->insert(['id' => 1, 'forum_category_id' => 1, 'title' => 'Terrain', 'slug' => 'terrain', 'is_locked' => 0]);
    DB::table('forum_posts')->insert(array_fill(0, 15, ['forum_thread_id' => 1, 'body' => 'x', 'created_at' => now()->subDay()]));

    $this->actingAs($this->bob)->post('/forum/mapping/terrain/reply', ['body' => 'Antwort']);

    [$message] = sendDms();
    expect($message['embeds'][0]['title'])->toBe('Neue Antwort im Forum')
        ->and($message['components'][0]['components'][0]['url'])->toBe('https://wolffiles.test/forum/mapping/terrain?page=2#post-16');
});

it('announces a contact message without address and text', function () {
    discordFake();
    Mail::fake();
    $this->post('/contact', ['name' => 'Carl', 'email' => 'carl@example.com', 'subject' => 'Copyright Issue', 'message' => 'Streng geheim', 'honeypot' => ''])->assertSessionHasNoErrors();

    $messages = sendDms();
    expect($messages)->toHaveCount(1)
        ->and(json_encode($messages))->toContain('Carl', 'Copyright Issue')->not->toContain('carl@example.com', 'geheim');
});

it('covers every other kind', function (string $class, string $kind, string $title) {
    discordFake();
    $rows = [
        Demo::class => ['title' => 'Finale', 'slug' => 'finale', 'status' => 'pending', 'user_id' => 2, 'file_size' => 10],
        LuaScript::class => ['title' => 'Killspree', 'slug' => 'killspree', 'status' => 'pending', 'user_id' => 2, 'file_size' => 10],
        Tutorial::class => ['title' => 'Radiant', 'slug' => 'radiant', 'content' => '<p>Los</p>', 'status' => 'pending', 'user_id' => 2],
        Report::class => ['user_id' => 2, 'reportable_type' => File::class, 'reportable_id' => 1, 'reason' => 'broken', 'status' => 'pending'],
        TrackerPlayerReport::class => ['user_id' => 2, 'reported_player_id' => 1, 'description' => 'Cheater', 'contact' => 'bob#1', 'status' => 'pending'],
        ClanApplication::class => ['clan_id' => 1, 'applicant_user_id' => 2, 'player_name' => 'Bob', 'contact' => 'bob#1', 'message' => 'Hallo', 'status' => 'pending'],
        ClanProposal::class => ['user_id' => 2, 'tag_clean' => 'ABC', 'name' => 'Alphabet', 'status' => 'pending'],
        TrackerClaim::class => ['user_id' => 2, 'claimable_type' => 'player', 'claimable_id' => 1, 'message' => 'Das bin ich', 'status' => 'pending'],
        BugTracker\Task::class => ['project_id' => 1, 'title' => 'Kaputt', 'description' => 'Geht nicht', 'reporter_id' => 2, 'status' => 'new', 'type' => 'bug', 'severity' => 'minor', 'priority' => 'normal'],
        Ticket::class => ['subject' => 'Frage', 'discord_username' => 'bob', 'guest_email' => null, 'status' => 'new', 'priority' => 'normal', 'source' => 'discord', 'user_id' => 2],
    ];
    foreach ([...$rows, TrackerPlayer::class => ['name' => 'x', 'name_clean' => 'x'], Clan::class => ['name' => 'x', 'slug' => 'x', 'tag' => 'x'], BugTracker\Project::class => ['slug' => 'x', 'name' => 'x', 'is_public' => 1],
        BugTracker\TaskHistory::class => ['task_id' => 1, 'user_id' => 1, 'field' => 1, 'old_value' => 1, 'new_value' => 1], BugTracker\Category::class => ['name' => 1], Category::class => ['name' => 1, 'required_permission' => 1],
        TutorialCategory::class => ['name' => 1], WikiRevision::class => ['wiki_article_id' => 1]] as $model => $row) {
        $extra = [BugTracker\Task::class => ['task_number', 'last_activity_at', 'category_id'], Ticket::class => ['ticket_number', 'public_id', 'category_id', 'last_activity_at', 'discord_user_id', 'discord_thread_id', 'discord_alert_message_id', 'guest_name', 'guest_verified_at'],
            Demo::class => ['category_id', 'description'], LuaScript::class => ['category_id', 'description'], Tutorial::class => ['excerpt']][$model] ?? [];
        dmTable((new $model)->getTable(), [...array_keys($row), ...$extra]);
    }
    DB::table('tracker_players')->insert(['name' => '^1Rambo', 'name_clean' => 'Rambo']);
    DB::table('clans')->insert(['name' => 'Wölfe', 'slug' => 'woelfe']);
    DB::table('bt_projects')->insert(['slug' => 'web', 'name' => 'Website', 'is_public' => 1]);
    dmFile(['status' => 'approved']);

    duringRequest($this, $this->bob, fn () => $class::create($rows[$class]));

    Queue::assertPushed(SendStaffDm::class, fn ($job) => $job->kind === $kind);
    $messages = sendDms();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['embeds'][0]['title'])->toBe($title)
        ->and(json_encode($messages, JSON_UNESCAPED_UNICODE))->not->toContain('staff_dm.', 'bob#1')
        ->and($messages[0]['components'][0]['components'])->not->toBe([]);
})->with([
    [Demo::class, 'demos', 'Neue Demo wartet auf Freigabe'],
    [LuaScript::class, 'lua', 'Neues Lua-Skript wartet auf Freigabe'],
    [Tutorial::class, 'guides', 'Neues Tutorial wartet auf Prüfung'],
    [Report::class, 'reports', 'Neue Meldung'],
    [TrackerPlayerReport::class, 'reports', 'Neue Spielermeldung'],
    [ClanApplication::class, 'clans', 'Neue Clan-Bewerbung'],
    [ClanProposal::class, 'clans', 'Neuer Clan-Vorschlag'],
    [TrackerClaim::class, 'clans', 'Neuer Anspruch wartet auf Prüfung'],
    [BugTracker\Task::class, 'contact', 'Neuer Fehlerbericht'],
    [Ticket::class, 'tickets', 'Neues Support-Ticket'],
]);

it('announces replies in tickets and bug reports, but neither texts of the support nor answers of the team', function () {
    discordFake();
    dmTable('sup_tickets', ['subject', 'user_id', 'public_id', 'ticket_number', 'category_id', 'status', 'priority', 'source', 'discord_username', 'guest_name', 'guest_email', 'guest_verified_at', 'discord_thread_id', 'last_activity_at', 'last_user_reply_at', 'last_staff_reply_at', 'first_response_at', 'escalated_at', 'autoclose_warned_at']);
    dmTable('sup_messages', ['ticket_id', 'author_type', 'user_id', 'body', 'is_internal', 'source', 'discord_message_id', 'sync_status']);
    dmTable('bt_projects', ['slug', 'name', 'is_public']);
    dmTable('bt_tasks', ['project_id', 'title', 'task_number', 'severity', 'last_activity_at']);
    dmTable('bt_comments', ['task_id', 'user_id', 'body', 'is_internal']);
    DB::table('sup_tickets')->insert(['subject' => 'Frage', 'public_id' => 'WF-1001', 'guest_email' => 'gast@example.com', 'guest_verified_at' => now(), 'status' => 'open', 'priority' => 'normal', 'source' => 'email']);
    DB::table('bt_projects')->insert(['slug' => 'web', 'name' => 'Website', 'is_public' => 1]);
    DB::table('bt_tasks')->insert(['project_id' => 1, 'title' => 'Kaputt', 'task_number' => 3, 'severity' => 'minor']);

    duringRequest($this, null, function () {
        foreach ([['guest', 0, 'Erste'], ['guest', 0, 'Geheime Antwort'], ['staff', 0, 'Team'], ['guest', 1, 'Notiz']] as [$type, $internal, $body]) {
            Message::create(['ticket_id' => 1, 'author_type' => $type, 'is_internal' => $internal, 'body' => $body, 'source' => 'email', 'discord_message_id' => $body]);
        }
        BugTracker\Comment::create(['task_id' => 1, 'user_id' => 2, 'body' => 'Bei mir auch', 'is_internal' => false]);
        BugTracker\Comment::create(['task_id' => 1, 'user_id' => 2, 'body' => 'Intern', 'is_internal' => true]);
    });

    $messages = sendDms();
    expect(array_map(fn ($m) => $m['embeds'][0]['title'], $messages))->toBe(['Neue Antwort in einem Support-Ticket', 'Neuer Kommentar zu einem Fehlerbericht'])
        ->and(json_encode($messages))->toContain('WF\\\\-1001')->not->toContain('Geheime', 'gast@example.com', 'Intern');
});

it('announces a wiki article once until it is reviewed', function () {
    discordFake();
    dmTable('wiki_articles', ['title', 'slug', 'namespace', 'content', 'wikitext', 'excerpt', 'wiki_category_id', 'user_id', 'status', 'revision_count', 'published_at', 'tags', 'approved_by']);
    dmTable('wiki_revisions', ['wiki_article_id', 'user_id', 'title', 'content', 'change_summary', 'revision_number']);
    dmTable('wiki_talk_threads', ['wiki_article_id', 'title', 'created_by']);
    dmTable('wiki_talk_messages', ['wiki_talk_thread_id', 'user_id', 'wikitext', 'content_html']);
    DB::table('wiki_articles')->insert(['title' => 'Oasis', 'slug' => 'oasis', 'namespace' => 'main', 'content' => 'alt', 'status' => 'published', 'user_id' => $this->anna->id]);
    DB::table('wiki_revisions')->insert([['wiki_article_id' => 1], ['wiki_article_id' => 1]]);
    DB::table('wiki_talk_threads')->insert(['wiki_article_id' => 1, 'title' => 'Frage']);

    // Annas Artikel, aber Bob hat ihn geändert: Anna erfährt es
    duringRequest($this, $this->bob, fn () => WikiArticle::find(1)->update(['content' => 'neu', 'status' => 'pending']));
    duringRequest($this, $this->bob, fn () => WikiArticle::find(1)->update(['content' => 'noch neuer', 'status' => 'pending']));
    duringRequest($this, $this->bob, fn () => WikiTalkMessage::create(['wiki_talk_thread_id' => 1, 'user_id' => 2, 'wikitext' => 'Stimmt das?', 'content_html' => '']));

    $messages = sendDms();
    expect(array_map(fn ($m) => $m['embeds'][0]['title'], $messages))->toBe(['Geänderter Wiki-Artikel wartet auf Prüfung', 'Neuer Beitrag in einer Wiki-Diskussion'])
        ->and($messages[0]['embeds'][0]['fields'][0]['value'])->toBe('Bob')
        ->and($messages[1]['components'][0]['components'][0]['url'])->toBe('https://wolffiles.test/wiki/oasis/talk#msg-1');
});

it('reports viruses from the background, once', function () {
    discordFake();
    $file = dmFile(['user_id' => $this->anna->id]); // auch beim eigenen Upload
    $file->update(['virus_scanned' => true, 'virus_clean' => false, 'virus_scan_result' => 'INFECTED: Eicar', 'status' => 'rejected']);
    $file->update(['title' => 'Oasis 2']);

    $messages = sendDms();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['embeds'][0]['title'])->toBe('Virus gefunden')
        ->and(json_encode($messages[0]))->toContain('Eicar');

    // Der nächtliche Lauf schreibt ohne Events
    $update = new ReflectionMethod(VirusScanFiles::class, 'updateFile');
    $second = dmFile();
    $command = new VirusScanFiles;
    $update->invoke($command, $second, true, false, 'INFECTED: Eicar');
    $update->invoke($command, $second, true, false, 'INFECTED: Eicar');
    $update->invoke($command, $second, true, true, 'Clean');
    expect(Queue::pushed(SendStaffDm::class, fn ($job) => $job->id === $second->id))->toHaveCount(1);
});

it('ignores imports, hidden comments and a missing token', function () {
    dmFile(); // ohne Webanfrage: Import, Seeder, Befehl
    duringRequest($this, $this->bob, fn () => Comment::create(['user_id' => 2, 'commentable_type' => File::class, 'commentable_id' => 1, 'body' => 'Spam', 'is_approved' => false]));
    config(['support.discord.bot_token' => null]);
    duringRequest($this, $this->bob, fn () => dmFile());

    Queue::assertNotPushed(SendStaffDm::class);
    Http::assertNothingSent();
});

it('tells nobody about their own actions', function () {
    discordFake();
    $clara = dmUser('Clara', ['uploads'], locale: 'en');
    duringRequest($this, $this->anna, fn () => dmFile(['user_id' => $this->anna->id]));

    $messages = sendDms();
    expect($messages)->toHaveCount(1)->and($messages[0]['embeds'][0]['title'])->toBe('New upload is waiting for approval');
    Http::assertSent(fn ($r) => ($r['recipient_id'] ?? null) === $clara->discord_id);
});

it('checks role, account, choice and permission again before sending', function () {
    duringRequest($this, $this->bob, fn () => dmFile());
    $job = new SendStaffDm('uploads', File::class, 1, 2, 'uploads-x', $this->anna->id);
    $run = fn () => app()->call([$job, 'handle']);

    $this->anna->syncRoles([]);
    $run();
    $this->anna->syncRoles(['super_admin']);
    $this->anna->forceFill(['is_active' => false])->save();
    $run();
    $this->anna->forceFill(['is_active' => true])->save();
    StaffDm::store($this->anna, ['comments']);
    $run();
    // Moderator ohne Recht auf Dateien
    StaffDm::store($this->anna, ['uploads']);
    $this->anna->syncRoles(['moderator']);
    $run();
    Http::assertNothingSent();

    discordFake();
    Permission::create(['name' => 'view_any_file', 'guard_name' => 'web']);
    Role::findByName('moderator')->givePermissionTo('view_any_file');
    $run();
    expect(dmMessages())->toHaveCount(1);
});

it('sends one summary when many arrive together', function () {
    discordFake();
    $clara = dmUser('Clara', ['uploads'], locale: 'en');
    duringRequest($this, $this->bob, fn () => array_map(fn () => dmFile(), range(1, 4)));
    duringRequest($this, $clara, fn () => array_map(fn () => dmFile(['user_id' => $clara->id]), range(1, 3)));

    // Anna: 5 sofort, der Rest zusammen. Clara: 4 fremde, ihre eigenen zählen nicht.
    $titles = array_count_values(array_map(fn ($m) => $m['embeds'][0]['title'], sendDms()));
    expect($titles)->toEqual(['Neuer Upload wartet auf Freigabe' => 5, '2 weitere: Uploads, die auf Freigabe warten' => 1, 'New upload is waiting for approval' => 4]);

    // Danach wird länger gesammelt
    $this->travel(4)->minutes();
    duringRequest($this, $this->bob, fn () => array_map(fn () => dmFile(), range(1, 6)));
    expect(Queue::pushed(SendStaffDm::class, fn ($job) => $job->delay > 800))->toHaveCount(1);
});

it('sends nothing twice when a job runs again', function () {
    discordFake();
    duringRequest($this, $this->bob, fn () => dmFile());
    sendDms();
    Queue::pushed(SendStaffDm::class)->each(fn ($job) => app()->call([$job, 'handle']));

    expect(sendDms())->toHaveCount(1);
});

it('waits as long as Discord wants and repeats after server errors', function () {
    Log::spy();
    dmFile();
    Http::fake(['*/users/@me/channels' => Http::response(['id' => '77']), '*/messages' => Http::sequence()
        ->push(['retry_after' => 12.4], 429)->push('kaputt', 502)->push(['id' => 1])]);
    $run = function () {
        $job = (new SendStaffDm('uploads', File::class, 1, 2, 'uploads-x', $this->anna->id))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        return $job;
    };
    $run()->assertReleased(14);
    $run()->assertReleased(30);
    $run()->assertNotReleased();
    // Der Kanal ist gemerkt, die Nonce bei allen Versuchen gleich
    expect(Http::recorded(fn ($r) => str_ends_with($r->url(), '/channels')))->toHaveCount(1)
        ->and(array_unique(array_column(dmMessages(), 'nonce')))->toHaveCount(1);
    Log::shouldNotHaveReceived('warning');
});

it('gives up quietly and never logs token or answer', function () {
    dmFile();
    $lines = [];
    Log::listen(function ($log) use (&$lines) {
        $lines[] = $log->message.json_encode($log->context);
    });
    Http::fake(fn () => throw new ConnectionException('geheimes-token'));
    $job = (new SendStaffDm('uploads', File::class, 1, 2, 'uploads-x', $this->anna->id))->withFakeQueueInteractions();
    $job->job->attempts = 4;
    app()->call([$job, 'handle']);
    $job->assertNotReleased();
    $job->assertNotFailed();

    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['code' => 0, 'message' => '401: Unauthorized geheimes-token'], 401)]);
    app()->call([(new SendStaffDm('uploads', File::class, 1, 2, 'uploads-y', $this->anna->id))->withFakeQueueInteractions(), 'handle']);

    expect($lines)->toHaveCount(2)->and(implode($lines))->toContain('401')->not->toContain('geheimes-token', 'Unauthorized')
        ->and(StaffDm::settings($this->anna->fresh())['error'])->toBeNull();
});

it('switches off for a person who cannot be reached and shows why', function () {
    discordFake(Http::sequence()->push(['code' => 50007, 'message' => 'Cannot send messages to this user'], 403)->push(['id' => 1]));
    duringRequest($this, $this->bob, function () {
        dmFile();
        dmFile();
    });
    expect(sendDms())->toHaveCount(1); // die zweite wird gar nicht mehr versucht

    $anna = $this->anna->fresh();
    expect(StaffDm::settings($anna)['error'])->toBe('closed')
        ->and(StaffDm::settings($anna)['kinds'])->toBe(array_keys(StaffDm::KINDS))
        ->and($anna->notification_preferences['comments'])->toBe('daily');
    $this->actingAs($anna)->withCookie('locale', 'de')->get('/my/settings')->assertOk()->assertSee('Discord hat den Bot nicht an dich schreiben lassen');

    // Testnachricht kommt an: wieder an
    $this->post('/my/settings/staff-dm/test')->assertRedirect();
    expect(sendDms()[1]['embeds'][0]['title'])->toBe('Es funktioniert')
        ->and(StaffDm::settings($anna->fresh())['error'])->toBeNull();
});

it('lets the team choose the kinds in the settings', function () {
    $this->actingAs($this->anna)->post('/my/settings/staff-dm', ['kinds' => ['uploads', 'forum']])->assertSessionHasNoErrors();
    expect(StaffDm::settings($this->anna->fresh())['kinds'])->toBe(['uploads', 'forum']);
    $this->post('/my/settings/staff-dm', ['kinds' => ['quatsch']])->assertSessionHasErrors('kinds.0');
    $this->post('/my/settings/staff-dm')->assertSessionHasNoErrors();
    expect(StaffDm::settings($this->anna->fresh())['kinds'])->toBe([]);

    $page = $this->withCookie('locale', 'de')->get('/my/settings')->assertOk()->assertSee('Testnachricht senden')->assertSee('name="kinds[]"', false);
    expect($page->getContent())->not->toContain('staff_dm.');

    // Ein Moderator sieht nur, was er auch im Admin-Bereich darf
    $mod = dmUser('Mod', [], 'moderator');
    expect(StaffDm::kindsFor($mod))->toBe(['pm', 'published', 'comments', 'forum']);
    $this->actingAs($mod)->post('/my/settings/staff-dm', ['kinds' => ['tickets']])->assertSessionHasErrors('kinds.0');
});

it('explains how to connect Discord and stays hidden from everyone else', function () {
    $this->anna->forceFill(['discord_id' => null])->save();
    $this->actingAs($this->anna)->withCookie('locale', 'de')->get('/my/settings')->assertSee('Verbinde zuerst dein Discord-Konto')->assertDontSee('name="kinds[]"', false);
    $this->post('/my/settings/staff-dm/test')->assertForbidden();

    $this->actingAs($this->bob)->get('/my/settings')->assertOk()->assertDontSee('section-staff-dm');
    $this->post('/my/settings/staff-dm', ['kinds' => ['uploads']])->assertForbidden();

    config(['support.discord.bot_token' => null]);
    $this->actingAs($this->anna)->get('/my/settings')->assertOk()->assertDontSee('section-staff-dm');
});

it('makes texts of visitors harmless', function (string $text, string $expected) {
    expect(StaffDmMessage::text($text, 200))->toBe($expected);
})->with([
    ['@everyone <@123> <#4>', '\@everyone \<\@123\> \<\#4\>'],
    ['[Gewinn](https://evil.test)', '\[Gewinn\]\(https\://evil.test\)'],
    ["a\n# b\n> c", 'a \# b \> c'],
    ['||x|| `y` *z* \\', '\|\|x\|\| \`y\` \*z\* \\\\'],
    ['[b]fett[/b] [url=https://evil.test]klick[/url] <b>x</b> 3 < 5', 'fett klick x 3 \< 5'],
    ['a.b+c@example.co.uk, 10.0.0.1:27960 und 2001:db8::1', '\[…\], \[…\]\:27960 und \[…\]'],
    ['um 12:30:45, std::cout', 'um 12\:30\:45, std\:\:cout'],
]);

it('writes a complete message in every language', function (string $locale) {
    app()->setLocale($locale);
    foreach (StaffDm::KINDS as $kind => $classes) {
        expect(json_encode(StaffDmMessage::summary($kind, 9, $this->anna)))->not->toContain('staff_dm.');
    }
    expect(json_encode(StaffDmMessage::test()))->not->toContain('staff_dm.');
})->with(['en', 'de', 'fr', 'nl', 'pl', 'cs', 'fi', 'tr']);

it('keeps removing the profile picture out of the upload form and lists every section in the sidebar', function () {
    Storage::fake('s3');
    DB::table('users')->where('id', $this->anna->id)->update(['avatar' => 'avatars/a.jpg']);
    $html = $this->actingAs($this->anna->fresh())->get('/my/settings')->assertOk()->getContent();
    $upload = Illuminate\Support\Str::before(Illuminate\Support\Str::after($html, 'id="avForm"'), '</form>');

    // Ein Formular im Formular gibt es in HTML nicht: das DELETE galt dann für das Hochladen
    expect($upload)->toContain('name="avatar"')->not->toContain('_method')->not->toContain('<form')
        ->and($html)->toContain('form="avDelete"')->toContain('id="avDelete"');
    preg_match_all('/href="#(section-[a-z-]+)" class="snav-item/', $html, $links);
    expect($links[1])->toContain('section-staff-dm')->toHaveCount(7);
    foreach ($links[1] as $id) {
        expect($html)->toContain('id="'.$id.'"');
    }
});

it('announces every way to upload exactly once', function (string $way, bool $trusted) {
    discordFake();
    Storage::fake('s3');
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    Schema::table('files', fn ($t) => $t->timestamp('reviewed_at')->nullable());
    Schema::table('file_screenshots', fn ($t) => [$t->string('original_name')->nullable(), $t->string('source')->nullable(), $t->timestamps()]);
    dmTable('social_media_channels', ['is_active', 'provider', 'events']);
    DB::table('categories')->insert(['id' => 1, 'name' => 'Maps', 'slug' => 'maps']);
    $this->bob->forceFill(['is_trusted_uploader' => $trusted ? 1 : null])->save();
    MultipartUploadService::remember('files/bob.pk3', $this->bob->id, 'files');

    $data = ['title' => 'Oasis', 'category_id' => 1] + (str_contains($way, 'multipart')
        ? ['file_s3_key' => 'files/bob.pk3', 'file_filename' => 'bob.pk3', 'file_size' => 5]
        : ['file' => UploadedFile::fake()->create('bob.pk3', 4)]);
    str_starts_with($way, 'api')
        ? $this->actingAs($this->bob, 'sanctum')->post('/api/v1/files', $data, ['Accept' => 'application/json'])->assertCreated()
        : $this->actingAs($this->bob)->post('/upload', $data)->assertRedirect()->assertSessionHasNoErrors();

    Queue::assertPushed(SendStaffDm::class, 1);
    $messages = sendDms();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['embeds'][0]['title'])->toBe($trusted ? 'Neue Datei ohne Freigabe online' : 'Neuer Upload wartet auf Freigabe')
        ->and($messages[0]['embeds'][0]['fields'][0]['value'])->toBe('Bob');
})->with(['web', 'web multipart', 'api', 'api multipart'])->with([false, true]);

it('says nothing about edited posts and comments', function () {
    dmFile(['status' => 'approved']);
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping', 'is_locked' => 0]);
    DB::table('forum_threads')->insert(['id' => 1, 'forum_category_id' => 1, 'title' => 'Terrain', 'slug' => 'terrain', 'is_locked' => 0]);
    DB::table('forum_posts')->insert(['id' => 1, 'forum_thread_id' => 1, 'user_id' => $this->bob->id, 'body' => 'alt']);
    DB::table('comments')->insert(['id' => 1, 'user_id' => $this->bob->id, 'commentable_type' => File::class, 'commentable_id' => 1, 'body' => 'alt', 'is_approved' => 1]);

    $this->actingAs(dmUser('Mod', [], 'moderator'))->put(route('forum.update-post', 1, false), ['body' => 'neuer Text'])->assertRedirect();
    duringRequest($this, $this->bob, fn () => Comment::find(1)->update(['body' => 'neu']));

    expect(DB::table('forum_posts')->value('body'))->toBe('neuer Text');
    Queue::assertNotPushed(SendStaffDm::class);
});

it('knows an article that was online before as changed', function () {
    discordFake();
    dmTable('wiki_articles', ['title', 'slug', 'namespace', 'content', 'wikitext', 'excerpt', 'wiki_category_id', 'user_id', 'status', 'revision_count', 'published_at', 'tags', 'approved_by', 'is_locked', 'locale']);
    dmTable('wiki_article_translations', ['wiki_article_id', 'locale', 'title', 'wikitext']);
    dmTable('wiki_edits', ['wiki_article_id', 'user_id', 'locale', 'title', 'wikitext', 'wiki_category_id', 'change_summary', 'status', 'reviewed_by']);
    dmTable('wiki_revisions', ['wiki_article_id', 'user_id', 'title', 'content', 'change_summary', 'revision_number']);
    dmTable('wiki_categories', ['name']);
    DB::table('wiki_categories')->insert(['name' => 'Maps']);
    // Im Admin-Bereich angelegt: ohne Revision
    DB::table('wiki_articles')->insert(['title' => 'Oasis', 'slug' => 'oasis', 'namespace' => 'main', 'content' => 'alt', 'locale' => 'de', 'status' => 'published', 'published_at' => now(), 'user_id' => $this->anna->id, 'revision_count' => 0]);

    $this->actingAs($this->bob)->put(route('wiki.update', WikiArticle::first(), false), ['title' => 'Oasis', 'content' => 'neu', 'wiki_category_id' => 1])->assertSessionHasNoErrors();
    expect(array_column(array_column(sendDms(), 'embeds'), 0)[0]['title'])->toBe('Geänderter Wiki-Artikel wartet auf Prüfung');

    expect(WikiArticle::first()->status)->toBe('published');

    // Die erste Änderung ist geprüft, die nächste meldet sich wieder
    DB::table('wiki_edits')->update(['status' => 'approved']);
    $this->travel(10)->minutes();
    $this->put(route('wiki.update', WikiArticle::first(), false), ['title' => 'Oasis 2', 'content' => 'neu', 'wiki_category_id' => 1])->assertSessionHasNoErrors();
    Queue::assertPushed(SendStaffDm::class, fn ($job) => ! $job->userId && $job->kind === 'guides');
    expect(sendDms())->toHaveCount(2);
});

it('still sums up when the worker was down for hours', function () {
    discordFake();
    duringRequest($this, $this->bob, fn () => array_map(fn () => dmFile(), range(1, 8)));
    $this->travel(5)->hours();

    expect(array_map(fn ($m) => $m['embeds'][0]['title'], sendDms()))->toBe([...array_fill(0, 5, 'Neuer Upload wartet auf Freigabe'), '3 weitere: Uploads, die auf Freigabe warten']);
});

it('counts events that arrive while a summary is pending, and starts anew afterwards', function () {
    discordFake();
    duringRequest($this, $this->bob, fn () => array_map(fn () => dmFile(), range(1, 6)));
    $this->travel(2)->minutes();
    duringRequest($this, $this->bob, fn () => array_map(fn () => dmFile(), range(1, 2)));
    $this->travel(2)->minutes();
    expect(array_map(fn ($m) => $m['embeds'][0]['title'], sendDms()))->toBe([...array_fill(0, 5, 'Neuer Upload wartet auf Freigabe'), '3 weitere: Uploads, die auf Freigabe warten']);

    duringRequest($this, $this->bob, fn () => dmFile(['title' => 'Später']));
    $this->travel(16)->minutes();
    $messages = sendDms();
    expect($messages)->toHaveCount(7)->and($messages[6]['embeds'][0]['description'])->toContain('Später');
});

it('keeps settings that were changed while Discord was asked', function () {
    dmFile();
    Http::fake(['*/channels' => function () {
        User::find($this->anna->id)->update(['notification_preferences' => ['comments' => 'off', 'discord_dm' => ['kinds' => ['forum'], 'error' => null]]]);

        return Http::response(['code' => 50007], 403);
    }]);
    app()->call([new SendStaffDm('uploads', File::class, 1, 2, 'uploads-x', $this->anna->id), 'handle']);

    expect($this->anna->fresh()->notification_preferences)->toBe(['comments' => 'off', 'discord_dm' => ['kinds' => ['forum'], 'error' => 'closed']]);
});

it('explains when the Discord account belongs to another account', function () {
    Schema::table('users', fn ($t) => $t->unique('discord_id'));
    $fake = fn (string $id) => Http::swap(new Factory) ?? Http::fake(['*/oauth2/token' => Http::response(['access_token' => 'x']), '*/users/@me' => Http::response(['id' => $id, 'username' => 'wolf'])]);

    $fake($this->anna->discord_id);
    $this->actingAs($this->bob)->withCookie('locale', 'de')->withSession(['discord_state' => 's'])->get('/auth/discord/callback?code=1&state=s')->assertRedirect(route('profile.settings'))->assertSessionHas('error');
    expect($this->bob->fresh()->discord_id)->toBeNull();

    $fake('12345');
    $this->withSession(['discord_state' => 's'])->get('/auth/discord/callback?code=1&state=s')->assertSessionHas('success');
    expect($this->bob->fresh()->discord_id)->toBe('12345');
});

it('tells only the receiver about a private message, once per conversation, without its text', function () {
    discordFake();
    Schema::table('pm_conversations', fn ($t) => [$t->text('subject')->nullable(), $t->integer('message_count')->default(0)]);
    dmTable('pm_messages', ['conversation_id', 'sender_id', 'body', 'body_format', 'body_purged_at', 'edited_at']);
    dmTable('pm_message_attachments', ['message_id', 'original_filename', 'purged_at']);
    $max = dmUser('Max', ['pm'], 'moderator');
    dmUser('Fremd', ['pm']);
    $this->anna->forceFill(['notification_preferences' => ['discord_dm' => ['kinds' => ['pm'], 'error' => null]]])->save();
    $join = fn ($c, $u, $more = []) => DB::table('pm_conversation_participants')->insert(['conversation_id' => $c, 'user_id' => $u] + $more + ['muted' => 0]);
    foreach ([1, 2, 3, 4] as $c) {
        DB::table('pm_conversations')->insert(['id' => $c]);
        $join($c, $this->bob->id);
    }
    $join(1, $this->anna->id);
    $join(2, $max->id);
    $join(3, $this->anna->id, ['last_read_at' => now()->addMinute()]); // schon gelesen
    $join(4, $this->anna->id, ['muted' => 1]);
    $write = fn ($c, $as = null) => duringRequest($this, $as ?? $this->bob, fn () => PmMessage::create(['conversation_id' => $c, 'sender_id' => ($as ?? $this->bob)->id, 'body' => 'Geheim '.$c]));

    array_map($write, [1, 1, 1, 2, 3, 4]);
    expect(Queue::pushed(SendStaffDm::class)->map(fn ($job) => $job->delay)->unique()->all())->toBe([3]); // sofort
    $messages = sendDms();
    expect($messages)->toHaveCount(2)
        ->and($messages[0]['embeds'][0]['title'])->toBe('Neue private Nachricht')
        ->and($messages[0]['embeds'][0]['description'])->toContain('Bob')
        ->and(collect($messages)->map(fn ($m) => $m['embeds'][0]['fields'][0]['value'])->sort()->values()->all())->toBe(['1', '3'])
        ->and($messages[0]['components'][0]['components'][0]['url'])->toEndWith('/dm/1')
        ->and(json_encode($messages))->not->toContain('Geheim');

    // Meine Antwort meldet mir nichts, die nächste Nachricht nach dem Zeitfenster schon
    $write(1, $this->anna);
    $this->travel(20)->minutes();
    expect(sendDms())->toHaveCount(2);
    $write(1);
    expect(sendDms())->toHaveCount(3);
    // Was kurz danach kommt, wird nachgemeldet; gelesen wird nichts mehr gemeldet
    $write(1);
    $write(1);
    expect(sendDms())->toHaveCount(4);
    $write(1);
    DB::table('pm_conversation_participants')->where(['conversation_id' => 1, 'user_id' => $this->anna->id])->update(['last_read_at' => now()->addSecond()]);
    expect(sendDms())->toHaveCount(4);
});

it('shows who wrote a forum post, with picture, role and numbers', function () {
    Storage::fake('s3');
    dmTable('user_badges', ['user_id', 'badge_id', 'earned_at']);
    Schema::table('badges', fn ($t) => [$t->text('name')->nullable(), $t->text('color')->nullable(), $t->text('description')->nullable()]);
    dmTable('reactions', ['user_id', 'reactable_type', 'reactable_id', 'emoji', 'type']);
    DB::table('badges')->insert(['id' => 1, 'name' => 'Legend', 'color' => '#FF5722']);
    DB::table('user_badges')->insert(['user_id' => $this->bob->id, 'badge_id' => 1]);
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping', 'is_locked' => 0]);
    DB::table('forum_threads')->insert(['id' => 1, 'forum_category_id' => 1, 'user_id' => $this->bob->id, 'title' => 'Terrain', 'slug' => 'terrain', 'is_locked' => 0, 'is_pinned' => 0, 'posts_count' => 3]);
    foreach ([$this->bob->id, $this->anna->id, 999] as $i => $id) {
        DB::table('forum_posts')->insert(['forum_thread_id' => 1, 'user_id' => $id, 'body' => 'Text "'.$i.'" <b>', 'created_at' => now()->addSeconds($i)]);
    }
    dmFile(['status' => 'approved', 'user_id' => $this->bob->id]);
    DB::table('users')->where('id', $this->bob->id)->update(['avatar' => 'avatars/b.jpg', 'clan' => 'Wölfe', 'created_at' => '2025-03-01']);

    $url = route('forum.thread', ['mapping', 'terrain'], false);
    $guest = $this->get($url)->assertOk()
        ->assertSee('avatars/b.jpg')->assertSee('Wölfe')->assertSee('Thread starter')->assertSee('Legend')
        ->assertSee('User Deleted')->assertDontSee('forum-quote')->assertDontSee('bob@example.com')->getContent();
    expect(substr_count($guest, '>Admin<'))->toBe(1); // Anna hat nur super_admin

    $this->actingAs($this->anna)->withCookie('locale', 'de')->get($url)->assertOk()
        ->assertSee('data-body="Text &quot;0&quot; &lt;b&gt;"', false)->assertSee('/toggle-pin"', false);
    $this->actingAs($this->bob)->get($url)->assertOk()->assertDontSee('/toggle-pin"', false);
    $this->get('/forum')->assertOk();
});

it('edits a forum post with the full toolbar and returns to the post', function () {
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping', 'is_locked' => 0]);
    DB::table('forum_threads')->insert(['id' => 1, 'forum_category_id' => 1, 'user_id' => $this->bob->id, 'title' => 'Terrain', 'slug' => 'terrain', 'is_locked' => 0, 'posts_count' => 16]);
    foreach (range(1, 16) as $i) {
        DB::table('forum_posts')->insert(['id' => $i, 'forum_thread_id' => 1, 'user_id' => $this->bob->id, 'body' => '[b]Alt[/b] </textarea>', 'created_at' => now()->addSeconds($i)]);
    }
    $this->actingAs($this->anna)->get('/forum/post/16/edit')->assertOk()
        ->assertSee('bbcodeEditor()', false)->assertSee('[b]Alt[/b] &lt;/textarea&gt;', false)->assertSee('terrain?page=2#post-16', false);
    $this->put('/forum/post/16', ['body' => '[i]Neu[/i]'])->assertRedirect(route('forum.thread', ['mapping', 'terrain', 'page' => 2]).'#post-16');
    $this->put('/forum/post/3', ['body' => 'x'])->assertSessionHasErrors('body');
    $this->put('/forum/post/3', ['body' => 'Neu'])->assertRedirect(route('forum.thread', ['mapping', 'terrain']).'#post-3');
    expect(DB::table('forum_posts')->find(16)->body)->toBe('[i]Neu[/i]');
});
