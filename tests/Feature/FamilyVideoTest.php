<?php

use App\Models\File;
use App\Support\FileFamily;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    createFileTables();
    DB::table('categories')->insert(['id' => 2, 'slug' => 'maps', 'name' => 'Maps']);
    foreach ([1 => ['Goldrush 1.0', 'dQw4w9WgXcQ'], 2 => ['Goldrush 2.0', null], 3 => ['Oasis', null], 4 => ['Radar', 'aaaaaaaaaaa']] as $id => [$title, $video]) {
        DB::table('files')->insert(['id' => $id, 'title' => $title, 'slug' => Illuminate\Support\Str::slug($title), 'youtube_id' => $video, 'category_id' => 2,
            'created_at' => "2026-12-0{$id}", 'published_at' => now()->subDays(9 - $id)]);
    }
    FileFamily::join(2, [1]);
    $this->withVideo = fn () => File::query()->withVideo()->orderBy('id')->pluck('id')->all();
});

it('finds a map whose video belongs to another version', function () {
    expect(File::find(2)->videoFile()->id)->toBe(1)
        ->and(File::find(1)->videoFile()->id)->toBe(1)
        ->and(File::find(3)->videoFile())->toBeNull()
        ->and(($this->withVideo)())->toBe([1, 2, 4]);
});

it('ignores the video of a hidden or deleted version', function (array $change) {
    DB::table('files')->where('id', 1)->update($change);

    expect(File::find(2)->videoFile())->toBeNull()->and(($this->withVideo)())->not->toContain(2);
})->with([[['status' => 'pending']], [['deleted_at' => '2026-12-30 00:00:00']]]);

it('asks the database only once for the families', function () {
    DB::enableQueryLog();
    ($this->withVideo)();
    expect(DB::getQueryLog())->toHaveCount(2)
        ->and(DB::getQueryLog()[1]['query'])->not->toContain('exists', '(select');
});

it('shows the badge on the card in every language', function () {
    foreach (siteLocales() as $locale) {
        app()->setLocale($locale);
        $card = fn (int $id) => view('components.file-card', ['file' => File::with('familyMembers', 'category', 'tags', 'screenshots')->find($id)])->render();
        expect($card(2))->toContain('title="'.e(__('messages.with_video')).'"')
            ->and($card(3))->not->toContain('title="'.e(__('messages.with_video')).'"');
    }
});

it('shows the video on the page and names the version', function () {
    $html = view('frontend.files.partials._gallery', ['file' => File::with('familyMembers', 'screenshots')->find(2), 'screenshots' => collect()])->render();
    expect($html)->toContain('dQw4w9WgXcQ', 'Goldrush 1.0');
});
