<?php

use App\Jobs\AnalyzeUploadedFile;
use App\Models\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    createFileTables();
    Http::fake();
    Storage::fake('s3');
    DB::table('categories')->insert([['id' => 1, 'slug' => 'et', 'parent_id' => null], ['id' => 2, 'slug' => 'maps', 'parent_id' => 1], ['id' => 3, 'slug' => 'mods', 'parent_id' => 1]]);
});

/** pk3 im zip, wie Uploads meistens aussehen */
$archive = function (): string {
    $pack = function (array $entries): string {
        $path = tempnam(sys_get_temp_dir(), 'wf-up-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => [$data, $date]) {
            $zip->addFromString($name, $data);
            $zip->setMtimeName($name, strtotime($date));
        }
        $zip->close();
        $data = file_get_contents($path);
        unlink($path);

        return $data;
    };

    return $pack(['ctf_face.pk3' => [$pack([
        'maps/ctf_face.bsp' => ['no real map', '2006-03-12'],
        'maps/ctf_face.objdata' => ["wm_objective_axis_desc 1 \"Capture the Allied flag\"\nwm_objective_allied_desc 1 \"Capture the Axis flag\"", '2006-02-01'],
        'scripts/ctf_face.arena' => ["{\nmap \"ctf_face\"\ntype \"wolfmp\"\n}", '2005-12-24'],
    ]), '2026-01-01']]);
};
$analyse = function (array $row) use ($archive): File {
    Storage::disk('s3')->put('files/x.zip', $archive());
    DB::table('files')->insert($row + ['id' => 7, 'title' => 'Face', 'slug' => 'face', 'file_path' => 'files/x.zip', 'file_name' => 'face.zip', 'file_extension' => 'zip', 'category_id' => 2, 'status' => 'pending']);
    app()->call([new AnalyzeUploadedFile(File::find(7)), 'handle']);

    return File::find(7);
};

it('fills the empty details of a new map and suggests the older version', function () use ($analyse) {
    DB::table('files')->insert(['id' => 5, 'title' => 'Face b1', 'slug' => 'face-b1', 'category_id' => 2]);
    $file = $analyse([]);

    expect($file->only(['map_name', 'map_type', 'released', 'released_approx']))->toBe(['map_name' => 'ctf_face', 'map_type' => 'ctf', 'released' => '2006-03', 'released_approx' => true])
        ->and($file->objectivesFor('de'))->toBe(['axis' => ['Capture the Allied flag'], 'allies' => ['Capture the Axis flag']])
        ->and($file->versionSuggestion()->other_id)->toBe(5)->and($file->family_id)->toBeNull();
});

it('never overwrites what somebody entered', function () use ($analyse) {
    $mine = ['map_type' => 'fun', 'released' => '2005', 'objectives' => '{"en":{"goals":["Have fun"]}}'];

    expect($analyse($mine)->only(['map_type', 'released', 'released_approx', 'objectives']))
        ->toBe(['map_type' => 'fun', 'released' => '2005', 'released_approx' => false, 'objectives' => ['en' => ['goals' => ['Have fun']]]]);
});

it('leaves files alone that are not maps', function () use ($analyse) {
    expect($analyse(['category_id' => 3])->only(['map_type', 'released', 'objectives']))->toBe(['map_type' => null, 'released' => null, 'objectives' => null]);
});

it('keeps what an admin enters while the archive is still being read', function () use ($analyse) {
    // Der Job merkt sich die Textdateien nach dem Durchsuchen: genau dann speichert jemand im Admin
    Illuminate\Support\Facades\Event::listen(Illuminate\Cache\Events\KeyWritten::class, fn () => DB::table('files')->where('id', 7)
        ->update(['released' => '2001', 'map_type' => 'fun', 'map_name' => 'face_final', 'game' => 'RtCW']));

    expect($analyse([])->only(['released', 'released_approx', 'map_type', 'map_name', 'game']))
        ->toBe(['released' => '2001', 'released_approx' => false, 'map_type' => 'fun', 'map_name' => 'face_final', 'game' => 'RtCW']);
});

it('reads only a limited amount of text from an upload, no matter how many pk3 are in it', function () {
    $path = tempnam(sys_get_temp_dir(), 'wf-bomb-');
    $inner = tempnam(sys_get_temp_dir(), 'wf-bomb-');
    $zip = new ZipArchive;
    $zip->open($inner, ZipArchive::OVERWRITE);
    $zip->addFromString('maps/a.bsp', 'x');
    for ($i = 0; $i < 30; $i++) {
        $zip->addFromString("maps/a{$i}.objdata", str_repeat('a', 250000));
    }
    $zip->close();
    $zip->open($path, ZipArchive::OVERWRITE);
    for ($i = 0; $i < 4; $i++) {
        $zip->addFile($inner, "{$i}.pk3");
    }
    $zip->close();
    $analyzer = new App\Services\FileAnalyzerService;
    $facts = $analyzer->analyze($path, 'x.zip')['map_facts'];
    $analyzer->cleanup();
    unlink($path);
    unlink($inner);

    expect($facts)->toHaveCount(4)
        ->and(array_sum(array_map(fn ($pk3) => strlen(implode('', $pk3['objdata'])), $facts)))->toBeLessThanOrEqual(4 * 1024 * 1024)
        ->and(App\Support\MapFacts::derive($facts, ['ctf_a'], 'ET', new DateTimeImmutable))->toBe([]); // nicht alles gelesen: nichts behaupten
});
