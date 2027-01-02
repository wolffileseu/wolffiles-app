<?php

use App\Models\File;
use App\Support\FileSearch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('files', function (Blueprint $t) {
        $t->id();
        foreach (['title', 'map_name', 'file_name', 'original_author', 'description', 'map_type', 'youtube_id', 'released'] as $c) {
            $t->string($c)->nullable();
        }
        $t->integer('download_count')->default(0);
        $t->timestamps();
    });
    Schema::create('tags', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('slug')]);
    $pivot = (new File)->tags();
    Schema::create($pivot->getTable(), fn (Blueprint $t) => [$t->integer($pivot->getForeignPivotKeyName()), $t->integer($pivot->getRelatedPivotKeyName()), $t->string('taggable_type')->nullable()]);
    foreach ([
        ['title' => 'Beach Assault', 'map_name' => 'beach_assault', 'download_count' => 900],
        ['title' => 'MP Beach', 'map_name' => 'mp_beach', 'download_count' => 5, 'map_type' => 'objective', 'released' => '2001-11'],
        ['title' => 'Trick Tower', 'map_name' => 'tower', 'original_author' => 'Niek', 'map_type' => 'trickjump', 'released' => '2009', 'youtube_id' => 'y9u_5GxQ0J0'],
        ['title' => 'Tower 100%', 'map_name' => 'towerb', 'original_author' => 'Loffy'],
    ] as $row) {
        DB::table('files')->insert($row);
    }
});

$find = fn (string $q) => FileSearch::sort(FileSearch::text(File::query(), $q), null, $q)->pluck('title')->all();

it('needs every word, in whatever field it stands', function () use ($find) {
    expect($find('niek tower'))->toBe(['Trick Tower'])
        ->and($find('tower gibtsnicht'))->toBe([])
        ->and($find('NIEK'))->toBe(['Trick Tower']);
});

it('puts the exact map first, not the most downloaded one', function () use ($find) {
    expect($find('mp beach'))->toBe(['MP Beach'])
        ->and($find('mp_beach'))->toBe(['MP Beach'])
        ->and($find('beach'))->toBe(['Beach Assault', 'MP Beach']);
});

it('takes % and _ literally', function () use ($find) {
    expect($find('100%'))->toBe(['Tower 100%'])->and($find('%'))->toBe(['Tower 100%'])->and($find('r_b'))->toBe([]);
});

it('filters by game type, year and video and ignores nonsense', function () {
    $ask = fn (array $in) => FileSearch::filters(File::query(), new Illuminate\Http\Request($in))->pluck('title')->all();

    expect($ask(['type' => 'trickjump']))->toBe(['Trick Tower'])
        ->and($ask(['year' => '2001']))->toBe(['MP Beach'])
        ->and($ask(['video' => '1']))->toBe(['Trick Tower'])
        ->and($ask(['type' => ['x'], 'year' => "20' OR 1"]))->toHaveCount(4);
});

it('reads YouTube addresses', function () {
    foreach (['https://m.youtube.com/watch?v=y9u_5GxQ0J0&list=RDy9u', 'https://youtu.be/y9u_5GxQ0J0?t=3', 'y9u_5GxQ0J0', 'https://www.youtube.com/watch?list=a&v=y9u_5GxQ0J0'] as $url) {
        expect(File::youtubeIdFrom($url))->toBe('y9u_5GxQ0J0');
    }
    foreach ([null, '', 'https://example.org/watch?v=y9u_5GxQ0J0', 'https://youtu.be/kurz', 'javascript:alert(1)'] as $bad) {
        expect(File::youtubeIdFrom($bad))->toBeNull();
    }
});
