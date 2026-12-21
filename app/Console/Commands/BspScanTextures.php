<?php

namespace App\Console\Commands;

use App\Http\Controllers\TexProxyController;
use App\Models\File;
use App\Models\MissingTexture;
use App\Models\Setting;
use App\Services\TextureResolutionChecker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Prüft für jede Map alle Texturen aus der BSP (Shader-Lump), ohne dass jemand die Map
 * im 3D-Viewer öffnen muss. Nicht auflösbare Texturen landen wie Viewer-Fehltreffer in
 * missing_textures (Pfad "{shader}.jpg" – so fragt der Viewer an).
 * Liest pro Map nur Header + Shader-Lump per HTTP-Range (wenige KB statt der ganzen BSP).
 */
class BspScanTextures extends Command
{
    private const SCANNED_KEY = 'bsp_textures_scanned';

    protected $signature = 'bsp:scan-textures
        {--file=* : Nur diese File-IDs}
        {--only-new : Nur Maps, die noch nie gescannt wurden}
        {--limit=0 : Höchstens N Maps}';

    protected $description = 'Alle Map-Texturen aus den BSPs prüfen und fehlende in missing_textures eintragen';

    public function handle(TextureResolutionChecker $checker): int
    {
        $scanned = Setting::get(self::SCANNED_KEY, []);
        $scanned = is_array($scanned) ? array_flip(array_map('intval', $scanned)) : [];

        $query = File::query()->whereNotNull('bsp_path')->where('status', 'approved')->orderBy('id');
        if ($ids = $this->option('file')) {
            $query->whereIn('id', $ids);
        }
        $files = $query->get(['id', 'title', 'bsp_path', 'game']);
        if ($this->option('only-new')) {
            $files = $files->reject(fn ($f) => isset($scanned[$f->id]))->values();
        }
        if ((int) $this->option('limit') > 0) {
            $files = $files->take((int) $this->option('limit'));
        }

        $before = MissingTexture::where('resolved', false)->count();
        $this->info(count($files) . " Maps prüfen (bisher {$before} offene fehlende Texturen)");

        $newMissing = 0;
        $mapsWithMissing = 0;
        $errors = 0;
        foreach ($files as $i => $file) {
            try {
                $names = $this->shaderNames($file->bsp_path);
            } catch (Throwable $e) {
                $errors++;
                $this->warn("#{$file->id} {$file->title}: {$e->getMessage()}");
                $scanned[$file->id] = true;
                continue;
            }

            $miss = 0;
            foreach ($names as $name) {
                if (TexProxyController::isToolTexture($name) || self::isHelperShader($name)) continue;
                $path = $name . '.jpg';
                if ($checker->canResolve($file->id, $path, $file->game) !== null) continue;

                $row = MissingTexture::firstOrNew(['file_id' => $file->id, 'texture_path' => $path]);
                if (! $row->exists) {
                    $row->game = $file->game;
                    $row->first_seen_at = now();
                    $row->last_seen_at = now();
                    $row->request_count = 0;
                    $row->notes = '[bsp-scan]';
                    try {
                        $row->save();
                        $newMissing++;
                    } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                        // gleicher Pfad in anderer Schreibweise (Kollation) schon eingetragen
                    }
                }
                $miss++;
            }
            if ($miss > 0) $mapsWithMissing++;

            $scanned[$file->id] = true;
            if (($i + 1) % 100 === 0) {
                Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');
                $this->line(sprintf('[%d/%d] %d neue fehlende Texturen bisher', $i + 1, count($files), $newMissing));
            }
        }
        Setting::set(self::SCANNED_KEY, array_keys($scanned), 'json', 'assets');

        $after = MissingTexture::where('resolved', false)->count();
        $this->info("Fertig: {$mapsWithMissing} Maps mit fehlenden Texturen, {$newMissing} neu eingetragen, {$errors} BSPs nicht lesbar");
        $this->info("Offene fehlende Texturen: {$before} → {$after}");

        return self::SUCCESS;
    }

    /**
     * Shader, die im Spiel nie als Bild gezeichnet werden und die der Viewer auch nicht anfragt
     * (Abgleich mit echten Viewer-Läufen): alles unter textures/common/ (Clip, Objective,
     * Fenceclip …) und Terrain-Hilfsshader für q3map_alphaMod.
     */
    public static function isHelperShader(string $name): bool
    {
        $n = strtolower(str_replace('\\', '/', $name));

        return str_starts_with($n, 'textures/common/') || str_contains($n, 'alphamod');
    }

    /** Shader-/Texturnamen aus dem BSP (Lump 1, je 72 Byte: name[64], flags, contents). */
    private function shaderNames(string $bspPath): array
    {
        $header = $this->range($bspPath, 0, 143);
        if (strlen($header) < 144 || substr($header, 0, 4) !== 'IBSP') {
            throw new \RuntimeException('kein IBSP-Header');
        }
        $lump = unpack('Voffset/Vlength', substr($header, 8 + 1 * 8, 8));
        if ($lump['length'] <= 0 || $lump['length'] % 72 !== 0 || $lump['length'] > 72 * 20000) {
            throw new \RuntimeException('ungültiger Shader-Lump');
        }
        $data = $this->range($bspPath, $lump['offset'], $lump['offset'] + $lump['length'] - 1);

        $names = [];
        for ($o = 0; $o + 72 <= strlen($data); $o += 72) {
            $name = rtrim(substr($data, $o, 64), "\0");
            $name = trim(str_replace('\\', '/', strstr($name . "\0", "\0", true)));
            if ($name !== '') $names[strtolower($name)] = $name;
        }

        return array_values($names);
    }

    private function range(string $key, int $from, int $to): string
    {
        $disk = Storage::disk('s3');
        $result = $disk->getClient()->getObject([
            'Bucket' => config('filesystems.disks.s3.bucket'),
            'Key' => $disk->path($key),
            'Range' => "bytes={$from}-{$to}",
        ]);

        return (string) $result['Body'];
    }
}
