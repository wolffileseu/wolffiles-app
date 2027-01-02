<?php

use App\Models\File;
use App\Services\BspExtractorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

beforeEach(function () {
    createFileTables();
    createFileRelationTables();
    Storage::fake('s3');
    $this->dir = sys_get_temp_dir().'/mapextract-'.uniqid();
    mkdir($this->dir);
});
afterEach(fn () => Illuminate\Support\Facades\File::deleteDirectory($this->dir));

/** Zip mit Einträgen [Name => Inhalt]; gibt die Bytes zurück. */
function mapZip(array $entries): string
{
    $path = tempnam(sys_get_temp_dir(), 'mz');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    array_walk($entries, fn ($data, $name) => $zip->addFromString($name, $data));
    $zip->close();

    return tap(file_get_contents($path), fn () => unlink($path));
}

function mapFile(string $name, string $bytes, ?string $mapName): File
{
    Storage::disk('s3')->put("files/{$name}", $bytes);
    DB::table('files')->insert(['id' => $id = random_int(1000, 999999999), 'title' => 'Map', 'slug' => 'map', 'file_path' => "files/{$name}", 'file_name' => $name, 'file_extension' => pathinfo($name, PATHINFO_EXTENSION), 'map_name' => $mapName, 'created_at' => now(), 'updated_at' => now()]);

    return File::find($id);
}

it('finds the map whatever the archive looks like', function (string $name, Closure $entries, ?string $mapName, ?string $path) {
    $file = mapFile($name, mapZip($entries()), $mapName);
    $path = $path ? str_replace('/1/', "/{$file->id}/", $path) : null;
    expect(app(BspExtractorService::class)->extract($file))->toBe($path)->and($file->fresh()->bsp_path)->toBe($path);
    if ($path) {
        expect(Storage::disk('s3')->get($path))->toBe('richtig');
    }
    expect(glob(storage_path("app/temp/bsp-{$file->id}-*")))->toBe([]);
})->with([
    'pk3' => ['a.pk3', fn () => ['maps/a.bsp' => 'richtig'], 'a', 'bsp/1/a.bsp'],
    'Wegpunkte zuerst' => ['Midnight B3.zip', fn () => ['midnight_b3 waypoints.pk3' => mapZip(['midnight_b3.way' => 'x']), 'midnight_b3.pk3' => mapZip(['maps/midnight_b3.bsp' => 'richtig'])], 'midnight_b3', 'bsp/1/midnight_b3.bsp'],
    'Klammern' => ['[TANC]Toilet.zip', fn () => ['[TANC]Toilet[1.1].pk3' => mapZip(['maps/[TANC]Toilet[1.1].bsp' => 'richtig'])], '[TANC]Toilet[1.1]', 'bsp/1/tanctoilet11.bsp'],
    'Windows-Pfade' => ['f.pk3', fn () => ['maps\\f.bsp' => 'richtig'], 'f', 'bsp/1/f.bsp'],
    'lose im Zip' => ['j.zip', fn () => ['etmain/maps/j.bsp' => 'richtig'], 'j', 'bsp/1/j.bsp'],
    'ohne Kartennamen' => ['k.zip', fn () => ['k.pk3' => mapZip(['k.bsp' => 'richtig'])], null, 'bsp/1/k.bsp'],
    'die richtige von zweien' => ['l.zip', fn () => ['a.pk3' => mapZip(['maps/a.bsp' => 'falsch']), 'l.pk3' => mapZip(['maps/b.bsp' => 'falsch', 'maps/L.BSP' => 'richtig'])], 'l', 'bsp/1/l.bsp'],
    'Mod mit vielen Maps' => ['mod.zip', fn () => ['mod.pk3' => mapZip(['maps/a.bsp' => 'x', 'maps/b.bsp' => 'y'])], null, null],
    'keine Map' => ['n.zip', fn () => ['n.pk3' => mapZip(['readme.txt' => 'x'])], 'n', null],
    'kaputt' => ['o.zip', fn () => ['o.pk3' => 'kein Archiv'], 'o', null],
]);

it('reads 7z archives, but follows no link in them', function () {
    file_put_contents("{$this->dir}/etl_ice.pk3", mapZip(['maps/etl_ice.bsp' => 'richtig']));
    file_put_contents("{$this->dir}/geheim.txt", 'geheim');
    symlink("{$this->dir}/geheim.txt", "{$this->dir}/a.bsp");
    (new Process(['7z', 'a', '-snl', 'x.7z', 'etl_ice.pk3', 'a.bsp'], $this->dir))->mustRun();
    $file = mapFile('etl_ice.7z', file_get_contents("{$this->dir}/x.7z"), 'etl_ice');
    expect(app(BspExtractorService::class)->extract($file))->toBe("bsp/{$file->id}/etl_ice.bsp")->and(Storage::disk('s3')->get("bsp/{$file->id}/etl_ice.bsp"))->toBe('richtig');
})->skip(fn () => trim((string) shell_exec('which 7z')) === '', '7z fehlt');
