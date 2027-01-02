<?php

namespace App\Jobs;

use Exception;
use App\Models\File;
use App\Support\ClamAv;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ScanFileForViruses implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;

    public function __construct(public File $file) {}

    public function handle(): void
    {
        // Ohne Prüfung gilt eine Datei nie als sauber; wolffiles:virus-scan holt sie nachts nach.
        if (!config('services.clamav.enabled')) {
            $this->file->update(['virus_scanned' => false, 'virus_clean' => null, 'virus_scan_result' => null]);
            return;
        }

        $dir = storage_path('app/temp/scan-job-' . $this->file->id . '-' . getmypid());
        @mkdir($dir, 0700, true);
        $path = $dir . '/' . $this->file->id;

        try {
            $stream = Storage::disk('s3')->readStream($this->file->file_path);
            if (!$stream || !file_put_contents($path, $stream)) {
                throw new Exception('Datei nicht lesbar');
            }

            $scan = ClamAv::scanDir($dir);
            $threat = $scan['threats'][(string) $this->file->id] ?? null;

            if ($threat !== null) {
                $this->file->update([
                    'virus_scanned' => true,
                    'virus_clean' => false,
                    'virus_scan_result' => "INFECTED: {$threat}",
                    'status' => 'rejected',
                    'rejection_reason' => 'Virus detected: ' . $threat,
                ]);
            } elseif ($scan['code'] === 0) {
                $this->file->update(['virus_scanned' => true, 'virus_clean' => true, 'virus_scan_result' => 'Clean']);
            } else {
                throw new Exception(ClamAv::error($scan));
            }
        } catch (Exception $e) {
            // Nicht als geprüft merken: wolffiles:virus-scan versucht es in der nächsten Stunde noch einmal
            $this->file->update([
                'virus_scanned' => false,
                'virus_clean' => null,
                'virus_scan_result' => 'Scan error: ' . mb_substr($e->getMessage(), 0, 200),
            ]);
        } finally {
            @unlink($path);
            @rmdir($dir);
        }
    }
}
