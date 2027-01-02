<?php

use App\Console\Commands\FilesApplyDetails;
use App\Models\File;

it('formats release dates as exactly as they are known', function () {
    expect(File::formatReleased('2004-05-17'))->toBe('17.05.2004')
        ->and(File::formatReleased('2004-05'))->toBe('05.2004')
        ->and(File::formatReleased('2004'))->toBe('2004')
        ->and(File::formatReleased('2004-13'))->toBeNull()
        ->and(File::formatReleased('2003-02-30'))->toBeNull()
        ->and(File::formatReleased("2004\n"))->toBeNull()
        ->and(File::formatReleased(null))->toBeNull();
});

it('fills only what is missing', function () {
    $empty = ['original_author' => null, 'released' => null, 'objectives' => null];
    $item = ['author' => 'Loffy', 'released' => '2003-07', 'released_approx' => true,
        'objectives' => ['en' => ['axis' => ['Defend', ' '], 'allies' => [], 'junk' => ['x']]]];

    expect(FilesApplyDetails::missing($empty, $item))->toBe(['original_author' => 'Loffy', 'released' => '2003-07',
        'released_approx' => true, 'objectives' => '{"en":{"axis":["Defend"]}}'])
        ->and(FilesApplyDetails::missing(['original_author' => 'Niek', 'released' => '2001', 'objectives' => '{}'], $item))->toBe([])
        ->and(FilesApplyDetails::missing(['original_author' => 'Unknown'] + $empty, ['author' => 'Foo']))->toBe(['original_author' => 'Foo']);
});

it('refuses addresses as author and broken dates', function () {
    $n = [];
    foreach (['me@example.org', 'Foo https://example.org', "A\nB", str_repeat('x', 256)] as $author) {
        expect(FilesApplyDetails::missing(['original_author' => null], ['author' => $author], $n))->toBe([]);
    }
    expect(FilesApplyDetails::missing(['released' => null], ['released' => 'May 2004'], $n))->toBe([])
        ->and($n['ungültig'])->toBe(5);
});

it('shows objectives in the visitor language, then English', function () {
    $file = new File(['objectives' => ['en' => ['allies' => ['Steal the gold']], 'de' => ['allies' => ['Gold stehlen']]]]);

    expect($file->objectivesFor('de'))->toBe(['allies' => ['Gold stehlen']])
        ->and($file->objectivesFor('fr'))->toBe(['allies' => ['Steal the gold']])
        ->and((new File)->objectivesFor('de'))->toBeNull();
});
