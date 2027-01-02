<?php

use App\Http\Controllers\Frontend\StatisticsController;
use App\Models\File;
use App\Models\Tag;
use App\Support\FileFamily;
use App\Support\FileSearch;
use App\Support\TopLists;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    createFileTables();
    createFileRelationTables();
    Schema::table('files', fn ($t) => $t->integer('view_count')->default(0));
    Schema::create('settings', fn ($t) => [$t->id(), $t->string('group')->nullable(), $t->string('key'), $t->text('value')->nullable(), $t->string('type')->nullable(), $t->timestamps()]);
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->boolean('is_active')->default(true), $t->timestamps(), $t->softDeletes()]);
    DB::table('categories')->insert(['id' => 2, 'slug' => 'maps', 'name' => 'Maps']);
    DB::table('users')->insert([['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b'], ['id' => 3, 'name' => 'c']]);
    foreach (range(1, 6) as $id) {
        DB::table('files')->insert(['id' => $id, 'title' => "Datei {$id}", 'slug' => "datei-{$id}", 'category_id' => 2, 'user_id' => $id < 4 ? 1 : 2, 'game' => 'ET',
            'download_count' => $id * 10, 'view_count' => $id, 'average_rating' => $id, 'rating_count' => 3, 'created_at' => now()->subDays($id), 'published_at' => now()->subDays($id)]);
        DB::table('file_screenshots')->insert([['file_id' => $id, 'path' => "{$id}-a.jpg", 'is_primary' => false], ['file_id' => $id, 'path' => "{$id}-b.jpg", 'is_primary' => true]]);
    }
});

it('pages through a list in the same order as before', function () {
    foreach ([null, 'oldest', 'downloads', 'rating', 'name_desc'] as $sort) {
        $list = fn () => FileSearch::families(File::approved(), $sort)->with(['screenshots']);
        foreach ([1, 2] as $number) {
            request()->merge(['page' => $number]);
            $page = FileSearch::page($list(), 4);
            expect($page->pluck('id')->all())->toBe($list()->paginate(4)->pluck('id')->all())
                ->and($page->total())->toBe(6)
                ->and($page->first()->relationLoaded('screenshots'))->toBeTrue()
                ->and($page->first()->title)->toStartWith('Datei');
        }
    }
});

it('finds the next visible version without reading every version', function () {
    FileFamily::join(3, [1, 2]);
    expect(File::familyHeads()->orderBy('id')->pluck('id')->all())->toBe([3, 4, 5, 6]);
    DB::table('files')->where('id', 3)->update(['status' => 'rejected']);
    expect(File::familyHeads()->orderBy('id')->pluck('id')->all())->toBe([2, 4, 5, 6]);
    DB::table('files')->where('family_id', 3)->update(['status' => 'rejected']);
    expect(File::familyHeads()->orderBy('id')->pluck('id')->all())->toBe([4, 5, 6]);
});

it('drops blocked files and deleted members from cached lists at once', function () {
    $top = fn () => TopLists::files('test', fn () => File::approved()->orderByDesc('download_count')->limit(3), ['screenshots'])->pluck('id')->all();
    $uploaders = fn () => TopLists::uploaders()->map(fn ($u) => [$u->id, $u->approved_uploads_count])->all();
    expect($top())->toBe([6, 5, 4])->and($uploaders())->toBe([[1, 3], [2, 3]]);

    DB::table('files')->where('id', 5)->update(['status' => 'rejected']);
    DB::table('users')->where('id', 2)->update(['deleted_at' => now()]);
    expect($top())->toBe([6, 4])->and($uploaders())->toBe([[1, 3]]);
    DB::table('users')->where('id', 1)->update(['is_active' => false]);
    expect($uploaders())->toBe([]); // gesperrt

    Cache::flush();
    expect($top())->toBe([6, 4, 3]);
});

it('counts only public files for the popular tags', function () {
    DB::table('tags')->insert([['id' => 1, 'name' => 'x', 'slug' => 'x'], ['id' => 2, 'name' => 'y', 'slug' => 'y'], ['id' => 3, 'name' => 'leer', 'slug' => 'leer']]);
    File::find(1)->tags()->attach([1, 2]);
    File::find(2)->tags()->attach(2);
    File::find(3)->tags()->attach(1);
    File::find(4)->tags()->attach(3);
    DB::table('files')->whereIn('id', [3, 4])->update(['status' => 'pending']);
    expect(Tag::popular()->map(fn ($t) => [$t->name, $t->files_count])->all())->toBe([['y', 2], ['x', 1]]);
});

it('takes the cover from the loaded pictures without a query per file', function () {
    config(['filesystems.disks.s3' => ['driver' => 'local', 'root' => sys_get_temp_dir(), 'url' => 'http://x']]);
    $files = File::with('screenshots')->get();
    DB::flushQueryLog();
    DB::enableQueryLog();
    expect($files->map(fn ($f) => basename($f->thumbnail_url))->all())->toBe(array_map(fn ($id) => "{$id}-b.jpg", range(1, 6)))
        ->and(DB::getQueryLog())->toBe([])
        ->and(basename(File::find(1)->thumbnail_url))->toBe('1-b.jpg');
});

it('calculates the statistics page once for all visitors', function () {
    DB::table('files')->where('id', 6)->update(['status' => 'pending']);
    DB::table('downloads')->insert([['file_id' => 1, 'created_at' => now()], ['file_id' => 1, 'created_at' => now()->subDays(60)]]);
    $data = fn () => app(StatisticsController::class)->index()->getData();
    $first = $data();
    expect($first['totalFiles'])->toBe(5)->and($first['totalMaps'])->toBe(5)->and($first['totalUsers'])->toBe(3)
        ->and($first['chartData'][29])->toBe(1)->and(array_sum($first['chartData']))->toBe(1)
        ->and(array_sum($first['uploadChartData']))->toBe(5)->and($first['recentUploads'])->toBe(5)
        ->and($first['gamesDistribution'][0]->total)->toBe(5)
        ->and($first['topDownloaded']->pluck('id')->all())->toBe([5, 4, 3, 2, 1])
        ->and($first['topRated']->pluck('id')->all())->toBe([5, 4, 3, 2, 1]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $data();
    expect(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('downloads"')->not->toContain('group by');
});

it('fills the hall of fame with ten files and puts many good ratings first', function () {
    DB::table('files')->update(['rating_count' => 1, 'average_rating' => 5]);
    DB::table('files')->where('id', 2)->update(['rating_count' => 10, 'average_rating' => 4.8]);
    DB::table('files')->where('id', 3)->update(['rating_count' => 0, 'average_rating' => 0]);
    DB::table('files')->where('id', 4)->update(['average_rating' => 1]);
    Cache::flush();
    expect(TopLists::rated()->pluck('id')->all())->toBe([2, 6, 5, 1, 4]);
    $html = view('components.hall-of-fame')->render();
    expect($html)->toContain('★ 4.8')->toContain('(10)')->and(substr_count($html, '★'))->toBe(5)->and(substr_count($html, '↓'))->toBe(TopLists::downloaded()->count());
});
