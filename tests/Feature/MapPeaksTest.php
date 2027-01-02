<?php

use App\Http\Controllers\Frontend\FileController;
use App\Models\File;
use App\Services\Tracker\MapPeaks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('settings', fn ($t) => [$t->id(), $t->string('group')->nullable(), $t->string('key'), $t->text('value')->nullable(), $t->string('type'), $t->timestamps()]);
    Schema::create('tracker_servers', fn ($t) => [$t->id(), $t->string('status')->default('active'), $t->timestamp('last_seen_at')->nullable(),
        $t->string('hostname_clean')->nullable(), $t->string('country_code')->nullable(), $t->integer('current_players')->default(0), $t->integer('max_players')->default(0)]);
    Schema::create('tracker_player_sessions', fn ($t) => [$t->id(), $t->integer('server_id'), $t->string('map_name')->nullable(), $t->timestamp('started_at'), $t->timestamp('ended_at')->nullable()]);
    (require database_path('migrations/2027_01_02_130000_create_tracker_map_peaks_table.php'))->up();
    DB::table('tracker_servers')->insert([['id' => 1], ['id' => 2]]);
});

function play(string $from, ?string $to, int $server = 1, ?string $map = 'oasis'): int
{
    return DB::table('tracker_player_sessions')->insertGetId(['server_id' => $server, 'map_name' => $map,
        'started_at' => "2026-12-01 {$from}", 'ended_at' => $to ? "2026-12-01 {$to}" : null]);
}

/** Die frühere Abfrage der Dateiseite, wörtlich bis auf NOW(). */
function oldPeak(string $map): int
{
    return (int) DB::selectOne('SELECT COALESCE(MAX(c), 0) AS peak FROM (
        SELECT SUM(d) OVER (PARTITION BY server_id ORDER BY ts, d DESC, sid ROWS UNBOUNDED PRECEDING) AS c
        FROM (SELECT server_id, started_at AS ts, 1 AS d, id AS sid FROM tracker_player_sessions WHERE map_name = ?
              UNION ALL
              SELECT server_id, COALESCE(ended_at, ?) AS ts, -1 AS d, id AS sid FROM tracker_player_sessions WHERE map_name = ?) ev
        ) sweep', [$map, now()->toDateTimeString(), $map])->peak;
}

it('counts the most players at the same time on one server', function () {
    play('10:00:00', '11:00:00');
    play('10:30:00', '11:30:00');
    play('11:00:00', null);          // kommt in der Sekunde, in der der erste geht: zählt noch zusammen
    play('10:30:00', '11:30:00', 2); // anderer Server zählt für sich
    play('10:30:00', '11:30:00', 1, 'goldrush');
    play('10:30:00', '11:30:00', 1, null);

    expect(MapPeaks::peak('oasis'))->toBeNull(); // noch nie gerechnet
    MapPeaks::rebuild();
    expect(MapPeaks::peak('oasis'))->toBe(3)->toBe(oldPeak('oasis'))
        ->and(MapPeaks::peak('goldrush'))->toBe(1)->and(MapPeaks::peak('fehlt'))->toBe(0);
});

it('stays equal to the old query while sessions come and go', function () {
    mt_srand(11);
    MapPeaks::rebuild();
    for ($minute = 0; $minute < 240; $minute++) {
        $at = sprintf('2026-12-01 %02d:%02d:00', 10 + intdiv($minute, 60), $minute % 60);
        foreach (DB::table('tracker_player_sessions')->whereNull('ended_at')->pluck('id') as $id) {
            mt_rand(0, 9) || DB::table('tracker_player_sessions')->where('id', $id)->update(['ended_at' => $at]);
        }
        foreach ([1, 2] as $server) {
            for ($i = mt_rand(0, 2); $i > 0; $i--) {
                play(substr($at, 11), null, $server, mt_rand(0, 3) ? 'oasis' : 'goldrush');
            }
        }
        if ($minute % 5 === 0) {
            MapPeaks::update();
            foreach (['oasis', 'goldrush'] as $map) {
                expect(MapPeaks::peak($map))->toBe(oldPeak($map));
            }
        }
    }
    expect(MapPeaks::peak('oasis'))->toBeGreaterThan(5);
});

it('corrects deleted sessions with the full run', function () {
    play('10:00:00', null);
    $bot = play('10:00:00', null);
    MapPeaks::rebuild();
    DB::table('tracker_player_sessions')->delete($bot);
    MapPeaks::update();
    expect(MapPeaks::peak('oasis'))->toBe(2);
    MapPeaks::rebuild();
    expect(MapPeaks::peak('oasis'))->toBe(1);
});

it('starts over when the table is created again', function () {
    play('10:00:00', null);
    MapPeaks::rebuild();
    $migration = require database_path('migrations/2027_01_02_130000_create_tracker_map_peaks_table.php');
    $migration->down();
    $migration->up();
    expect(MapPeaks::peak('oasis'))->toBeNull(); // nicht 0: die Tabelle ist leer
    $this->artisan('tracker:map-peaks')->expectsOutputToContain('neu gerechnet')->assertSuccessful();
    expect(MapPeaks::peak('oasis'))->toBe(1);
});

it('starts with a full run and never runs twice at once', function () {
    play('10:00:00', null);
    $lock = Cache::lock('tracker:map-peaks', 60);
    $lock->get();
    $this->artisan('tracker:map-peaks')->expectsOutputToContain('Es läuft schon')->assertSuccessful();
    $lock->release();
    $this->artisan('tracker:map-peaks')->expectsOutputToContain('2 Server neu gerechnet')->assertSuccessful();
    $this->artisan('tracker:map-peaks')->expectsOutputToContain('1 Server fortgeschrieben')->assertSuccessful();
});

it('is kept up to date by the scheduler', function () {
    $commands = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->pluck('command')->filter(fn ($c) => str_contains((string) $c, 'tracker:map-peaks'));
    expect($commands)->toHaveCount(2);
});

it('shows the stored value on the file page without reading the sessions', function () {
    Schema::create('tracker_server_map_stats', fn ($t) => [$t->id(), $t->integer('server_id'), $t->string('map_name'), $t->integer('times_played'), $t->timestamp('last_played_at')->nullable()]);
    DB::table('tracker_server_map_stats')->insert(['server_id' => 1, 'map_name' => 'oasis', 'times_played' => 4]);
    play('10:00:00', null);
    $stats = fn (?string $map) => (new ReflectionMethod(FileController::class, 'getMapLiveStats'))->invoke(app(FileController::class), new File(['map_name' => $map]));

    expect($stats('oasis')['peak_players'])->toBe('–');
    MapPeaks::rebuild();
    DB::enableQueryLog();
    expect($stats('oasis')['peak_players'])->toBe(1)->and($stats('fehlt'))->toBeNull()->and($stats(null))->toBeNull()
        ->and(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('tracker_player_sessions');
});
