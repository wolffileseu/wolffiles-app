<?php

use App\Services\Tracker\Handlers\WeaponStatsHandler;

it('accepts only valid ET classes', function ($input, $expected) {
    expect(WeaponStatsHandler::validClass($input))->toBe($expected);
})->with([
    'soldier'      => [0, 0],
    'covert ops'   => [4, 4],
    'string'       => ['2', 2],
    'out of range' => [466373, null],
    'negative'     => [-1, null],
    'five'         => [5, null],
    'empty'        => ['', null],
    'null'         => [null, null],
    'garbage'      => ['abc', null],
]);

it('keeps the weapon bitmask within unsigned int', function () {
    expect(0x1FFFFFFFF & 0xFFFFFFFF)->toBe(0xFFFFFFFF)
        ->and(-1 & 0xFFFFFFFF)->toBe(0xFFFFFFFF)
        ->and(12345 & 0xFFFFFFFF)->toBe(12345);
});
