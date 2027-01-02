<?php

use App\Http\Controllers\Api\FileApiController;
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\RssFeedController;
use App\Models\File;
use App\Services\TelegramBotService;
use App\Support\FileFamily;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    createFileTables();
    Schema::create('users', fn ($t) => [$t->id(), $t->string('name')->nullable(), $t->timestamps(), $t->softDeletes()]);
    DB::table('categories')->insert(['id' => 2, 'slug' => 'maps', 'name' => 'Maps']);
    foreach ([1 => ['Falkenstein 1.0.9', 90], 2 => ['Falkenstein 1.0.10', 20], 3 => ['Oasis', 50]] as $id => [$title, $downloads]) {
        DB::table('files')->insert(['id' => $id, 'title' => $title, 'slug' => Illuminate\Support\Str::slug($title), 'download_count' => $downloads, 'trending_score' => $downloads, 'category_id' => 2,
            'is_featured' => $id === 1, 'created_at' => "2026-12-0{$id}", 'published_at' => now()->subDays(9 - $id)]);
    }
    FileFamily::join(2, [1]);
});

it('lists every map once in the API', function () {
    $api = app(FileApiController::class);
    $ids = fn ($response) => array_column($response->getData(true)['results'], 'id');

    expect($ids($api->search(new Request(['q' => 'falkenstein 1.0.9']))))->toBe([2]) // die alte Version führt zur neuesten
        ->and($ids($api->search(new Request(['q' => 'falkenstein-109']))))->toBe([2])
        ->and($ids($api->latest(new Request)))->toBe([3, 2])
        ->and($ids($api->top(new Request)))->toBe([3, 2])
        ->and($ids($api->trending(new Request)))->toBe([3, 2])
        ->and($api->show('1')->getData(true)['id'])->toBe(1)
        ->and($api->featured()->getData(true)['file']['id'])->toBe(1);
});

it('lists every map once in the feed and on the home page', function () {
    $feed = app(RssFeedController::class)->files()->getContent();
    expect($feed)->toContain('Falkenstein 1.0.10', 'Oasis')->not->toContain('Falkenstein 1.0.9');

    Schema::create('posts', fn ($t) => [$t->id(), $t->boolean('is_published'), $t->timestamp('published_at')]);
    Schema::table('categories', fn ($t) => $t->boolean('is_visible')->default(true));
    expect(app(HomeController::class)->index()->getData()['featuredFiles']->pluck('id')->all())->toBe([2]);

    DB::table('files')->where('id', 1)->update(['featured_label' => 'Map of the Week']);
    expect(view('components.spotlight')->render())->toContain('Falkenstein 1.0.10', 'Map of the Week')->not->toContain('Falkenstein 1.0.9');
});

it('lists every map once in the Telegram bot', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);
    $say = function (string $text): string {
        app(TelegramBotService::class)->handleUpdate(['message' => ['text' => $text, 'chat' => ['id' => 5], 'from' => ['id' => 5]]]);

        return Http::recorded()->last()[0]->body();
    };
    foreach (['/search falkenstein', '/latest', '/top', '/motw'] as $command) {
        expect(urldecode($say($command)))->toContain('Falkenstein 1.0.10')->not->toContain('Falkenstein 1.0.9');
    }
    app(TelegramBotService::class)->handleUpdate(['inline_query' => ['id' => 'x', 'query' => '1.0.9']]);
    expect(urldecode(Http::recorded()->last()[0]->body()))->toContain('Falkenstein 1.0.10');
});

it('needs the same number of queries for a long API list as for a short one', function () {
    Illuminate\Support\Facades\Storage::fake('s3');
    $api = app(FileApiController::class);
    $count = function (string $method, array $input) use ($api): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $api->$method(new Request($input));

        return count(DB::getQueryLog());
    };
    DB::table('users')->insert([['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b']]);
    foreach ([1, 2, 3] as $id) {
        DB::table('files')->where('id', $id)->update(['user_id' => $id % 2 + 1, 'map_name' => "demo{$id}"]);
        DB::table('file_screenshots')->insert(['file_id' => $id, 'path' => "s/{$id}.jpg"]);
    }
    foreach (['search' => ['q' => 'demo'], 'latest' => [], 'top' => ['period' => 'all'], 'trending' => []] as $method => $input) {
        expect($count($method, $input + ['limit' => 2]))->toBe($count($method, $input + ['limit' => 1]), $method);
    }
});
