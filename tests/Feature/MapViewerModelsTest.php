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
        ->and(MapAssetIndex::lightmapFolder(7, 'anders'))->toBeString();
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
