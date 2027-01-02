<?php

namespace App\Observers;

use Log;
use Exception;
use Throwable;
use App\Models\File;
use App\Models\Badge;
use Illuminate\Support\Facades\Storage;
use App\Services\OmnibotWaypointService;
use App\Services\EmbeddingService;
use App\Services\FileRelationMatcher;
use App\Support\FileFamily;

class FileObserver
{
    public function __construct(private ?FileRelationMatcher $matcher = null) {}

    public function created(File $file): void
    {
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
            $this->checkBadges($file);
            $this->scanForWaypoints($file);
            $this->indexEmbedding($file);
        }

        // Re-match map<->bot relations if a relevant field changed (issue #12)
        if ($file->wasChanged(['file_name', 'title', 'map_name_clean', 'category_id'])) {
            $this->syncMapBotRelations($file, 'updated');
        }
    }

    public function deleting(File $file): void
    {
        // Delete the file from S3
        if ($file->file_path) {
            try {
                Storage::disk('s3')->delete($file->file_path);
            } catch (Exception $e) {
                Log::warning("Failed to delete S3 file: {$file->file_path} - {$e->getMessage()}");
            }
        }

        // Delete all screenshots from S3
        foreach ($file->screenshots as $screenshot) {
            if ($screenshot->path) {
                try {
                    Storage::disk('s3')->delete($screenshot->path);
                } catch (Exception $e) {
                    Log::warning("Failed to delete S3 screenshot: {$screenshot->path}");
                }
                if ($screenshot->thumbnail_path) {
                    try {
                        Storage::disk('s3')->delete($screenshot->thumbnail_path);
                    } catch (Exception $e) {}
                }
            }
        }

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

        // Remove from Qdrant index
        try {
            app(EmbeddingService::class)->deleteFile($file->id);
        } catch (Exception $e) {
            Log::warning("Failed to remove file from Qdrant: {$e->getMessage()}");
        }
    }

    protected function checkBadges(File $file): void
    {
        $user = $file->user;
        if (!$user) return;

        $approvedCount  = $user->files()->where('status', 'approved')->count();
        $totalDownloads = $user->files()->sum('download_count');

        if ($approvedCount === 1) {
            $badge = Badge::where('slug', 'first-upload')->first();
            if ($badge && !$user->badges->contains($badge->id)) {
                $user->badges()->attach($badge->id, ['earned_at' => now()]);
            }
        }

        if ($approvedCount >= 10) {
            $badge = Badge::where('slug', 'prolific-uploader')->first();
            if ($badge && !$user->badges->contains($badge->id)) {
                $user->badges()->attach($badge->id, ['earned_at' => now()]);
            }
        }

        if ($totalDownloads >= 1000) {
            $badge = Badge::where('slug', 'popular-files')->first();
            if ($badge && !$user->badges->contains($badge->id)) {
                $user->badges()->attach($badge->id, ['earned_at' => now()]);
            }
        }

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
            if (!empty($result['new'])) {
                Log::info("Omnibot: Found " . count($result['new']) . " new waypoints in {$file->file_name}");
            }
        } catch (Exception $e) {
            Log::warning("Omnibot scan failed: " . $e->getMessage());
        }
    }

    protected function indexEmbedding(File $file): void
    {
        try {
            app(EmbeddingService::class)->indexFile($file);
            Log::info("Embedding indexed for file {$file->id}");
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
