<?php

use App\Support\VersionName;

it('takes the version off a map name', function (string $name, string $base) {
    expect(VersionName::base($name))->toBe($base);
})->with([
    ['Falkenstein 1.0.9', 'falkenstein'], ['falkenstein_b2', 'falkenstein'], ['Falkenstein Final', 'falkenstein'], ['Falkenstein v1.2b', 'falkenstein'],
    ['mp_beach_beta 4', 'mpbeach'], ['Supply Depot v2', 'supplydepot'], ['supplydepot_b3_fixed.pk3', 'supplydepot'], ['Bremen (Beta3)', 'bremen'],
    ['Adlernest RC1', 'adlernest'], ['^1Ada^7mant b3fix', 'adamant'], ['Dam Version 2.0', 'dam'],
    // andere Maps, keine Versionen
    ['Railgun 2', 'railgun2'], ['Castle Attack 3', 'castleattack3'], ['tc_base2', 'tcbase2'], ['Goldrush-GALS', 'goldrushgals'], ['te_valhalla', 'tevalhalla'], ['B17 Bomber', 'b17bomber'],
    ['1944 Beach', '1944beach'], ['Beta', ''], ['v2', ''], ['', ''],
]);

it('uses the map name only when the title mentions it', function () {
    expect(VersionName::keys('Falkenstein 1.0.9', 'falkenstein_b9'))->toBe(['falkenstein'])
        ->and(VersionName::keys('Falkenstein by Niek', 'falkenstein_b2'))->toBe(['falkensteinbyniek', 'falkenstein'])
        ->and(VersionName::keys('Campaign Pack', 'oasis'))->toBe(['campaignpack'])
        ->and(VersionName::keys('Q3', null))->toBe([])
        ->and(VersionName::keys(null, null))->toBe([]);
});
