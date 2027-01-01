<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\File;
use App\Services\FileUploadService;
use App\Services\TelegramNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Legt Dateien an, die bereits im S3 liegen (z. B. Archiv-Importe), genau wie ein
 * normaler Upload: Status „pending“, danach Analyse (Mapname, Bilder, 3D) und Virenscan.
 *
 * Manifest (JSON-Liste):
 *   [{"key":"files/2026/12/<uuid>/name.zip","filename":"name.zip","size":123,"sha256":"…",
 *     "category_id":10,"game":"ET","title":"…","description":"…","version":"…","original_author":"…"}]
 *
 * --leise: keine Telegram-Meldung je Datei, sondern am Ende eine einzige mit der Anzahl.
 */
class FilesImportManifest extends Command
{
    protected $signature = 'files:import-manifest
        {manifest : Pfad zur JSON-Datei}
        {--user= : Benutzer-ID des Uploaders}
        {--leise : Statt einer Telegram-Meldung je Datei nur eine Zusammenfassung}
        {--dry-run : Nur prüfen, nichts anlegen}';

    protected $description = 'Dateien aus einem Manifest (bereits im S3) als wartende Uploads anlegen';

    public function handle(FileUploadService $uploads): int
    {
        $items = json_decode((string) @file_get_contents($this->argument('manifest')), true);
        if (! is_array($items)) {
            $this->error('Manifest nicht lesbar.');

            return self::FAILURE;
        }
        $userId = (int) $this->option('user');
        if (! $userId || ! DB::table('users')->where('id', $userId)->exists()) {
            $this->error('--user=<ID> fehlt oder unbekannt.');

            return self::FAILURE;
        }

        $known = DB::table('files')->whereNotNull('file_hash')->pluck('file_hash')->map(fn ($h) => strtolower($h));
        if (Schema::hasTable('file_versions') && Schema::hasColumn('file_versions', 'file_hash')) {
            $known = $known->merge(DB::table('file_versions')->whereNotNull('file_hash')->pluck('file_hash')->map(fn ($h) => strtolower($h)));
        }
        $known = $known->flip();
        $categories = Category::pluck('id')->flip();

        // Der TelegramObserver meldet jede neue Datei einzeln; bei Hunderten wäre der Chat unbrauchbar.
        $telegram = config('services.telegram.enabled');
        if ($this->option('leise')) {
            config(['services.telegram.enabled' => false]);
        }

        $created = $skipped = $missing = 0;
        foreach ($items as $it) {
            $hash = strtolower((string) ($it['sha256'] ?? ''));
            $label = $it['filename'] ?? '?';

            if (! preg_match('/^[0-9a-f]{64}$/', $hash) || empty($it['key']) || ! isset($categories[$it['category_id'] ?? null])) {
                $this->warn("Ungültiger Eintrag: {$label}");
                $skipped++;

                continue;
            }
            if (isset($known[$hash])) {
                $this->line("  schon vorhanden: {$label}");
                $skipped++;

                continue;
            }
            if (! Storage::disk('s3')->exists($it['key'])) {
                $this->warn("  nicht im S3: {$it['key']}");
                $missing++;

                continue;
            }
            if ($this->option('dry-run')) {
                $created++;

                continue;
            }

            $file = $uploads->uploadFromS3(
                $it['key'],
                $it['filename'],
                (int) $it['size'],
                $hash,
                self::mime($it['filename']),
                [
                    'category_id' => (int) $it['category_id'],
                    'title' => $it['title'] ?? Str::title(str_replace(['_', '-'], ' ', pathinfo($it['filename'], PATHINFO_FILENAME))),
                    'description' => $it['description'] ?? null,
                    'game' => $it['game'] ?? null,
                    'version' => $it['version'] ?? null,
                    'original_author' => $it['original_author'] ?? null,
                ],
                $userId,
            );
            $known[$hash] = true;
            $created++;
            $this->line("  angelegt #{$file->id}: {$label}");
        }

        if ($this->option('leise')) {
            config(['services.telegram.enabled' => $telegram]);
            if ($created && ! $this->option('dry-run')) {
                app(TelegramNotificationService::class)->send("📦 <b>Import</b>: {$created} neue Dateien warten auf Prüfung");
            }
        }

        $this->table(['Angelegt' . ($this->option('dry-run') ? ' (Test)' : ''), 'Übersprungen', 'Fehlt im S3'], [[$created, $skipped, $missing]]);

        return self::SUCCESS;
    }

    private static function mime(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'zip', 'pk3' => 'application/zip',
            'rar' => 'application/vnd.rar',
            '7z' => 'application/x-7z-compressed',
            'exe' => 'application/vnd.microsoft.portable-executable',
            default => 'application/octet-stream',
        };
    }
}
