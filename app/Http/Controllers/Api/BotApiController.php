<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Services\ArchiveHelper;
use App\Services\Omnibot\Library;
use App\Support\WaypointFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Omni-Bot-Wegpunkte zu einer Map: der Eintrag der Sammlung (/tools/omni-bot) und die Uploads, deren Archiv <map>.way enthält
 * (Nachschlageliste file_waypoints). Der Download liefert nur die Wegpunkt-Dateien als zip –
 * so muss kein Programm RAR/7z selbst entpacken.
 */
class BotApiController extends Controller
{
    private const MAX_ARCHIVE = 60 * 1024 * 1024;

    public function index(string $mapName, Library $library): JsonResponse
    {
        $name = $this->name($mapName);

        return response()->json([
            'map' => $name,
            'collection' => collect(Library::GAMES)->map(fn ($game) => [$game, $library->find($game, $name)])
                ->filter(fn ($x) => $x[1] && $x[1]['state'] !== 'broken')
                ->map(fn ($x) => [
                    'game' => $x[0], 'state' => $x[1]['state'], 'waypoints' => $x[1]['nodes'], 'goals' => $x[1]['goals'],
                    'files' => $x[1]['files'], 'date' => $x[1]['date'] ?? null,
                    'download_url' => route('tools.omnibot.download', ['map' => $x[1]['name'], 'game' => $x[0]]),
                ])->values(),
            'results' => $this->candidates($name)->map(fn (array $c) => [
                'id' => $c['file']->id,
                'title' => $c['file']->title,
                'category' => $c['file']->category?->name,
                'url' => route('files.show', $c['file']),
                'files' => $c['entries'],
                'download_url' => url("/api/v1/bots/{$name}/download?file={$c['file']->id}"),
            ])->values(),
        ]);
    }

    public function download(string $mapName): Response
    {
        $name = $this->name($mapName);
        $c = $this->candidates($name);
        if ($id = (int) request('file')) {
            $c = $c->filter(fn ($x) => $x['file']->id === $id);
        }
        $c = $c->first();
        abort_if(! $c, 404, 'No waypoints for this map.');
        $file = $c['file'];
        abort_if(($file->file_size ?? 0) > self::MAX_ARCHIVE, 413, 'Archive is too large.');

        $data = \Illuminate\Support\Facades\Cache::remember("bots:zip:{$file->id}:{$name}", 86400, fn () => base64_encode($this->extract($file, $c['entries'])));

        return response(base64_decode($data), 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => "attachment; filename=\"{$name}_waypoints.zip\"",
            'X-Wolffiles-File' => (string) $file->id,
        ]);
    }

    /** Nur die Wegpunkt-Dateien aus dem Archiv als zip. */
    private function extract(File $file, array $entries): string
    {
        $tmp = sys_get_temp_dir() . '/bots_' . $file->id . '_' . bin2hex(random_bytes(4));
        @mkdir($tmp, 0700, true);
        try {
            $archive = $tmp . '/src.' . strtolower(pathinfo($file->file_path, PATHINFO_EXTENSION) ?: 'zip');
            file_put_contents($archive, Storage::disk('s3')->get($file->file_path));
            $helper = new ArchiveHelper($archive);
            abort_unless($helper->open(), 422, 'Archive cannot be read.');
            $wanted = array_map('strtolower', $entries);
            $zipPath = $tmp . '/out.zip';
            $zip = new ZipArchive();
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $added = [];
            $max = \App\Services\Omnibot\WayFile::MAX_BYTES; // die Größe in der Liste kann gelogen sein
            foreach ($helper->listEntries() as $e) {
                $base = basename(str_replace('\\', '/', $e['name']));
                $key = strtolower($base);
                if (in_array($key, $wanted, true) && ! isset($added[$key]) && $e['size'] <= $max && ($data = $helper->getFromName($e['name'], $max + 1)) !== null && strlen($data) <= $max) {
                    $zip->addFromString($base, $data);
                    $added[$key] = true;
                }
            }
            $zip->close();
            $helper->close();
            abort_if(! $added, 404, 'Waypoints not found in the archive.');

            return file_get_contents($zipPath);
        } finally {
            foreach (glob($tmp . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
    }

    private function name(string $mapName): string
    {
        return strtolower(preg_replace('/\.(bsp|way)$/i', '', $mapName));
    }

    /** @return Collection<int, array{file: File, entries: array<int, string>}> */
    private function candidates(string $name): Collection
    {
        $entries = WaypointFiles::forMap($name);

        return File::approved()->with('category')->whereIn('id', $entries->keys())
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get(['id', 'title', 'slug', 'category_id', 'file_path', 'file_size', 'status', 'updated_at'])
            ->map(fn (File $f) => ['file' => $f, 'entries' => $entries[$f->id]])
            // Bot-Kategorie zuerst, dann mit Ziel-Datei, dann kleinstes Archiv (Einzel-Map statt Komplettpaket)
            ->sortBy(fn ($c) => [
                str_contains(strtolower($c['file']->category->slug ?? ''), 'bots') ? 0 : 1,
                count($c['entries']) > 1 ? 0 : 1,
                (int) $c['file']->file_size,
            ])
            ->values();
    }
}
