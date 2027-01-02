<?php

use App\Http\Controllers\Api\FileApiController;
use App\Http\Controllers\Frontend\CategoryController;
use App\Models\Category;
use App\Models\File;
use App\Support\FileFamily;
use App\Support\FileSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File as Disk;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    createFileTables();
    DB::table('categories')->insert([['id' => 1, 'slug' => 'et', 'name' => 'ET', 'parent_id' => null], ['id' => 2, 'slug' => 'maps', 'name' => 'Maps', 'parent_id' => 1]]);
    foreach ([
        1 => ['Falkenstein 1.0.9', '2020-01', 90, 'objective', 1],
        2 => ['Falkenstein 1.0.10', '2020-05', 20, 'objective', 1],
        3 => ['Falkenstein 1.0.11', null, 5, 'objective', 1],
        4 => ['Oasis', null, 50, 'ctf', null],
        5 => ['Radar', null, 40, 'objective', null],
    ] as $id => [$title, $released, $downloads, $type]) {
        DB::table('files')->insert(['id' => $id, 'title' => $title, 'slug' => Illuminate\Support\Str::slug($title, '-'), 'released' => $released, 'released_approx' => $id === 2,
            'download_count' => $downloads, 'map_type' => $type, 'category_id' => 2, 'file_size' => 1048576 * $id, 'created_at' => "2026-01-0{$id} 10:00:00"]);
    }
    FileFamily::join(3, [1, 2]);
});

$list = fn (array $in = [], string $q = '') => FileSearch::families(
    FileSearch::filters(FileSearch::text(File::approved(), $q), new Request($in)), $in['sort'] ?? null, $q)->pluck('files.id')->all();
$families = fn () => DB::table('files')->orderBy('id')->pluck('family_id', 'id')->map(fn ($f) => $f === null ? null : (int) $f)->all();
$write = function (mixed $data): string {
    $file = tempnam(sys_get_temp_dir(), 'wf-family-');
    file_put_contents($file, json_encode($data));

    return $file;
};

it('shows one card per family, always the newest version', function () use ($list) {
    expect($list())->toBe([5, 4, 3])
        ->and($list(['sort' => 'downloads']))->toBe([4, 5, 3])
        ->and(File::familyHeads()->orderBy('id')->pluck('id')->all())->toBe([3, 4, 5]);
});

it('leads from any version to the newest card', function () use ($list) {
    DB::table('files')->where('id', 1)->update(['youtube_id' => 'y9u_5GxQ0J0']);
    DB::table('files')->insert(['id' => 6, 'title' => 'Other', 'description' => 'like falkenstein 1.0.9', 'download_count' => 999]);

    expect($list([], 'falkenstein 1.0.9'))->toBe([3, 6]) // genauer Treffer der alten Version zählt für die Karte
        ->and($list(['year' => '2020']))->toBe([3])
        ->and($list(['video' => '1']))->toBe([3]);
});

it('counts families once', function () {
    expect(FileSearch::typeCounts())->toBe(['objective' => 2, 'ctf' => 1])
        ->and(FileSearch::families(File::approved())->paginate(2)->total())->toBe(3);
});

it('lets the next version step up when the newest is not visible', function () use ($list) {
    $seen = fn () => [$list([], 'falkenstein'), File::find(1)->familyVersions()->pluck('id')->all()];

    DB::table('files')->where('id', 3)->update(['status' => 'pending']);
    expect($seen())->toBe([[2], [2, 1]]);
    DB::table('files')->where('id', 3)->update(['status' => 'approved', 'deleted_at' => now()]);
    expect($seen())->toBe([[2], [2, 1]]);
    DB::table('files')->where('id', 2)->update(['status' => 'rejected']);
    expect($seen())->toBe([[1], []]);
    DB::table('files')->where('id', 3)->delete(); // an den Model-Ereignissen vorbei
    expect($seen())->toBe([[1], []]);
});

it('keeps the head right when files join, leave or are deleted', function () use ($families) {
    expect(FileFamily::join(4, [5]))->toBe(2)
        ->and(FileFamily::join(4, [1]))->toBe(5) // verbindet beide Familien
        ->and($families())->toBe([1 => 4, 4, 4, 4, 4]);

    FileFamily::leave(4);
    expect($families())->toBe([1 => 2, 2, 2, null, 2]); // späteste Erscheinung zuerst
    FileFamily::leave(1);
    FileFamily::leave(5);
    expect($families())->toBe([1 => null, 2, 2, null, null]);

    expect(FileFamily::join(4, []))->toBe(0)
        ->and(FileFamily::join(99, [3]))->toBe(0);
});

it('finds a new head when several versions are deleted at once', function () use ($families) {
    FileFamily::join(3, [4]);
    foreach (['comments', 'ratings', 'favorites', 'downloads', 'file_versions'] as $table) {
        Schema::create($table, fn ($t) => [$t->id(), $t->integer('file_id')->nullable(), $t->integer('commentable_id')->nullable(), $t->string('commentable_type')->nullable(), $t->integer('parent_id')->nullable(), $t->timestamps(), $t->softDeletes()]);
    }
    config(['services.mistral.key' => 'x']);
    Http::fake();
    File::whereIn('id', [2, 3])->orderByDesc('id')->get()->each->delete(); // wie die Sammelaktion im Admin: alle vorher geladen

    expect($families())->toBe([1 => 1, 4 => 1, 5 => null]);
});

it('groups files from a list, with trial run and backup', function () use ($families, $write) {
    $backup = sys_get_temp_dir().'/wf-family-backup-'.uniqid().'.json';
    $list = $write([[5, 4], [4, 2], [1, 99], [1], ['a', 2], [5, 5], 'x']);
    $before = $families();

    expect(Artisan::call('files:group', ['list' => $list, '--dry-run' => true]))->toBe(0)->and($families())->toBe($before)
        ->and(Artisan::output())->toContain('1 Gruppen, 2 Dateien')->toContain('übersprungen: 6')->toContain('unbekannte Datei 99')
        ->and(Artisan::call('files:group', ['list' => $list]))->toBe(1)
        ->and(Artisan::call('files:group', ['list' => $list, '--backup' => $backup]))->toBe(0)
        ->and($families())->toBe([1 => 3, 3, 3, 5, 5])
        ->and(json_decode(file_get_contents($backup), true))->toBe([['id' => 4, 'family_id' => null], ['id' => 5, 'family_id' => null]])
        ->and(Artisan::call('files:group', ['list' => $list, '--backup' => $backup]))->toBe(1); // Sicherung nie überschreiben
    Disk::delete([$backup, $list]);
});

it('never joins two families from a list and keeps the chosen head', function () use ($families, $write) {
    FileFamily::join(5, [4]);
    DB::table('files')->insert(['id' => 6, 'title' => 'Falkenstein 1.0.12']);
    $run = function (array $groups) use ($write) {
        $backup = sys_get_temp_dir().'/wf-family-backup-'.uniqid().'.json';
        Artisan::call('files:group', ['list' => $list = $write($groups), '--backup' => $backup]);
        Disk::delete([$backup, $list]);
    };

    $run([[3, 4], [1, 2]]);
    expect($families())->toBe([1 => 3, 3, 3, 5, 5, null]);
    $run([[6, 3]]); // neue Datei darf neue Spitze werden
    expect($families())->toBe([1 => 6, 6, 6, 5, 5, 6]);
});

it('shows all versions with their own download', function () {
    $render = fn (int $id) => view('frontend.files.partials._newer_version', $data = ['file' => $file = File::find($id), 'versions' => $file->familyVersions()])->render()
        .view('frontend.files.partials._versions', $data)->render();
    app()->setLocale('de');

    $old = $render(1);
    expect($old)->toContain('neuere Version', 'Erschienen: 01.2020', 'Erschienen: ca. 05.2020', 'Hochgeladen: 03.01.2026', '3.00 MB', '90 Downloads', '5 Downloads')
        ->and(substr_count($old, '/download"'))->toBe(3)
        ->and(strpos($old, route('files.download', File::find(3))))->toBeLessThan(strpos($old, route('files.download', File::find(2))))
        ->and(substr_count($old, 'Diese Seite'))->toBe(1)
        ->and($render(3))->not->toContain('neuere Version')
        ->and(trim($render(4)))->toBe('');
});

it('marks the card and names the versions in every language', function () {
    $card = fn (int $id) => view('components.file-card', ['file' => File::find($id)])->render();
    foreach (['cs' => '3 verze', 'de' => '3 Versionen', 'en' => '3 versions', 'fi' => '3 versiota', 'fr' => '3 versions', 'nl' => '3 versies', 'pl' => '3 wersje', 'tr' => '3 sürüm'] as $locale => $text) {
        app()->setLocale($locale);
        expect($card(3))->toContain($text)->and($card(4))->not->toContain('bottom-2')
            ->and(view('frontend.files.partials._versions', ['file' => $file = File::find(1), 'versions' => $file->familyVersions()])->render())
            ->not->toContain('messages.')->not->toContain('TODO')->not->toContain(':count')->not->toContain(':date');
    }
});

it('shows one card on the category page', function () {
    $data = app(CategoryController::class)->show(new Request, Category::find(1))->getData();

    expect($data['files']->pluck('id')->all())->toBe([5, 4, 3])->and($data['files']->total())->toBe(3)
        ->and($data['category']->children->first()->approved_files_count)->toBe(3)
        ->and($data['files']->last()->relationLoaded('familyMembers'))->toBeTrue();
});

it('lists the versions in the API', function () {
    $ask = fn (string $slug) => app(FileApiController::class)->show($slug)->getData(true);

    expect($ask('1'))->toMatchArray(['id' => 1, 'family_id' => 3])
        ->and(array_column($ask('1')['versions'], 'is_newest', 'id'))->toBe([3 => true, 2 => false, 1 => false])
        ->and($ask('4'))->toMatchArray(['family_id' => null, 'versions' => []]);
});

it('counts a category like its list, even when versions sit in different categories', function () {
    DB::table('categories')->insert([['id' => 3, 'slug' => 'fun-maps', 'name' => 'Fun Maps', 'parent_id' => 1], ['id' => 4, 'slug' => 'leer', 'name' => 'Leer', 'parent_id' => 1]]);
    Schema::table('categories', fn ($t) => $t->boolean('is_visible')->default(true));
    DB::table('files')->where('id', 1)->update(['category_id' => 3]); // alte Version in einer anderen Kategorie als die Spitze

    $page = app(CategoryController::class);
    $listed = fn (int $id) => $page->show(new Request, Category::find($id))->getData()['files']->total();
    $root = $page->index()->getData()['categories']->first();

    expect($root->children->pluck('approved_files_count', 'id')->all())->toBe([2 => $listed(2), 3 => $listed(3), 4 => 0])
        ->and($listed(3))->toBe(1)
        ->and($root->approved_files_count)->toBe($listed(1))->toBe(3)
        ->and($page->show(new Request, Category::find(1))->getData()['category']->children->pluck('approved_files_count', 'id')->all())->toBe([2 => 3, 3 => 1, 4 => 0]);
});

it('loads the versions of all favourites at once', function () {
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->timestamps(), $t->softDeletes()]);
    Schema::create('favorites', fn ($t) => [$t->id(), $t->integer('user_id'), $t->integer('file_id'), $t->timestamps()]);
    DB::table('users')->insert(['id' => 1]);
    DB::table('favorites')->insert([['user_id' => 1, 'file_id' => 1], ['user_id' => 1, 'file_id' => 4]]);
    auth()->setUser(App\Models\User::find(1));

    $favorites = app(App\Http\Controllers\Frontend\ProfileController::class)->favorites()->getData()['favorites'];
    expect($favorites)->toHaveCount(2)->and($favorites->every(fn ($f) => $f->file->relationLoaded('familyMembers')))->toBeTrue();
});
