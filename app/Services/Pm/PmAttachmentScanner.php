<?php

namespace App\Services\Pm;

use App\Models\Pm\PmAttachment;
use App\Support\ClamAv;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Virenprüfung der Anhänge. „Sauber“ gibt es nur nach einem Lauf ohne Fehler und ohne Fund. */
class PmAttachmentScanner
{
    /** Zeit für alle Dateien eines Laufs zusammen. */
    public const SECONDS = 540;

    /**
     * @param  Collection<int, PmAttachment>  $attachments
     * @param  int  $seconds  Ein hängender Scanner wird beendet, seine Dateien gelten als nicht geprüft
     */
    public function scan(Collection $attachments, int $seconds = self::SECONDS): void
    {
        $end = time() + $seconds;
        $dir = storage_path('app/temp/pm-scan-'.Str::random(20));
        $ready = collect();

        try {
            File::ensureDirectoryExists($dir, 0700);
            foreach ($attachments as $attachment) {
                // Der Name ist nur die Nummer: Dateinamen von Nutzern kommen nie in den Pfad
                if ($this->provide($attachment, "{$dir}/{$attachment->id}")) {
                    $ready->push($attachment);
                } else {
                    $this->save($attachment, PmAttachment::UNCHECKED, 'Scan error: file not readable');
                }
            }
            if ($ready->isEmpty()) {
                return;
            }
            $scan = ClamAv::scanDir($dir, max(1, $ready->count() > 1 ? intdiv($seconds, 2) : $seconds), true);
        } catch (Throwable $e) {
            report($e);
            $attachments->each(fn ($a) => $this->save($a, PmAttachment::UNCHECKED, 'Scan error: '.$e::class));

            return;
        } finally {
            File::deleteDirectory($dir);
        }

        // Ausgelassenes ist weder ein Fund noch sauber
        [$incomplete, $threats] = collect($scan['threats'])->partition(fn ($name) => str_starts_with($name, ClamAv::INCOMPLETE));
        [$infected, $rest] = $ready->partition(fn ($a) => $threats->has($a->id));
        foreach ($infected as $attachment) {
            $this->save($attachment, PmAttachment::INFECTED, $threats[$attachment->id]);
            Log::warning('pm.attachment_infected', ['attachment_id' => $attachment->id, 'threat' => $threats[$attachment->id]]);
        }

        // Sauber ist nur Code 0, oder 1 mit zuordenbarem Fund. Alles andere (auch -1) ist ein Fehler.
        $failed = $scan['code'] !== 0 && ($scan['code'] !== 1 || ! array_intersect_key($scan['threats'], $ready->keyBy('id')->all()));
        if ($failed && $ready->count() > 1) {
            // Ein Fehler darf nicht für die anderen gelten: einzeln wiederholen, die restliche Zeit gerecht verteilt
            foreach ($rest->values() as $i => $attachment) {
                $share = intdiv($end - time(), $rest->count() - $i);
                $share > 0 ? $this->scan(collect([$attachment]), $share) : $this->save($attachment, PmAttachment::UNCHECKED, 'Scan error: out of time');
            }

            return;
        }

        foreach ($rest as $attachment) {
            $error = $incomplete[$attachment->id] ?? ($failed ? ($scan['code'] === 124 ? "timeout after {$seconds} s" : ClamAv::error($scan)) : null);
            if ($error !== null) {
                $this->save($attachment, PmAttachment::UNCHECKED, 'Scan error: '.$error);
                Log::error('pm.attachment_scan_failed', ['attachment_id' => $attachment->id, 'error' => $error]);
            } else {
                $this->save($attachment, PmAttachment::CLEAN, null);
            }
        }
    }

    /** Harter Link statt Kopie, wenn es geht. Kein Symlink: clamscan überspringt sie und meldet „sauber“. */
    private function provide(PmAttachment $attachment, string $target): bool
    {
        $source = Storage::disk($attachment->storage_disk)->path($attachment->storage_path);

        return is_file($source) && is_readable($source) && (@link($source, $target) || @copy($source, $target))
            && filesize($target) === $attachment->file_size_bytes;
    }

    private function save(PmAttachment $attachment, string $status, ?string $result): void
    {
        $attachment->update(['scan_status' => $status, 'scan_result' => $result === null ? null : mb_substr($result, 0, 200), 'scanned_at' => now()]);
    }
}
