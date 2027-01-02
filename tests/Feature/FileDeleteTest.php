<?php

use App\Models\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    createFileTables();
    createFileRelationTables();
    Http::fake();
    Storage::fake('s3');
    config(['services.mistral.key' => null]);
    foreach (['files/a.pk3', 'files/b.pk3', 'screenshots/1/x.jpg', 'screenshots/1/thumb_x.jpg'] as $path) {
        Storage::disk('s3')->put($path, 'x');
    }
    DB::table('files')->insert([['id' => 1, 'title' => 'A', 'slug' => 'a', 'file_path' => 'files/a.pk3'], ['id' => 2, 'title' => 'B', 'slug' => 'b', 'file_path' => 'files/b.pk3']]);
    DB::table('file_screenshots')->insert(['file_id' => 1, 'path' => 'screenshots/1/x.jpg', 'thumbnail_path' => 'screenshots/1/thumb_x.jpg']);
    DB::table('ratings')->insert(['file_id' => 1]);
});

it('deletes a file without a Mistral key', function () {
    File::find(1)->delete();

    expect(DB::table('files')->pluck('id')->all())->toBe([2])
        ->and(DB::table('ratings')->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles())->toBe(['files/b.pk3']);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/points/delete') && $r['points'] === [1]);
});

it('keeps everything when the entry cannot be deleted', function () {
    DB::statement("CREATE TRIGGER no_delete BEFORE DELETE ON files BEGIN SELECT RAISE(ABORT, 'nein'); END");

    expect(fn () => File::find(1)->delete())->toThrow(Exception::class)
        ->and(DB::table('files')->count())->toBe(2)
        ->and(DB::table('ratings')->count())->toBe(1)
        ->and(DB::table('file_screenshots')->count())->toBe(1)
        ->and(Storage::disk('s3')->allFiles())->toHaveCount(4);
    Http::assertNothingSent();
});

it('keeps the stored files when a surrounding transaction is rolled back', function () {
    DB::beginTransaction();
    File::find(1)->delete();
    DB::rollBack();

    expect(DB::table('files')->count())->toBe(2)->and(Storage::disk('s3')->allFiles())->toHaveCount(4);
});

it('never deletes a stored file that another entry still uses', function (string $table) {
    $table === 'files'
        ? DB::table('files')->where('id', 2)->update(['file_path' => 'files/a.pk3'])
        : DB::table('file_versions')->insert(['file_id' => 2, 'file_path' => 'files/a.pk3']);
    File::find(1)->delete();

    expect(Storage::disk('s3')->exists('files/a.pk3'))->toBeTrue()->and(DB::table('files')->pluck('id')->all())->toBe([2]);
})->with(['files', 'file_versions']);

it('deletes the entry even when the search index cannot be reached', function () {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(fn () => throw new Illuminate\Http\Client\ConnectionException('weg'));
    File::find(1)->delete();

    expect(File::find(1))->toBeNull()->and(Storage::disk('s3')->exists('files/a.pk3'))->toBeFalse();
});

it('skips the embedding without a key instead of failing', function () {
    expect(app(App\Services\EmbeddingService::class)->search('beach'))->toBe([])
        ->and(app(App\Services\EmbeddingService::class)->indexFile(File::find(1)))->toBeFalse();
    Http::assertNothingSent();
});
