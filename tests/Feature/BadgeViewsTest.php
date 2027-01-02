<?php

use App\Http\Middleware\TrackUserActivity;
use App\Models\Badge;
use App\Models\User;
use App\Notifications\BadgeEarned;
use App\Services\AchievementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    createFileTables();
    (require database_path('migrations/2026_02_10_122517_create_permission_tables.php'))->up();
    $tables = [
        'users' => ['name', 'email', 'locale', 'is_active', 'last_activity_at', 'last_login_at', 'bio', 'website', 'avatar', 'clan', 'favorite_games', 'discord_username', 'telegram_username', 'notification_preferences', 'birthday_day', 'birthday_month'],
        'badges' => ['slug', 'name', 'description', 'icon', 'color', 'criteria_type', 'is_active', 'sort_order'],
        'user_badges' => ['user_id', 'badge_id', 'earned_at'],
        'comments' => ['user_id', 'is_approved', 'commentable_type', 'commentable_id', 'parent_id'],
        'ratings' => ['user_id', 'file_id', 'rating'],
        'reactions' => ['user_id', 'reactable_type', 'reactable_id', 'emoji', 'type'],
        'demos' => ['user_id', 'status', 'published_at'], 'lua_scripts' => ['user_id', 'status', 'published_at'], 'tutorials' => ['user_id', 'status', 'published_at'],
        'posts' => ['user_id', 'is_published'], 'wiki_articles' => ['user_id', 'status'], 'wiki_revisions' => ['user_id', 'wiki_article_id'], 'wiki_talk_messages' => ['user_id'],
        'tracker_players' => ['claimed_by_user_id', 'last_seen_at'], 'tracker_servers' => ['claimed_by_user_id', 'is_online', 'last_seen_at'],
        'tracker_claims' => ['claimable_type', 'claimable_id', 'user_id', 'status', 'reviewed_at'],
        'clans' => ['name'], 'clan_managers' => ['clan_id', 'user_id'],
        'forum_categories' => ['name', 'slug', 'name_translations', 'is_locked'], 'forum_posts' => ['forum_thread_id', 'user_id', 'body', 'is_solution', 'edited_at', 'edited_by'],
        'forum_threads' => ['forum_category_id', 'user_id', 'title', 'slug', 'is_pinned', 'is_locked', 'posts_count', 'views_count', 'last_post_at', 'last_post_user_id'],
        'notifications' => ['type', 'notifiable_type', 'notifiable_id', 'data', 'read_at'], 'pm_conversations' => ['last_message_at'],
        'pm_conversation_participants' => ['conversation_id', 'user_id', 'left_at', 'last_read_at', 'muted'],
        'wallpapers' => ['is_active', 'sort_order'], 'menus' => ['location'], 'site_stats' => ['key', 'value'], 'partner_links' => ['is_active', 'sort_order'],
        'fastdl_clans' => ['leader_user_id', 'is_active'], 'fastdl_clan_admins' => ['clan_id', 'user_id'], 'settings' => ['key', 'type', 'value'], 'seasonal_events' => ['is_active', 'starts_at', 'ends_at'],
    ];
    foreach ($tables as $name => $columns) {
        Schema::create($name, function (Blueprint $t) use ($name, $columns) {
            $t->id();
            array_map(fn ($c) => $t->text($c)->nullable(), $columns);
            $name === 'badges' && $t->integer('criteria_value')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });
    }
    (require database_path('migrations/2027_01_02_150000_rework_badges.php'))->up();
    (require database_path('migrations/2027_01_02_180000_create_file_lists_tables.php'))->up();
    AchievementService::badges(); // geparkte Slugs freigeben

    Storage::fake('s3');
    Role::create(['name' => 'admin', 'guard_name' => 'web']);
    $this->withoutVite();
    $this->withoutMiddleware(TrackUserActivity::class);
    $this->user = (new User)->forceFill(['name' => 'Wolf', 'email' => 'w@example.com', 'is_active' => true, 'created_at' => '2024-03-01']);
    $this->user->save();
});

function earnBadges(User $user, array $slugs): void
{
    foreach ($slugs as $slug) {
        DB::table('user_badges')->insert(['user_id' => $user->id, 'badge_id' => DB::table('badges')->where('slug', $slug)->value('id'), 'earned_at' => '2026-05-04 12:00:00']);
    }
}

/** Ein Thema mit einem Beitrag des Nutzers. */
function forumPost(User $user): void
{
    DB::table('forum_categories')->insert(['id' => 1, 'name' => 'Mapping', 'slug' => 'mapping', 'is_locked' => 0]);
    DB::table('forum_threads')->insert(['id' => 1, 'forum_category_id' => 1, 'user_id' => $user->id, 'title' => 'Terrain', 'slug' => 'terrain', 'is_locked' => 0, 'is_pinned' => 0]);
    DB::table('forum_posts')->insert(['forum_thread_id' => 1, 'user_id' => $user->id, 'body' => 'Hallo', 'created_at' => now()]);
}

function medal(array $badge, string $more = ''): string
{
    return Blade::render('<x-badge-medal :badge="$badge" '.$more.' />', ['badge' => (new Badge)->forceFill($badge)]);
}

it('shows guests all medals with a login hint, but not the secret one', function () {
    $this->get('/achievements')->assertOk()
        ->assertSee(route('login'))->assertSee(__('badges.guest_hint'))
        ->assertSee('Keeper of the Archive')->assertSee('Upload 1,000 files.')->assertSee('???')
        ->assertDontSee('Secret Agent')->assertDontSee('secret-agent')->assertDontSee('progressbar', false)->assertDontSee('badges.');
});

it('shows what is earned, how far the next step is and the closest goals', function () {
    foreach (range(1, 7) as $i) {
        DB::table('files')->insert(['title' => 'M', 'slug' => 'm'.$i, 'status' => 'approved', 'user_id' => $this->user->id, 'download_count' => 60]);
    }
    earnBadges($this->user, ['first-upload', 'secret-agent']);

    $this->actingAs($this->user)->get('/achievements')->assertOk()
        ->assertSee('2 of 41 earned')->assertSee('3 more uploads')->assertSee('aria-valuetext="7 / 10"', false)
        ->assertSeeInOrder(['3 more uploads', '40 more downloads for your best file', '580 more downloads of your files'])
        ->assertSee('Earned on May 4, 2026')->assertSee('100% of active members')->assertSee('Secret Agent')->assertDontSee('???')->assertDontSee('badges.');
    $this->withCookie('locale', 'de')->get('/achievements')->assertSee('Noch 3 Uploads')->assertSee('Verdient am 4. Mai 2026');
});

it('shows the best medals in the profile, all in the box, the next goal only to the owner', function () {
    earnBadges($this->user, ['first-upload', 'legend', 'popular']);

    $url = route('profile.show', $this->user, false);
    $this->get($url)->assertOk()
        ->assertSee('aria-label="Legend (Gold)"', false)->assertDontSee('aria-label="First Upload (Bronze)"', false)
        ->assertSee('First Upload. Upload your first file. Earned on May 4, 2026')
        ->assertSee(route('achievements.index').'#popular')->assertDontSee('Next goal');
    $this->actingAs($this->user)->get($url)->assertOk()->assertSee('Next goal')->assertSee('progressbar', false);
});

it('shows at most four small medals next to a forum post', function () {
    earnBadges($this->user, ['first-upload', 'legend', 'popular', 'beloved', 'critic', 'scripter']);
    forumPost($this->user);

    $html = $this->get(route('forum.thread', ['mapping', 'terrain'], false))->assertOk()
        ->assertSeeInOrder(['Beloved (Platinum)', 'Popular (Gold)', 'Legend (Gold)', 'Critic (Silver)'])->getContent();
    expect(preg_match_all('/<svg[^>]*aria-label="[^"]+\((Bronze|Silver|Gold|Platinum|Diamond)\)"/', $html))->toBe(4);
});

it('never prints values from the database as HTML', function () {
    $html = medal(['slug' => 'x', 'name' => '"><script>', 'icon' => '<svg onload=alert(1)>', 'color' => 'red"><script>', 'tier' => 99, 'group' => '../../admin', 'is_secret' => false]);
    expect($html)->not->toContain('<script>')->not->toContain('onload')->toContain('Diamond');

    $own = medal(['slug' => 'contest', 'name' => 'Contest', 'icon' => '🏆', 'color' => '#16a34a', 'tier' => 2, 'group' => 'special']);
    expect($own)->toContain('🏆')->toContain('#16a34a')
        ->and(medal(['slug' => 'contest', 'name' => 'Contest', 'tier' => 2, 'group' => 'special']))->toMatch('/<text[^>]*>C</');
});

it('draws every medal with its own ids and keeps the secret one secret', function () {
    $ids = [];
    foreach (AchievementService::BADGES as $slug => [$name, , $group, , , $tier]) {
        $html = medal(['slug' => $slug, 'name' => $name, 'group' => $group, 'tier' => $tier], 'size="lg"');
        expect($html)->not->toContain('<text'); // eigenes Zeichen statt Buchstabe
        preg_match_all('/ id="([^"]+)"/', $html, $m);
        array_push($ids, ...$m[1]);
    }
    expect($ids)->toHaveCount(41 * 3)->and(array_unique($ids))->toHaveCount(41 * 3);

    $secret = medal(['slug' => 'secret-agent', 'name' => 'Secret Agent', 'group' => 'special', 'tier' => 4, 'is_secret' => true], ':locked="true"');
    expect(Str::contains($secret, ['Secret', 'Platinum']))->toBeFalse()->and($secret)->toContain('>?<');
});

it('has name, hint, group and wording for every badge', function () {
    foreach (AchievementService::BADGES as $slug => [, , $group, $type]) {
        expect(Lang::has("badges.name.{$slug}"))->toBeTrue()->and(Lang::has("badges.desc.{$slug}"))->toBeTrue()->and(Lang::has("badges.group.{$group}"))->toBeTrue();
        if (! in_array($type, ['top_rated', 'player_claimed', 'profile_complete', 'early_member', 'easter_egg'], true)) {
            expect(Lang::has("badges.more.{$type}"))->toBeTrue($type);
        }
    }
    expect(trans_choice('badges.more.uploads_count', 3, [], 'pl'))->toBe('Jeszcze 3 pliki')
        ->and(trans_choice('badges.more.uploads_count', 5, [], 'pl'))->toBe('Jeszcze 5 plików')
        ->and(trans_choice('badges.more.uploads_count', 1, [], 'cs'))->toBe('Ještě 1 soubor');
});

it('shows a secret badge on profiles and in the forum only to those who have it', function () {
    DB::table('badges')->insert(['slug' => 'red-button', 'name' => 'Red Button', 'description' => 'Press the red button on page 7', 'criteria_type' => 'manual', 'criteria_value' => 1, 'group' => 'wiki', 'tier' => 5, 'is_secret' => 1, 'is_active' => 1]);
    earnBadges($this->user, ['legend', 'secret-agent', 'red-button']);
    forumPost($this->user);
    $viewer = (new User)->forceFill(['name' => 'Bob', 'is_active' => true, 'created_at' => '2024-03-01']);
    $viewer->save();
    $pages = [route('profile.show', $this->user, false), route('forum.thread', ['mapping', 'terrain'], false)];
    $secrets = ['Secret Agent', 'secret-agent', 'not in any manual', 'Red Button', 'red-button', 'red button'];

    foreach ([null, $viewer] as $who) {
        $who && $this->actingAs($who);
        foreach ($pages as $page) {
            $html = $this->get($page)->assertOk()->assertSee('Legend')->assertSee(__('badges.secret_desc'))->getContent();
            expect(Str::contains($html, $secrets))->toBeFalse("{$page} ".($who?->name ?? 'guest'));
        }
    }

    // Wer eines davon hat, sieht genau dieses
    earnBadges($viewer, ['red-button']);
    $this->actingAs($viewer->fresh());
    foreach ($pages as $page) {
        $this->get($page)->assertSee('Press the red button on page 7')->assertDontSee('Secret Agent');
    }
    $this->actingAs($this->user)->get($pages[0])->assertSee('#secret-agent')->assertDontSee('???');
});

it('shows a badge notification in the language of the reader', function () {
    $stored = ['notifiable_type' => User::class, 'notifiable_id' => $this->user->id, 'type' => BadgeEarned::class, 'created_at' => now()];
    DB::table('notifications')->insert($stored + ['data' => json_encode(['actor_name' => 'Wolffiles', 'badges' => [['slug' => 'legend', 'name' => 'Legend'], ['slug' => 'popular', 'name' => 'Popular']], 'message' => 'Neue Abzeichen (2): Legende, Beliebt'])]);
    DB::table('notifications')->insert($stored + ['data' => json_encode(['badge_name' => 'X', 'message' => 'Alter Text'])]);

    $html = $this->actingAs($this->user)->get('/notifications')->assertOk()->assertDontSee('Neue Abzeichen')->getContent();
    expect(substr_count($html, 'New achievements (2): Legend, Popular'))->toBe(2) // Glocke und Liste
        ->and(substr_count($html, 'Alter Text'))->toBe(2);
});

it('skips goals that are reached but not awarded yet', function () {
    DB::table('files')->insert(['title' => 'M', 'slug' => 'm', 'status' => 'approved', 'user_id' => $this->user->id, 'download_count' => 1500]);
    earnBadges($this->user, ['first-upload', 'rising-file', 'crowd-pleaser']);

    $this->actingAs($this->user)->get('/achievements')->assertOk()
        ->assertSee('3,500 more downloads for your best file')->assertSee('8,500 more downloads of your files')
        ->assertDontSee('1 more download')->assertDontSee('1,500 / 1,000')->assertSee('1,000 / 1,000');
});

it('has no heading for goals when nothing is left', function () {
    earnBadges($this->user, array_keys(AchievementService::BADGES));

    $this->actingAs($this->user)->get('/achievements')->assertSee('41 of 41 earned')->assertDontSee('Your next goals');
    $this->get(route('profile.show', $this->user, false))->assertOk()->assertSee('Keeper of the Archive')->assertDontSee('Next goal');
});
