<?php

namespace App\Console\Commands;

use App\Models\Pm\PmAttachment;
use App\Services\Pm\PmAttachmentScanner;
use Illuminate\Console\Command;

/** Mit --new: wartende Anhänge prüfen (jede Minute). Ohne: fehlgeschlagene Prüfungen nachholen, am ersten Tag stündlich, danach täglich. */
class ScanPmAttachmentsCommand extends Command
{
    protected $signature = 'pm:scan-attachments {--new : Only files that are waiting for their first scan} {--limit=50 : Files per run} {--force : Retry now, without waiting}';

    protected $description = 'Scan PM attachments again that are waiting or could not be checked';

    public function handle(PmAttachmentScanner $scanner): int
    {
        $new = (bool) $this->option('new');
        if ($new && ! config('services.clamav.enabled')) {
            // Abgeschaltet heißt nicht sauber
            PmAttachment::whereNull('purged_at')->where('scan_status', PmAttachment::WAITING)
                ->update(['scan_status' => PmAttachment::UNCHECKED, 'scan_result' => 'Scanner disabled', 'scanned_at' => now()]);

            return self::SUCCESS;
        }

        $open = PmAttachment::query()->whereNull('purged_at')
            ->when($new, fn ($q) => $q->where('scan_status', PmAttachment::WAITING))
            ->unless($new, fn ($q) => $q->where(function ($q) {
                $q->where(fn ($q) => $q->where('scan_status', PmAttachment::WAITING)
                    ->unless($this->option('force'), fn ($q) => $q->where('created_at', '<', now()->subMinutes(10))))
                    ->orWhere(fn ($q) => $q->where('scan_status', PmAttachment::UNCHECKED)
                        ->unless($this->option('force'), fn ($q) => $q->where(fn ($q) => $q->whereNull('scanned_at')
                            ->orWhere('scanned_at', '<', now()->subDay())
                            ->orWhere(fn ($q) => $q->where('scanned_at', '<', now()->subHour())->where('created_at', '>', now()->subDay())))));
            }))
            ->orderBy('scanned_at')->limit((int) $this->option('limit'))->get();

        // Höchstens rund 300 MB je Start. Nach 50 Minuten ist Schluss: nach 60 endet die Sperre des Zeitplans.
        $end = time() + 3000;
        $open->chunkWhile(fn ($file, $key, $chunk) => $chunk->sum('file_size_bytes') + $file->file_size_bytes <= 300 * 1024 ** 2)
            ->each(fn ($chunk) => $end - time() >= 60 && $scanner->scan($chunk->values()->toBase(), min($new ? PmAttachmentScanner::SECONDS : 1800, $end - time())));

        $this->info($open->countBy(fn ($file) => $file->scan_status)->map(fn ($n, $status) => "{$status}: {$n}")->implode(', ') ?: 'Nothing to scan.');

        return self::SUCCESS;
    }
}
