<?php

namespace App\Console\Commands;

use App\Models\Pm\PmAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use League\Flysystem\StorageAttributes;

/**
 * Löscht Dateien ohne Eintrag in der Datenbank: abgebrochene Uploads und alles, was die Datenbank
 * mit einem endgültig gelöschten Konto entfernt hat.
 */
class CleanPmAttachmentsCommand extends Command
{
    protected $signature = 'pm:clean-attachments {--dry-run : Only count}';

    protected $description = 'Delete PM attachment files that no message refers to any more';

    public function handle(): int
    {
        $name = config('pm.attachment_disk');
        $disk = Storage::disk($name);
        $deleted = 0;

        // Einen Tag Abstand: ein laufender Upload legt die Datei vor dem Eintrag an
        LazyCollection::make(fn () => yield from $disk->getDriver()->listContents('', true))
            ->filter(fn (StorageAttributes $f) => $f->isFile() && $f->lastModified() < now()->subDay()->timestamp)
            ->map(fn (StorageAttributes $f) => $f->path())
            ->chunk(500)
            ->each(function (LazyCollection $paths) use ($name, $disk, &$deleted) {
                $paths = $paths->values()->all();
                $known = PmAttachment::where('storage_disk', $name)->whereIn('storage_path', $paths)->whereNull('purged_at')->pluck('storage_path')->all();
                $orphans = array_values(array_diff($paths, $known));
                $deleted += count($orphans);
                $this->option('dry-run') || $disk->delete($orphans);
            });

        // Reste abgebrochener Virenprüfungen: harte Links, mit denen gelöschte Dateien sonst für immer liegen blieben
        foreach (File::glob(storage_path('app/temp/pm-scan-*')) as $dir) {
            if (! $this->option('dry-run') && File::lastModified($dir) < now()->subDay()->timestamp) {
                File::deleteDirectory($dir);
            }
        }

        $this->info(($this->option('dry-run') ? '[DRY RUN] ' : '')."Orphaned files: {$deleted}");

        return self::SUCCESS;
    }
}
