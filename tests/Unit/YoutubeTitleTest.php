<?php

use App\Console\Commands\YoutubeSync;

it('takes the map name from a video title', function () {
    expect(YoutubeSync::mapPart('Falkenstein 1.0.11 – Wolfenstein: Enemy Territory'))->toBe('Falkenstein 1.0.11')
        ->and(YoutubeSync::mapPart('MP Beach - Return to Castle Wolfenstein (2001)'))->toBe('MP Beach')
        ->and(YoutubeSync::mapPart('Oasis'))->toBe('Oasis')
        ->and(YoutubeSync::mapPart('Castle – Night'))->toBe('Castle – Night');
});

it('compares names without case, punctuation and the v of a version', function () {
    expect(YoutubeSync::normalise(' MP_Beach  (Final!) '))->toBe('mp beach final')
        ->and(YoutubeSync::normalise('Falkenstein v1.0.9'))->toBe(YoutubeSync::normalise('falkenstein 1.0.9'))
        ->and(YoutubeSync::normalise('Falkenstein 1.0.1'))->not->toBe(YoutubeSync::normalise('Falkenstein 1.0.11'))
        ->and(YoutubeSync::normalise('–!'))->toBe('');
});
