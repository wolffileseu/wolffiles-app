<?php

use App\Services\ReadmeCandidateService as R;

function wfZip(string $path, array $files): string
{
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
}

beforeEach(function () {
    $this->dir = sys_get_temp_dir() . '/wf_readme_test_' . uniqid();
    mkdir($this->dir);
});

afterEach(function () {
    array_map('unlink', glob($this->dir . '/*'));
    rmdir($this->dir);
});

it('prefers readme.txt in the root over changelog and nested files', function () {
    $pk3 = wfZip($this->dir . '/map.pk3', [
        'changelog.txt'          => 'v1 -> v2',
        'maps/notes/readme.txt'  => 'nested readme',
        'readme.txt'             => 'the real readme',
        'maps/oasis.bsp'         => 'binary',
        'scripts/oasis.shader'   => 'textures/x { }',
    ]);

    $c = R::scan($pk3);

    expect(array_column($c, 'path'))->toBe(['readme.txt', 'maps/notes/readme.txt', 'changelog.txt'])
        ->and($c[0]['content'])->toBe('the real readme')
        ->and(R::best($c)['path'])->toBe('readme.txt');
});

it('lists text files inside a pk3 that is inside a zip', function () {
    $inner = file_get_contents(wfZip($this->dir . '/inner.pk3', ['readme_mymap.txt' => 'inner readme', 'maps/m.bsp' => 'x']));
    $zip = wfZip($this->dir . '/upload.zip', ['mymap.pk3' => $inner, 'install.txt' => 'copy to etmain', '__MACOSX/._readme.txt' => 'junk']);

    $paths = array_column(R::scan($zip), 'path');

    expect($paths)->toBe(['mymap.pk3/readme_mymap.txt', 'install.txt']);
});

it('converts latin-1 readmes to utf-8 and truncates long ones', function () {
    $zip = wfZip($this->dir . '/a.zip', [
        'readme.txt' => "Gr\xFC\xDFe aus K\xF6ln\r\nZeile 2",
        'big.txt'    => str_repeat('a', 12000),
    ]);

    $c = collect(R::scan($zip))->keyBy('path');

    expect($c['readme.txt']['content'])->toBe("Grüße aus Köln\nZeile 2")
        ->and($c['big.txt']['truncated'])->toBeTrue()
        ->and(strlen($c['big.txt']['content']))->toBe(10000);
});

it('reads 7z archives', function () {
    $src = $this->dir . '/readme.txt';
    file_put_contents($src, 'seven zip readme');
    $archive = $this->dir . '/a.7z';
    exec('7z a -bd ' . escapeshellarg($archive) . ' ' . escapeshellarg($src) . ' 2>&1', $out, $ret);
    if ($ret !== 0) {
        $this->markTestSkipped('7z not available');
    }

    expect(R::scan($archive)[0]['content'] ?? null)->toBe('seven zip readme');
})->skip(fn () => ! is_executable('/usr/bin/7z'), '7z not installed');

it('recognises text files', function (string $name, bool $expected) {
    expect(R::isTextFile($name))->toBe($expected);
})->with([
    ['readme.txt', true], ['README', true], ['Read_Me', true], ['docs/info.nfo', true], ['notes.md', true],
    ['maps/x.bsp', false], ['scripts/x.shader', false], ['__MACOSX/readme.txt', false], ['._readme.txt', false], ['readme.txt.bak', false],
]);

it('only supports archives', function () {
    expect(R::supports('PK3'))->toBeTrue()->and(R::supports('rar'))->toBeTrue()->and(R::supports('lua'))->toBeFalse()->and(R::supports(null))->toBeFalse();
});
