<?php

namespace App\Services;

use App\Models\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Findet alle Text-/Readme-Dateien in einem Upload (pk3, zip, rar, 7z – auch
 * pk3-Dateien innerhalb eines zip/rar/7z) und schlägt die passendste vor.
 *
 * Kandidat: ['path' => 'maps.pk3/readme.txt', 'size' => int, 'content' => string, 'truncated' => bool]
 */
class ReadmeCandidateService
{
    public const ARCHIVE_EXTENSIONS = ['pk3', 'zip', 'rar', '7z'];
    public const TEXT_EXTENSIONS = ['txt', 'md', 'nfo', 'diz', 'readme', '1st'];
    public const MAX_CANDIDATES = 40;
    public const MAX_TEXT_BYTES = 524288;      // größere "Textdateien" ignorieren
    public const MAX_CONTENT_BYTES = 10000;    // wie bisher readme_content
    public const MAX_NESTED_PK3_BYTES = 268435456;
    public const MAX_SCAN_FILE_BYTES = 1073741824; // > 1 GB: kein Download für die Auswahl

    public static function supports(?string $extension): bool
    {
        return in_array(strtolower((string) $extension), self::ARCHIVE_EXTENSIONS, true);
    }

    public static function cacheKey(File $file): string
    {
        return 'file:' . $file->id . ':text-candidates:' . md5($file->file_path . '|' . $file->file_hash);
    }

    /** Kandidaten einer gespeicherten Datei (S3), gecacht. */
    public static function forFile(File $file): array
    {
        return Cache::remember(self::cacheKey($file), now()->addHours(6), function () use ($file) {
            if (! self::supports($file->file_extension) || (int) $file->file_size > self::MAX_SCAN_FILE_BYTES) {
                return [];
            }

            $tmp = tempnam(sys_get_temp_dir(), 'wf_readme_');
            try {
                $in = Storage::disk('s3')->readStream($file->file_path);
                if (! $in) {
                    return [];
                }
                $out = fopen($tmp, 'w');
                stream_copy_to_stream($in, $out);
                fclose($out);
                fclose($in);

                return self::scan($tmp);
            } finally {
                @unlink($tmp);
            }
        });
    }

    /** Ergebnis eines Scans für die Datei merken (z. B. aus dem Analyse-Job). */
    public static function remember(File $file, array $candidates): void
    {
        Cache::put(self::cacheKey($file), $candidates, now()->addHours(6));
    }

    /** Alle Text-Kandidaten eines lokalen Archivs, bester zuerst. */
    public static function scan(string $localPath): array
    {
        $candidates = [];
        $archive = new ArchiveHelper($localPath);
        try {
            if (! $archive->open()) {
                return [];
            }
            foreach ($archive->listEntries() as $entry) {
                if (count($candidates) >= self::MAX_CANDIDATES) {
                    break;
                }
                $name = $entry['name'];
                $size = (int) ($entry['size'] ?? 0);

                if (self::isTextFile($name) && $size <= self::MAX_TEXT_BYTES) {
                    $data = $archive->getFromName($name);
                    if ($data !== null && $data !== false && trim($data) !== '') {
                        $candidates[] = self::candidate($name, $data);
                    }
                } elseif (str_ends_with(strtolower($name), '.pk3') && $size <= self::MAX_NESTED_PK3_BYTES) {
                    $data = $archive->getFromName($name);
                    if ($data) {
                        foreach (self::scanNestedPk3($data, self::clean($name)) as $c) {
                            if (count($candidates) < self::MAX_CANDIDATES) {
                                $candidates[] = $c;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
        } finally {
            try {
                $archive->close();
            } catch (Throwable) {
            }
        }

        return self::rank($candidates);
    }

    /** Index des besten Kandidaten (nach rank() immer 0) oder null. */
    public static function best(array $candidates): ?array
    {
        return self::rank($candidates)[0] ?? null;
    }

    public static function isTextFile(string $name): bool
    {
        $base = basename(str_replace('\\', '/', $name));
        if ($base === '' || str_starts_with($base, '._') || str_contains($name, '__MACOSX/')) {
            return false;
        }
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));

        return in_array($ext, self::TEXT_EXTENSIONS, true)
            || ($ext === '' && preg_match('/^read[\s_-]?me/i', $base));
    }

    /** Je höher, desto eher „die“ Readme. readme.txt im Hauptordner gewinnt. */
    public static function score(string $path): int
    {
        $parts = explode('/', str_replace('\\', '/', $path));
        $base = strtolower(end($parts));
        $name = pathinfo($base, PATHINFO_FILENAME);
        $ext = pathinfo($base, PATHINFO_EXTENSION);

        $score = match (true) {
            $base === 'readme.txt'                          => 100,
            $name === 'readme'                              => 90,
            (bool) preg_match('/^read[\s_-]?me/', $base)    => 80,
            str_contains($base, 'readme')                   => 70,
            str_contains($base, 'changelog') || str_contains($base, 'license') || str_contains($base, 'gpl') => 10,
            $ext === 'txt'                                  => 40,
            default                                         => 30,
        };

        // tiefer verschachtelt (Unterordner, pk3 im Archiv) = etwas weniger
        return $score * 10 - (count($parts) - 1);
    }

    public static function rank(array $candidates): array
    {
        usort($candidates, fn ($a, $b) => [self::score($b['path']), strlen($a['path'])] <=> [self::score($a['path']), strlen($b['path'])]);

        return array_values($candidates);
    }

    private static function scanNestedPk3(string $data, string $prefix): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wf_pk3_');
        $out = [];
        try {
            file_put_contents($tmp, $data);
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) {
                return [];
            }
            for ($i = 0; $i < $zip->numFiles && count($out) < self::MAX_CANDIDATES; $i++) {
                $name = $zip->getNameIndex($i);
                $stat = $zip->statIndex($i);
                if (! self::isTextFile($name) || ($stat['size'] ?? 0) > self::MAX_TEXT_BYTES) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content !== false && trim($content) !== '') {
                    $out[] = self::candidate($name, $content, $prefix . '/');
                }
            }
            $zip->close();
        } finally {
            @unlink($tmp);
        }

        return $out;
    }

    private static function candidate(string $name, string $data, string $prefix = ''): array
    {
        $text = self::clean($data);
        $truncated = strlen($text) > self::MAX_CONTENT_BYTES;

        return [
            'path'      => $prefix . self::clean($name),
            'size'      => strlen($data),
            'content'   => $truncated ? mb_strcut($text, 0, self::MAX_CONTENT_BYTES, 'UTF-8') : $text,
            'truncated' => $truncated,
        ];
    }

    /** Wie FileAnalyzerService::sanitizeString: alte Readmes sind oft Latin-1/CP1252. */
    public static function clean(string $str): string
    {
        $str = str_replace("\0", '', $str);
        if (! mb_check_encoding($str, 'UTF-8')) {
            $str = mb_convert_encoding($str, 'UTF-8', 'Windows-1252');
        }
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $str);

        return Str::of($clean === false ? preg_replace('/[\x80-\xFF]/', '?', $str) : $clean)
            ->replace(["\r\n", "\r"], "\n")
            ->toString();
    }
}
