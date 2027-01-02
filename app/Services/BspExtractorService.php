<?php

namespace App\Services;

use Log;
use Exception;
use ZipArchive;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use Throwable;
use App\Models\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\ArchiveHelper;

class BspExtractorService
{
    /**
     * Extract BSP from a file's archive and upload to S3
     * Returns the S3 path to the BSP or null if not found
     */
    public function extract(File $file, ?string $localArchivePath = null): ?string
    {
        $disk = Storage::disk('s3');
        $ext = strtolower($file->file_extension ?? pathinfo($file->file_name, PATHINFO_EXTENSION));

        // Only process archives that could contain maps
        if (!in_array($ext, ['pk3', 'zip', 'rar', '7z'])) {
            return null;
        }

        $tempDir = storage_path("app/temp/bsp-{$file->id}-" . Str::random(6));
        @mkdir($tempDir, 0755, true);

        try {
            // Get the archive file
            if ($localArchivePath && file_exists($localArchivePath)) {
                $archivePath = $localArchivePath;
            } else {
                if (!$file->file_path || !$disk->exists($file->file_path)) {
                    return null;
                }
                $archivePath = $tempDir . '/archive.' . $ext;
                $in = $disk->readStream($file->file_path); // nicht ganz in den Speicher: es gibt Archive mit 2 GB
                $out = fopen($archivePath, 'w');
                stream_copy_to_stream($in, $out);
                fclose($out);
                fclose($in);
            }

            $bspLocalPath = $this->findBsp($archivePath, $ext, $tempDir, $file->map_name);
            if (!$bspLocalPath) return null;

            // Upload BSP to S3
            $mapSlug = Str::slug($file->map_name ?: pathinfo($bspLocalPath, PATHINFO_FILENAME), '_');
            if (empty($mapSlug)) {
                $mapSlug = 'map_' . $file->id;
            }
            $s3BspPath = "bsp/{$file->id}/{$mapSlug}.bsp";

            $disk->put($s3BspPath, fopen($bspLocalPath, 'r'), 'public');

            // Update file record
            $file->update(['bsp_path' => $s3BspPath]);

            // Texturen/Modelle/Shader aus ALLEN pk3s des Archivs (nicht nur der mit der BSP)
            $this->uploadAssets($archivePath, $ext, $file, $tempDir);

            Log::info("BSP extracted [{$file->id}]: {$s3BspPath} (" . round(filesize($bspLocalPath) / 1024) . " KB)");

            return $s3BspPath;

        } catch (Exception $e) {
            Log::warning("BSP extraction failed [{$file->id}]: {$e->getMessage()}");
            return null;
        } finally {
            // Only clean up if we created the temp dir
            if ($localArchivePath !== ($tempDir . '/archive.' . $ext)) {
                $this->cleanDir($tempDir);
            } else {
                $this->cleanDir($tempDir);
            }
        }
    }

    /** Größer ist keine echte Map; schützt vor Archiven, die beim Entpacken die Platte füllen. */
    private const MAX_BSP = 268435456;

    /**
     * Sucht die Map im Archiv, auch lose und in jeder enthaltenen pk3, und legt sie im Arbeitsordner ab.
     * Gelesen wird über die Nummer des Eintrags: Klammern, Leerzeichen und „\\“ in Namen stören dann nicht.
     * Ohne bekannten Kartennamen nur, wenn genau eine Map drin ist, sonst wäre es geraten (Mods, Spielpakete).
     */
    private function findBsp(string $archivePath, string $ext, string $tempDir, ?string $mapName): ?string
    {
        $zips = [$archivePath];
        $found = []; // Name der Map => [Zip oder Ordner, Nummer oder Pfad]
        if (in_array($ext, ['rar', '7z'])) {
            $dir = $tempDir . '/bsp_unpacked';
            $archive = new ArchiveHelper($archivePath);
            $archive->open() && $archive->extractTo($dir . '/');
            $archive->close();
            $zips = [];
            if (is_dir($dir)) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
                    // Eine Verknüpfung im Archiv darf keine Datei des Servers liefern
                    if (!$f->isFile() || $f->isLink()) continue;
                    $type = strtolower($f->getExtension());
                    if ($type === 'pk3') $zips[] = $f->getPathname();
                    if ($type === 'bsp') $found[] = ['name' => $f->getFilename(), 'path' => $f->getPathname()];
                }
            }
            sort($zips, SORT_NATURAL | SORT_FLAG_CASE);
        }

        for ($z = 0; $z < count($zips); $z++) {
            $zip = new ZipArchive();
            if ($zip->open($zips[$z]) !== true) continue;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (str_contains($name, '__MACOSX/')) continue;
                $type = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if ($type === 'bsp') {
                    $found[] = ['name' => basename($name), 'zip' => $zips[$z], 'index' => $i];
                } elseif ($type === 'pk3' && $zips[$z] === $archivePath) {
                    $target = $tempDir . '/inner_' . $i . '.pk3';
                    if (self::copyEntry($zip, $i, $target)) $zips[] = $target;
                }
            }
            $zip->close();
        }

        $clean = fn (string $name) => preg_replace('/[^a-z0-9_-]/', '', strtolower($name));
        $names = array_unique(array_map(fn ($b) => $clean(pathinfo($b['name'], PATHINFO_FILENAME)), $found));
        if (!$found || (!$mapName && count($names) > 1)) return null;
        $hit = $mapName ? array_search($clean($mapName), $names, true) : false;
        $bsp = $found[$hit === false ? 0 : $hit];
        if (isset($bsp['path'])) return filesize($bsp['path']) <= self::MAX_BSP ? $bsp['path'] : null;

        $target = $tempDir . '/' . (Str::slug(pathinfo($bsp['name'], PATHINFO_FILENAME), '_') ?: 'map') . '.bsp';
        $zip = new ZipArchive();
        if ($zip->open($bsp['zip']) !== true) return null;
        try {
            return self::copyEntry($zip, $bsp['index'], $target, self::MAX_BSP) ? $target : null;
        } finally {
            $zip->close();
        }
    }

    /** Schreibt einen Eintrag in eine Datei; false, wenn er leer, kaputt oder größer als $max ist. */
    private static function copyEntry(ZipArchive $zip, int $index, string $target, int $max = 4294967296): bool
    {
        $in = $zip->getStreamIndex($index);
        if (!$in) return false;
        $out = fopen($target, 'w');
        $size = (int) @stream_copy_to_stream($in, $out, $max + 1);
        fclose($out);
        fclose($in);

        return $size > 0 && $size <= $max;
    }

    /**
     * Assets einer Datei neu extrahieren (für ältere Maps / nach Verbesserungen).
     * Gibt die Anzahl hochgeladener Dateien zurück.
     */
    /**
     * @param array<string,bool>|null $only  Nur Bilder mit diesen Stems hochladen (SharedAssetIndex::stem), keine Shader
     * @param array<string,bool>|null $seen  Sammelt die Stems aller Bilder im Archiv
     */
    public function extractAssets(File $file, ?string $localArchivePath = null, ?array $only = null, ?array &$seen = null): int
    {
        $ext = strtolower($file->file_extension ?? pathinfo($file->file_name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pk3', 'zip', 'rar', '7z'])) {
            return 0;
        }

        $tempDir = storage_path("app/temp/assets-{$file->id}-" . Str::random(6));
        @mkdir($tempDir, 0755, true);
        try {
            $archivePath = $localArchivePath;
            if (!$archivePath || !file_exists($archivePath)) {
                $disk = Storage::disk('s3');
                if (!$file->file_path || !$disk->exists($file->file_path)) {
                    return 0;
                }
                $archivePath = $tempDir . '/archive.' . $ext;
                $in = $disk->readStream($file->file_path);
                $out = fopen($archivePath, 'w');
                stream_copy_to_stream($in, $out);
                fclose($out);
                fclose($in);
            }

            return $this->uploadAssets($archivePath, $ext, $file, $tempDir, $only, $seen);
        } finally {
            $this->cleanDir($tempDir);
        }
    }

    /** Ordner, deren Inhalt der 3D-Viewer braucht (Pfad relativ ab diesem Ordner). */
    private const ASSET_DIRS = ['textures', 'models', 'env', 'gfx', 'sprites', 'mapobjects'];

    /**
     * Sammelt alle Quellen (das Archiv selbst + jede enthaltene pk3) und lädt die
     * Assets nach bsp/{id}/assets/ hoch. Spätere pk3s überschreiben frühere
     * (alphabetisch, wie die Engine).
     */
    private function uploadAssets(string $archivePath, string $ext, File $file, string $tempDir, ?array $only = null, ?array &$seen = null): int
    {
        $sources = [];   // lokale Zip-Dateien (pk3 = zip)
        $srcDir = $tempDir . '/asset_sources';
        @mkdir($srcDir, 0755, true);

        $pk3Roots = []; // Quellen, deren Wurzel die Spiel-Wurzel ist (echte pk3s)
        if (in_array($ext, ['pk3', 'zip'])) {
            $sources[] = $archivePath;
            if ($ext === 'pk3') $pk3Roots[$archivePath] = true;
            $zip = new ZipArchive();
            if ($zip->open($archivePath) === true) {
                $names = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $n = $zip->getNameIndex($i);
                    if (str_ends_with(strtolower($n), '.pk3')) $names[] = $n;
                }
                sort($names, SORT_NATURAL | SORT_FLAG_CASE);
                foreach ($names as $i => $n) {
                    $target = $srcDir . '/' . $i . '.pk3';
                    $stream = $zip->getStream($n);
                    if ($stream) {
                        $out = fopen($target, 'w');
                        stream_copy_to_stream($stream, $out);
                        fclose($out);
                        fclose($stream);
                        $sources[] = $target;
                        $pk3Roots[$target] = true;
                    }
                }
                $zip->close();
            }
        } else {
            // rar / 7z: EINMAL komplett entpacken (ArchiveHelper::getFromName entpackt pro
            // Datei neu – bei Paketen mit tausenden Texturen viel zu langsam), dann lose
            // Assets in ein temporäres Zip packen (erste Quelle) und enthaltene pk3s danach.
            try {
                $archive = new ArchiveHelper($archivePath);
                if ($archive->open()) {
                    $exDir = $srcDir . '/_extracted';
                    $archive->extractTo($exDir . '/');
                    $archive->close();

                    $pk3s = [];
                    $loose = $srcDir . '/_loose.zip';
                    $lz = new ZipArchive();
                    $looseCount = 0;
                    if (is_dir($exDir) && $lz->open($loose, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($exDir, \FilesystemIterator::SKIP_DOTS));
                        foreach ($it as $f) {
                            if (! $f->isFile() || $f->isLink()) continue;
                            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($exDir) + 1));
                            if (str_ends_with(strtolower($rel), '.pk3')) {
                                $pk3s[$rel] = $f->getPathname();
                            } elseif (self::assetRelativePath($rel) !== null && $f->getSize() > 0 && $f->getSize() <= 33554432) {
                                $lz->addFile($f->getPathname(), $rel);
                                $looseCount++;
                            }
                        }
                        $lz->close();
                        if ($looseCount > 0) $sources[] = $loose;
                    }
                    uksort($pk3s, fn ($a, $b) => strnatcasecmp($a, $b));
                    foreach (array_values($pk3s) as $path) {
                        $sources[] = $path;
                        $pk3Roots[$path] = true;
                    }
                }
            } catch (Throwable $e) {
                Log::warning("Asset extraction rar/7z [{$file->id}]: {$e->getMessage()}");
            }
        }

        $hasConvert = !empty(trim(shell_exec('which convert 2>/dev/null') ?? ''));
        $disk = Storage::disk('s3');
        $basePath = "bsp/{$file->id}/assets";
        $uploaded = 0;
        $keys = [];

        foreach ($sources as $source) {
            $zip = new ZipArchive();
            if ($zip->open($source) !== true) continue;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', $zip->getNameIndex($i));
                $rel = self::assetRelativePath($name, isset($pk3Roots[$source]));
                if ($rel === null) continue;

                $stat = $zip->statIndex($i);
                if (($stat['size'] ?? 0) === 0 || ($stat['size'] ?? 0) > 33554432) continue;

                if ($seen !== null || $only !== null) {
                    $isImage = (bool) preg_match('/\.(png|jpe?g|tga)$/i', $rel);
                    $stem = $isImage ? SharedAssetIndex::stem($rel) : null;
                    if ($stem !== null && $seen !== null) $seen[$stem] = true;
                    // Shader, Modelle und Lichtkarten immer mitnehmen (andere Maps verweisen auf ihre Shader, siehe SharedShaderIndex)
                    $always = preg_match('/\.(shader|md3|skin)$/i', $rel) || self::isLightmap($rel);
                    if ($only !== null && ! $always && ($stem === null || ! isset($only[$stem]))) continue;
                }

                $data = $zip->getFromIndex($i);
                if ($data === false || $data === '') continue;

                $fileExt = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                if ($fileExt === 'tga' && $hasConvert) {
                    [$data, $newExt] = $this->convertTga($data, $tempDir, self::isLightmap($rel)) ?? [$data, 'tga'];
                    $rel = preg_replace('/\.tga$/i', '.' . $newExt, $rel);
                    $fileExt = $newExt;
                }

                if (!in_array($fileExt, ['jpg', 'jpeg', 'png', 'tga', 'shader', 'md3', 'skin'])) continue;

                try {
                    $disk->put("{$basePath}/{$rel}", $data, 'public');
                    $keys[] = "{$basePath}/{$rel}";
                    $uploaded++;
                } catch (Throwable $e) {
                    Log::warning("Asset upload failed [{$file->id}/{$rel}]: {$e->getMessage()}");
                }
            }
            $zip->close();
        }

        MapAssetIndex::forget($file->id);
        ShaderResolver::forgetMap($file->id);
        // Fehlend-Meldungen, die der Viewer waehrend des Entpackens gespeichert hat, neu pruefen
        try {
            app(TextureResolutionChecker::class)->recheckAll($file->id);
        } catch (Throwable $e) {
            Log::warning("Missing-texture recheck failed [{$file->id}]: {$e->getMessage()}");
        }
        try {
            SharedAssetIndex::add($file->id, $keys);
        } catch (Throwable $e) {
            Log::warning("Shared asset index update failed [{$file->id}]: {$e->getMessage()}");
        }
        Log::info("Assets extracted [{$file->id}]: {$uploaded} files from " . count($sources) . ' source(s)');

        return $uploaded;
    }

    /**
     * "etmain/textures/foo/bar.jpg" -> "textures/foo/bar.jpg"; Shader aus scripts/.
     * In einer echten pk3 ($pk3Root) ist die Wurzel die Spiel-Wurzel: dort zählt jedes Bild,
     * auch in eigenen Ordnern wie "eu_textures/" oder "levelshots/", auf die Shader verweisen.
     * null = kein Asset für den Viewer.
     */
    public static function assetRelativePath(string $name, bool $pk3Root = false): ?string
    {
        if ($name === '' || str_ends_with($name, '/') || str_contains($name, '__MACOSX/') || str_contains($name, '..')) {
            return null;
        }
        if ($pk3Root && str_contains(ltrim($name, '/'), '/') && preg_match('/\.(jpe?g|png|tga)$/i', $name)) {
            return ltrim($name, '/');
        }
        $lower = strtolower($name);
        foreach (self::ASSET_DIRS as $dir) {
            $pos = str_starts_with($lower, $dir . '/') ? 0 : strpos($lower, '/' . $dir . '/');
            if ($pos !== false) {
                return ltrim(substr($name, $pos), '/');
            }
        }
        if (preg_match('#(^|/)(scripts/[^/]+\.shader)$#i', $name, $m)) {
            return $m[2];
        }

        return null;
    }

    /** Lichtkarte? Sie wird viermal heller gezeichnet, in einem JPG sähe man dann bunte Flecken. */
    public static function isLightmap(string $rel): bool
    {
        return (bool) preg_match('#^maps/[^/]+/lm_\d+\.#i', $rel);
    }

    /**
     * TGA -> PNG (mit Alpha, 32 bit, oder $lossless) bzw. JPG (24 bit). Ohne -flip: ImageMagick
     * wertet die Ausrichtung im TGA-Header selbst aus.
     *
     * @return array{0: string, 1: string}|null [Daten, Endung]
     */
    private function convertTga(string $data, string $tempDir, bool $lossless = false): ?array
    {
        $hasAlpha = strlen($data) >= 18 && (ord($data[16]) === 32 || (ord($data[17]) & 0x0F) > 0);
        $in = $tempDir . '/' . Str::random(12) . '.tga';
        $outExt = $hasAlpha || $lossless ? 'png' : 'jpg';
        $out = $in . '.' . $outExt;
        file_put_contents($in, $data);
        try {
            $cmd = $outExt === 'png'
                ? sprintf('convert %s PNG32:%s 2>/dev/null', escapeshellarg($in), escapeshellarg($out))
                : sprintf('convert %s -quality 90 JPG:%s 2>/dev/null', escapeshellarg($in), escapeshellarg($out)); // Format explizit, sonst bleibt bei "x.tga.jpg" TGA
            exec($cmd, $o, $ret);
            if ($ret === 0 && is_file($out) && filesize($out) > 0) {
                $bytes = file_get_contents($out);
                // Nur übernehmen, wenn wirklich PNG/JPEG herauskam (ImageMagick ohne
                // JPEG-Modul schreibt sonst stillschweigend wieder TGA)
                $magic = $outExt === 'png' ? "\x89PNG" : "\xFF\xD8";
                if (str_starts_with($bytes, $magic)) {
                    return [$bytes, $outExt];
                }
            }

            return null;
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    private function cleanDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? @rmdir($file->getRealPath()) : @unlink($file->getRealPath());
        }
        @rmdir($dir);
    }
}
