<?php

namespace App\Services;

use App\Jobs\AnalyzeUploadedFile;
use App\Jobs\ScanFileForViruses;
use App\Models\FastDl\FastDlFile;
use App\Models\File;
use App\Models\FileVersion;
use App\Models\MissingTexture;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Die eigentliche Datei eines Eintrags austauschen (Admin → Dateien → „Datei austauschen“).
 *
 * Titel, Beschreibung, Downloads, Bewertungen usw. bleiben. Alles, was aus der alten Datei
 * erzeugt wurde (3D-Vorschau, FastDL-Einträge, fehlende Texturen), wird verworfen und aus
 * der neuen Datei neu aufgebaut (Analyse + Virenscan laufen wie bei einem Upload).
 */
class FileReplaceService
{
    /**
     * @param string $uploadedKey S3-Key der hochgeladenen Datei (files/…)
     * @param bool   $keepOld     alte Datei als Version behalten statt löschen
     */
    public function replace(
        File $file,
        string $uploadedKey,
        string $originalName,
        bool $keepOld = true,
        ?string $version = null,
        ?string $changelog = null,
        bool $withImages = false,
        ?string $clientHash = null,
    ): File {
        $disk = Storage::disk('s3');
        if (File::where('file_path', $uploadedKey)->exists() || FileVersion::where('file_path', $uploadedKey)->exists()) {
            throw new RuntimeException('Diese Datei gehört schon zu einem Eintrag.');
        }
        if (! $disk->exists($uploadedKey)) {
            throw new RuntimeException('Hochgeladene Datei nicht gefunden.');
        }

        $originalName = basename(str_replace('\\', '/', $originalName)) ?: 'file';
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        // Der Multipart-Upload legt die Datei schon endgültig unter files/Y/m/<uuid>.<ext> ab
        $newKey = $uploadedKey;

        $size = (int) $disk->size($newKey);
        // Hash vom Browser (bis 1 GB); sonst setzt ihn AnalyzeUploadedFile
        $hash = $clientHash !== null && preg_match('/^[0-9a-f]{64}$/', $clientHash) ? $clientHash : null;
        $mime = $disk->mimeType($newKey) ?: 'application/octet-stream';

        $old = $file->only(['file_path', 'file_name', 'file_size', 'file_hash', 'version']);

        DB::transaction(function () use ($file, $old, $keepOld, $newKey, $originalName, $ext, $size, $hash, $mime, $version, $changelog) {
            if ($keepOld && $old['file_path']) {
                FileVersion::create([
                    'file_id' => $file->id,
                    'version' => $old['version'] ?: ('vor ' . now()->format('Y-m-d')),
                    'file_path' => $old['file_path'],
                    'file_name' => $old['file_name'] ?? basename($old['file_path']),
                    'file_size' => (int) ($old['file_size'] ?? 0),
                    'file_hash' => $old['file_hash'],
                    'changelog' => $changelog,
                ]);
            }

            $file->update([
                'file_path' => $newKey,
                'file_name' => $originalName,
                'file_extension' => $ext,
                'file_size' => $size,
                'file_hash' => $hash,
                'mime_type' => $mime,
                'version' => $version !== null && $version !== '' ? $version : $file->version,
                'bsp_path' => null,
                'extracted_metadata' => null,
                // Das alte Ergebnis gilt nicht für die neue Datei
                'virus_scanned' => false,
                'virus_clean' => null,
                'virus_scan_result' => null,
            ]);
        });

        if (! $keepOld && $old['file_path'] && $old['file_path'] !== $newKey) {
            try {
                $disk->delete($old['file_path']);
            } catch (Throwable $e) {
                Log::warning("FileReplace: alte Datei nicht gelöscht [{$file->id}]: {$e->getMessage()}");
            }
        }

        $this->forgetDerived($file);

        AnalyzeUploadedFile::dispatch($file->fresh(), true, $withImages);
        ScanFileForViruses::dispatch($file->fresh());

        return $file->fresh();
    }

    /** Aus der alten Datei erzeugte Daten verwerfen. */
    private function forgetDerived(File $file): void
    {
        $id = $file->id;

        // 3D-Vorschau (BSP + Texturen) – wird von AnalyzeUploadedFile neu extrahiert
        try {
            Storage::disk('s3')->deleteDirectory("bsp/{$id}");
        } catch (Throwable $e) {
            Log::warning("FileReplace: bsp/{$id} nicht gelöscht: {$e->getMessage()}");
        }
        MapAssetIndex::forget($id);
        DB::table('shared_map_assets')->where('file_id', $id)->delete();
        DB::table('shared_shaders')->where('file_id', $id)->delete();
        SharedAssetIndex::bumpCache();
        SharedShaderIndex::bumpCache();
        \App\Services\ShaderResolver::forgetMap($id);
        Cache::forget("file-game:{$id}");

        // Fehlende Texturen gehören zur alten Map; der Textur-Scan prüft die neue erneut
        MissingTexture::where('file_id', $id)->delete();
        foreach (['bsp_textures_scanned', 'shared_shaders_scanned'] as $key) {
            $ids = Setting::get($key, []);
            if (is_array($ids) && in_array($id, array_map('intval', $ids), true)) {
                Setting::set($key, array_values(array_filter($ids, fn ($x) => (int) $x !== $id)), 'json', 'assets');
            }
        }

        // FastDL: Einträge dieser Datei entfernen, die stündliche Synchronisation legt sie neu an
        foreach (FastDlFile::where('wolffiles_file_id', $id)->get() as $fd) {
            if ($fd->s3_path && str_starts_with($fd->s3_path, 'fastdl/')) {
                try {
                    Storage::disk('s3')->delete($fd->s3_path);
                } catch (Throwable) {
                }
            }
            $fd->delete();
        }
    }
}
