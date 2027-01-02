<?php

namespace App\Services;

use App\Models\Setting;
use Aws\Exception\MultipartUploadException;
use Aws\Multipart\UploadState;
use Aws\S3\Exception\S3Exception;
use Aws\S3\MultipartUploader;
use Aws\S3\S3ClientInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * Komplett-Archiv aller freigegebenen Dateien als ein ZIP auf S3.
 *
 * - Wird nachts (00:00) gebaut, aber nur wenn sich am Datei-Bestand etwas geändert hat
 *   (Fingerprint über id/Pfad/Größe/Name/Kategorie aller freigegebenen Dateien).
 * - Dateien sind schon gepackt (pk3/zip/rar) → ZIP im STORE-Modus, ohne Kompression.
 * - Der Download läuft über einen geheimen Link /archive/{token}; das S3-Objekt liegt
 *   privat unter einem zufälligen Pfad und wird nur per zeitlich begrenzter URL ausgeliefert.
 * - Das vorherige ZIP bleibt bis zum nächsten Neubau liegen, damit laufende Downloads
 *   (signierte URL gilt 12 h) nicht abbrechen.
 */
class FullArchiveService
{
    public const STATE_KEY = 'full_archive_state';
    public const TOKEN_KEY = 'full_archive_token';
    public const REQUEST_KEY = 'full_archive_rebuild_requested';
    public const DOWNLOADS_KEY = 'full_archive_downloads';

    private const PART_SIZE = 128 * 1024 * 1024; // 128 MB → 172 GB ≈ 1400 Teile (Limit 10.000)
    private const UPLOAD_TRIES = 6;
    private const UPLOAD_CACHE = 'full-archive:upload';

    public function state(): array
    {
        $s = Setting::get(self::STATE_KEY);

        return is_array($s) ? $s : [];
    }

    public function token(): string
    {
        $t = (string) Setting::get(self::TOKEN_KEY, '');
        if ($t === '') {
            $t = $this->regenerateToken();
        }

        return $t;
    }

    public function regenerateToken(): string
    {
        $t = Str::random(40);
        Setting::set(self::TOKEN_KEY, $t, 'string', 'archive');

        return $t;
    }

    public function checkToken(string $token): bool
    {
        $t = (string) Setting::get(self::TOKEN_KEY, '');

        return $t !== '' && hash_equals($t, $token);
    }

    public function link(): string
    {
        return route('archive.full', ['token' => $this->token()]);
    }

    public function requestRebuild(): void
    {
        Setting::set(self::REQUEST_KEY, '1', 'boolean', 'archive');
    }

    public function rebuildRequested(): bool
    {
        return (bool) Setting::get(self::REQUEST_KEY, false);
    }

    public function isBuilding(): bool
    {
        return Cache::has('full-archive:building');
    }

    public function countDownload(): void
    {
        Setting::set(self::DOWNLOADS_KEY, (string) ((int) Setting::get(self::DOWNLOADS_KEY, 0) + 1), 'integer', 'archive');
    }

    public function downloadUrl(): ?string
    {
        $state = $this->state();
        if (empty($state['key'])) {
            return null;
        }
        $name = 'wolffiles-archive-' . Carbon::parse($state['built_at'])->format('Y-m-d') . '.zip';

        return Storage::disk('s3')->temporaryUrl($state['key'], now()->addHours(12), [
            'ResponseContentDisposition' => 'attachment; filename="' . $name . '"',
            'ResponseContentType' => 'application/zip',
        ]);
    }

    /** Fingerprint + Größe des aktuellen Bestands (ohne Dateien zu lesen). */
    public function inventory(): array
    {
        $ctx = hash_init('sha1');
        $count = 0;
        $bytes = 0;
        $this->filesQuery()->chunk(2000, function ($rows) use ($ctx, &$count, &$bytes) {
            foreach ($rows as $r) {
                hash_update($ctx, "{$r->id}|{$r->file_path}|{$r->file_size}|{$r->file_hash}|{$r->file_name}|{$r->category_id}\n");
                $count++;
                $bytes += (int) $r->file_size;
            }
        });

        return ['fingerprint' => hash_final($ctx), 'files' => $count, 'bytes' => $bytes];
    }

    /**
     * @return string built|unchanged|locked
     */
    public function build(bool $force = false, ?callable $progress = null): string
    {
        $lock = Cache::lock('full-archive:build', 12 * 3600);
        if (! $lock->get()) {
            return 'locked';
        }

        $tmp = null;
        try {
            $inv = $this->inventory();
            $state = $this->state();
            $disk = Storage::disk('s3');

            if (! $force && ($state['fingerprint'] ?? null) === $inv['fingerprint']
                && ! empty($state['key']) && $disk->exists($state['key'])) {
                Setting::set(self::REQUEST_KEY, '0', 'boolean', 'archive');

                return 'unchanged';
            }

            Cache::put('full-archive:building', now()->toIso8601String(), 12 * 3600);

            $dir = storage_path('app/full-archive');
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            foreach (glob($dir . '/*.zip') ?: [] as $old) {
                @unlink($old); // Reste eines abgebrochenen Laufs
            }
            $need = (int) ($inv['bytes'] * 1.02) + 5 * 1024 ** 3;
            $free = (int) disk_free_space($dir);
            if ($free < $need) {
                throw new RuntimeException(sprintf('Zu wenig Speicherplatz: %.1f GB frei, %.1f GB nötig', $free / 1024 ** 3, $need / 1024 ** 3));
            }

            $tmp = $dir . '/build-' . Str::random(8) . '.zip';
            [$files, $missing] = $this->writeZip($tmp, $progress);
            $size = filesize($tmp);

            $key = 'archive/full/' . Str::random(32) . '/wolffiles-archive-' . now()->format('Y-m-d-His') . '.zip';
            $progress && $progress('upload', 0, 0, "Upload {$this->gb($size)} nach S3 …");
            $this->upload($tmp, $key);

            // ZIP von vor zwei Läufen löschen, das letzte bleibt für laufende Downloads.
            if (! empty($state['previous_key'])) {
                $this->deleteKey($state['previous_key']);
            }

            Setting::set(self::STATE_KEY, [
                'key' => $key,
                'previous_key' => $state['key'] ?? null,
                'fingerprint' => $inv['fingerprint'],
                'files' => $files,
                'missing' => $missing,
                'size' => $size,
                'built_at' => now()->toIso8601String(),
            ], 'json', 'archive');
            Setting::set(self::REQUEST_KEY, '0', 'boolean', 'archive');

            Log::info('Full archive built', ['key' => $key, 'files' => $files, 'missing' => count($missing), 'size' => $size]);

            return 'built';
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
            Cache::forget('full-archive:building');
            $lock->release();
        }
    }

    /** @return array{0:int,1:array<int,string>} [Anzahl Dateien im ZIP, fehlende Dateien] */
    private function writeZip(string $path, ?callable $progress): array
    {
        $out = fopen($path, 'wb');
        $zip = new ZipStream(
            outputStream: $out,
            sendHttpHeaders: false,
            defaultCompressionMethod: CompressionMethod::STORE,
            defaultEnableZeroHeader: true,
            enableZip64: true,
        );

        $categories = DB::table('categories')->get(['id', 'name', 'parent_id'])->keyBy('id');
        $catPath = function (?int $id) use ($categories): string {
            $parts = [];
            $guard = 0;
            while ($id && isset($categories[$id]) && $guard++ < 10) {
                array_unshift($parts, $this->clean((string) $categories[$id]->name) ?: 'Category-' . $id);
                $id = $categories[$id]->parent_id;
            }

            return $parts ? implode('/', $parts) : 'Uncategorized';
        };

        $disk = Storage::disk('s3');
        $total = $this->filesQuery()->count();
        $done = 0;
        $added = 0;
        $missing = [];
        $used = [];
        $index = "id;category;file;size;url\n";

        $this->filesQuery()->chunk(500, function ($rows) use ($zip, $disk, $catPath, $total, $progress, &$done, &$added, &$missing, &$used, &$index) {
            foreach ($rows as $r) {
                $done++;
                $name = $this->clean((string) ($r->file_name ?: basename((string) $r->file_path))) ?: "file-{$r->id}";
                $entry = $catPath($r->category_id ? (int) $r->category_id : null) . '/' . $name;
                if (isset($used[strtolower($entry)])) {
                    $dot = strrpos($name, '.');
                    $entry = $catPath($r->category_id ? (int) $r->category_id : null) . '/'
                        . ($dot ? substr($name, 0, $dot) . "-{$r->id}" . substr($name, $dot) : "{$name}-{$r->id}");
                }

                $stream = $r->file_path ? $disk->readStream($r->file_path) : null;
                if (! $stream) {
                    $missing[] = "#{$r->id} {$r->file_path}";
                    continue;
                }
                try {
                    $zip->addFileFromStream(
                        fileName: $entry,
                        stream: $stream,
                        lastModificationDateTime: new \DateTimeImmutable($r->published_at ?: $r->created_at ?: 'now'),
                    );
                    $used[strtolower($entry)] = true;
                    $added++;
                    $index .= "{$r->id};" . str_replace(';', ',', $entry) . ";{$r->file_size};" . url('/files/' . $r->slug) . "\n";
                } catch (\Throwable $e) {
                    // Ein halb geschriebener Eintrag macht das ZIP kaputt → ganzen Lauf abbrechen.
                    throw new RuntimeException("Datei #{$r->id} ({$r->file_path}) konnte nicht gelesen werden: " . $e->getMessage(), 0, $e);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                $progress && $progress('zip', $done, $total, $entry);
            }
        });

        $zip->addFile('_index.csv', $index);
        if ($missing) {
            $zip->addFile('_missing.txt', "Diese Dateien fehlen auf dem Speicher und sind nicht enthalten:\n" . implode("\n", $missing) . "\n");
        }
        $zip->finish();
        fclose($out);

        return [$added, $missing];
    }

    /**
     * Rund 1500 Teile: Scheitert eines davon, werden nur die fehlenden nachgeladen. Klappt es gar nicht, wird der
     * Upload verworfen. Sonst bleiben die Teile unsichtbar liegen und belegen je Versuch rund 190 GB.
     */
    private function upload(string $file, string $key): void
    {
        /** @var \Illuminate\Filesystem\AwsS3V3Adapter $disk */
        $disk = Storage::disk('s3');
        $client = $disk->getClient();
        $this->discardUpload($client); // Rest eines Laufs, der hart beendet wurde

        $target = ['Bucket' => config('filesystems.disks.s3.bucket'), 'Key' => $disk->path($key)];
        $id = $client->createMultipartUpload($target + ['ContentType' => 'application/zip'])['UploadId'];
        Cache::forever(self::UPLOAD_CACHE, $target + ['UploadId' => $id]);

        $state = new UploadState($target + ['UploadId' => $id]);
        $state->setPartSize(self::PART_SIZE);
        $state->setStatus(UploadState::INITIATED);
        for ($try = 1; ; $try++) {
            try {
                (new MultipartUploader($client, $file, ['state' => $state, 'concurrency' => 4]))->upload();
                Cache::forget(self::UPLOAD_CACHE);

                return;
            } catch (MultipartUploadException $e) {
                $state = $e->getState();
                Log::warning('Full archive: Upload unvollständig', ['versuch' => $try, 'teile' => count($state->getUploadedParts()), 'err' => mb_substr($e->getMessage(), 0, 300)]);
                if ($try >= self::UPLOAD_TRIES) {
                    $this->discardUpload($client);
                    throw $e;
                }
                Sleep::for(30 * $try)->seconds();
            }
        }
    }

    /** Verwirft nur den zuletzt von diesem Dienst begonnenen Upload. */
    private function discardUpload(S3ClientInterface $client): void
    {
        $upload = Cache::get(self::UPLOAD_CACHE);
        if (! is_array($upload)) {
            return;
        }
        try {
            $client->abortMultipartUpload($upload);
        } catch (S3Exception $e) {
            if ($e->getAwsErrorCode() !== 'NoSuchUpload') {
                Log::warning('Full archive: Upload-Rest nicht gelöscht', ['key' => $upload['Key'], 'err' => $e->getMessage()]);

                return;
            }
        }
        Cache::forget(self::UPLOAD_CACHE);
    }

    private function deleteKey(string $key): void
    {
        try {
            Storage::disk('s3')->delete($key);
        } catch (\Throwable $e) {
            Log::warning('Full archive: altes ZIP nicht gelöscht', ['key' => $key, 'err' => $e->getMessage()]);
        }
    }

    private function filesQuery()
    {
        return DB::table('files')
            ->where('status', 'approved')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->select(['id', 'slug', 'file_path', 'file_name', 'file_size', 'file_hash', 'category_id', 'published_at', 'created_at']);
    }

    /** Für Pfade im ZIP: keine Slashes/Steuerzeichen, Windows-taugliche Namen. */
    private function clean(string $s): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', $s) ?? '';

        return trim($s, " .\t");
    }

    private function gb(int $bytes): string
    {
        return number_format($bytes / 1024 ** 3, 1, ',', '.') . ' GB';
    }
}
