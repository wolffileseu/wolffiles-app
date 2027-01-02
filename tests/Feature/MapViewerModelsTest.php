<?php

use App\Models\File;
use App\Services\MapAssetIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

function modelFile(array $data = []): File
{
    return File::create($data + ['title' => 'Rush', 'slug' => 'rush', 'file_name' => 'rush.pk3', 'file_path' => 'x', 'file_size' => 1, 'status' => 'approved', 'user_id' => 1, 'category_id' => 1]);
}

beforeEach(function () {
    Storage::fake('s3');
    Cache::flush();
    createFileTables();
});

it('finds the folder with the lightmaps of a map', function () {
    expect(MapAssetIndex::lightmapFolder(7, 'um_rush'))->toBeNull();

    foreach (['maps/alt/lm_0000.jpg', 'maps/(UM)rush/lm_0000.jpg', 'textures/a/b.jpg'] as $path) {
        Storage::disk('s3')->put("bsp/7/assets/{$path}", 'x');
    }
    MapAssetIndex::forget(7);
    expect(MapAssetIndex::lightmapFolder(7, 'umrush'))->toBe('(um)rush')
        ->and(MapAssetIndex::lightmapFolder(7, 'anders'))->toBeNull();
});

it('tells the 3D viewer the folder name with the map', function () {
    $file = modelFile(['bsp_path' => 'bsp/7/umrush.bsp']);
    Storage::disk('s3')->put('bsp/7/umrush.bsp', 'IBSP');
    Storage::disk('s3')->put("bsp/{$file->id}/assets/maps/(UM)rush/lm_0000.jpg", 'x');

    $this->get("/bsp-proxy/{$file->id}")->assertOk()->assertHeader('X-Map-Name', '%28um%29rush');
});

it('serves models but nothing else through the model path', function () {
    $file = modelFile();
    Storage::disk('s3')->put("bsp/{$file->id}/assets/models/a/Lampe.md3", 'IDP3');

    $response = $this->get("/tex-proxy/{$file->id}/models/a/lampe.md3")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->getContent())->toBe('IDP3');
    $this->get("/tex-proxy/{$file->id}/models/a/fehlt.md3")->assertNotFound();
    $this->get("/tex-proxy/{$file->id}/models/../../.env.md3")->assertStatus(400);
});

it('knows lightmaps, which must not become a JPG', function (string $path, bool $lightmap) {
    expect(App\Services\BspExtractorService::isLightmap($path))->toBe($lightmap);
})->with([['maps/(UM)rush/lm_0000.tga', true], ['maps/rush.tga', false], ['textures/maps/x/lm_0000.tga', false]]);

it('never takes the lightmap of another map', function () {
    Illuminate\Support\Facades\Schema::create('shared_map_assets', function (Illuminate\Database\Schema\Blueprint $t) {
        $t->string('stem');
        $t->string('name');
        $t->string('s3_key');
        $t->integer('file_id');
    });
    $other = modelFile();
    $file = modelFile(['slug' => 'zwei']);
    Storage::disk('s3')->put("bsp/{$other->id}/assets/maps/alt/lm_0003.png", 'fremd');
    Storage::disk('s3')->put("bsp/{$file->id}/assets/maps/neu/lm_0000.png", 'eigen');
    App\Services\SharedAssetIndex::add($other->id, ["bsp/{$other->id}/assets/maps/alt/lm_0003.png"]);

    expect($this->get("/tex-proxy/{$file->id}/maps/neu/lm_0000.png")->assertOk()->getContent())->toBe('eigen');
    $this->get("/tex-proxy/{$file->id}/maps/neu/lm_0003.png")->assertOk()->assertHeader('X-Texture-Missing', '1');
});

it('can fetch only light, models and shaders again', function () {
    Illuminate\Support\Facades\Schema::create('missing_textures', function (Illuminate\Database\Schema\Blueprint $t) {
        $t->id();
        $t->integer('file_id')->nullable();
        $t->string('texture_path')->nullable();
        $t->boolean('resolved')->default(false);
        $t->timestamps();
    });
    $pk3 = tempnam(sys_get_temp_dir(), 'pk3');
    $zip = new ZipArchive();
    $zip->open($pk3, ZipArchive::OVERWRITE);
    foreach (['maps/neu/lm_0000.png', 'models/a/lampe.md3', 'scripts/neu.shader', 'textures/neu/wand.jpg'] as $name) {
        $zip->addFromString($name, 'x');
    }
    $zip->close();
    $file = modelFile(['file_path' => 'files/rush.pk3', 'file_extension' => 'pk3', 'bsp_path' => 'bsp/1/rush.bsp']);
    Storage::disk('s3')->put('files/rush.pk3', file_get_contents($pk3));
    unlink($pk3);

    $this->artisan('bsp:refresh-assets', ['--file' => [$file->id], '--light' => true])->assertSuccessful();

    expect(Storage::disk('s3')->allFiles("bsp/{$file->id}/assets"))->toEqualCanonicalizing([
        "bsp/{$file->id}/assets/maps/neu/lm_0000.png",
        "bsp/{$file->id}/assets/models/a/lampe.md3",
        "bsp/{$file->id}/assets/scripts/neu.shader",
    ]);
});
