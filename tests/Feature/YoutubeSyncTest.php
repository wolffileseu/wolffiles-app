<?php

use App\Support\FileFamily;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    createFileTables();
    config(['services.youtube' => ['key' => 'geheimer-schluessel', 'channel' => 'UCmX3e0Jd2afnQIg4i-zDKpQ']]);
    Http::preventStrayRequests();
    DB::table('categories')->insert([['id' => 1, 'slug' => 'maps'], ['id' => 2, 'slug' => 'mods']]);
    foreach ([
        1 => ['Falkenstein', '1.0.9', 'falkenstein', 1],
        2 => ['Falkenstein', '1.0.11', 'falkenstein', 1],
        3 => ['Oasis', null, 'oasis', 1],
        4 => ['Beach', null, 'mp_beach', 1],
        5 => ['Beach', null, 'beach2', 1],
        6 => ['ETPub', null, null, 2],
    ] as $id => [$title, $version, $map, $category]) {
        DB::table('files')->insert(['id' => $id, 'title' => $title, 'slug' => "datei-{$id}", 'version' => $version, 'map_name' => $map, 'category_id' => $category]);
    }
    FileFamily::join(2, [1]);
});

$video = fn (string $id, string $title, string $description = '', string $privacy = 'public') => [
    'snippet' => ['title' => $title, 'description' => $description], 'contentDetails' => ['videoId' => str_pad($id, 11, '_')], 'status' => ['privacyStatus' => $privacy]];
$ids = fn () => DB::table('files')->whereNotNull('youtube_id')->orderBy('id')->pluck('youtube_id', 'id')->map(fn ($v) => rtrim($v, '_'))->all();

it('does nothing without a key', function () {
    config(['services.youtube.key' => null]);
    Http::fake();
    expect(Artisan::call('youtube:sync'))->toBe(0);
    Http::assertNothingSent();
});

it('matches by link first, then by the exact name, and only when it is clear', function () use ($video, $ids) {
    Http::fake(['*' => Http::response(['items' => [
        $video('a', 'Irgendwas', 'Download: https://wolffiles.eu/files/datei-6.'),
        $video('b', 'FALKENSTEIN v1.0.9 – Wolfenstein: Enemy Territory'),
        $video('c', 'Beach – Return to Castle Wolfenstein'), // zwei Dateien
        $video('d', 'mp beach – Return to Castle Wolfenstein', 'https://wolffiles.eu/files/gibts-nicht'),
        $video('e', 'Oasis', '', 'private'),
        $video('f', 'Falkenstein'), // hat dann schon eins
        $video('g', 'Zwei', 'wolffiles.eu/files/datei-3 wolffiles.eu/files/datei-4'),
        $video('h', 'ETPub'),
    ]])]);

    expect(Artisan::call('youtube:sync'))->toBe(0)->and($ids())->toBe([2 => 'b', 4 => 'd', 6 => 'a'])
        ->and($out = Artisan::output())->toContain('Ohne Treffer: Beach')->toContain('Ohne Treffer: Zwei')->toContain('eingetragen: 3')->toContain('7 öffentliche Videos')
        ->not->toContain('geheimer-schluessel');
});

it('never overwrites a video and uses each only once', function () use ($video, $ids) {
    DB::table('files')->where('id', 3)->update(['youtube_id' => 'vonhand____']);
    DB::table('files')->where('id', 6)->update(['youtube_id' => 'b__________']);
    Http::fake(['*' => Http::response(['items' => [$video('a', 'Oasis'), $video('b', 'Falkenstein')]])]);
    Artisan::call('youtube:sync');

    expect($ids())->toBe([3 => 'vonhand', 6 => 'b']);
});

it('changes nothing in a trial run', function () use ($video, $ids) {
    Http::fake(['*' => Http::response(['items' => [$video('a', 'Oasis')]])]);
    Artisan::call('youtube:sync', ['--dry-run' => true]);

    expect(Artisan::output())->toContain('Datei 3 <- Oasis')->and($ids())->toBe([]);
});

it('reads all pages once a day, otherwise the first', function () use ($video, $ids) {
    Http::fake(fn (Request $r) => Http::response(str_contains($r->url(), 'pageToken=zwei')
        ? ['items' => [$video('b', 'Oasis')]] : ['items' => [$video('a', 'Nichts')], 'nextPageToken' => 'zwei']));

    Artisan::call('youtube:sync');
    expect($ids())->toBe([3 => 'b']);
    Http::assertSentCount(2);
    Artisan::call('youtube:sync');
    Http::assertSentCount(3);
    Artisan::call('youtube:sync', ['--all' => true]);
    Http::assertSentCount(5);

    Http::assertSent(fn (Request $r) => $r->hasHeader('X-goog-api-key', 'geheimer-schluessel') && ! str_contains($r->url(), 'geheim')
        && str_contains($r->url(), 'playlistId=UUmX3e0Jd2afnQIg4i-zDKpQ') && str_contains($r->url(), 'maxResults=50'));
});

it('reports errors without the key and tries the full pass again', function () use ($ids) {
    Http::fake(['*' => Http::sequence()
        ->push(['error' => ['message' => 'geheimer-schluessel', 'errors' => [['reason' => 'quotaExceeded']]]], 403)
        ->pushFailedConnection('geheimer-schluessel')
        ->push(['items' => [], 'nextPageToken' => 'zwei'])->push(['items' => []])]);

    expect(Artisan::call('youtube:sync'))->toBe(1)->and(Artisan::output())->toContain('403 (quotaExceeded)')->not->toContain('geheim')
        ->and(Artisan::call('youtube:sync'))->toBe(1)->and(Artisan::output())->toContain('nicht erreichbar')->not->toContain('geheim')
        ->and(Artisan::call('youtube:sync'))->toBe(0);
    Http::assertSentCount(4);
});

it('runs every ten minutes, but only with a key', function () {
    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'youtube:sync'));

    expect($event->expression)->toBe('*/10 * * * *')->and($event->filtersPass(app()))->toBeTrue();
    config(['services.youtube.key' => null]);
    expect($event->filtersPass(app()))->toBeFalse();
});

it('takes the map when its bot files are linked too', function () use ($video, $ids) {
    Http::fake(['*' => Http::response(['items' => [
        $video('a', 'Oasis', 'Map: https://wolffiles.eu/files/datei-4 Bots: https://wolffiles.eu/files/datei-6'),
    ]])]);
    Artisan::call('youtube:sync');

    expect($ids())->toBe([4 => 'a']);
});

it('notes when a video was published and forgets it with the video', function () use ($video) {
    $item = $video('a', 'Oasis');
    $item['contentDetails']['videoPublishedAt'] = '2026-02-01T12:30:00Z';
    Http::fake(['*' => Http::response(['items' => [$item]])]);
    Artisan::call('youtube:sync');

    $file = App\Models\File::find(3);
    expect($file->youtube_published_at?->toIso8601String())->toBe('2026-02-01T12:30:00+00:00');
    $file->update(['youtube_id' => 'bbbbbbbbbbb']);
    expect($file->fresh()->youtube_published_at)->toBeNull();
});
