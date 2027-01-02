<?php

use App\Filament\Pages\VersionReview;
use App\Filament\Resources\FileResource\Pages\EditFile;
use App\Filament\Resources\FileResource\Pages\ListFiles;
use App\Models\File;
use App\Models\FileVersionSuggestion;
use App\Support\FileFamily;
use App\Support\VersionSuggestions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    createFileTables();
    Schema::table('categories', fn ($t) => $t->boolean('is_visible')->default(true));
    DB::table('categories')->insert([['id' => 1, 'slug' => 'et', 'name' => 'ET', 'parent_id' => null], ['id' => 2, 'slug' => 'maps', 'name' => 'Maps', 'parent_id' => 1],
        ['id' => 3, 'slug' => 'rtcw-maps-mp', 'name' => 'RtCW', 'parent_id' => null], ['id' => 4, 'slug' => 'mods', 'name' => 'Mods', 'parent_id' => 1]]);
    foreach ([
        1 => ['Falkenstein 1.0.9', 2, 'ET'], 2 => ['Falkenstein 1.0.10', 2, 'ET'], 3 => ['falkenstein_b2', 2, null], 4 => ['Falkenstein', 3, 'RtCW'],
        5 => ['Oasis', 2, 'ET'], 6 => ['Oasis Final', 2, 'ET-Domination'], 7 => ['Some Mod 1.0', 4, 'ET'], 8 => ['Some Mod 1.1', 4, 'ET'],
        9 => ['Radar b1', 2, 'ET'], 10 => ['Radar b2', 2, 'ET'], 11 => ['Radar 2', 2, 'ET'],
    ] as $id => [$title, $category, $game]) {
        DB::table('files')->insert(['id' => $id, 'title' => $title, 'slug' => "f{$id}", 'category_id' => $category, 'game' => $game, 'file_name' => "f{$id}.pk3", 'created_at' => '2026-01-01 10:00:00']);
    }
});

$new = function (array $row): File {
    DB::table('files')->insert($row + ['id' => 50, 'slug' => 'neu', 'category_id' => 2, 'game' => 'ET', 'status' => 'pending', 'file_name' => 'neu.pk3', 'created_at' => now()]);

    return File::find($row['id'] ?? 50);
};
$families = fn () => DB::table('files')->whereNotNull('family_id')->pluck('family_id', 'id')->map(fn ($f) => (int) $f)->all();
$login = function () {
    $user = new class extends App\Models\User
    {
        public function hasRole($roles, ?string $guard = null): bool
        {
            return $roles === 'admin';
        }
    };
    $user->id = 1;
    auth()->setUser($user);
    Gate::before(fn () => true);
    Filament::setCurrentPanel('admin');
};

it('finds existing files that could belong together', function () {
    expect(VersionSuggestions::groups())->toBe([[[9], [10]], [[1], [2], [3]]]);

    FileFamily::join(2, [1]);
    expect(VersionSuggestions::groups())->toBe([[[9], [10]], [[1, 2], [3]]]);
    FileFamily::join(2, [3]);
    DB::table('files')->where('id', 9)->update(['status' => 'rejected']);
    expect(VersionSuggestions::groups())->toBe([]);
});

it('never shows a dismissed pair again', function () {
    VersionSuggestions::dismiss([1, 3], 1);
    expect(VersionSuggestions::groups())->toBe([[[9], [10]], [[1], [2]]]);

    FileFamily::join(2, [1]); // 3 passt weiter zu 2, gehört aber nicht zu 1
    expect(VersionSuggestions::groups())->toBe([[[9], [10]]]);

    VersionSuggestions::dismiss([10, 9]);
    VersionSuggestions::dismiss([10, 9]); // zweimal geht auch
    expect(VersionSuggestions::groups())->toBe([])->and(DB::table('file_version_suggestions')->count())->toBe(2);
});

it('suggests a new file as a version but never joins it', function () use ($new, $families) {
    FileFamily::join(2, [1]);
    $before = $families();
    $file = $new(['title' => 'Falkenstein 1.0.11']);
    DB::table('files')->where('id', 3)->delete();
    VersionSuggestions::suggest($file);
    VersionSuggestions::suggest($file);

    expect(FileVersionSuggestion::get(['file_id', 'other_id', 'by_uploader'])->toArray())->toBe([['file_id' => 50, 'other_id' => 2, 'by_uploader' => false]])
        ->and($families())->toBe($before)
        ->and($file->versionSuggestion()->other->id)->toBe(2);

    FileFamily::join(50, [2]);
    expect(File::find(50)->versionSuggestion())->toBeNull()->and(FileVersionSuggestion::count())->toBe(0);
});

it('suggests nothing for another category, another game or a dismissed map', function () use ($new) {
    $find = fn (string $title, int $category, ?string $game) => VersionSuggestions::find($title, null, $category, $game)?->id;

    expect($find('Some Mod 1.2', 4, 'ET'))->toBeNull()
        ->and($find('Falkenstein 3.0', 3, 'RtCW'))->toBe(4)
        ->and($find('Falkenstein 3.0', 3, 'ET'))->toBeNull()
        ->and($find('Oasis b9', 2, 'ET-Domination'))->toBe(6)
        ->and($find('Radar 3', 2, 'ET'))->toBeNull()
        ->and($find('', 2, null))->toBeNull();

    $file = $new(['title' => 'Radar b3']);
    VersionSuggestions::dismiss([50, 10]);
    VersionSuggestions::dismiss([50, 9]);
    VersionSuggestions::suggest($file);
    expect($file->versionSuggestion())->toBeNull();
});

it('takes the hint of the uploader only for the offered file', function () use ($new) {
    $file = $new(['title' => 'Radar b3']);
    VersionSuggestions::fromUploader($file, 5);
    expect(FileVersionSuggestion::count())->toBe(0);

    VersionSuggestions::suggest($file);
    VersionSuggestions::fromUploader($file, 10);
    expect(FileVersionSuggestion::get(['other_id', 'by_uploader'])->toArray())->toBe([['other_id' => 10, 'by_uploader' => true]]);
});

it('offers the hint in the upload form', function () {
    $this->withoutMiddleware();
    $this->getJson(route('files.similar', ['title' => 'Radar b3', 'category_id' => 2]))->assertOk()->assertJson(['id' => 10, 'title' => 'Radar b2', 'url' => route('files.show', 'f10')]);
    expect($this->getJson(route('files.similar', ['title' => 'Nichts davon', 'category_id' => 2]))->assertOk()->json('id'))->toBeNull();
    $this->getJson(route('files.similar', ['title' => ['x'], 'category_id' => 2]))->assertStatus(422);

    foreach (['cs', 'de', 'en', 'fi', 'fr', 'nl', 'pl', 'tr'] as $locale) {
        foreach (['version_question', 'version_hint'] as $key) {
            expect(Illuminate\Support\Facades\Lang::hasForLocale("upload.{$key}", $locale))->toBeTrue();
        }
    }
});

it('lets the admin join or dismiss on the review page', function () use ($login, $families) {
    $login();
    app()->setLocale('de');
    $page = Livewire::test(VersionReview::class)->assertOk()->assertSee('Radar b1')->assertSee('Falkenstein 1.0.10')->assertDontSee('Some Mod')->assertSee('Nicht zusammengehörig');

    $page->call('joinFiles', [1, 9], 1); // nie zusammen vorgeschlagen
    $page->call('joinFiles', [1, 2], 3);
    $page->call('dismissFiles', [5, 6]);
    expect($families())->toBe([])->and(FileVersionSuggestion::count())->toBe(0);

    $page->call('joinFiles', [1, 2], 2)->call('dismissFiles', [9, 10])->assertDontSee('Radar b1')->assertSee('falkenstein_b2');
    expect($families())->toBe([1 => 2, 2 => 2])->and(VersionSuggestions::groups())->toBe([[[1, 2], [3]]]);
});

it('keeps a newer version in front that still waits for approval', function () use ($login, $families) {
    DB::table('files')->whereIn('id', [1, 2])->update(['family_id' => 2]);
    DB::table('files')->where('id', 2)->update(['status' => 'pending']);
    $login();
    Livewire::test(VersionReview::class)->call('joinFiles', [1, 3], 1);

    expect($families())->toBe([1 => 2, 2 => 2, 3 => 2]);
});

it('is closed for everybody else', function () {
    expect(VersionReview::canAccess())->toBeFalse();
});

it('shows the suggestion in the file list of the admin', function () use ($login, $new, $families) {
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->timestamps(), $t->softDeletes()]);
    Schema::table('files', fn ($t) => $t->boolean('virus_clean')->nullable());
    Schema::create('permissions', fn ($t) => [$t->id(), $t->string('name'), $t->string('guard_name')]);
    Schema::create('roles', fn ($t) => [$t->id(), $t->string('name'), $t->string('guard_name')]);
    Schema::create('role_has_permissions', fn ($t) => [$t->integer('permission_id'), $t->integer('role_id')]);
    $login();
    $file = $new(['title' => 'Radar b3']);
    VersionSuggestions::suggest($file);
    $list = Livewire::test(ListFiles::class)->assertOk()
        ->assertTableActionVisible('accept_version', $file)->assertTableActionHidden('accept_version', File::find(5))
        ->callTableAction('accept_version', $file, ['newest' => 50]);
    expect($families())->toBe([10 => 50, 50 => 50]);

    Livewire::test(EditFile::class, ['record' => 'neu'])->assertOk()->assertActionHidden('accept_version');

    $other = $new(['id' => 51, 'slug' => 'neu2', 'title' => 'Oasis b7']);
    VersionSuggestions::suggest($other);
    Livewire::test(EditFile::class, ['record' => 'neu2'])->assertActionVisible('accept_version')->assertSee('Accept as new version of Oasis');
    $list->callTableAction('dismiss_version', $other);
    expect($other->fresh()->versionSuggestion())->toBeNull()->and(FileVersionSuggestion::whereNotNull('dismissed_at')->count())->toBe(1);
});

it('never lets the hint of the uploader break an upload', function () use ($new) {
    $file = $new(['title' => 'Radar b3']);
    Schema::drop('file_version_suggestions');
    VersionSuggestions::fromUploader($file, 10);

    expect(File::find(50))->not->toBeNull();
});

it('offers the uploader no file that is not public', function () {
    DB::table('files')->whereIn('id', [9, 10])->update(['status' => 'pending']);
    expect(VersionSuggestions::find('Radar b3', null, 2, 'ET'))->toBeNull();

    DB::table('files')->whereIn('id', [9, 10])->update(['family_id' => 10]);
    DB::table('files')->where('id', 9)->update(['status' => 'approved']);
    expect(VersionSuggestions::find('Radar b3', null, 2, 'ET')->id)->toBe(9);
});

it('refuses every action on the review page without the admin role', function () use ($login, $families) {
    $login();
    $page = Livewire::test(VersionReview::class)->assertOk();
    $user = new class extends App\Models\User
    {
        public function hasRole($roles, ?string $guard = null): bool
        {
            return false;
        }
    };
    $user->id = 2;
    auth()->setUser($user);

    $page->call('joinFiles', [1, 2], 2)->assertForbidden();
    Livewire::test(VersionReview::class)->assertForbidden();
    expect($families())->toBe([])->and(VersionReview::canAccess())->toBeFalse();
});
