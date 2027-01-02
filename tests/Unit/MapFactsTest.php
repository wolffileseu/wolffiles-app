<?php

use App\Support\MapFacts;

$facts = fn (array $over = []) => $over + ['bsps' => ['oasis_b2' => strtotime('2004-05-17')], 'times' => [strtotime('2004-05-17'), strtotime('2004-01-01'), strtotime('2003-11-02')], 'arenas' => [], 'objdata' => []];

it('names the game type only when it is clear', function () {
    expect(MapFacts::mapType(['ctf_face_b2'], ['wolfmp wolfsw']))->toBe('ctf')
        ->and(MapFacts::mapType(['UT CTF2 Face'], []))->toBe('ctf')
        ->and(MapFacts::mapType(['Gamma Jump', 'x'], []))->toBe('trickjump')
        ->and(MapFacts::mapType(['tj_tower', 'Trickjump Tower'], ['wolfmp']))->toBe('trickjump')
        ->and(MapFacts::mapType(['Arena'], ['wolflms', 'wolflms']))->toBe('lms')
        ->and(MapFacts::mapType(['Arena'], ['wolfmp wolflms']))->toBeNull()
        ->and(MapFacts::mapType(['Oasis'], ['wolfmp']))->toBeNull()
        ->and(MapFacts::mapType(['Oasis'], []))->toBeNull()
        ->and(MapFacts::mapType(['actfast', 'jtj', 'tjena', "TJ's Beach"], []))->toBeNull()
        ->and(MapFacts::mapType(['radarhns'], ['wolfmp']))->toBe('hns')
        ->and(MapFacts::mapType(['adlernest_hns'], []))->toBe('hns')
        ->and(MapFacts::mapType(['KRHNS_b3a'], []))->toBe('hns')
        ->and(MapFacts::mapType(['beach', '^7ET Beach ^2H&S'], []))->toBe('hns')
        ->and(MapFacts::mapType(['x', "Hide 'n Seek Arena"], []))->toBe('hns')
        ->and(MapFacts::mapType(['johns_house', 'bahns', '2hide', 'mp_seekersdream'], []))->toBeNull()
        ->and(MapFacts::mapType(['ctf_trickjump'], []))->toBeNull() // widersprüchlich
        ->and(MapFacts::mapType(['ctf_pack'], [], 3))->toBeNull();
});

it('reads the objectives of both sides', function () {
    $text = <<<'TXT'
        // wm_objective_axis_desc 1 "This is only a comment to ignore"
        wm_mapdescription axis "The Allies attack the oasis."
        wm_objective_axis_desc 2 "Secondary Objective:**Hold the ^1old^7 city"
        wm_objective_axis_desc 1 "Primary Objective:**Defend the tank*at all costs"
        wm_objective_allied_desc 1 "Primary Objective:**Destroy the tank"
        wm_objective_allied_desc 2 ""
        set wm_objective_allied_desc 3 "Not a description to read"
        TXT;

    expect(MapFacts::objectives($text))->toBe([
        'allies' => ['Primary Objective: Destroy the tank'],
        'axis' => ['Primary Objective: Defend the tank at all costs', 'Secondary Objective: Hold the old city'],
    ])
        ->and(MapFacts::objectives("axis_desc \"Stop the Allies\"\nallied_desc \"Escort the truck\""))->toBe(['allies' => ['Escort the truck'], 'axis' => ['Stop the Allies']])
        ->and(MapFacts::objectives('wm_objective_axis_desc 1 "Verteidige den Panzer und die Bank"'))->toBeNull()
        ->and(MapFacts::objectives('wm_objective_axis_desc 1 "xxxxxxxxxx"'))->toBeNull()
        ->and(MapFacts::objectives(''))->toBeNull();
});

it('takes the month of the newest BSP, never a repacked or impossible date', function () use ($facts) {
    $now = new DateTimeImmutable('2027-01-02');
    $one = fn (string $date, ?string $game = 'ET') => MapFacts::released([$facts(['bsps' => ['a' => strtotime($date)]])], $game, $now);
    $same = strtotime('2026-12-30 12:00');

    expect(MapFacts::released([$facts(), $facts(['bsps' => ['b' => strtotime('2005-02-01')]]), $facts(['bsps' => []])], 'ET', $now))->toBe('2005-02')
        ->and($one('1980-01-01'))->toBeNull()
        ->and($one('2002-06-01'))->toBeNull()
        ->and($one('2002-06-01', 'RtCW'))->toBe('2002-06')
        ->and($one('2031-01-01'))->toBeNull()
        ->and(MapFacts::released([$facts(['bsps' => ['a' => $same], 'times' => [$same, $same, $same + 2]])], 'ET', $now))->toBeNull()
        ->and(MapFacts::released([$facts(['bsps' => ['a' => $same], 'times' => [$same, $same]])], 'ET', $now))->toBeNull() // auch bei nur zwei Dateien
        ->and(MapFacts::released([], 'ET', $now))->toBeNull();
});

it('leaves the objectives out when it is unclear to which map they belong', function () use ($facts) {
    $now = new DateTimeImmutable('2027-01-02');
    $text = 'wm_objective_axis_desc 1 "Defend the tank"';
    $goals = fn (array ...$pk3s) => MapFacts::derive($pk3s, [], 'ET', $now)['objectives'] ?? null;

    expect($goals($facts(['objdata' => ['oasis_b2' => $text]])))->toBe(['en' => ['axis' => ['Defend the tank']]])
        ->and($goals($facts(['objdata' => ['goldrush' => $text]])))->toBeNull()
        ->and($goals($facts(['objdata' => ['oasis_b2' => $text]]), $facts(['bsps' => ['radar' => 1]])))->toBeNull()
        ->and($goals($facts(['objdata' => ['oasis_b2' => $text]]), $facts(['objdata' => ['oasis_b2' => $text."\n"]])))->toBeNull()
        ->and(MapFacts::derive([$facts(['bsps' => []])], ['ctf_x'], 'ET', $now))->toBe([]);
});

it('reads hostile archives without extracting them', function () {
    $path = tempnam(sys_get_temp_dir(), 'wf-facts-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('maps/Oasis_B2.bsp', 'x');
    $zip->addFromString('maps/../../evil.objdata', 'wm_objective_axis_desc 1 "Defend the tank"');
    $zip->addFromString('other/oasis_b2.objdata', 'x');
    $zip->addFromString('maps/oasis_b2.objdata', str_repeat('a', MapFacts::MAX_TEXT_BYTES + 1));
    $zip->addFromString('maps/latin.objdata', "axis_desc \"Caf\xE9 of the Allies\"");
    $zip->addFromString('scripts/oasis_b2.arena', "{\n\tmap \"oasis_b2\" // x\n\tlongname \"Oasis\"\n\ttype\t\"wolfmp wolflms\"\n}");
    $zip->close();
    $zip->open($path);
    $facts = MapFacts::read($zip);
    $zip->close();
    unlink($path);

    expect(array_keys($facts['bsps']))->toBe(['oasis_b2'])
        ->and($facts['objdata'])->toBe(['latin' => 'axis_desc "Café of the Allies"'])
        ->and($facts['arenas'])->toBe([['map' => 'oasis_b2', 'longname' => 'Oasis', 'type' => 'wolfmp wolflms']])
        ->and($facts['times'])->toHaveCount(6);
});
