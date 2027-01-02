<?php

use App\Filament\Resources\BadgeResource\Pages\CreateBadge;
use App\Filament\Resources\BadgeResource\Pages\EditBadge;
use App\Filament\Resources\BadgeResource\Pages\ListBadges;
use App\Filament\Resources\BadgeResource\RelationManagers\UsersRelationManager;
use App\Http\Middleware\TrackUserActivity;
use App\Jobs\CheckUserBadges;
use App\Models\Badge;
use App\Models\Comment;
use App\Models\File;
use App\Models\ForumPost;
use App\Models\User;
use App\Models\WikiArticle;
use App\Notifications\BadgeEarned;
use App\Services\AchievementService;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function badgeMigration(): object
{
    return require database_path('migrations/2027_01_02_150000_rework_badges.php');
}

beforeEach(function () {
    $this->travelTo('2027-01-02 12:00:00');
    createFileTables();
    array_map([Schema::class, 'dropIfExists'], ['tags', 'taggables']); // legt die echte Migration an
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        foreach (['name', 'email', 'locale', 'avatar', 'bio', 'password', 'notification_preferences'] as $c) {
            $t->text($c)->nullable();
        }
        $t->boolean('is_active')->default(true);
        $t->integer('total_uploads')->default(0);
        $t->boolean('is_trusted_uploader')->default(false);
        $t->timestamp('last_login_at')->nullable();
        $t->timestamp('last_activity_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    foreach (['demos', 'lua_scripts'] as $table) {
        Schema::create($table, fn (Blueprint $t) => [$t->id(), $t->integer('user_id'), $t->string('status'), $t->timestamp('published_at')->nullable(), $t->timestamps(), $t->softDeletes()]);
    }
    Schema::create('tracker_players', fn (Blueprint $t) => [$t->id(), $t->integer('claimed_by_user_id')->nullable()]);
    Schema::create('tracker_claims', fn (Blueprint $t) => [$t->id(), $t->integer('user_id'), $t->string('claimable_type'), $t->integer('claimable_id'), $t->string('status'), $t->timestamp('reviewed_at')->nullable()]);
    Schema::create('notifications', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->string('type'), $t->morphs('notifiable'), $t->text('data'), $t->timestamp('read_at')->nullable(), $t->timestamps()]);
    foreach (['0001_01_01_000006_create_community_tables', '0001_01_01_000008_create_badges_posts_settings_table', '2025_01_20_000001_add_easter_egg_badge_columns',
        '2025_02_11_000001_create_wiki_and_tutorials_tables', '2026_03_05_000003_create_forum_posts_table', '2026_12_20_220000_create_reactions_table'] as $file) {
        (require database_path("migrations/{$file}.php"))->up();
    }
    // Stand der Live-Datenbank vor dem Umbau
    foreach ([['first-upload', 'First Upload', 'first_upload', 1], ['contributor', 'Contributor', 'uploads_count', 10], ['top-contributor', 'Top Contributor', 'uploads_count', 50],
        ['legend', 'Legend', 'uploads_count', 100], ['popular', 'Popular', 'downloads_total', 1000], ['secret-agent', 'Secret Agent', 'easter_egg', 0]] as [$slug, $name, $type, $value]) {
        DB::table('badges')->insert(['slug' => $slug, 'name' => $name, 'criteria_type' => $type, 'criteria_value' => $value]);
    }
    badgeMigration()->up();
    Queue::fake();
    $this->withoutMiddleware(TrackUserActivity::class);

    // Die ersten 100 Konten gehören niemandem, sonst wäre jeder Testnutzer Pionier
    DB::table('users')->insert(array_map(fn ($i) => ['id' => $i, 'name' => "Alt {$i}", 'is_active' => false], range(1, 100)));
});

/** Konto von gestern, aktiv, ohne Abzeichen in Aussicht. */
function member(array $with = []): User
{
    $user = (new User)->forceFill($with + ['name' => 'Anna', 'locale' => 'de', 'is_active' => true, 'created_at' => now()->subDay(), 'last_activity_at' => now()]);
    $user->save();

    return $user->fresh();
}

function rows(string $table, int $count, array $with): void
{
    foreach (array_chunk(array_map(fn ($i) => $with + ['created_at' => now(), 'updated_at' => now()], range(1, max(1, $count))), 200) as $chunk) {
        $count && DB::table($table)->insert($chunk);
    }
}

function slugsOf(User $user): array
{
    return DB::table('user_badges')->join('badges', 'badges.id', '=', 'badge_id')->where('user_id', $user->id)->orderBy('badges.sort_order')->pluck('slug')->all();
}

function uploads(User $user, int $count, array $with = []): void
{
    rows('files', $count, $with + ['user_id' => $user->id, 'status' => 'approved', 'title' => 'x', 'slug' => 'x']);
}

/** $n Einträge, die für die Art zählen. */
function reach(string $type, User $user, int $n): void
{
    $other = member(['name' => 'Bob']);
    $file = fn (array $with = []) => DB::table('files')->insertGetId($with + ['user_id' => $other->id, 'status' => 'approved', 'title' => 'x', 'slug' => 'x']);
    match ($type) {
        'uploads_count' => uploads($user, $n),
        'file_downloads' => uploads($user, 2, ['download_count' => $n]),
        'downloads_sum' => [uploads($user, 1, ['download_count' => $n - 1]), uploads($user, 1, ['download_count' => 1])],
        'top_rated' => (function () use ($user, $n, $file) {
            $id = $file(['user_id' => $user->id]);
            foreach ($n ? [5, 5, 5, 4, 4] : [5, 5, 4, 4, 4] as $stars) { // 4,6 und 4,4
                rows('ratings', 1, ['user_id' => member()->id, 'file_id' => $id, 'rating' => $stars]);
            }
        })(),
        'comments_count' => rows('comments', $n, ['user_id' => $user->id, 'commentable_type' => File::class, 'commentable_id' => 1, 'body' => 'x', 'is_approved' => true]),
        'ratings_count' => array_map(fn () => rows('ratings', 1, ['user_id' => $user->id, 'file_id' => $file(), 'rating' => 5]), $n ? range(1, $n) : []),
        'forum_posts' => rows('forum_posts', $n, ['user_id' => $user->id, 'forum_thread_id' => 1, 'body' => 'x']),
        'reactions_received' => (function () use ($user, $n, $other) {
            for ($i = 1; $i <= $n; $i++) {
                [$table, $class] = $i % 2 ? ['comments', Comment::class] : ['forum_posts', ForumPost::class];
                $id = DB::table($table)->insertGetId(['user_id' => $user->id, 'body' => 'x'] + ($i % 2 ? ['commentable_type' => File::class, 'commentable_id' => 1, 'is_approved' => true] : ['forum_thread_id' => 1]));
                rows('reactions', 1, ['user_id' => $other->id, 'reactable_type' => $class, 'reactable_id' => $id, 'reaction' => 'like']);
            }
        })(),
        'demos_count' => rows('demos', $n, ['user_id' => $user->id, 'status' => 'approved']),
        'lua_count' => rows('lua_scripts', $n, ['user_id' => $user->id, 'status' => 'approved']),
        'tutorials_count' => $n && DB::table('tutorials')->insert(['user_id' => $user->id, 'status' => 'published', 'published_at' => now(), 'title' => 'x', 'slug' => 'x', 'content' => 'x']),
        'wiki_edits' => [DB::table('wiki_articles')->insertOrIgnore(['id' => 1, 'user_id' => $other->id, 'status' => 'published', 'title' => 'x', 'slug' => 'x', 'content' => 'x']),
            // Jede Bearbeitung zu einer anderen Zeit: was in derselben Sekunde entsteht, ist eine
            array_map(fn ($i) => DB::table('wiki_revisions')->insert(['wiki_article_id' => 1, 'user_id' => $user->id, 'title' => 'x', 'content' => 'x', 'revision_number' => 1, 'created_at' => now()->subHours($n * 100 + $i)]), $n ? range(1, $n) : [])],
        'player_claimed' => DB::table('tracker_players')->insert(['claimed_by_user_id' => $n ? $user->id : null]),
        'profile_complete' => $user->forceFill(['avatar' => 'a.jpg', 'bio' => $n ? 'Hallo' : ' '])->save(),
        'member_years' => $user->forceFill(['created_at' => now()->subYears($n)->subDays(10), 'last_activity_at' => now()->subDay()])->save(),
        'early_member' => $n && DB::table('users')->where('id', 100)->delete(), // dann ist Nummer 101 das hundertste Konto
    };
}

it('awards every badge at its goal and not one step before', function (string $slug) {
    [, , , $type, $goal] = AchievementService::BADGES[$slug];
    $user = member();

    reach($type, $user, $goal - 1);
    $user = User::where('name', 'Anna')->orderBy('id')->first();
    expect(AchievementService::statsFor($user)[$type])->toBe($goal - 1);
    AchievementService::checkAll($user, false);
    expect(slugsOf($user))->not->toContain($slug);

    // Ein Schritt mehr; wo es keine einzelnen Schritte gibt, das ganze Ziel
    if (in_array($type, ['file_downloads', 'downloads_sum'], true)) {
        DB::table('files')->where('user_id', $user->id)->limit(1)->update(['download_count' => $goal - ($type === 'downloads_sum' ? 1 : 0)]);
    } else {
        reach($type, $user, in_array($type, ['member_years'], true) ? $goal : 1);
    }
    $user = User::where('name', 'Anna')->orderBy('id')->first();
    expect(AchievementService::statsFor($user)[$type])->toBe($goal);
    AchievementService::checkAll($user, false);
    expect(slugsOf($user))->toContain($slug);
})->with(array_keys(array_filter(AchievementService::BADGES, fn ($b) => $b[3] !== 'easter_egg')));

it('does not count own ratings, own reactions, hidden or deleted things', function () {
    $user = member();
    $other = member();
    uploads($user, 2);
    uploads($user, 1, ['status' => 'pending']);
    uploads($user, 1, ['deleted_at' => now()]);
    foreach ([1, 2] as $file) {
        rows('ratings', 1, ['user_id' => $user->id, 'file_id' => $file, 'rating' => 5]);
    }
    foreach (range(1, 4) as $i) {
        rows('ratings', 1, ['user_id' => member()->id, 'file_id' => 1, 'rating' => 5]); // mit der eigenen wären es fünf
    }
    $comment = ['user_id' => $user->id, 'commentable_type' => File::class, 'commentable_id' => 1, 'body' => 'x'];
    rows('comments', 1, $comment + ['is_approved' => true]);
    rows('comments', 1, $comment + ['is_approved' => false]);
    rows('comments', 1, $comment + ['is_approved' => true, 'deleted_at' => now()]);
    foreach ([[1, $user], [1, $other], [2, $other], [3, $other]] as [$id, $by]) {
        rows('reactions', 1, ['user_id' => $by->id, 'reactable_type' => Comment::class, 'reactable_id' => $id, 'reaction' => 'like']);
    }
    rows('reactions', 1, ['user_id' => $other->id, 'reactable_type' => File::class, 'reactable_id' => 1, 'reaction' => 'like']);
    rows('lua_scripts', 1, ['user_id' => $user->id, 'status' => 'pending']);

    expect(array_filter(AchievementService::statsFor($user)))->toBe(['uploads_count' => 2, 'comments_count' => 1, 'reactions_received' => 2]);
});

it('gives nothing to dead, blocked or deleted accounts', function () {
    $years = ['created_at' => now()->subYears(6)];
    $dead = member($years + ['last_activity_at' => now()->subYears(6)->addMonth()]);
    $left = member($years + ['last_activity_at' => null, 'last_login_at' => now()->subYears(6)->addYears(3)->addDay()]);
    $blocked = member($years + ['is_active' => false]);
    $deleted = member($years + ['deleted_at' => now()]);
    array_map(fn ($u) => uploads($u, 1), [$blocked, $deleted]);
    DB::table('users')->where('id', 50)->update(['is_active' => true]); // frühes Konto, das nie da war

    $this->artisan('wolffiles:achievements')->assertSuccessful();
    expect(slugsOf($dead))->toBe([])
        ->and(slugsOf($left))->toBe(['one-year', 'veteran'])
        ->and(DB::table('user_badges')->count())->toBe(2)
        ->and(AchievementService::award($blocked, 'secret-agent'))->toBeNull()
        ->and(AchievementService::checkAll($blocked))->toBe([]);
});

it('awards once, never takes back and sends one collected notification', function () {
    $user = member();
    $single = member(['locale' => 'en']);
    uploads($user, 60, ['published_at' => '2026-05-01', 'download_count' => 20]);
    uploads($single, 1);

    $this->artisan('wolffiles:achievements')->assertSuccessful();
    $first = slugsOf($user);
    expect($first)->toBe(['first-upload', 'contributor', 'top-contributor', 'supply-line'])
        ->and($user->notifications()->count())->toBe(1)
        ->and($user->notifications()->first()->data['message'])->toContain(__('badges.several_earned', ['count' => 4], 'de'), 'Erster Upload', 'Top-Helfer')
        ->and($single->notifications()->first()->data['message'])->toBe(__('badges.earned_notice', ['name' => 'First Upload'], 'en'));

    // Der Leser sieht seine Sprache, alte Einträge bleiben lesbar
    app()->setLocale('en');
    expect(BadgeEarned::text($user->notifications()->first()->data))->toContain('Top Contributor')
        ->and(BadgeEarned::text(['type' => 'badge_earned', 'badge_name' => 'Legend', 'message' => 'Alter Text']))->toBe('Alter Text');

    DB::table('files')->where('user_id', $user->id)->delete();
    $this->artisan('wolffiles:achievements')->assertSuccessful();
    AchievementService::checkAll($user);
    expect(slugsOf($user))->toBe($first)->and(DB::table('notifications')->count())->toBe(2);
});

it('dates a badge to the day the goal was reached', function () {
    $user = member(['created_at' => '2025-06-01 00:00:00']);
    foreach (range(1, 12) as $i) {
        uploads($user, 1, ['published_at' => $i === 1 ? '2009-01-01 00:00:00' : sprintf('2026-01-%02d 08:00:00', $i)]);
    }
    AchievementService::checkAll($user);

    $dates = DB::table('user_badges')->join('badges', 'badges.id', '=', 'badge_id')->orderBy('sort_order')->pluck('earned_at', 'slug')->all();
    expect($dates)->toBe([
        'first-upload' => '2025-06-01 00:00:00', // nie vor der Anmeldung
        'contributor' => '2026-01-10 08:00:00',
        'one-year' => '2026-06-01 00:00:00',
    ]);
});

it('keeps the six old badges and can run twice', function () {
    $before = DB::table('badges')->orderBy('id')->get();
    expect($before)->toHaveCount(count(AchievementService::BADGES))
        ->and($before->take(6)->pluck('slug')->all())->toBe(['first-upload', 'contributor', 'top-contributor', 'legend', 'popular', 'secret-agent'])
        ->and($before[0])->criteria_type->toBe('uploads_count')->group->toBe('uploads')
        ->and($before[4])->criteria_type->toBe('file_downloads')->tier->toEqual(3)
        ->and($before[5])->is_secret->toEqual(1);

    DB::table('badges')->where('id', 2)->update(['tier' => 5, 'criteria_value' => 20]); // im Admin-Bereich geändert
    $before = DB::table('badges')->orderBy('id')->get();
    badgeMigration()->up();
    expect(DB::table('badges')->orderBy('id')->get()->all())->toEqual($before->all());

    // Der alte Code sucht „veteran“ und gäbe es jedem nach einem Jahr: erst der neue macht ihn auffindbar
    expect(DB::table('badges')->whereIn('slug', AchievementService::PARKED_SLUGS)->count())->toBe(0);
    AchievementService::badges();
    expect(DB::table('badges')->pluck('slug')->sort()->values()->all())->toBe(collect(array_keys(AchievementService::BADGES))->sort()->values()->all());

    $user = member();
    AchievementService::award($user, 'veteran');
    badgeMigration()->down();
    expect(DB::table('user_badges')->count())->toBe(1)->and(DB::table('badges')->where('slug', 'veteran')->exists())->toBeFalse();
    badgeMigration()->up();
    AchievementService::badges();
    expect(slugsOf($user))->toBe(['veteran'])->and(Badge::firstWhere('slug', 'contributor')->group)->toBe('uploads');
});

it('evaluates badges made in the admin area, but never manual ones', function () {
    $user = member();
    rows('comments', 3, ['user_id' => $user->id, 'commentable_type' => File::class, 'commentable_id' => 1, 'body' => 'x', 'is_approved' => true]);
    $own = Badge::create(['name' => 'Drei Worte', 'description' => 'Drei Kommentare', 'criteria_type' => 'comments_count', 'criteria_value' => 3, 'group' => 'comments', 'tier' => 2]);
    Badge::create(['name' => 'Ehrengast', 'criteria_type' => 'manual', 'criteria_value' => 0]);
    Badge::create(['name' => 'Unbekannt', 'criteria_type' => 'gibt_es_nicht', 'criteria_value' => 0]);
    Badge::create(['name' => 'Aus', 'criteria_type' => 'comments_count', 'criteria_value' => 1, 'is_active' => false]);

    $zero = Badge::create(['name' => 'Null', 'criteria_type' => 'demos_count', 'criteria_value' => 0]);

    AchievementService::checkAll($user);
    expect(slugsOf($user))->toEqualCanonicalizing(['drei-worte', 'first-comment'])
        ->and($own->label())->toBe('Drei Worte')->and($own->hint())->toBe('Drei Kommentare')
        ->and(AchievementService::award($user, 'ehrengast')?->name)->toBe('Ehrengast')
        ->and(AchievementService::award($user, 'ehrengast'))->toBeNull()
        ->and(AchievementService::award($user, 'aus'))->toBeNull();

    $own->update(['name' => 'Umbenannt']);
    expect($own->slug)->toBe('drei-worte');
});

it('shows with --dry-run what would happen and changes nothing', function () {
    uploads(member(), 10);
    uploads(member(), 1);

    $this->artisan('wolffiles:achievements --dry-run')->expectsOutputToContain('2  first-upload')->expectsOutputToContain('1  contributor')->assertSuccessful();
    expect(DB::table('user_badges')->count())->toBe(0)->and(DB::table('notifications')->count())->toBe(0);

    $this->artisan('wolffiles:achievements --silent-notify --user=102')->assertSuccessful();
    expect(DB::table('user_badges')->distinct()->pluck('user_id')->all())->toBe([102])->and(DB::table('notifications')->count())->toBe(0);
    $this->artisan('wolffiles:achievements --user=abc')->assertFailed();
});

it('needs the same number of queries for 2 and for 60 users', function () {
    $run = function () {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->artisan('wolffiles:achievements --silent-notify')->assertSuccessful();

        return count(DB::getQueryLog());
    };
    AchievementService::badges();
    $fill = function (int $users) {
        foreach (range(1, $users) as $i) {
            uploads($user = member(['created_at' => now()->subYears(2), 'avatar' => 'a', 'bio' => 'b']), 1);
            rows('forum_posts', 1, ['user_id' => $user->id, 'forum_thread_id' => 1, 'body' => 'x']);
        }
    };
    $fill(2);
    $few = $run();
    $fill(60);
    expect($run())->toBe($few)->toBeLessThan(35)->and(DB::table('user_badges')->count())->toBe(62 * 4);
});

it('gives the secret badge for the game, once', function () {
    $user = member();
    $this->postJson('/easter-egg/complete')->assertUnauthorized();
    $this->actingAs($user)->postJson('/easter-egg/complete')->assertOk()->assertJsonPath('badge.slug', 'secret-agent');
    expect(DB::table('user_badges')->first())->earned_at->toBe('2027-01-02 12:00:00');
    $this->postJson('/easter-egg/complete')->assertStatus(409)->assertJsonPath('already_awarded', true);
    expect(DB::table('user_badges')->count())->toBe(1)->and($user->notifications()->count())->toBe(1);

    DB::table('badges')->where('slug', 'secret-agent')->delete();
    $this->postJson('/easter-egg/complete')->assertNotFound();
});

it('counts members, holders and progress for the overview', function () {
    $user = member();
    member();
    member(['is_active' => false]);
    uploads($user, 5);
    AchievementService::checkAll($user);

    $groups = AchievementService::overview($user->fresh());
    [$first, $ten] = $groups['uploads'];
    expect(array_keys($groups))->toBe(AchievementService::groups())
        ->and(array_map(fn ($r) => $r['badge']->slug, $groups['uploads']))->toBe(['first-upload', 'contributor', 'top-contributor', 'legend', 'archivist', 'keeper'])
        ->and($first)->percent->toBe(100)->holders->toBe(1)->share->toBe(50.0)->and($first['earned_at'])->not->toBeNull()
        ->and($ten)->toMatchArray(['value' => 5, 'target' => 10, 'percent' => 50, 'holders' => 0, 'earned_at' => null]);

    $guest = AchievementService::overview(null);
    expect($guest['uploads'][0])->toMatchArray(['value' => 0, 'percent' => 0, 'holders' => 1]);
});

it('shows only the highest badge of each group, without queries', function () {
    $user = member();
    foreach (['first-upload', 'legend', 'contributor', 'first-post', 'regular', 'scripter'] as $slug) {
        AchievementService::award($user, $slug, false);
    }
    $user->load('badges');
    DB::enableQueryLog();
    DB::flushQueryLog();
    expect(AchievementService::showcase($user)->pluck('slug')->all())->toBe(['legend', 'regular', 'scripter'])->and(DB::getQueryLog())->toBe([]);
});

it('checks a user soon after something that counts', function () {
    $user = member();
    $queued = fn () => Queue::pushed(CheckUserBadges::class)->pluck('userId')->all();

    $file = File::withoutEvents(fn () => File::create(['user_id' => $user->id, 'title' => 'x', 'file_name' => 'x.pk3', 'status' => 'pending']));
    $file->update(['title' => 'y']);
    expect($queued())->toBe([]);
    $file->update(['status' => 'approved']);
    expect($queued())->toBe([$user->id])
        ->and($user->fresh())->total_uploads->toBe(1)->and($user->fresh()->badges)->toHaveCount(0);

    // Je Nutzer wartet höchstens ein Job
    Comment::create(['user_id' => $user->id, 'commentable_type' => File::class, 'commentable_id' => $file->id, 'body' => 'x', 'is_approved' => true]);
    expect($queued())->toBe([$user->id]);

    // Eine Reaktion prüft den, der sie bekommt
    $bob = member(['name' => 'Bob']);
    $comment = Comment::withoutEvents(fn () => Comment::create(['user_id' => $bob->id, 'commentable_type' => File::class, 'commentable_id' => $file->id, 'body' => 'x', 'is_approved' => true]));
    $comment->reactions()->create(['user_id' => $user->id, 'reaction' => 'like']);
    expect($queued())->toBe([$user->id, $bob->id]);

    (new CheckUserBadges($user->id))->handle();
    expect(slugsOf($user))->toBe(['first-upload', 'first-comment']);
});

it('never disturbs the action when the queue is down', function () {
    $user = member();
    Log::shouldReceive('warning')->once()->withArgs(fn ($m) => $m === 'badges.queue_failed');
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('Redis weg'));
    Comment::create(['user_id' => $user->id, 'commentable_type' => File::class, 'commentable_id' => 1, 'body' => 'x', 'is_approved' => true]);
    expect(Comment::count())->toBe(1);
});

it('lets the team create badges and hand out manual ones in the admin area', function () {
    (require database_path('migrations/2026_02_10_122517_create_permission_tables.php'))->up();
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $admin = member(['name' => 'Chefin']);
    $admin->assignRole('admin');
    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');
    $user = member();

    Livewire::test(ListBadges::class)->assertOk()->assertSee('Keeper of the Archive');
    Livewire::test(CreateBadge::class)->fillForm(['name' => 'Ehrengast', 'criteria_type' => 'manual', 'criteria_value' => 1, 'group' => 'special', 'tier' => 5])->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateBadge::class)->fillForm(['name' => 'Kaputt', 'criteria_type' => 'downloads_total'])->call('create')->assertHasFormErrors(['criteria_type']);

    $badge = Badge::firstWhere('slug', 'ehrengast');
    $users = fn (Badge $badge) => Livewire::test(UsersRelationManager::class, ['ownerRecord' => $badge, 'pageClass' => EditBadge::class]);
    $users($badge)->callTableAction('award', data: ['user_id' => $user->id])->assertHasNoTableActionErrors();
    expect(slugsOf($user))->toBe(['ehrengast'])->and($user->notifications()->count())->toBe(1);

    // Automatische gibt es nicht von Hand, und was jemand hat, lässt sich nicht löschen
    $users(Badge::firstWhere('slug', 'legend'))->assertTableActionHidden('award');
    Livewire::test(EditBadge::class, ['record' => $badge->getRouteKey()])->assertOk()->assertActionHidden('delete');
    Livewire::test(EditBadge::class, ['record' => Badge::firstWhere('slug', 'legend')->getRouteKey()])->assertActionVisible('delete');
});

it('counts a wiki edit once and checks the editor when it is approved', function () {
    $owner = member();
    $editor = member(['name' => 'Bob']);
    $category = DB::table('wiki_categories')->insertGetId(['name' => 'Mapping', 'slug' => 'mapping']);
    $article = WikiArticle::withoutEvents(fn () => WikiArticle::create(['user_id' => $owner->id, 'wiki_category_id' => $category, 'title' => 'A', 'slug' => 'a', 'content' => 'x', 'status' => 'published']));

    // Neuer Titel: der Controller und der WikiArticleObserver schreiben je eine Version
    $this->actingAs($editor)->put(route('wiki.update', $article, false), ['title' => 'B', 'content' => 'y', 'wiki_category_id' => $category])->assertSessionHasNoErrors();
    expect(DB::table('wiki_revisions')->where('user_id', $editor->id)->count())->toBe(2)
        ->and(AchievementService::statsFor($editor)['wiki_edits'])->toBe(0);

    Queue::fake();
    Cache::flush(); // der Job vom Speichern ist gelaufen
    $article->refresh()->update(['status' => 'published']);
    expect(AchievementService::statsFor($editor)['wiki_edits'])->toBe(1)
        ->and(Queue::pushed(CheckUserBadges::class)->pluck('userId')->all())->toEqualCanonicalizing([$owner->id, $editor->id]);
});

it('reports in the full run only what this run has stored', function () {
    [$anna, $bob] = [member(), member(['name' => 'Bob'])];
    uploads($anna, 10);
    uploads($bob, 1);
    // Direkt nachdem der Lauf gelesen hat, wer was hat, ist für Anna ein Job schneller
    $raced = false;
    DB::listen(function ($query) use (&$raced, $anna) {
        if (! $raced && str_starts_with($query->sql, 'select "user_id", "badge_id" from "user_badges"')) {
            $raced = true;
            AchievementService::award($anna, 'contributor');
        }
    });

    $awarded = array_map(fn ($list) => array_column($list, 'slug'), AchievementService::evaluate());
    expect($raced)->toBeTrue()
        ->and($awarded)->toBe([$anna->id => ['first-upload'], $bob->id => ['first-upload']])
        ->and(slugsOf($anna))->toBe(['first-upload', 'contributor'])
        ->and($anna->notifications()->count())->toBe(2)->and($bob->notifications()->count())->toBe(1);
});

it('leaves a badge parked when its slug is taken and frees inactive ones', function () {
    DB::table('badges')->whereIn('slug', AchievementService::PARKED_SLUGS)->delete();
    AchievementService::install(park: true);
    DB::table('badges')->where('slug', 'new:five-star')->update(['is_active' => false]);
    Badge::create(['name' => 'Veteran', 'criteria_type' => 'manual']);

    expect(AchievementService::overview(null))->not->toBeEmpty();
    AchievementService::checkAll(member());
    expect(DB::table('badges')->where('slug', 'like', 'new:%')->pluck('slug')->all())->toBe(['new:veteran'])
        ->and(DB::table('badges')->where('slug', 'five-star')->value('is_active'))->toEqual(0)
        ->and(AchievementService::badges()->pluck('slug'))->not->toContain('five-star');
    badgeMigration()->down();
    expect(DB::table('badges')->where('name', 'Veteran')->count())->toBe(2);
});
