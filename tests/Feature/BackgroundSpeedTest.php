<?php

use App\Http\Controllers\Frontend\TrackerExtendedController;
use App\Models\WaybackSite;
use App\Services\Analytics\SiteAnalyticsReport;
use App\Services\Tracker\Handlers\MatchLifecycleHandler;
use App\Services\Tracker\Ranking30dService;
use App\Services\Tracker\ServerLifetimeStats;
use App\Jobs\Tracker\RebuildPlayerRankings30dJob;
use App\Services\Wayback\WaybackUrl;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

function createTrackerTables(): void
{
    Schema::create('tracker_players', fn ($t) => [$t->id(), $t->string('name_clean')->default('Anna'), $t->string('name_html')->nullable(), $t->string('country_code')->nullable(),
        $t->boolean('is_bot')->default(false), $t->string('status')->default('active'), $t->integer('elo_rating')->nullable()]);
    Schema::create('tracker_player_sessions', fn ($t) => [$t->id(), $t->integer('player_id'), $t->integer('server_id'), $t->integer('game_id')->default(1), $t->string('map_name')->nullable(),
        $t->timestamp('started_at'), $t->timestamp('ended_at')->nullable(), $t->integer('duration_minutes')->default(0), $t->integer('xp')->default(0), $t->index(['started_at', 'player_id'], 'tps_started_player_idx')]);
    DB::table('tracker_players')->insert([['id' => 1, 'name_clean' => 'Anna', 'is_bot' => false], ['id' => 2, 'name_clean' => 'Ben', 'is_bot' => false], ['id' => 3, 'name_clean' => 'Bot', 'is_bot' => true]]);
}

function playSession(int $player, int $server, int $minutes, int $xp, $start, bool $open = false): void
{
    DB::table('tracker_player_sessions')->insert(['player_id' => $player, 'server_id' => $server, 'map_name' => 'oasis', 'duration_minutes' => $minutes, 'xp' => $xp,
        'started_at' => $start->toDateTimeString(), 'ended_at' => $open ? null : $start->copy()->addMinutes($minutes)->toDateTimeString()]);
}

it('recalculates the top players only where someone has played', function () {
    createTrackerTables();
    Schema::create('tracker_server_top_players', fn ($t) => [$t->id(), $t->integer('server_id'), $t->integer('player_id'), $t->integer('rank'), $t->string('name_clean'), $t->string('name_html')->nullable(),
        $t->integer('total_xp'), $t->integer('total_minutes'), $t->timestamp('computed_at')]);
    foreach ([1, 2] as $server) {
        foreach (range(1, 9) as $i) {
            playSession(1, $server, 10, 50, now()->subDays(3));
        }
        playSession(2, $server, 30, 70, now()->subDays(2));
    }
    $top = fn () => DB::table('tracker_server_top_players')->orderBy('server_id')->orderBy('rank')->get()->map(fn ($r) => [$r->server_id, $r->name_clean, $r->total_xp, $r->total_minutes])->all();

    $this->artisan('tracker:rebuild-top-players')->assertSuccessful();
    $both = $top();
    expect($both)->toBe([[1, 'Ben', 70, 30], [1, 'Anna', 50, 90], [2, 'Ben', 70, 30], [2, 'Anna', 50, 90]]);

    $this->travel(20)->minutes();
    playSession(1, 1, 0, 99, now()->subMinutes(12), open: true);
    DB::table('tracker_players')->where('id', 2)->update(['name_clean' => 'Benno']);
    $this->artisan('tracker:rebuild-top-players')->assertSuccessful();
    expect($top())->toBe([[1, 'Anna', 99, 102], [1, 'Benno', 70, 30], [2, 'Ben', 70, 30], [2, 'Anna', 50, 90]]);

    $this->artisan('tracker:rebuild-top-players --all')->assertSuccessful();
    expect($top()[2][1])->toBe('Benno');
});

it('rebuilds the 30 day ranking at most every few minutes and never shows it empty', function () {
    createTrackerTables();
    Schema::create('tracker_player_rankings_30d', fn ($t) => [$t->id(), $t->integer('player_id'), $t->integer('game_id'), $t->string('game_family'), $t->integer('rank'), $t->integer('total_in_game'),
        ...array_map(fn ($c) => $t->integer($c)->nullable(), ['playtime_minutes_30d', 'sessions_count_30d', 'kills_30d', 'deaths_30d', 'xp_30d', 'unique_servers_30d', 'unique_maps_30d', 'elo_rating']), $t->timestamp('computed_at')]);
    playSession(1, 1, 10, 0, now()->subDay());
    playSession(2, 1, 10, 0, now()->subDays(40));
    $service = app(Ranking30dService::class);
    expect($service->recalculatePlayers(300))->toBe(1);

    playSession(2, 1, 60, 0, now()->subHour());
    expect($service->recalculatePlayers(300))->toBe(0)->and($service->recalculatePlayers())->toBe(2);
    $this->travel(6)->minutes();
    expect($service->recalculatePlayers(300))->toBe(2)
        ->and(DB::table('tracker_player_rankings_30d')->orderBy('rank')->pluck('player_id')->all())->toBe([2, 1]);

    // Mit Fremdschlüssel-Prüfung sperrt der Austausch alle Spieler, solange er läuft, und Poller und ELO warten
    $queries = [];
    DB::listen(function ($q) use (&$queries) { $queries[] = strtolower($q->sql); });
    $service->recalculatePlayers();
    $first = fn (string $part) => array_key_first(array_filter($queries, fn ($sql) => str_contains($sql, $part)));
    expect($first('foreign_keys = 0') ?? $first('foreign_keys = off'))->toBeInt()->toBeLessThan($first('insert into "tracker_player_rankings_30d"'));

    Schema::create('tracker_player_snapshots', fn ($t) => [$t->id(), $t->integer('player_id'), $t->string('name')->nullable(), $t->timestamp('polled_at')]);
    $page = fn () => app(TrackerExtendedController::class)->playerRankings(new Request)->getData()['rankings'];
    expect($page()->total())->toBe(2);
    DB::table('tracker_player_sessions')->where('player_id', 1)->delete();
    $this->travel(1)->minutes();
    $service->recalculatePlayers();
    expect($page()->total())->toBe(1); // neue Rangliste, neue Zahl

    Queue::fake();
    $handler = app(MatchLifecycleHandler::class);
    $trigger = fn () => (new ReflectionMethod($handler, 'scheduleRankingRebuild'))->invoke($handler);
    $trigger();
    $this->travel(5)->minutes();
    $trigger();
    Queue::assertPushed(RebuildPlayerRankings30dJob::class, 1);
    $this->travel(6)->minutes();
    $trigger();
    Queue::assertPushed(RebuildPlayerRankings30dJob::class, 2);
});

it('includes every match that ended while a ranking rebuild was waiting', function () {
    Queue::fake();
    $this->freezeTime();
    $handler = app(MatchLifecycleHandler::class);
    $trigger = fn () => (new ReflectionMethod($handler, 'scheduleRankingRebuild'))->invoke($handler);
    $trigger();
    $runs = Queue::pushed(RebuildPlayerRankings30dJob::class)->first()->delay;
    $this->travelTo($runs->copy()->subMinute()); // Match vor dem Lauf: schon enthalten
    $trigger();
    Queue::assertPushed(RebuildPlayerRankings30dJob::class, 1);
    $this->travelTo($runs->copy()); // spätestens ab dem Lauf muss ein neuer folgen
    $trigger();
    Queue::assertPushed(RebuildPlayerRankings30dJob::class, 2);

    // Auch wenn der Zeitplan gerade erst gerechnet hat: der Job rechnet neu, sonst fehlt das letzte Match
    $service = Mockery::mock(Ranking30dService::class);
    $service->shouldReceive('recalculatePlayers')->once()->withNoArgs()->andReturn(1);
    (new RebuildPlayerRankings30dJob)->handle($service);
});

it('recalculates server statistics only after a new match and leaves bots out', function () {
    createTrackerTables();
    Schema::create('tracker_matches', fn ($t) => [$t->id(), $t->integer('server_id'), $t->string('map_name'), $t->timestamp('started_at'), $t->timestamp('ended_at')->nullable(), $t->integer('duration_seconds')->nullable()]);
    Schema::create('tracker_player_match_stats', fn ($t) => [$t->id(), $t->integer('match_id'), $t->integer('player_id'), $t->integer('slot')->nullable(), ...array_map(fn ($c) => $t->integer($c)->default(0), ['kills', 'deaths', 'objectives_taken', 'revives_given', 'team_kills', 'accuracy_pct'])]);
    Schema::create('tracker_match_player_weapon_stats', fn ($t) => [$t->id(), $t->integer('match_id'), $t->integer('player_id'), ...array_map(fn ($c) => $t->integer($c)->default(0), ['weapon_bit', 'kills', 'deaths', 'hits', 'atts', 'headshots'])]);
    $match = function (int $server, int $seconds, array $kills) {
        $id = DB::table('tracker_matches')->insertGetId(['server_id' => $server, 'map_name' => 'oasis', 'started_at' => now()->subSeconds($seconds), 'ended_at' => now(), 'duration_seconds' => $seconds]);
        foreach ($kills as $player => $n) {
            DB::table('tracker_player_match_stats')->insert(['match_id' => $id, 'player_id' => $player, 'kills' => $n]);
        }
    };
    $match(1, 600, [1 => 5, 2 => 3, 3 => 99]);
    $match(1, 600, [1 => 2]);
    $match(1, 10, [2 => 50]); // zu kurz
    $match(2, 600, [2 => 50]);
    $killers = fn () => ServerLifetimeStats::get(1)['hallOfFame']['killers']->map(fn ($k) => [$k->name_clean, $k->v, $k->matches_played])->all();
    $warm = fn (int $servers) => $this->artisan('tracker:warm-server-stats')->expectsOutputToContain("{$servers} Server vorberechnet")->assertSuccessful();

    $warm(2);
    expect($killers())->toBe([['Anna', 7, 2], ['Ben', 3, 1]]);
    $this->travel(10)->minutes();
    $warm(2); // Nachzügler nach dem letzten Ende
    $this->travel(10)->minutes();
    $warm(0);
    $match(1, 300, [2 => 9]);
    $warm(1);
    expect($killers())->toBe([['Ben', 12, 2], ['Anna', 7, 2]]);
    $this->travel(7)->hours();
    $warm(2);
});

it('counts visitors per country as before', function () {
    Schema::create('site_analytics', fn ($t) => [$t->id(), $t->string('ip'), $t->string('country')->nullable(), $t->string('path')->default('/'), $t->string('browser')->nullable(), $t->string('device')->nullable(), $t->string('locale')->nullable(),
        $t->string('referrer')->nullable(), $t->string('utm_source')->nullable(), $t->string('utm_campaign')->nullable(), $t->boolean('is_unique_today')->default(false), $t->timestamp('created_at')]);
    Schema::create('heatmap_clicks', fn ($t) => [$t->id(), $t->string('path'), $t->string('element')->nullable(), $t->timestamp('created_at')]);
    Schema::create('site_stats', fn ($t) => [$t->string('key'), $t->integer('value')]);
    foreach ([['1', 'DE', 1], ['1', 'DE', 2], ['2', 'DE', 2], ['2', 'FR', 2], ['3', null, 1], ['4', 'DE', 60]] as [$ip, $country, $days]) {
        DB::table('site_analytics')->insert(['ip' => $ip, 'country' => $country, 'created_at' => now()->subDays($days)]);
    }
    $report = fn (string $period) => SiteAnalyticsReport::build($period);
    expect($report('7')['countryMap'])->toBe(['DE' => 2, 'FR' => 1])->and($report('all')['countryMap'])->toBe(['DE' => 3, 'FR' => 1])
        ->and($report('7')['countries'][0]->views)->toBe(3);
});

it('counts wayback pages once for all crawlers', function () {
    Schema::create('wayback_sites', fn ($t) => [$t->id(), $t->string('domain'), $t->string('status'), $t->string('source')->default('archive.org'), $t->timestamps()]);
    Schema::create('wayback_pages', fn ($t) => [$t->id(), $t->integer('site_id'), $t->string('host'), $t->string('path')->default('/a'), $t->string('status'), $t->string('url_hash')->nullable()]);
    DB::table('wayback_pages')->insert([['site_id' => 1, 'host' => 'a.de', 'status' => 'done'], ['site_id' => 1, 'host' => 'www.a.de', 'status' => 'pending'], ['site_id' => 1, 'host' => 'a.de', 'status' => 'done'], ['site_id' => 2, 'host' => 'b.de', 'status' => 'failed']]);
    expect(WaybackSite::pageCounts())->toBe([1 => ['done' => 2, 'pending' => 1], 2 => ['failed' => 1]])
        ->and(WaybackSite::pageHosts())->toEqualCanonicalizing(['a.de', 'www.a.de', 'b.de'])
        ->and(WaybackSite::pageHosts([2]))->toBe(['b.de'])->and(WaybackSite::pageHosts([]))->toBe([]);
    DB::enableQueryLog();
    WaybackSite::pageCounts();
    expect(DB::getQueryLog())->toBe([]);
});

it('finds websites whose start page is still open', function () {
    Schema::create('wayback_pages', fn ($t) => [$t->id(), $t->integer('site_id'), $t->string('host'), $t->string('path'), $t->string('status'), $t->string('url_hash')]);
    foreach ([[1, 'a.de', '/', 'done'], [1, 'a.de', '/x', 'pending'], [2, 'www.b.de', '/index.html', 'pending'], [3, 'c.de', '/', 'pending'], [3, 'c.de', '/index.php', 'pending']] as [$site, $host, $path, $status]) {
        DB::table('wayback_pages')->insert(['site_id' => $site, 'host' => $host, 'path' => $path, 'status' => $status, 'url_hash' => WaybackUrl::hash($host, $path)]);
    }
    expect(WaybackSite::withPendingRoot())->toEqualCanonicalizing([2, 3]);
});

it('schedules every command only once', function () {
    $commands = collect(app(Schedule::class)->events())->pluck('command')->filter();
    expect($commands->duplicates()->all())->toBe([])
        ->and($commands->filter(fn ($c) => str_contains($c, 'tracker:offline-report')))->toHaveCount(1);
});
