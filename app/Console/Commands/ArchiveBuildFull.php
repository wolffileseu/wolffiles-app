<?php

namespace App\Console\Commands;

use App\Services\FullArchiveService;
use Illuminate\Console\Command;

class ArchiveBuildFull extends Command
{
    protected $signature = 'archive:build-full
        {--force : Auch bauen, wenn sich nichts geändert hat}
        {--if-requested : Nur bauen, wenn im Admin "Jetzt neu bauen" angefordert wurde}';

    protected $description = 'Komplett-Archiv aller freigegebenen Dateien als ZIP auf S3 bauen (nur bei Änderungen)';

    public function handle(FullArchiveService $archive): int
    {
        if ($this->option('if-requested') && ! $archive->rebuildRequested()) {
            return self::SUCCESS;
        }

        $last = 0;
        $result = $archive->build(
            force: (bool) $this->option('force') || $this->option('if-requested'),
            progress: function (string $phase, int $done, int $total, string $msg) use (&$last) {
                if ($phase !== 'zip') {
                    $this->line($msg);

                    return;
                }
                if ($done === $total || time() - $last >= 30) {
                    $last = time();
                    $this->line(sprintf('[%s] %d/%d %s', now()->format('H:i:s'), $done, $total, $msg));
                }
            },
        );

        $this->info(match ($result) {
            'built' => 'Archiv neu gebaut.',
            'unchanged' => 'Keine Änderungen seit dem letzten Archiv – nichts zu tun.',
            'locked' => 'Ein anderer Lauf baut das Archiv gerade.',
        });

        return self::SUCCESS;
    }
}
