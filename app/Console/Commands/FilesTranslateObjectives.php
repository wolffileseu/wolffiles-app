<?php

namespace App\Console\Commands;

use App\Models\File;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ergänzt fehlende Sprachen der Spielziele aus Wörterlisten.
 * Eine Sprache kommt nur dazu, wenn jede Zeile der Datei übersetzt ist; vorhandene Sprachen bleiben immer stehen.
 *
 * Ordner: je Sprache eine {locale}.json mit {"englische Zeile ohne Vorsilbe":"Übersetzung"}
 */
class FilesTranslateObjectives extends Command
{
    protected $signature = 'files:translate-objectives
        {folder : Ordner mit de.json, fr.json, …}
        {--backup= : Datei für die alten Werte (Pflicht beim Schreiben, darf noch nicht existieren)}
        {--dry-run : Nur zählen, nichts ändern}';

    protected $description = 'Spielziele aus Wörterlisten in die fehlenden Sprachen übertragen';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $backup = (string) $this->option('backup');
        if (! $dry && ($backup === '' || file_exists($backup))) {
            $this->error('--backup=<neue Datei> fehlt oder existiert schon.');

            return self::FAILURE;
        }
        $lists = $this->lists((string) $this->argument('folder'));
        if (! $lists) {
            return self::FAILURE;
        }

        $changes = $old = $missing = [];
        $added = array_fill_keys(array_keys($lists), 0);
        DB::table('files')->whereNotNull('objectives')->select(['id', 'objectives'])->chunkById(500, function ($files) use ($lists, &$changes, &$old, &$missing, &$added) {
            foreach ($files as $file) {
                $goals = json_decode($file->objectives, true);
                $en = File::cleanObjectives($goals['en'] ?? null);
                if (! $en) {
                    continue;
                }
                $new = [];
                foreach ($lists as $locale => $list) {
                    if (array_key_exists($locale, $goals)) {
                        continue;
                    }
                    if ($translated = self::translate($en, $list, $locale, $missing)) {
                        $new[$locale] = $translated;
                        $added[$locale]++;
                    }
                }
                if ($new) {
                    $changes[$file->id] = json_encode($goals + $new, JSON_UNESCAPED_UNICODE);
                    $old[] = (array) $file;
                }
            }
        });

        if (! $dry && $changes) {
            if (file_put_contents($backup, json_encode($old, JSON_UNESCAPED_UNICODE)) === false) {
                $this->error('Sicherung nicht schreibbar, nichts geändert.');

                return self::FAILURE;
            }
            // Ohne Model-Ereignisse und ohne updated_at
            DB::transaction(function () use ($changes) {
                foreach ($changes as $id => $objectives) {
                    DB::table('files')->where('id', $id)->update(['objectives' => $objectives]);
                }
            });
        }

        $this->info(($dry ? 'Probelauf: ' : 'Geändert: ').count($changes).' Dateien');
        foreach ($added as $locale => $count) {
            $this->line("  {$locale}: {$count} ergänzt, ".count($missing[$locale] ?? []).' Zeilen ohne Übersetzung');
        }

        return self::SUCCESS;
    }

    /** @return array<string, array<string, string>> Wörterlisten je Sprache; leer bei einem Fehler */
    private function lists(string $folder): array
    {
        $lists = [];
        foreach (glob(rtrim($folder, '/').'/*.json') ?: [] as $path) {
            $locale = basename($path, '.json');
            if ($locale === 'en' || ! is_dir(lang_path($locale))) {
                $this->warn("Übersprungen, keine Sprache der Website: {$locale}");

                continue;
            }
            $list = json_decode((string) file_get_contents($path), true);
            if (! is_array($list)) {
                $this->error("Nicht lesbar: {$locale}.json");

                return [];
            }
            $lists[$locale] = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $list), fn ($v) => $v !== '');
        }
        if (! $lists) {
            $this->error('Keine Wörterlisten im Ordner.');
        }

        return $lists;
    }

    /** Alle Ziele in der Sprache, gleiche Seiten und Reihenfolge; null, wenn eine Zeile fehlt (die landet in $missing). */
    public static function translate(array $en, array $list, string $locale, array &$missing = []): ?array
    {
        $out = [];
        $complete = true;
        foreach ($en as $side => $lines) {
            foreach ($lines as $line) {
                [$kind, $text] = File::splitObjective($line);
                $translated = $list[$text] ?? null;
                if ($translated === null) {
                    $missing[$locale][$text] = true;
                    $complete = false;

                    continue;
                }
                $out[$side][] = $kind === null ? $translated : File::objectiveLabel($kind, $locale).': '.$translated;
            }
        }

        return $complete ? $out : null;
    }
}
