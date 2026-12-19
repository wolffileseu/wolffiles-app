<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Models\FileScreenshot;
use App\Services\ArchiveHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager; // nicht die Facade: Laravel 13 belegt den Container-Key "image" selbst
use Throwable;
use ZipArchive;

/**
 * Dreht automatisch extrahierte Screenshots, die aus einer TGA mit Ursprung
 * unten links stammen, wieder richtig herum (FileAnalyzerService hat bis 1.1.7
 * zusätzlich -flip angewendet).
 *
 * Nur source = levelshot/extracted und nur vor dem Fix erstellte Bilder;
 * vom User hochgeladene Bilder (manual/uploaded) werden nie angefasst.
 * Reparierte Bilder bekommen einen neuen Pfad (fixed_...), dadurch läuft der
 * Befehl gefahrlos mehrfach.
 */
class ScreenshotsFixTgaOrientation extends Command
{
    protected $signature = 'screenshots:fix-tga-orientation
        {--dry-run : Nur anzeigen, nichts ändern}
        {--file=* : Nur diese File-IDs}
        {--limit=0 : Höchstens N Dateien}';

    protected $description = 'Falsch herum gespeicherte TGA-Screenshots (Levelshots) richtig drehen';

    public function handle(): int
    {
        $cutoff = DB::table('settings')->where('key', 'tga_orientation_fix_cutoff')->value('value');
        if (! $cutoff) {
            $this->error('Migration für den TGA-Fix fehlt (settings.tga_orientation_fix_cutoff).');

            return self::FAILURE;
        }

        $query = FileScreenshot::query()
            ->whereIn('source', ['levelshot', 'extracted'])
            ->where('created_at', '<', $cutoff)
            ->where('path', 'not like', '%/fixed\_%')
            ->where(fn ($q) => $q->where('original_name', 'like', '%.tga')->orWhere('original_name', 'like', '%.png'));
        if ($ids = $this->option('file')) {
            $query->whereIn('file_id', $ids);
        }

        $fileIds = (clone $query)->distinct()->orderBy('file_id')->pluck('file_id');
        if ((int) $this->option('limit') > 0) {
            $fileIds = $fileIds->take((int) $this->option('limit'));
        }
        $this->info(count($fileIds) . ' Dateien mit möglichen TGA-Screenshots (vor ' . $cutoff . ')');

        $fixed = 0;
        $checked = 0;
        foreach ($fileIds as $fileId) {
            $file = File::find($fileId);
            if (! $file) continue;

            try {
                $tgas = $this->bottomLeftTgas($file);
            } catch (Throwable $e) {
                $this->warn("#{$fileId}: Archiv nicht lesbar ({$e->getMessage()})");
                continue;
            }
            if ($tgas === []) continue;

            foreach ((clone $query)->where('file_id', $fileId)->get() as $shot) {
                $checked++;
                $stem = strtolower(pathinfo((string) $shot->original_name, PATHINFO_FILENAME));
                $origExt = strtolower(pathinfo((string) $shot->original_name, PATHINFO_EXTENSION));
                $match = $tgas[$stem] ?? null;
                // .png nur, wenn es im Archiv KEIN echtes Bild gleichen Namens gibt
                if ($match !== true || ($origExt === 'png' && isset($tgas['__other__'][$stem]))) {
                    continue;
                }

                $this->line("#{$fileId} {$file->title}: {$shot->original_name}" . ($this->option('dry-run') ? ' (würde gedreht)' : ''));
                if (! $this->option('dry-run')) {
                    $this->flipScreenshot($shot);
                }
                $fixed++;
            }
        }

        $this->info(($this->option('dry-run') ? 'Würde drehen: ' : 'Gedreht: ') . "{$fixed} von {$checked} geprüften Screenshots");

        return self::SUCCESS;
    }

    /**
     * Alle TGA-Dateien im Archiv (auch in enthaltenen pk3s):
     * lowercase Dateiname ohne Endung => true, wenn Ursprung unten links (= wurde fälschlich gedreht).
     * '__other__' sammelt Namen von Nicht-TGA-Bildern.
     */
    private function bottomLeftTgas(File $file): array
    {
        $ext = strtolower((string) $file->file_extension);
        if (! in_array($ext, ['pk3', 'zip', 'rar', '7z'])) {
            return [];
        }

        $tmp = tempnam(sys_get_temp_dir(), 'wf_tgafix_');
        $in = Storage::disk('s3')->readStream($file->file_path);
        if (! $in) {
            return [];
        }
        $out = fopen($tmp, 'w');
        stream_copy_to_stream($in, $out);
        fclose($out);
        fclose($in);

        $result = ['__other__' => []];
        try {
            $archive = new ArchiveHelper($tmp);
            if (! $archive->open()) {
                return [];
            }
            foreach ($archive->listEntries() as $entry) {
                $name = $entry['name'];
                $lower = strtolower($name);
                if (str_ends_with($lower, '.tga')) {
                    $this->addTga($result, $name, (string) $archive->getFromName($name));
                } elseif (preg_match('/\.(png|jpe?g)$/', $lower)) {
                    $result['__other__'][strtolower(pathinfo($name, PATHINFO_FILENAME))] = true;
                } elseif (str_ends_with($lower, '.pk3') && ($entry['size'] ?? 0) < 268435456) {
                    $this->scanPk3((string) $archive->getFromName($name), $result);
                }
            }
            $archive->close();
        } finally {
            @unlink($tmp);
        }

        return $result;
    }

    private function scanPk3(string $data, array &$result): void
    {
        if ($data === '') return;
        $tmp = tempnam(sys_get_temp_dir(), 'wf_tgafix_pk3_');
        file_put_contents($tmp, $data);
        $zip = new ZipArchive();
        if ($zip->open($tmp) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $lower = strtolower($name);
                if (str_ends_with($lower, '.tga')) {
                    $stream = $zip->getStream($name);
                    $header = $stream ? (string) fread($stream, 18) : '';
                    if ($stream) fclose($stream);
                    $this->addTga($result, $name, $header);
                } elseif (preg_match('/\.(png|jpe?g)$/', $lower)) {
                    $result['__other__'][strtolower(pathinfo($name, PATHINFO_FILENAME))] = true;
                }
            }
            $zip->close();
        }
        @unlink($tmp);
    }

    private function addTga(array &$result, string $name, string $header): void
    {
        if (strlen($header) < 18) return;
        $stem = strtolower(pathinfo($name, PATHINFO_FILENAME));
        $bottomLeft = (ord($header[17]) & 0x20) === 0;
        // bei mehreren TGAs gleichen Namens nur sicher, wenn alle unten links sind
        $result[$stem] = ($result[$stem] ?? true) && $bottomLeft;
    }

    private function flipScreenshot(FileScreenshot $shot): void
    {
        $disk = Storage::disk('s3');
        $dir = "screenshots/{$shot->file_id}";
        $uuid = Str::uuid();
        $updates = [];

        foreach (['path' => "fixed_{$uuid}", 'thumbnail_path' => "fixed_thumb_{$uuid}"] as $col => $name) {
            $old = $shot->{$col};
            if (! $old || ($col === 'thumbnail_path' && $old === $shot->path)) continue;
            $data = $disk->get($old);
            if ($data === null) continue;
            $ext = strtolower(pathinfo($old, PATHINFO_EXTENSION)) ?: 'png';
            $img = ImageManager::gd()->read($data)->flip();
            $encoded = $ext === 'png' ? $img->toPng() : $img->toJpeg(90);
            $new = "{$dir}/{$name}.{$ext}";
            $disk->put($new, (string) $encoded); // wie FileUploadService::storeExtractedImage
            $updates[$col] = $new;
        }

        if (($shot->thumbnail_path === $shot->path) && isset($updates['path'])) {
            $updates['thumbnail_path'] = $updates['path'];
        }
        if ($updates === []) return;

        $oldPaths = array_unique(array_filter([$shot->path, $shot->thumbnail_path]));
        $shot->update($updates);
        foreach ($oldPaths as $p) {
            try { $disk->delete($p); } catch (Throwable) {}
        }
    }
}
