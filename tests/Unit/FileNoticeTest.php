<?php

use App\Models\File;

it('picks the notice in the visitor language, then English, then German', function () {
    $n = ['de' => 'Kaputt', 'en' => 'Broken', 'fr' => ''];

    expect(File::pickNotice($n, 'de'))->toBe('Kaputt')
        ->and(File::pickNotice($n, 'fr'))->toBe('Broken') // leer -> Englisch
        ->and(File::pickNotice($n, 'pl'))->toBe('Broken')
        ->and(File::pickNotice([], 'de'))->toBeNull()
        ->and(File::pickNotice(['de' => 'Nur DE'], 'tr'))->toBe('Nur DE');
});
