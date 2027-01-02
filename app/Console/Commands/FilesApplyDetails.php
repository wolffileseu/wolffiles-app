<?php

namespace App\Console\Commands;

use App\Models\File;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Trägt fehlende Angaben nach: Original-Autor, Erscheinungsdatum, Spielziele, Spielart, YouTube-Video.
 * Füllt nur leere Felder, vorhandene Angaben bleiben immer stehen.
 *
 * Liste (JSON): [{"id":1,"author":"…","released":"2004-05-17","released_approx":false,
 *                 "objectives":{"en":{"axis":["…"],"allies":["…"],"goals":["…"]}},"map_type":"tdm","youtube_id":"…"}]
 */
class FilesApplyDetails extends Command
{
    protected $signature = 'files:apply-details
        {list : Pfad zur JSON-Datei}
        {--backup= : Datei für die alten Werte (Pflicht beim Schreiben, darf noch nicht existieren)}
        {--dry-run : Nur zählen, nichts ändern}';

    protected $description = 'Fehlende Autoren, Erscheinungsdaten und Spielziele aus einer Liste ergänzen';

    public function handle(): int
    {
        $items = json_decode((string) @file_get_contents($this->argument('list')), true);
        if (! is_array($items)) {
            $this->error('Liste nicht lesbar.');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $backup = (string) $this->option('backup');
        if (! $dry && ($backup === '' || file_exists($backup))) {
            $this->error('--backup=<neue Datei> fehlt oder existiert schon.');

            return self::FAILURE;
        }

        $changes = $old = [];
        $n = ['author' => 0, 'released' => 0, 'objectives' => 0, 'map_type' => 0, 'youtube_id' => 0, 'unbekannte Datei' => 0, 'ungültig' => 0];
        foreach (array_chunk($items, 500) as $chunk) {
            $files = DB::table('files')->whereIn('id', array_column($chunk, 'id'))
                ->get(['id', 'original_author', 'released', 'released_approx', 'objectives', 'map_type', 'youtube_id'])->keyBy('id');
            foreach ($chunk as $item) {
                $file = $files[$item['id'] ?? 0] ?? null;
                if (! $file) {
                    $n['unbekannte Datei']++;

                    continue;
                }
                $set = self::missing((array) $file, $item, $n);
                if ($set) {
                    $changes[$file->id] = $set;
                    $old[] = (array) $file;
                }
            }
        }

        if (! $dry && $changes) {
            if (file_put_contents($backup, json_encode($old, JSON_UNESCAPED_UNICODE)) === false) {
                $this->error('Sicherung nicht schreibbar, nichts geändert.');

                return self::FAILURE;
            }
            // Ohne Model-Ereignisse: sonst gäbe es eine Telegram-Meldung je Datei.
            DB::transaction(function () use ($changes) {
                foreach ($changes as $id => $set) {
                    DB::table('files')->where('id', $id)->update($set + ['content_updated_at' => now()]);
                }
            });
        }

        $this->info(($dry ? 'Probelauf: ' : 'Geändert: ').count($changes).' Dateien');
        foreach ($n as $what => $count) {
            $this->line("  {$what}: {$count}");
        }

        return self::SUCCESS;
    }

    /** Was sich an der Datei ergänzen lässt. */
    public static function missing(array $file, array $item, array &$n = []): array
    {
        $n += ['author' => 0, 'released' => 0, 'objectives' => 0, 'map_type' => 0, 'youtube_id' => 0, 'ungültig' => 0];
        $set = [];

        $author = trim((string) ($item['author'] ?? ''));
        if ($author !== '' && File::authorIsUnknown($file['original_author'] ?? null)) {
            if (mb_strlen($author) > 255 || preg_match('/[\x00-\x1f]|https?:|\S+@\S+\.\w{2,}/iu', $author)) {
                $n['ungültig']++;
            } else {
                $set['original_author'] = $author;
                $n['author']++;
            }
        }

        $released = (string) ($item['released'] ?? '');
        if ($released !== '' && blank($file['released'] ?? null)) {
            if (File::formatReleased($released) === null) {
                $n['ungültig']++;
            } else {
                $set['released'] = $released;
                $set['released_approx'] = (bool) ($item['released_approx'] ?? false);
                $n['released']++;
            }
        }

        $goals = array_filter(array_map([File::class, 'cleanObjectives'], (array) ($item['objectives'] ?? [])));
        if ($goals && blank($file['objectives'] ?? null)) {
            $set['objectives'] = json_encode($goals, JSON_UNESCAPED_UNICODE);
            $n['objectives']++;
        }

        foreach (['map_type' => fn ($v) => isset(File::MAP_TYPES[$v]), 'youtube_id' => fn ($v) => preg_match('/^[\w-]{11}$/D', $v) === 1] as $field => $valid) {
            $value = (string) ($item[$field] ?? '');
            if ($value === '' || filled($file[$field] ?? null)) {
                continue;
            }
            if ($valid($value)) {
                $set[$field] = $value;
                $n[$field]++;
            } else {
                $n['ungültig']++;
            }
        }

        return $set;
    }
}
