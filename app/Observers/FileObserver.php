<?php

namespace App\Observers;

use Log;
use Exception;
use Throwable;
use App\Models\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\OmnibotWaypointService;
use App\Services\EmbeddingService;
use App\Services\FileRelationMatcher;
use App\Support\FileFamily;
use App\Support\WaypointFiles;

class FileObserver
{
    public function __construct(private ?FileRelationMatcher $matcher = null) {}

    public function created(File $file): void
    {
        $file->extracted_metadata && $this->indexWaypoints($file);
        $this->syncMapBotRelations($file, 'created');
    }

    public function updating(File $file): void
    {
        // Issue #16 — audit any Eloquent-driven change to is_featured.
        // Mass updates via Query Builder bypass observers by design; the only
        // known mass-updater is MapOfTheWeek, which is intentional. Anything
        // logged here is an unexpected toggle and helps identify the source
        // (HTTP request, console command, queued job) if the bug ever recurs.
        if ($file->isDirty('is_featured')) {
            Log::info('File.is_featured change (audit)', [
                'file_id' => $file->id,
                'title'   => $file->title,
                'from'    => $file->getOriginal('is_featured'),
                'to'      => $file->is_featured,
                'context' => $this->captureContext(),
                'callers' => $this->topCallerFrames(),
            ]);
        }
    }

    public function updated(File $file): void
    {
        if ($file->isDirty('status') && $file->status === 'approved') {
            $this->countUploads($file);
            $this->scanForWaypoints($file);
            $this->indexEmbedding($file);
        }

        if ($file->wasChanged('extracted_metadata')) {
            $this->indexWaypoints($file);
        }

        // Re-match map<->bot relations if a relevant field changed (issue #12)
        if ($file->wasChanged(['file_name', 'title', 'map_name_clean', 'category_id'])) {
            $this->syncMapBotRelations($file, 'updated');
        }
    }

    public function deleting(File $file): void
    {
        // Gespeicherte Dateien erst löschen, wenn der Eintrag wirklich weg ist (File::delete() läuft in einer
        // Transaktion): Scheitert das Löschen, bleibt alles; scheitert nur der Speicher, bleibt höchstens ein Rest.
        $paths = $file->screenshots()->get()->flatMap(fn ($s) => [$s->path, $s->thumbnail_path])->prepend($file->file_path)->filter()->unique()->values()->all();
        $old = $file->versions()->pluck('file_path')->filter()->all();
        DB::afterCommit(fn () => $this->removeStored((int) $file->id, $paths, $old));

        // Delete screenshot records
        $file->screenshots()->delete();

        // Übrige Versionen der Map brauchen eine neue Spitze
        FileFamily::leave($file->id);

        // Delete related records
        $file->comments()->delete();
        $file->ratings()->delete();
        $file->favorites()->delete();
        $file->downloads()->delete();
        $file->versions()->delete();
    }

    /** Nach dem Löschen des Eintrags: Dateien im Speicher und Suchindex aufräumen. Wirft nie. */
    private function removeStored(int $id, array $paths, array $oldVersions): void
    {
        foreach ($paths as $path) {
            try {
                // Gehört die Datei noch zu einem anderen Eintrag, bleibt sie
                if (DB::table('files')->where('file_path', $path)->exists() || DB::table('file_versions')->where('file_path', $path)->exists()) {
                    Log::warning("Datei {$id} gelöscht, {$path} bleibt: gehört noch zu einem anderen Eintrag");
                } elseif (! Storage::disk('s3')->delete($path)) {
                    Log::warning("Datei {$id} gelöscht, {$path} liegt noch im Speicher");
                }
            } catch (Throwable $e) {
                Log::warning("Datei {$id} gelöscht, {$path} liegt noch im Speicher: {$e->getMessage()}");
            }
        }
        if ($oldVersions) {
            Log::warning("Datei {$id} gelöscht, ausgetauschte alte Dateien liegen noch im Speicher: ".implode(', ', $oldVersions));
        }

        try {
            app(EmbeddingService::class)->deleteFile($id);
        } catch (Throwable $e) {
            Log::warning("Failed to remove file from Qdrant: {$e->getMessage()}");
        }
    }

    /** Zahl der Uploads beim Nutzer; Abzeichen prüft der BadgeObserver. */
    protected function countUploads(File $file): void
    {
        $user = $file->user;
        if (!$user) return;

        $approvedCount = $user->files()->where('status', 'approved')->count();
        $user->update([
            'total_uploads' => $approvedCount,
            'is_trusted_uploader' => $approvedCount >= 10 ? 1 : $user->is_trusted_uploader,
        ]);
    }

    protected function scanForWaypoints(File $file): void
    {
        try {
            $service = app(OmnibotWaypointService::class);
            $result  = $service->scanFile($file);
            if ($n = count($result['new']) + count($result['pending'])) {
                Log::info("Omnibot: {$n} Maps mit Wegpunkten aus {$file->file_name} warten auf Freigabe");
            }
        } catch (Throwable $e) {
            Log::warning("Omnibot scan failed: " . $e->getMessage());
        }
    }

    /** Nachschlageliste für /api/v1/bots; ein Fehler darf das Speichern nicht verhindern. */
    protected function indexWaypoints(File $file): void
    {
        try {
            WaypointFiles::sync($file);
        } catch (Throwable $e) {
            Log::warning("Omnibot: Dateiliste {$file->id} nicht übernommen: {$e->getMessage()}");
        }
    }

    protected function indexEmbedding(File $file): void
    {
        try {
            if (app(EmbeddingService::class)->indexFile($file)) {
                Log::info("Embedding indexed for file {$file->id}");
            }
        } catch (Exception $e) {
            Log::warning("Embedding indexing failed: " . $e->getMessage());
        }
    }

    /**
     * Auto-link new/updated map and bot files via filename token matching (issue #12).
     */
    protected function syncMapBotRelations(File $file, string $event): void
    {
        try {
            $matcher = $this->matcher ?? app(FileRelationMatcher::class);
            $cat = (int) $file->category_id;

            if ($cat === FileRelationMatcher::CATEGORY_BOT) {
                $linked = $matcher->matchBot($file);
                if (!empty($linked)) {
                    Log::info("FileObserver: bot {$file->id} {$event}, linked to maps: " . implode(',', $linked));
                }
            } elseif ($cat === FileRelationMatcher::CATEGORY_MAP) {
                $linked = $matcher->matchMap($file);
                if (!empty($linked)) {
                    Log::info("FileObserver: map {$file->id} {$event}, linked to bots: " . implode(',', $linked));
                }
            }
        } catch (Throwable $e) {
            Log::error("FileObserver syncMapBotRelations failed for file {$file->id}: " . $e->getMessage());
        }
    }

    /**
     * Capture call-site context for the audit log: CLI argv or HTTP URL + user.
     */
    private function captureContext(): array
    {
        if (app()->runningInConsole()) {
            return ['cli' => implode(' ', $_SERVER['argv'] ?? [])];
        }

        try {
            return [
                'url'     => request()->fullUrl(),
                'method'  => request()->method(),
                'user_id' => optional(auth()->user())->id,
            ];
        } catch (Throwable $e) {
            return ['source' => 'unknown'];
        }
    }

    /**
     * Top N non-vendor stack frames, for identifying who triggered the change.
     */
    private function topCallerFrames(int $limit = 6): array
    {
        $trace  = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 30);
        $frames = [];
        $base   = base_path() . '/';

        foreach ($trace as $frame) {
            $file = $frame['file'] ?? null;
            if (!$file) continue;
            if (str_contains($file, '/vendor/')) continue;
            if (str_contains($file, '/Observers/FileObserver.php')) continue;

            $frames[] = sprintf(
                '%s:%d %s%s%s()',
                str_replace($base, '', $file),
                $frame['line'] ?? 0,
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function'] ?? '?'
            );

            if (count($frames) >= $limit) break;
        }

        return $frames;
    }
}
