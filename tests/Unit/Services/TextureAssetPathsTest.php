<?php

use App\Http\Controllers\TexProxyController;
use App\Services\BspExtractorService;
use App\Services\MapAssetIndex;

it('maps archive entries to viewer asset paths', function (string $entry, ?string $expected) {
    expect(BspExtractorService::assetRelativePath($entry))->toBe($expected);
})->with([
    ['textures/foo/bar.jpg', 'textures/foo/bar.jpg'],
    ['etmain/textures/foo/bar.tga', 'textures/foo/bar.tga'],
    ['MyMap/Textures/Foo/Bar.JPG', 'Textures/Foo/Bar.JPG'],
    ['models/mapobjects/tree/bark.jpg', 'models/mapobjects/tree/bark.jpg'],
    ['env/sky/sky_up.jpg', 'env/sky/sky_up.jpg'],
    ['scripts/mymap.shader', 'scripts/mymap.shader'],
    ['etmain/scripts/mymap.shader', 'scripts/mymap.shader'],
    ['maps/mymap.bsp', null],
    ['levelshots/mymap.tga', null],
    ['__MACOSX/textures/foo/._bar.jpg', null],
    ['textures/../../etc/passwd', null],
    ['textures/foo/', null],
]);

it('recognises never-drawn tool textures', function (string $path, bool $tool) {
    expect(TexProxyController::isToolTexture($path))->toBe($tool);
})->with([
    ['textures/common/caulk', true],
    ['textures/common/caulk.jpg', true],
    ['/textures/common/NODRAW.tga', true],
    ['textures/common/clipweap', true],
    ['noshader', true],
    ['textures/common/mirror1', false],
    ['textures/common/caulk_wall', false],
    ['textures/foo/caulk', false],
]);

it('strips image extensions for lookup', function () {
    expect(MapAssetIndex::stem('textures/a/b.tga'))->toBe('textures/a/b')
        ->and(MapAssetIndex::stem('textures/a/b.JPEG'))->toBe('textures/a/b')
        ->and(MapAssetIndex::stem('textures/a/b'))->toBe('textures/a/b')
        ->and(MapAssetIndex::stem('scripts/x.shader'))->toBe('scripts/x.shader');
});

it('takes images from any folder inside a real pk3', function (string $entry, ?string $expected) {
    expect(BspExtractorService::assetRelativePath($entry, true))->toBe($expected);
})->with([
    ['eu_textures/egypt_walls_sd/wall1.jpg', 'eu_textures/egypt_walls_sd/wall1.jpg'],
    ['eu_models/mapobjects/tree_desert_sd/palm_leaf1.tga', 'eu_models/mapobjects/tree_desert_sd/palm_leaf1.tga'],
    ['textures/foo/bar.jpg', 'textures/foo/bar.jpg'],
    ['levelshots/mymap_cc.jpg', 'levelshots/mymap_cc.jpg'],
    ['maps/mymap.bsp', null],
    ['readme.jpg', null],
    ['eu_textures/../../x.jpg', null],
]);

it('maps misprefixed shader names and rootless sky faces', function () {
    expect(TexProxyController::aliasPath('textures/models/mapobjects/rocks_sd/rock.jpg'))->toBe('models/mapobjects/rocks_sd/rock.jpg')
        ->and(TexProxyController::aliasPath('textures/foo/bar.jpg'))->toBeNull()
        ->and(TexProxyController::isRootlessSkyFace('full_ft.jpg'))->toBeTrue()
        ->and(TexProxyController::isRootlessSkyFace('env/sky/full_ft.jpg'))->toBeFalse()
        ->and(TexProxyController::isRootlessSkyFace('textures.jpg'))->toBeFalse();
});
