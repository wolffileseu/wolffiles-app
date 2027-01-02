<?php

use App\Models\File;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    createFileTables();
    $this->folder = sys_get_temp_dir().'/ziele-'.uniqid();
    mkdir($this->folder);
    $this->backup = $this->folder.'/alt.bak';
    file_put_contents($this->folder.'/de.json', json_encode(['Steal the gold.' => 'Stehlt das Gold.', 'Hold the bridge.' => 'Haltet die Brücke.']));
    file_put_contents($this->folder.'/fr.json', json_encode(['Steal the gold.' => 'Volez l’or.', 'Hold the bridge.' => ' ']));
    $goals = [
        1 => ['en' => ['allies' => ['Primary Objective: Steal the gold.', 'Hold the bridge.'], 'axis' => ['SECONDARY OBJECTIVES : Hold the bridge.']]],
        2 => ['en' => ['allies' => ['Objective: Steal the gold.']], 'de' => ['allies' => ['Eigener Text']]],
        3 => ['en' => ['allies' => ['Steal the gold.', 'Unknown line.']]],
        4 => ['de' => ['allies' => ['Nur deutsch']]],
    ];
    foreach ($goals as $id => $value) {
        DB::table('files')->insert(['id' => $id, 'title' => "Map {$id}", 'slug' => "map-{$id}", 'objectives' => json_encode($value), 'updated_at' => '2026-01-01 00:00:00']);
    }
    $this->goals = fn (int $id) => json_decode(DB::table('files')->where('id', $id)->value('objectives'), true);
});

afterEach(function () {
    array_map('unlink', glob($this->folder.'/*'));
    rmdir($this->folder);
});

it('adds a language only when every line is translated', function () {
    $this->artisan('files:translate-objectives', ['folder' => $this->folder, '--backup' => $this->backup])->assertSuccessful();

    expect(($this->goals)(1)['de'])->toEqual(['allies' => ['Hauptziel: Stehlt das Gold.', 'Haltet die Brücke.'], 'axis' => ['Nebenziel: Haltet die Brücke.']])
        ->and(($this->goals)(1))->not->toHaveKey('fr') // eine Zeile fehlt
        ->and(($this->goals)(2)['de'])->toBe(['allies' => ['Eigener Text']])
        ->and(($this->goals)(2)['fr'])->toBe(['allies' => [File::objectiveLabel('', 'fr').': Volez l’or.']])
        ->and(array_keys(($this->goals)(3)))->toBe(['en'])
        ->and(array_keys(($this->goals)(4)))->toBe(['de'])
        ->and(DB::table('files')->where('updated_at', '!=', '2026-01-01 00:00:00')->count())->toBe(0)
        ->and(array_column(json_decode(file_get_contents($this->backup), true), 'id'))->toBe([1, 2]);
});

it('changes nothing in a trial run or without a backup', function () {
    $this->artisan('files:translate-objectives', ['folder' => $this->folder, '--dry-run' => true])->expectsOutput('Probelauf: 2 Dateien')->assertSuccessful();
    $this->artisan('files:translate-objectives', ['folder' => $this->folder])->assertFailed();

    expect(($this->goals)(1))->toHaveCount(1)->and(file_exists($this->backup))->toBeFalse();
});

it('splits the prefix from an objective, in every language', function () {
    expect(File::splitObjective('primary objective: Steal it'))->toBe(['primary', 'Steal it'])
        ->and(File::splitObjective('Objective: Steal it'))->toBe(['', 'Steal it'])
        ->and(File::splitObjective('Steal it: now'))->toBe([null, 'Steal it: now']);
    foreach (siteLocales() as $locale) {
        foreach (['', 'primary', 'secondary', 'tertiary', 'main', 'optional', 'first', 'final'] as $kind) {
            [$found, $text] = File::splitObjective(File::objectiveLabel($kind, $locale).': Text', $locale);
            expect($text)->toBe('Text')->and(File::objectiveLabel($found, $locale))->toBe(File::objectiveLabel($kind, $locale));
        }
    }
});
